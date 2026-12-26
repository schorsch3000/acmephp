<?php

declare(strict_types=1);

/**
 * Writes the composer.json of the PHP 7.4 build: same package, but for
 * PHP 7.4 to 8.1, with polyfills and a PHPUnit version that runs there.
 *
 * Usage: php tools/php74/composer.php SOURCE_JSON TARGET_JSON
 */

$composer = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);

$composer['require'] = [
    'php' => '>=7.4 <8.2',
    'symfony/polyfill-php80' => '^1.27',
];
$composer['require-dev'] = ['ext-bcmath' => '*', 'phpunit/phpunit' => '^9.6'];
$composer['scripts'] = array_intersect_key($composer['scripts'], array_flip(['test', 'test:e2e', 'test:all', 'fuzz']));
unset($composer['config']['allow-plugins']);

file_put_contents($argv[2], json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
