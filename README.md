# SCSSPHP for Kirby

Compile SCSS on demand, directly in PHP. **Kirby 6 · PHP 8.3–8.x · scssphp 2.1**

No Node.js build step is required. The plugin chooses a stylesheet for the current template, falls back to `default.scss`, and outputs a stylesheet link with a content hash for browser caching.

## Installation

### Release ZIP

Download **`kirby-scssphp-2.0.0.zip` from the GitHub release assets** and extract its `scssphp` folder into `site/plugins`. The release ZIP includes production dependencies and works without Composer on the server.

GitHub's automatically generated **Source code** downloads do not contain dependencies. When using a source download or a Git checkout, run `composer install --no-dev` inside the plugin folder before uploading it.

### Composer

After the new version has been published, add the Git repository to your site's Composer configuration and install it:

```sh
composer config repositories.kirby-scssphp vcs https://github.com/mountbatt/kirby-scssphp
composer require mountbatt/kirby-scssphp:^2.0
```

Allow `getkirby/composer-installer` when Composer asks. The plugin is installed into `site/plugins/scssphp`; its dependencies are managed by the site's Composer installation.

## Usage

1. Create `assets/scss/default.scss`.
2. Add this to your HTML `<head>`:

   ```php
   <?php snippet('scss') ?>
   ```

3. Ensure PHP can write to `assets/css` and `site/cache/scssphp`. Missing output directories are created automatically. Custom Kirby asset and cache roots are respected.

For `site/templates/event.php`, the plugin uses `assets/scss/event.scss` if it exists. Otherwise it compiles `default.scss`.

To select an entry explicitly:

```php
<?php snippet('scss', ['entry' => 'newsletter']) ?>
```

Use the basename without `.scss`. Entry names support letters, numbers, underscores and hyphens.

## Options

Add the options you need to `site/config/config.php`:

```php
return [
    'mountbatt.scssphp' => [
        'source'      => 'scss',
        'destination' => 'css',
        'fallback'    => 'default',
        'style'       => 'compressed',
        'sourceMaps'  => true,
        'nestedCheck' => true,
    ],
];
```

| Option | Default | Meaning |
| --- | --- | --- |
| `source` | `scss` | Source directory relative to Kirby's assets root. |
| `destination` | `css` | Output directory relative to the assets root. |
| `fallback` | `default` | Entry to use when the template's SCSS file does not exist. |
| `style` | `compressed` | `compressed` or `expanded` CSS. |
| `sourceMaps` | `true` | Write a relative `.map` file next to the CSS. Set to `false` to disable and remove it. |
| `nestedCheck` | `true` | Hash all SCSS files in the source directory, including nested partials. `false` checks the entry file only. |

Keep imported partials within the configured source directory so their changes are detected. Files outside that directory are not monitored.

Source maps are enabled by default for continuity with the previous plugin. They reference your SCSS files through relative URLs, without embedding absolute development-machine paths. Disable them in production if you do not want to expose your SCSS sources.

## Caching and deployments

The plugin checks source **contents**, compiler version and output options, rather than relying on modification times. An edit is detected even if a deployment preserves timestamps.

The generated CSS and source map are also hashed. If an upload restores old CSS, removes a map, or overwrites it with an outdated copy, the next snippet call rebuilds the output. Unchanged stylesheets are not rewritten.

Compilations of the same entry are serialized with a file lock. Individual output files are replaced atomically. A compilation error is passed to Kirby's normal error handling and leaves the previous working CSS intact; it does not silently serve outdated styles as a successful build.

Do not upload cached build state from another environment. You can exclude generated CSS/maps from deployment and let the plugin generate them on the target server.

## Updating from the old plugin

Version 2 is a new major release for **Kirby 6 and PHP 8.3+**. Kirby 5 and older projects should stay on the previous 1.x code until they have been upgraded.

1. Replace the old `site/plugins/scssphp` directory with the new complete plugin.
2. **Remove `site/snippets/scss.php`.** A site snippet overrides a plugin snippet, so leaving the old file in place would continue using the old implementation.
3. Keep `snippet('scss')` in your header.
4. Move `scssNestedCheck` to `mountbatt.scssphp.nestedCheck` and remove the old option. For transition, the old option is still read and takes precedence while present.
5. SCSS files and content do not need migration. Existing generated CSS/maps are rebuilt automatically.

The compiler is now a Composer dependency rather than a manually copied library. The old `plugins/`, `config/` and separate snippet installation layout is replaced by a single installable plugin directory.

## Compiler scope

The plugin uses [scssphp](https://scssphp.github.io/scssphp/docs/), not Dart Sass. Its supported language features and limitations apply. In particular, Sass modules (`@use`/`@forward`) are not supported by scssphp 2.1. Existing SCSS with `@import` continues to work.

## Development and release

```sh
composer install
composer validate --strict --no-check-version
composer test

composer install --no-dev
composer package
```

The resulting `dist/kirby-scssphp-2.0.0.zip` contains the plugin and its production dependencies, without Kirby, tests or development tools. Run `composer install` again to restore development dependencies.

CI runs the tests with PHP 8.3, 8.4 and 8.5. When you publish a GitHub release with a tag matching `composer.json` (for example `v2.0.0`), the release workflow builds and attaches the installable ZIP. Publishing the release remains a separate maintainer action.

## Credits and license

Maintained by Tobias Battenberg. Originally based on [Bart van de Biezen's Kirby SCSSPHP plugin](https://github.com/bartvandebiezen/kirby-v2-scssphp). GPL-3.0; see [LICENSE.md](LICENSE.md). Third-party dependencies retain their own licenses.
