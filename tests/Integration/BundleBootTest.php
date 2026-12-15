<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration;

use PageRender\Action\Action;
use PageRender\Action\ActionResolver;
use PageRender\Tests\Fixtures\Model\Item;
use PageRender\Tests\KernelTestCase;
use PageRender\Value\Row;
use PageRender\Value\ValueRenderer;

final class BundleBootTest extends KernelTestCase
{
    public function testCoreServicesAreWired(): void
    {
        $this->bootKernel();
        self::assertInstanceOf(ValueRenderer::class, $this->service(ValueRenderer::class));
        self::assertInstanceOf(ActionResolver::class, $this->service(ActionResolver::class));
        self::assertSame('page_render_action', $this->twig()->getGlobals()['page_render_config']['csrf_token_id'] ?? 'page_render_action');
    }

    public function testRowDeleteActionRendersStandaloneFormWithToken(): void
    {
        $this->bootKernel();
        $this->pushRequest('/items');
        $html = $this->renderString(
            "{{ include('@PageRender/components/action.html.twig', {action: page_render_row_action(action, row), mode: 'row'}) }}",
            ['action' => Action::delete('app_item_delete', ['id' => Row::path('id')]), 'row' => new Item(7, '<b>x</b>')],
        );
        $crawler = $this->crawler($html);
        $form = $crawler->filter('form');
        self::assertCount(1, $form);
        self::assertSame('/items/7/delete', $form->attr('action'));
        self::assertSame('post', $form->attr('method'));
        self::assertNotEmpty($form->filter('input[name=_token]')->attr('value'));
        self::assertNotNull($form->attr('data-pr-confirm'));
        self::assertCount(1, $form->filter('button[type=submit] svg'));
    }

    public function testGrantedIfWithAuthorizationChecker(): void
    {
        $this->bootKernel([], ['EDIT:7']);
        $this->pushRequest('/items');
        $template = "{% for a in page_render_row_actions(actions, row) %}[{{ a.url }}]{% endfor %}";
        $actions = [Action::edit('app_item_edit', ['id' => Row::path('id')])->grantedIf('EDIT')];

        self::assertSame('[/items/7/edit]', $this->renderString($template, ['actions' => $actions, 'row' => new Item(7, 'x')]));
        self::assertSame('', $this->renderString($template, ['actions' => $actions, 'row' => new Item(8, 'x')]));
    }
}
