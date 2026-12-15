<?php

declare(strict_types=1);

namespace PageRender\Rendering;

use PageRender\Action\ActionResolver;
use PageRender\Block\BlockInterface;
use PageRender\Block\FormAwareBlockInterface;
use PageRender\Exception\LogicException;
use PageRender\Page\Page;
use PageRender\Twig\BlockRuntime;
use PageRender\Value\ValueRenderer;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Renders a Page (service "page_render.renderer", autowire PageRender\Rendering\PageRenderer).
 *
 * Controllers usually just return the Page: PageViewListener (kernel.view) calls renderResponse(). Inject the renderer
 * to render explicitly (custom Response, e-mails, partial responses):
 *
 *     public function index(PageRenderer $renderer): Response
 *     {
 *         return $renderer->renderResponse(Page::create('Users')->add(...), response: new Response(headers: ['X-Foo' => 'bar']));
 *     }
 *
 * Templates:
 *  - the page template ("page_render.template", default "@PageRender/page.html.twig", or Page::template()) receives the
 *    variables of Page::with() plus "page" (the Page) and "page_render" (the PageView); the reserved names cannot be
 *    overridden. The default page template extends the layout "page_render.layout" and fills its blocks
 *    "title", "stylesheets", "body" and "javascripts".
 *  - To use the application layout set "page_render.layout: 'admin/base.html.twig'": that template must define the
 *    blocks title, stylesheets, body and javascripts (it also receives "page" and "page_render", e.g. for
 *    page.activeMenu). If the application layout uses other block names, set "page_render.template" to your own page
 *    template that extends it and includes "@PageRender/_page_content.html.twig" (header + blocks) where the content goes.
 *
 * Turbo: when the request header "Turbo-Frame" equals Page::$turboFrame, only "@PageRender/frame.html.twig" is
 * rendered (the <turbo-frame> with flash messages and the blocks, no layout, no page header, no assets).
 * A full page with a Turbo frame wraps its blocks (not the header) in <turbo-frame id="...">. Turbo itself is optional:
 * without it <turbo-frame> is an inert element and the pages work as plain HTML.
 */
final class PageRenderer
{
    public const string DEFAULT_TEMPLATE = '@PageRender/page.html.twig';
    public const string FRAME_TEMPLATE = '@PageRender/frame.html.twig';
    public const string TURBO_FRAME_HEADER = 'Turbo-Frame';
    /** Blocks of the layout the default page template fills. */
    public const array LAYOUT_BLOCKS = ['title', 'stylesheets', 'body', 'javascripts'];

    /** @var array<string, true> templates already checked for existence */
    private array $checkedTemplates = [];

    public function __construct(
        private readonly Environment $twig,
        private readonly ActionResolver $actionResolver,
        private readonly ValueRenderer $valueRenderer,
        private readonly BreadcrumbResolver $breadcrumbResolver,
        private readonly AssetCollector $assetCollector,
        private readonly ?RequestStack $requestStack = null,
        /** Default page template ("page_render.template"). */
        private readonly string $template = self::DEFAULT_TEMPLATE,
        /** Layout the page template extends ("page_render.layout"). */
        private readonly string $layout = '@PageRender/layout.html.twig',
        private readonly string $frameTemplate = self::FRAME_TEMPLATE,
    ) {
    }

    /**
     * Renders the whole page (or only its Turbo frame, see the class description) to HTML.
     *
     * @param Request|null $request defaults to the current request of the request stack
     */
    public function render(Page $page, ?Request $request = null): string
    {
        $view = $this->createView($page, $request);
        if ($view->frame) {
            $template = $this->frameTemplate;
        } else {
            $template = $page->template ?? $this->template;
            $this->assertTemplateExists($template, null !== $page->template ? 'Page::template()' : '"page_render.template"');
            if (self::DEFAULT_TEMPLATE === $template) {
                // The bundle page template extends the layout: report a missing layout with a hint instead of a LoaderError.
                $this->assertTemplateExists($view->layout, '"page_render.layout"');
                $this->assertLayoutBlocks($view->layout);
            }
        }

        return $this->twig->render($template, $this->variables($page, $view));
    }

    /**
     * Renders the page into a Response.
     *
     * Status: Page::status() when set; otherwise the status of the given $response when it is not 200; otherwise
     * 422 when a FormAwareBlockInterface block holds a submitted invalid form (Turbo and browsers then show the errors),
     * otherwise 200. Content-Type "text/html; charset=<Twig charset>" is set unless the response already has one.
     * Pages with a Turbo frame get "Vary: Turbo-Frame" (the same URL returns either the page or only the frame).
     */
    public function renderResponse(Page $page, ?Request $request = null, ?Response $response = null): Response
    {
        $content = $this->render($page, $request);

        $response ??= new Response();
        $response->setContent($content);
        $response->setStatusCode($this->resolveStatusCode($page, $response->getStatusCode()));
        if (!$response->headers->has('Content-Type')) {
            $response->headers->set('Content-Type', 'text/html; charset='.$this->twig->getCharset());
        }
        if (null !== $page->turboFrame) {
            $response->setVary(self::TURBO_FRAME_HEADER, false);
        }

        return $response;
    }

