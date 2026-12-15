<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Details;

use PageRender\Action\ActionResolver;
use PageRender\Block\BlockInterface;
use PageRender\Block\DetailsBlock;
use PageRender\Block\TabPanel;
use PageRender\Block\TabsBlock;
use PageRender\Security\AccessChecker;
use PageRender\Security\CsrfTokenProvider;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\Unit\Details\Fixture\TextBlock;
use PageRender\Twig\ActionRuntime;
use PageRender\Twig\BlockRuntime;
use PageRender\Twig\PageRenderExtension;
use PageRender\Twig\ValueRuntime;
use PageRender\Value\ValueRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Authorization\AccessDecision;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\IdentityTranslator;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\RuntimeLoader\FactoryRuntimeLoader;

/**
 * grantedIf() on tabs and details items, with a stub authorization checker
 * (the test kernel has no security bundle, so the Twig environment is assembled by hand).
 *
 * Granted attributes: "ALLOWED" always, "OWNER" when the subject is an Item with id 1.
 */
final class GrantedIfTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $translator = new IdentityTranslator();
        $valueRenderer = new ValueRenderer($translator);
        $checker = new class implements AuthorizationCheckerInterface {
            public function isGranted(mixed $attribute, mixed $subject = null, ?AccessDecision $accessDecision = null): bool
            {
                return 'ALLOWED' === $attribute || ('OWNER' === $attribute && $subject instanceof Item && 1 === $subject->id);
            }
        };
        $resolver = new ActionResolver($valueRenderer, new CsrfTokenProvider(), new AccessChecker($checker));

        $loader = new FilesystemLoader([\dirname(__DIR__, 2).'/Fixtures/templates']);
        $loader->addPath(\dirname(__DIR__, 3).'/templates', 'PageRender');
        $this->twig = new Environment($loader, ['strict_variables' => true, 'cache' => false]);
        $this->twig->addExtension(new PageRenderExtension());
        $this->twig->addExtension(new TranslationExtension($translator));
        $this->twig->addRuntimeLoader(new FactoryRuntimeLoader([
            ValueRuntime::class => static fn (): ValueRuntime => new ValueRuntime($valueRenderer),
            ActionRuntime::class => static fn (): ActionRuntime => new ActionRuntime($resolver),
            BlockRuntime::class => static fn (): BlockRuntime => new BlockRuntime(),
        ]));
    }

    public function testDetailsItemsAreFilteredByPermission(): void
    {
        $subject = new Item(1, 'Owned');
        $crawler = $this->render(DetailsBlock::create($subject)
            ->field('Always', 'name')
            ->field('Allowed', 'name')->grantedIf('ALLOWED')
            ->field('Denied', 'name')->grantedIf('DENIED')
            ->field('Owner', 'name')->grantedIf('OWNER')
            ->field('Other owner', 'name')->grantedIf('OWNER', new Item(2, 'Other')));

        self::assertSame(['Always', 'Allowed', 'Owner'], $crawler->filter('dt')->each(static fn (Crawler $dt): string => $dt->text()));
    }

    public function testDetailsSubjectIsTheDefaultPermissionSubject(): void
    {
        $crawler = $this->render(DetailsBlock::create(new Item(2, 'Not owned'))->field('Owner', 'name')->grantedIf('OWNER'));

        self::assertCount(0, $crawler->filter('dl'));
        self::assertSame('details.empty', $crawler->filter('section p')->text(), 'All items hidden: the empty state is shown.');
    }

    public function testTabsAreFilteredByPermission(): void
    {
        $crawler = $this->render(TabsBlock::create()->id('t')->tab(
            TabPanel::create('secret', 'Secret')->grantedIf('DENIED')->add(new TextBlock('secret')),
            TabPanel::create('public', 'Public')->add(new TextBlock('public')),
            TabPanel::create('owner', 'Owner')->grantedIf('OWNER', new Item(1, 'x'))->add(new TextBlock('owner')),
        )->active('secret'));

        self::assertSame(['t-tab-public', 't-tab-owner'], $crawler->filter('[role=tab]')->each(static fn (Crawler $c): string => (string) $c->attr('id')));
        self::assertSame(['public', 'owner'], $crawler->filter('.pr-test-child')->each(static fn (Crawler $c): string => (string) $c->attr('data-text')));
        self::assertSame('true', $crawler->filter('#t-tab-public')->attr('aria-selected'), 'A hidden active tab falls back to the first visible tab.');
        self::assertNull($crawler->filter('#t-panel-public')->attr('hidden'));
        self::assertNotNull($crawler->filter('#t-panel-owner')->attr('hidden'));
    }

    public function testTabsWithoutVisibleTabsRenderNothing(): void
    {
        $block = TabsBlock::create()->tab(TabPanel::create('a', 'A')->grantedIf('DENIED'));
        $html = $this->twig->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]);

        self::assertSame('', trim($html));
    }

    private function render(BlockInterface $block): Crawler
    {
        $html = $this->twig->createTemplate('{{ page_render_block(block) }}')->render(['block' => $block]);

        return new Crawler($html, 'http://localhost/');
    }
}
