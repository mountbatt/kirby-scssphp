<?php

use Mountbatt\ScssPhp\Stylesheet;

$kirby = kirby();
$options = $kirby->option('mountbatt.scssphp', []);
// Keep existing projects working while they move to the namespaced option.
if ($kirby->option('scssNestedCheck') !== null) {
    $options['nestedCheck'] = $kirby->option('scssNestedCheck');
}
$source = $options['source'] ?? 'scss';
$destination = $options['destination'] ?? 'css';
$stylesheet = new Stylesheet(
    $kirby->root('assets') . '/' . $source,
    $kirby->root('assets') . '/' . $destination,
    $kirby->root('cache') . '/scssphp',
    $options,
);
$result = $stylesheet->compile((string)($entry ?? ($page ?? page())->template()));

echo css($kirby->url('assets') . '/' . $destination . '/' . $result['file'] . '?version=' . $result['hash']);
