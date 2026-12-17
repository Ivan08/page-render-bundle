<?php

declare(strict_types=1);

namespace PageRender\Tests\Integration\Form;

use PageRender\Action\Action;
use PageRender\Block\FormBlock;
use PageRender\Tests\Fixtures\Form\FilterType;
use PageRender\Tests\PinnedTheme;
use PageRender\Theme\Theme;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\FormInterface;

final class FilterFormBlockRenderingTest extends FormTestCase
{
    /**
     * @param array<string, mixed> $query
     *
     * @return FormInterface<covariant mixed>
     */
    private function filterForm(array $query = [], string $name = 'filter'): FormInterface
    {
        $this->boot([], '/test-form', $query);
        $form = $this->createForm(FilterType::class, null, [], $name);
        \assert(null !== $this->request);
        $form->handleRequest($this->request);

        return $form;
    }

    /**
     * @return array<string, string>
     */
    private static function hiddenInputs(Crawler $form): array
    {
        $inputs = [];
        foreach ($form->filter('input[type="hidden"]') as $input) {
            \assert($input instanceof \DOMElement);
            $inputs[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $inputs;
    }

    #[PinnedTheme(Theme::TailAdmin)]
    public function testFilterIsACollapsibleGetForm(): void
    {
        $form = $this->filterForm();
        $crawler = $this->render(FormBlock::filter($form)->id('items-filter'));

        $details = $crawler->filter('details#items-filter');
        self::assertCount(1, $details);
        self::assertNull($details->attr('open'));
        self::assertCount(1, $details->filter('summary'));
        self::assertSame('get', $details->filter('form')->attr('method'));
        self::assertSame('filter', $details->filter('form')->attr('name'));

        // Compact: all fields in one grid row (3 fields: a third of the width each).
        $rows = $crawler->filter('form .grid.grid-cols-12');
        self::assertCount(1, $rows);
        self::assertCount(3, $rows->children());
        self::assertStringContainsString('md:col-span-4', (string) $rows->children()->eq(0)->attr('class'));

        $submit = $crawler->filter('form button[type="submit"]');
        self::assertCount(1, $submit);
        self::assertSame($this->trans('action.apply'), $submit->text());

        // Reset is a link, never type="reset".
        self::assertCount(0, $crawler->filter('[type="reset"]'));
        $reset = $this->resetLink($crawler);
        self::assertCount(1, $reset);
        self::assertSame('/test-form', $reset->attr('href'));
    }

    public function testResetDropsTheFormParametersAndThePage(): void
    {
        $form = $this->filterForm(['filter' => ['q' => 'abc', 'status' => 'draft'], 'sort' => 'title', 'dir' => 'desc', 'page' => '3', 'other' => ['a' => '1']]);
        self::assertTrue($form->isSubmitted());

        $crawler = $this->render(FormBlock::filter($form));
        $reset = $this->resetLink($crawler);

        self::assertSame('/test-form?sort=title&dir=desc&other%5Ba%5D=1', $reset->attr('href'));
        // Other parameters are kept when the filter is applied; the form parameters and the page are not.
        self::assertSame(['sort' => 'title', 'dir' => 'desc', 'other[a]' => '1'], self::hiddenInputs($crawler->filter('form')));

        // Submitted values: open, counter of active filters, values in the fields.
        $details = $crawler->filter('details');
        self::assertNotNull($details->attr('open'));
        self::assertStringContainsString('2', $details->filter('summary')->text());
        self::assertSame('abc', $crawler->filter('#filter_q')->attr('value'));
    }

    public function testCustomPaginationParameter(): void
    {
        $form = $this->filterForm(['filter' => ['q' => 'x'], 'p' => '2', 'page' => '4']);
        $crawler = $this->render(FormBlock::filter($form, 'p'));
        $reset = $this->resetLink($crawler);

        self::assertSame('/test-form?page=4', $reset->attr('href'));
    }

    public function testNamelessFilterDropsItsFields(): void
    {
        $form = $this->filterForm(['q' => 'abc', 'active' => '1', 'sort' => 'title', 'page' => '2'], '');
        self::assertTrue($form->isSubmitted());
        $crawler = $this->render(FormBlock::filter($form));

        $reset = $this->resetLink($crawler);
        self::assertSame('/test-form?sort=title', $reset->attr('href'));
        self::assertSame(['sort' => 'title'], self::hiddenInputs($crawler->filter('form')));
        self::assertSame('q', $crawler->filter('#q')->attr('name'));
    }

    public function testCustomResetTarget(): void
    {
        $form = $this->filterForm(['filter' => ['q' => 'abc']]);

        $crawler = $this->render(FormBlock::filter($form)->reset('/test-form?preset=all'));
        self::assertCount(1, $crawler->filter('form a[href="/test-form?preset=all"]'));

        $crawler = $this->render(FormBlock::filter($this->filterForm())->reset(Action::link('Clear', 'test_form_history', ['id' => 1])));
        self::assertSame('Clear', $crawler->filter('form a[href="/test-form/1/history"]')->text());

        $crawler = $this->render(FormBlock::filter($this->filterForm())->reset(false));
        self::assertCount(0, $crawler->filter('form a'));
    }

    public function testTitleAndDescription(): void
    {
        $crawler = $this->render(FormBlock::filter($this->filterForm())->title('Find items')->description('Narrow the list'));

        self::assertStringContainsString('Find items', $crawler->filter('summary')->text());
        self::assertStringContainsString('Narrow the list', $crawler->filter('details')->text());
    }

    private function resetLink(Crawler $crawler): Crawler
    {
        $label = $this->trans('action.reset');

        return $crawler->filter('form a')->reduce(static fn (Crawler $a): bool => $a->text() === $label);
    }

    private function trans(string $key): string
    {
        $translator = $this->service('translator');
        \assert($translator instanceof \Symfony\Contracts\Translation\TranslatorInterface);

        return $translator->trans($key, [], 'PageRenderBundle');
    }
}
