<?php

declare(strict_types=1);

namespace PageRender\Rendering;

use PageRender\Page\Page;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * kernel.view listener: a controller that returns a Page gets the Response of PageRenderer::renderResponse()
 * (status 200, 422 for a submitted invalid form, or Page::status()).
 *
 *     #[Route('/admin/users', name: 'app_user_index')]
 *     public function index(): Page
 *     {
 *         return Page::create('Users')->add(...);
 *     }
 */
final readonly class PageViewListener implements EventSubscriberInterface
{
    public function __construct(private PageRenderer $renderer)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::VIEW => 'onKernelView'];
    }

    public function onKernelView(ViewEvent $event): void
    {
        $result = $event->getControllerResult();
        if (!$result instanceof Page) {
            return;
        }

        $event->setResponse($this->renderer->renderResponse($result, $event->getRequest()));
    }
}
