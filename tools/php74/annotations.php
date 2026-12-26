<?php

declare(strict_types=1);

/**
 * Replaces PHPUnit's #[DataProvider('name')] attributes with @dataProvider
 * annotations for PHPUnit 9 (PHP 7.4 reads attributes as comments).
 *
 * Usage: php tools/php74/annotations.php FILE...
 */

foreach (array_slice($argv, 1) as $file) {
    $code = (string) file_get_contents($file);
    // merge into an existing docblock
    $code = (string) preg_replace("/^(\\s*)\\*\\/\\n\\s*#\\[DataProvider\\('(\\w+)'\\)\\]\\n/m", "\$1* @dataProvider \$2\n\$1*/\n", $code);
    $code = (string) preg_replace("/^(\\s*)#\\[DataProvider\\('(\\w+)'\\)\\]\\n/m", "\$1/**\n\$1 * @dataProvider \$2\n\$1 */\n", $code);
    $code = str_replace("use PHPUnit\\Framework\\Attributes\\DataProvider;\n", '', $code);
    file_put_contents($file, $code);
}
