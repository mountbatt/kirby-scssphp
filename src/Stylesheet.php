<?php

declare(strict_types=1);

namespace Mountbatt\ScssPhp;

use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ScssPhp\ScssPhp\Compiler;
use ScssPhp\ScssPhp\OutputStyle;
use ScssPhp\ScssPhp\Version;
use Symfony\Component\Filesystem\Path;

final class Stylesheet
{
    public function __construct(
        private readonly string $source,
        private readonly string $destination,
        private readonly string $cache,
        private readonly array $options = [],
    ) {
        if (!class_exists(Compiler::class)) {
            throw new RuntimeException('SCSSPHP dependencies are missing. Run composer install or use the release ZIP.');
        }
    }

    /** @return array{file: string, hash: string} */
    public function compile(string $entry): array
    {
        $this->validateName($entry);
        if (!is_file($this->source . '/' . $entry . '.scss')) {
            $entry = $this->options['fallback'] ?? 'default';
            $this->validateName($entry);
        }
        if (!is_file($this->source . '/' . $entry . '.scss')) {
            throw new RuntimeException('SCSS entry file not found: ' . $entry . '.scss');
        }

        $this->directory($this->cache);
        $this->directory($this->destination);
        $lock = fopen($this->cache . '/' . $entry . '.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot open SCSS compilation lock.');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Cannot acquire SCSS compilation lock.');
            }
            return $this->compileLocked($entry);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function compileLocked(string $entry): array
    {
        $scss = $this->source . '/' . $entry . '.scss';
        $css = $this->destination . '/' . $entry . '.css';
        $map = $this->destination . '/' . $entry . '.map';
        $manifest = $this->cache . '/' . $entry . '.json';
        $maps = $this->options['sourceMaps'] ?? true;
        $style = $this->options['style'] ?? 'compressed';
        if (!in_array($style, ['compressed', 'expanded'], true)) {
            throw new InvalidArgumentException('SCSS output style must be compressed or expanded.');
        }

        $sources = [$scss, __FILE__];
        if ($this->options['nestedCheck'] ?? true) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->source, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->isFile() && $file->getExtension() === 'scss') {
                    $sources[] = $file->getPathname();
                }
            }
        }
        $sources = array_unique($sources);
        sort($sources, SORT_STRING);
        $hash = hash_init('sha256');
        hash_update($hash, Version::VERSION . json_encode($this->options));
        foreach ($sources as $source) {
            hash_update($hash, $source . "\0" . hash_file('sha256', $source) . "\0");
        }
        $sourceHash = hash_final($hash);
        $state = is_file($manifest) ? json_decode(file_get_contents($manifest), true) : [];
        $cssHash = is_file($css) ? hash_file('sha256', $css) : null;
        $mapHash = $maps && is_file($map) ? hash_file('sha256', $map) : null;

        // A deployment may have overwritten generated assets with older copies.
        if ($cssHash !== null
            && (!$maps || $mapHash !== null)
            && ($maps || !is_file($map))
            && ($state['sources'] ?? null) === $sourceHash
            && ($state['css'] ?? null) === $cssHash
            && ($state['map'] ?? null) === $mapHash
        ) {
            return ['file' => $entry . '.css', 'hash' => $cssHash];
        }

        $compiler = new Compiler();
        $compiler->setOutputStyle($style === 'compressed' ? OutputStyle::COMPRESSED : OutputStyle::EXPANDED);
        $compiler->addImportPath(realpath($this->source) ?: $this->source);
        if ($maps) {
            $compiler->setSourceMap(Compiler::SOURCE_MAP_FILE);
            $compiler->setSourceMapOptions([
                'sourceMapURL' => $entry . '.map',
                'sourceMapBasepath' => realpath($this->source) ?: $this->source,
                'sourceMapRootpath' => Path::makeRelative($this->source, $this->destination) . '/',
            ]);
        }

        // Finish compilation before replacing working files. Syntax errors preserve the old output.
        $result = $compiler->compileFile(realpath($scss) ?: $scss);
        $compiledCss = $result->getCss();
        if ($maps) {
            $compiledMap = $result->getSourceMap();
            $this->write($map, $compiledMap);
            $mapHash = hash('sha256', $compiledMap);
        } elseif (is_file($map) && !unlink($map)) {
            throw new RuntimeException('Cannot remove the disabled SCSS source map.');
        }
        $this->write($css, $compiledCss);
        $cssHash = hash('sha256', $compiledCss);
        $this->write($manifest, json_encode([
            'sources' => $sourceHash,
            'css' => $cssHash,
            'map' => $mapHash,
        ], JSON_THROW_ON_ERROR));

        return ['file' => $entry . '.css', 'hash' => $cssHash];
    }

    private function validateName(string $name): void
    {
        if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', $name)) {
            throw new InvalidArgumentException('SCSS entry names may only contain letters, numbers, hyphens and underscores.');
        }
    }

    private function directory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
            throw new RuntimeException('Cannot create SCSS directory: ' . $path);
        }
    }

    private function write(string $path, string $contents): void
    {
        $temporary = tempnam(dirname($path), '.scssphp-');
        if ($temporary === false) {
            throw new RuntimeException('Cannot create temporary SCSS output.');
        }
        try {
            if (file_put_contents($temporary, $contents) === false
                || !chmod($temporary, 0644)
                || !rename($temporary, $path)
            ) {
                throw new RuntimeException('Cannot write SCSS output: ' . $path);
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
