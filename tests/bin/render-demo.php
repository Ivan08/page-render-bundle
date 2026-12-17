<?php

declare(strict_types=1);

/*
 * Renders demo pages of the bundle to static HTML for a visual check in a browser:
 *
 *     php tests/bin/render-demo.php /path/to/output-dir [--theme=rose|tailadmin|tailwind] [--style=petal|rail]
 *
 * Pages: the showcase with every block (also after an invalid POST) and the examples/Admin CRUD with sample data.
 * Each page loads the prebuilt theme stylesheet and the bundle script from public/ (file:// URLs, run npm run build:css
 * first) and is written twice: <name>.html (light) and <name>-dark.html (<html data-theme="dark">).
 */

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PageRender\Tests\Fixtures\ExampleKernel;
use PageRender\Tests\Fixtures\TestKernel;
use PageRender\Theme\Theme;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';

$out = null;
$theme = Theme::Rose;
$style = 'petal';
$argv = $_SERVER['argv'] ?? [];
foreach (array_filter(is_array($argv) ? array_slice($argv, 1) : [], is_string(...)) as $arg) {
    if (str_starts_with($arg, '--theme=')) {
        $theme = Theme::tryFrom(substr($arg, 8)) ?? throw new InvalidArgumentException('Unknown theme '.$arg.', expected one of: '.implode(', ', Theme::names()));
    } elseif (str_starts_with($arg, '--style=')) {
        $style = substr($arg, 8);
    } else {
        $out = $arg;
    }
}
if (null === $out) {
    fwrite(STDERR, "Usage: php tests/bin/render-demo.php <output-dir> [--theme=rose|tailadmin|tailwind] [--style=petal|rail]\n");
    exit(1);
}
if (!is_dir($out) && !mkdir($out, 0o777, true)) {
    fwrite(STDERR, "Cannot create {$out}\n");
    exit(1);
}
// A fresh cache for every run: the kernels run without debug, so a reused cache would serve stale compiled templates
// and a stale container (e.g. without a theme overlay created since). Removed when the script ends.
$cacheNamespace = 'demo-'.getmypid();
$_SERVER['PAGE_RENDER_TEST_CACHE'] = $cacheNamespace;
register_shutdown_function(static function () use ($root, $cacheNamespace): void {
    new Filesystem()->remove($root.'/var/cache/'.$cacheNamespace);
});
$themeConfig = ['name' => $theme->value, 'style' => $style, 'color_scheme' => 'light'];

$write = static function (string $name, string $html) use ($out, $root): void {
    // bundle assets from the working copy instead of public/bundles/pagerender of an application
    $html = str_replace(['"/bundles/pagerender/'], ['"file://'.$root.'/public/'], $html);
    file_put_contents($out.'/'.$name.'.html', $html);
    $dark = (string) preg_replace('/(<html[^>]*?) data-theme="light"/', '$1 data-theme="dark"', $html, 1);
    file_put_contents($out.'/'.$name.'-dark.html', $dark);
    echo "{$out}/{$name}.html\n";
};

// Showcase: every block on one page.
$kernel = new TestKernel(['theme' => $themeConfig, 'breadcrumbs' => ['root' => ['label' => 'Главная', 'route' => 'app_home']]], 'test', false);
$client = new KernelBrowser($kernel);
$client->request('GET', '/test/showcase?sort=createdAt&direction=desc');
$write('showcase', (string) $client->getResponse()->getContent());
$client->request('POST', '/test/showcase', ['item' => ['title' => '', 'status' => 'draft']]);
$write('showcase-invalid', (string) $client->getResponse()->getContent());
$kernel->shutdown();

// examples/Admin with sample data.
$kernel = new ExampleKernel('test', false, ['theme' => $themeConfig]);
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
