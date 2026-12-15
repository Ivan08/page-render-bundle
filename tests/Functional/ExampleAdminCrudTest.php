<?php

declare(strict_types=1);

namespace PageRender\Tests\Functional;

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PageRender\Tests\Fixtures\ExampleKernel;
use PageRender\Tests\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Runs examples/Admin (the v2 admin CRUD rewritten on the bundle) end to end, so the documented example stays correct.
 */
final class ExampleAdminCrudTest extends KernelTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $kernel = $this->bootGivenKernel(new ExampleKernel('test', true));
        $this->client = new KernelBrowser($kernel);
        $this->client->disableReboot();
        $this->client->followRedirects(false);

        $em = $this->entityManager();
        new SchemaTool($em)->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    public function testEmptyList(): void
    {
        $crawler = $this->client->request('GET', '/admin/admin');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame('Администраторы', $crawler->filter('h1')->text());
        self::assertCount(1, $crawler->filter('a[href="/admin/admin/new"]'));
        self::assertCount(0, $crawler->filter('table tbody tr[data-pr-href]'));
    }

    public function testCreateValidatesThePasswordThenRedirectsToTheRecord(): void
    {
        $crawler = $this->client->request('GET', '/admin/admin/new');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        $crawler = $this->client->submit($this->form($crawler), ['admin[email]' => 'ivan@example.com', 'admin[name]' => 'Иван', 'admin[password]' => 'short']);
        self::assertSame(422, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('минимум 12 символов', $crawler->filter('form')->text());

        $this->client->submit($this->form($crawler), ['admin[password]' => 'correct horse battery']);
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        $admin = $this->admin('ivan@example.com');
        self::assertSame('/admin/admin/'.$admin->getId(), $this->client->getResponse()->headers->get('Location'));
        self::assertSame('correct horse battery', $admin->getPassword(), 'plaintext hasher in the test kernel');

        $crawler = $this->client->request('GET', '/admin/admin/'.$admin->getId());
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Администратор создан.', $crawler->filter('main')->text());
        self::assertSame('mailto:ivan@example.com', $crawler->filter('dd a[href^="mailto:"]')->attr('href'));
        self::assertStringContainsString('Активный', $crawler->filter('main dl')->text());
    }

    public function testEditKeepsThePasswordWhenEmptyAndValidatesANewOne(): void
    {
        $admin = $this->persistAdmin('petr@example.com', 'Пётр');
        $url = '/admin/admin/'.$admin->getId().'/edit';

        $crawler = $this->client->request('GET', $url);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        // v2 accepted a one-character password when editing
        $crawler = $this->client->submit($this->form($crawler), ['admin[password]' => 'x']);
        self::assertSame(422, $this->client->getResponse()->getStatusCode());

        $this->client->submit($this->form($crawler), ['admin[name]' => 'Пётр Первый', 'admin[password]' => '', 'admin[status]' => AdminStatus::Disabled->value]);
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        $this->entityManager()->clear();
        $admin = $this->admin('petr@example.com');
        self::assertSame('Пётр Первый', $admin->getName());
        self::assertSame('initial password', $admin->getPassword());
        self::assertSame(AdminStatus::Disabled, $admin->getStatus());
    }

    public function testListFiltersSortsAndLinksRows(): void
    {
        $this->persistAdmin('a@example.com', 'Анна');
        $this->persistAdmin('b@example.com', 'Борис', AdminStatus::Disabled);

        $crawler = $this->client->request('GET', '/admin/admin?sort=name&direction=asc');
        self::assertSame(['Анна', 'Борис'], $crawler->filter('#admins tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->eq(1)->text()));
        self::assertSame('ascending', $crawler->filter('#admins th[aria-sort]')->attr('aria-sort'));

        $crawler = $this->client->request('GET', '/admin/admin?filter[status]=disabled&sort=name');
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertSame(['Борис'], $crawler->filter('#admins tbody tr')->each(static fn (Crawler $tr): string => $tr->filter('td')->eq(1)->text()));
        self::assertSame('name', $crawler->filter('form input[type=hidden][name=sort]')->attr('value'), 'the filter keeps the sort');
    }

    public function testDeleteFromTheEditPageNeedsTheToken(): void
    {
        $admin = $this->persistAdmin('c@example.com', 'Вера');
        $id = (int) $admin->getId();

        $crawler = $this->client->request('GET', '/admin/admin/'.$id.'/edit');
        $deleteForm = $crawler->filter('form[action="/admin/admin/'.$id.'/delete"]');
        self::assertCount(1, $deleteForm, 'a separate form, never nested in the edit form');
        self::assertCount(0, $crawler->filter('form form'));
        $button = $crawler->filter('button[form="'.$deleteForm->attr('id').'"]');
        self::assertCount(1, $button);

        $this->client->request('POST', '/admin/admin/'.$id.'/delete', ['_token' => 'forged']);
        // Access denied for an anonymous visitor: 403 on Symfony 8, 401 on 7.4 (no authenticator entry point).
        self::assertContains($this->client->getResponse()->getStatusCode(), [401, 403]);
        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Admin::class, $id), 'a forged token deletes nothing');

        $this->client->submit($deleteForm->form());
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(Admin::class, $id));
    }

    private function form(Crawler $crawler): \Symfony\Component\DomCrawler\Form
    {
        return $crawler->filter('form[name="admin"]')->form();
    }

    private function persistAdmin(string $email, string $name, AdminStatus $status = AdminStatus::Active): Admin
    {
        $admin = new Admin();
        $admin->setEmail($email);
        $admin->setName($name);
        $admin->setStatus($status);
        $admin->setPassword('initial password');
        $this->entityManager()->persist($admin);
        $this->entityManager()->flush();

        return $admin;
    }

    private function admin(string $email): Admin
    {
        $admin = $this->entityManager()->getRepository(Admin::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(Admin::class, $admin);

        return $admin;
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = $this->service('doctrine.orm.entity_manager');
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
