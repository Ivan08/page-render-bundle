<?php

declare(strict_types=1);

/*
 * Renders demo pages of the bundle to static HTML for a visual check in a browser:
 *
 *     php tests/bin/render-demo.php /path/to/output-dir
 *
 * Pages: the showcase with every block (also after an invalid POST) and the examples/Admin CRUD with sample data.
 * Each file loads Tailwind CSS v4 from its browser CDN with the bundle theme tokens inlined, and the bundle script
 * from public/page-render.js. A dark variant of each page is written as *-dark.html.
 */

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PageRender\Tests\Fixtures\ExampleKernel;
use PageRender\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$out = $argv[1] ?? null;
if (null === $out) {
    fwrite(STDERR, "Usage: php tests/bin/render-demo.php <output-dir>\n");
    exit(1);
}
if (!is_dir($out) && !mkdir($out, 0o777, true)) {
    fwrite(STDERR, "Cannot create {$out}\n");
    exit(1);
}
$_SERVER['PAGE_RENDER_TEST_CACHE'] = 'demo';

$theme = (string) file_get_contents($root.'/assets/tailadmin-theme.css');
$bundleCss = (string) file_get_contents($root.'/assets/page-render.css');
$bundleCss = (string) preg_replace('/@source[^;]*;/', '', $bundleCss); // the CDN build scans the document itself
$script = 'file://'.$root.'/public/page-render.js';

$write = static function (string $name, string $html) use ($out, $theme, $bundleCss, $script): void {
    $head = '<script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>'
        ."\n<style type=\"text/tailwindcss\">\n".$theme."\n".$bundleCss."\n</style>";
    $html = str_replace('</head>', $head."\n</head>", $html);
    $html = str_replace('src="/bundles/pagerender/page-render.js"', 'src="'.$script.'"', $html);
    file_put_contents($out.'/'.$name.'.html', $html);
    $dark = (string) preg_replace('/<html([^>]*)>/', '<html$1 class="dark">', $html, 1);
    $dark = str_replace('<body class="', '<body class="dark:bg-gray-900 ', $dark);
    file_put_contents($out.'/'.$name.'-dark.html', $dark);
    echo "{$out}/{$name}.html\n";
};

// Showcase: every block on one page.
$kernel = new TestKernel(['breadcrumbs' => ['root' => ['label' => 'Главная', 'route' => 'app_home']]], 'test', false);
$client = new KernelBrowser($kernel);
$client->request('GET', '/test/showcase?sort=createdAt&direction=desc');
$write('showcase', (string) $client->getResponse()->getContent());
$client->request('POST', '/test/showcase', ['item' => ['title' => '', 'status' => 'draft']]);
$write('showcase-invalid', (string) $client->getResponse()->getContent());
$kernel->shutdown();

// examples/Admin with sample data.
$kernel = new ExampleKernel('test', false);
$kernel->boot();
$client = new KernelBrowser($kernel);
$client->disableReboot();
$container = $kernel->getContainer()->get('test.service_container');
assert($container instanceof ContainerInterface);
$em = $container->get('doctrine.orm.entity_manager');
assert($em instanceof EntityManagerInterface);
new SchemaTool($em)->createSchema($em->getMetadataFactory()->getAllMetadata());
foreach (['Анна Смирнова', 'Борис Иванов', 'Вера <b>Петрова</b>', 'Глеб Сидоров', 'Дина Кузнецова'] as $i => $name) {
    $admin = new Admin();
    $admin->setEmail('admin'.($i + 1).'@example.com');
    $admin->setName($name);
    $admin->setStatus(1 === $i % 3 ? AdminStatus::Disabled : AdminStatus::Active);
    $admin->setPassword('password-'.$i);
    $em->persist($admin);
}
$em->flush();

$client->request('GET', '/admin/admin');
$write('admin-list', (string) $client->getResponse()->getContent());
$client->request('GET', '/admin/admin?filter[status]=disabled');
$write('admin-list-filtered', (string) $client->getResponse()->getContent());
$client->request('GET', '/admin/admin/3');
$write('admin-show', (string) $client->getResponse()->getContent());
$crawler = $client->request('GET', '/admin/admin/3/edit');
$write('admin-edit', (string) $client->getResponse()->getContent());
$client->submit($crawler->filter('form[name="admin"]')->form(), ['admin[email]' => 'not-an-email', 'admin[password]' => 'short']);
$write('admin-edit-invalid', (string) $client->getResponse()->getContent());
$client->request('GET', '/admin/admin/new');
$write('admin-new', (string) $client->getResponse()->getContent());
$kernel->shutdown();
