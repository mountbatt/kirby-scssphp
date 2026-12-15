<?php

declare(strict_types=1);

// ZIP installations carry their dependencies; Composer installations use the site's autoloader.
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}
require_once __DIR__ . '/src/Stylesheet.php';

Kirby::plugin('mountbatt/scssphp', [
    'options' => [
        'source' => 'scss',
        'destination' => 'css',
        'fallback' => 'default',
        'style' => 'compressed',
        'sourceMaps' => true,
        'nestedCheck' => true,
    ],
    'snippets' => ['scss' => __DIR__ . '/snippets/scss.php'],
]);
