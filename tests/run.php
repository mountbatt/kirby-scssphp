<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/kirby/bootstrap.php';

use Kirby\Cms\App;
use Mountbatt\ScssPhp\Stylesheet;

$root = sys_get_temp_dir() . '/kirby-scssphp-test-' . bin2hex(random_bytes(6));
mkdir($root . '/assets/scss', 0755, true);
$source = $root . '/assets/scss';
$css = $root . '/assets/css/default.css';
$map = $root . '/assets/css/default.map';
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) throw new RuntimeException($message);
    $checks++;
};
$make = static fn (array $options = []) => new Stylesheet($source, $root . '/assets/css', $root . '/cache', $options);
$remove = static function (string $directory) use (&$remove): void {
    foreach (new DirectoryIterator($directory) as $file) {
        if ($file->isDot()) continue;
        if ($file->isDir() && !$file->isLink()) $remove($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($directory);
};

try {
    file_put_contents($source . '/_tokens.scss', '$color: red;');
    file_put_contents($source . '/default.scss', '@import "tokens"; body { color: $color; }');
    file_put_contents($source . '/event.scss', '.event { display: grid; }');
    $sheet = $make();
    $first = $sheet->compile('offer');
    $check($first['file'] === 'default.css' && str_contains(file_get_contents($css), 'color:red'), 'Template fallback and compilation failed.');
    $check($first['hash'] === hash_file('sha256', $css), 'URL hash differs from compiled CSS.');
    $event = $sheet->compile('event');
    $check($event['file'] === 'event.css' && str_contains(file_get_contents($root . '/assets/css/event.css'), 'event.map'), 'Template-specific source map failed.');
    $decoded = json_decode(file_get_contents($map), true, flags: JSON_THROW_ON_ERROR);
    $check(!str_contains(file_get_contents($map), $root), 'Absolute filesystem path leaked into source map.');
    $check(count($decoded['sources']) >= 1 && str_starts_with($decoded['sources'][0], '../scss/'), 'Relative source map sources failed.');
    symlink($source, $root . '/assets/source-alias');
    $alias = new Stylesheet($root . '/assets/source-alias', $root . '/public/styles', $root . '/alias-cache');
    $alias->compile('default');
    $check(!str_contains(file_get_contents($root . '/public/styles/default.map'), $root), 'Symlinked source directory leaked absolute paths.');

    touch($css, 1000000000);
    $sheet->compile('default');
    clearstatcache(true, $css);
    $check(filemtime($css) === 1000000000, 'Unchanged stylesheet was unnecessarily rewritten.');

    $mtime = filemtime($source . '/_tokens.scss');
    file_put_contents($source . '/_tokens.scss', '$color: blue;');
    touch($source . '/_tokens.scss', $mtime);
    $second = $sheet->compile('default');
    $check($second['hash'] !== $first['hash'] && str_contains(file_get_contents($css), 'color:blue'), 'Partial changes with unchanged timestamps were missed.');
    file_put_contents($css, 'old deployment');
    $sheet->compile('default');
    $check(hash_file('sha256', $css) === $second['hash'], 'Old deployed CSS was not repaired.');
    file_put_contents($map, 'old map');
    $sheet->compile('default');
    $check(json_decode(file_get_contents($map), true) !== null, 'Old deployed source map was not repaired.');
    unlink($map);
    $sheet->compile('default');
    $check(is_file($map), 'Missing source map was not regenerated.');

    $beforeError = file_get_contents($css);
    file_put_contents($source . '/_tokens.scss', '$color: ; @invalid {');
    try { $sheet->compile('default'); throw new LogicException('Invalid SCSS was accepted.'); }
    catch (\ScssPhp\ScssPhp\Exception\SassException) { $checks++; }
    $check(file_get_contents($css) === $beforeError, 'Syntax error overwrote the working CSS.');
    file_put_contents($source . '/_tokens.scss', '$color: blue;');
    $plain = $make(['sourceMaps' => false, 'style' => 'expanded']);
    $plain->compile('default');
    $check(!is_file($map) && !str_contains(file_get_contents($css), 'sourceMappingURL') && str_contains(file_get_contents($css), "\n"), 'Output options did not invalidate the cache.');
    file_put_contents($map, 'old deployment map');
    $plain->compile('default');
    $check(!is_file($map), 'Deployment restored a source map despite maps being disabled.');
    $sheet->compile('default');
    $check(is_file($map), 'Re-enabling maps failed.');
    file_put_contents($root . '/cache/default.json', 'broken JSON');
    $check($sheet->compile('default')['hash'] === $second['hash'], 'Corrupted build state was not recovered.');
    try { $sheet->compile('../outside'); throw new LogicException('Traversal entry was accepted.'); }
    catch (InvalidArgumentException) { $checks++; }
    try { $make(['fallback' => 'missing'])->compile('unknown'); throw new LogicException('Missing entry was accepted.'); }
    catch (RuntimeException $error) { $check(str_contains($error->getMessage(), 'entry file not found'), 'Missing-entry error is unclear.'); }

    // Exercise Kirby's actual plugin loading, snippet registration, options and custom asset URLs.
    mkdir($root . '/site/plugins', 0755, true);
    mkdir($root . '/site/templates', 0755, true);
    file_put_contents($root . '/site/templates/event.php', '<?php');
    file_put_contents($root . '/site/templates/default.php', '<?php');
    symlink(dirname(__DIR__), $root . '/site/plugins/scssphp');
    $app = new App([
        'roots' => ['index' => $root, 'plugins' => $root . '/site/plugins'],
        'urls' => ['index' => 'https://example.test/museum', 'assets' => 'https://static.example.test/assets'],
        'options' => ['mountbatt.scssphp' => ['style' => 'expanded', 'sourceMaps' => false], 'scssNestedCheck' => false],
    ]);
    $html = snippet('scss', ['entry' => 'event'], true);
    $check(str_contains($html, 'https://static.example.test/assets/css/event.css?version='), 'Kirby snippet/custom asset URL failed.');
    $check(!is_file($root . '/assets/css/event.map'), 'Namespaced Kirby options were ignored.');
    $check(str_contains($html, 'rel="stylesheet"'), 'Snippet did not return a stylesheet link.');
    $check($app->plugin('mountbatt/scssphp') !== null, 'Kirby plugin was not registered.');
    $page = new \Kirby\Cms\Page(['slug' => 'event', 'template' => 'event']);
    $check(str_contains(snippet('scss', ['page' => $page], true), '/event.css?'), 'Automatic template selection failed.');
    $page = new \Kirby\Cms\Page(['slug' => 'offer', 'template' => 'offer']);
    $check(str_contains(snippet('scss', ['page' => $page], true), '/default.css?'), 'Automatic template fallback failed.');
    $cached = snippet('scss', ['entry' => 'default'], true);
    file_put_contents($source . '/_tokens.scss', '$color: purple;');
    $check(snippet('scss', ['entry' => 'default'], true) === $cached, 'Legacy scssNestedCheck=false was ignored.');

    echo "Passed {$checks} checks (PHP " . PHP_VERSION . ', Kirby ' . App::version() . ").\n";
} finally {
    App::destroy();
    $remove($root);
}
