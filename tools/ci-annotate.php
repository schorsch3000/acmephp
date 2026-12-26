<?php

declare(strict_types=1);

/**
 * Prints the failed tests of a JUnit XML log as GitHub Actions error
 * annotations. Unlike job logs, annotations can be read without logging in
 * (GET /repos/OWNER/REPO/check-runs/JOB_ID/annotations).
 *
 * Usage: php tools/ci-annotate.php JUNIT_XML
 */

$xml = @simplexml_load_file($argv[1]);
if ($xml === false) {
    echo "::error title=No test log::{$argv[1]} is missing or not readable\n";
    exit(0);
}

$escape = static fn (string $text): string => str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $text);
$escapeProperty = static fn (string $text): string => str_replace([':', ','], ['%3A', '%2C'], $escape($text));
$count = 0;
foreach ($xml->xpath('//testcase[failure or error]') ?: [] as $case) {
    $problem = $case->failure ?? $case->error;
    $message = substr(trim((string) $problem), 0, 3000);
    echo '::error title=' . $escapeProperty((string) $case['class'] . ' ' . (string) $case['name']) . '::' . $escape($message) . "\n";
    if (++$count === 10) {
        break;
    }
}
