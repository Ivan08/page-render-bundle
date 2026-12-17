<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Block\BlockInterface;
use PageRender\Tests\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Helpers for form block tests: real kernel services (form.factory with CSRF and validation, Twig with strict_variables).
 */
abstract class FormTestCase extends KernelTestCase
{
    protected ?Request $request = null;

    /**
     * @param array<string, mixed> $config "page_render" configuration
     * @param array<string, mixed> $query
     */
    protected function boot(array $config = [], string $uri = '/test-form', array $query = []): void
    {
        $this->bootKernel($config);
        $this->request = $this->pushRequest($uri, $query, ['_route' => 'test_form_index', '_route_params' => []]);
    }

    protected function formFactory(): FormFactoryInterface
    {
        /** @var FormFactoryInterface $factory */
        $factory = $this->service('form.factory');

        return $factory;
    }

    /**
     * @param class-string<FormTypeInterface<array<string, mixed>>> $type
     * @param array<string, mixed>|null                             $data
     * @param array<string, mixed>                                  $options
     *
     * @return FormInterface<covariant array<string, mixed>|null>
     */
    protected function createForm(string $type, ?array $data = null, array $options = [], ?string $name = null): FormInterface
    {
        return null === $name
            ? $this->formFactory()->create($type, $data, $options)
            : $this->formFactory()->createNamed($name, $type, $data, $options);
    }

    protected function renderBlock(BlockInterface $block): string
    {
        return $this->twig()->render($block->getTemplate(), ['block' => $block, 'page' => null, 'page_render' => null]);
    }

    protected function render(BlockInterface $block): Crawler
    {
        return $this->crawler($this->renderBlock($block));
    }

    /**
     * No <form> inside another <form> (the HTML parser would drop the inner one).
     */
    protected static function assertNoNestedForms(string $html): void
    {
        self::assertSame(0, preg_match('~<form\b(?:(?!</form>).)*<form\b~is', $html), 'A <form> is nested inside another <form>.');
    }

    /**
     * Every button[form] points to an existing <form> that is outside of the button's own form.
     */
    protected static function assertFormButtonsPointOutside(Crawler $crawler): void
    {
        $buttons = $crawler->filter('button[form]');
        self::assertGreaterThan(0, $buttons->count(), 'Expected at least one <button form="...">.');
        foreach ($buttons as $button) {
            \assert($button instanceof \DOMElement);
            $id = $button->getAttribute('form');
            $target = $crawler->filter('form#'.$id);
            self::assertCount(1, $target, \sprintf('button[form="%s"] points to a missing form.', $id));
            $form = $target->getNode(0);
            self::assertNotNull($form);
            $node = $button->parentNode;
            while (null !== $node) {
                self::assertFalse($node->isSameNode($form), 'The button is inside its own target form.');
                $node = $node->parentNode;
            }
        }
    }
}