    /**
     * Renders a single block, e.g. for a partial (Turbo Stream, fetch) response.
     *
     * The block template receives "block", "page" (the given Page or null), "page_render" (always null here)
     * and the variables of Page::with().
     */
    public function renderBlock(BlockInterface $block, ?Page $page = null): string
    {
        return $this->twig->render($block->getTemplate(), BlockRuntime::variables($block, $page));
    }

    /**
     * Builds the view model ("page_render" template variable) of a page.
     *
     * @param Request|null $request defaults to the current request of the request stack
     */
    public function createView(Page $page, ?Request $request = null): PageView
    {
        $request ??= $this->requestStack?->getCurrentRequest();
        $assets = $this->assetCollector->collect($page);

        return new PageView(
            title: $this->valueRenderer->translate($page->title),
            breadcrumbs: $this->breadcrumbResolver->resolve($page),
            actions: $this->actionResolver->resolveAll($page->actions),
            stylesheets: $assets['stylesheets'],
            scripts: $assets['scripts'],
            layout: $this->layout,
            frame: self::isFrameRequest($page, $request),
            locale: $request?->getLocale(),
        );
    }

    /**
     * Whether the request asks only for the Turbo frame of the page (header "Turbo-Frame" equals Page::$turboFrame).
     */
    public static function isFrameRequest(Page $page, ?Request $request): bool
    {
        return null !== $page->turboFrame
            && null !== $request
            && $request->headers->get(self::TURBO_FRAME_HEADER) === $page->turboFrame;
    }

    /**
     * @return array<string, mixed>
     */
    private function variables(Page $page, PageView $view): array
    {
        // Page::with() already rejects the reserved names; array_replace() makes "page"/"page_render" win anyway.
        return array_replace($page->vars, ['page' => $page, 'page_render' => $view]);
    }

    private function resolveStatusCode(Page $page, int $current): int
    {
        if (null !== $page->status) {
            return $page->status;
        }
        if (Response::HTTP_OK !== $current) {
            return $current;
        }

        return $this->hasInvalidSubmittedForm($page) ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
    }

    private function hasInvalidSubmittedForm(Page $page): bool
    {
        foreach ($page->walkBlocks() as $block) {
            if (!$block instanceof FormAwareBlockInterface) {
                continue;
            }
            $view = $block->getFormView();
            while ($view->parent instanceof FormView) {
                $view = $view->parent;
            }
            if (true === ($view->vars['submitted'] ?? false) && false === ($view->vars['valid'] ?? true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Twig silently drops child blocks the parent does not define: a layout with other block names would give an empty
     * page or a page without the bundle script. Checked once per layout.
     */
    private function assertLayoutBlocks(string $layout): void
    {
        if (isset($this->checkedTemplates['blocks:'.$layout])) {
            return;
        }
        try {
            $template = $this->twig->load($layout);
            $missing = array_values(array_filter(self::LAYOUT_BLOCKS, static fn (string $block): bool => !$template->hasBlock($block)));
        } catch (\Twig\Error\Error) {
            return; // e.g. a parent chosen from context variables: cannot be checked without rendering
        }
        if ([] !== $missing) {
            throw new LogicException(\sprintf(
                'The layout "%s" ("page_render.layout") does not define the block(s) "%s" that "%s" fills (%s). Rename the blocks of the layout, or set "page_render.template" to your own page template that extends the layout and includes "@PageRender/_page_content.html.twig" where the content goes.',
                $layout,
                implode('", "', $missing),
                self::DEFAULT_TEMPLATE,
                implode(', ', self::LAYOUT_BLOCKS),
            ));
        }
        $this->checkedTemplates['blocks:'.$layout] = true;
    }

    private function assertTemplateExists(string $template, string $source): void
    {
        if (isset($this->checkedTemplates[$template])) {
            return;
        }
        if (!$this->twig->getLoader()->exists($template)) {
            throw new LogicException(\sprintf('Template "%s" (%s) does not exist. Create it, or point the option to an existing template (e.g. "page_render.layout: \'base.html.twig\'"; the layout must define the blocks title, stylesheets, body and javascripts).', $template, $source));
        }
        $this->checkedTemplates[$template] = true;
    }
}
