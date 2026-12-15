<?php

declare(strict_types=1);

namespace PageRender\Tests\Fixtures\Controller;

use PageRender\Action\Action;
use PageRender\Page\Page;
use PageRender\Rendering\PageRenderer;
use PageRender\Tests\Fixtures\Block\FormViewBlock;
use PageRender\Tests\Fixtures\Block\TextBlock;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Controllers returning a Page (rendered by PageViewListener) for the functional tests of the rendering area.
 */
final class RenderingController
{
    public const string XSS = '<script>alert(1)</script>';

    #[Route('/test/rendering/page', name: 'test_rendering_page')]
    public function page(Request $request): Page
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('success', 'Saved '.self::XSS);
            $session->getFlashBag()->add('error', 'Failed');
        }

        return Page::create('Items '.self::XSS)
            ->breadcrumb('Items', 'app_item_index')
            ->breadcrumb('Item "><svg onload=alert(1)>')
            ->actions(Action::create('app_item_new'))
            ->add(TextBlock::create('First block '.self::XSS)->id('first'), TextBlock::create('Second block')->id('second'));
    }

    #[Route('/test/rendering/form', name: 'test_rendering_form', methods: ['GET', 'POST'])]
    public function form(Request $request, FormFactoryInterface $formFactory): Page
    {
        $form = $formFactory->createNamedBuilder('item', FormType::class, null, ['csrf_protection' => false])
            ->add('name', TextType::class, ['constraints' => [new NotBlank()]])
            ->getForm();
        $form->handleRequest($request);

        return Page::create('Edit item')->add(new FormViewBlock($form->createView())->id('item-form'));
    }

    #[Route('/test/rendering/frame', name: 'test_rendering_frame')]
    public function frame(): Page
    {
        return Page::create('Framed')
            ->breadcrumb('Framed')
            ->turboFrame('items-frame')
            ->add(TextBlock::create('Frame content')->id('framed'));
    }

    #[Route('/test/rendering/status', name: 'test_rendering_status')]
    public function status(): Page
    {
        return Page::create('Accepted')->status(Response::HTTP_ACCEPTED)->add(TextBlock::create('Queued'));
    }

    #[Route('/test/rendering/explicit', name: 'test_rendering_explicit')]
    public function explicit(PageRenderer $renderer): Response
    {
        return $renderer->renderResponse(
            Page::create('Explicit')->add(TextBlock::create('Rendered by an injected renderer')),
            response: new Response(headers: ['X-Page-Render' => 'yes']),
        );
    }

    #[Route('/test/rendering/plain', name: 'test_rendering_plain')]
    public function plain(): Response
    {
        return new Response('plain response');
    }
}
