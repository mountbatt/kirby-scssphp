<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$version = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR)['version'];
if (!is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Run composer install --no-dev first.');
}
require $root . '/vendor/autoload.php';
if (\Composer\InstalledVersions::isInstalled('getkirby/cms')) {
    throw new RuntimeException('Run composer install --no-dev before packaging to exclude development dependencies.');
}
if (!is_dir($root . '/dist')) mkdir($root . '/dist', 0755, true);
$path = $root . '/dist/kirby-scssphp-' . $version . '.zip';
$zip = new ZipArchive();
if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException('Cannot create release ZIP.');
}
foreach (['index.php', 'composer.json', 'composer.lock', 'README.md', 'LICENSE.md', 'CHANGELOG.md', 'src', 'snippets', 'vendor'] as $entry) {
    $full = $root . '/' . $entry;
    if (is_file($full)) {
        $zip->addFile($full, 'scssphp/' . $entry);
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile()) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            $zip->addFile($file->getPathname(), 'scssphp/' . $relative);
        }
    }
}
$zip->close();
echo $path . "\n";
