<?php

declare(strict_types=1);

namespace AcmePhp\Tests\E2E;

use AcmePhp\Assembler;
use AcmePhp\OutputFormat;
use AcmePhp\Source\Source;
use PHPUnit\Framework\TestCase;

/**
 * Differential test: runs every file of ACME's own test suite through the C
 * reference implementation and through acmephp, and compares success,
 * diagnostics and the generated binary.
 *
 * Needs the reference build: tools/fetch-acme.sh
 */
final class UpstreamSuiteTest extends TestCase
{
    /**
     * Test directories and the extra CLI flags used by their Makefiles.
     * "cliargs" is handled separately, see cliargsCases().
     */
    private const SUITES = [
        'auto' => [[]],
        'bugfixes' => [[]],
        'cpus' => [[]],
        'errors' => [[]],
        'warnings' => [[], ['--strict']],
    ];

    /**
     * @return iterable<string, array{string, string, list<string>, string|null}>
     */
    public static function caseProvider(): iterable
    {
        $testing = ReferenceAcme::root() . '/testing';
        if (!is_dir($testing)) {
            yield 'reference not fetched' => ['', '', [], null];

            return;
        }

        yield from self::cliargsCases($testing . '/cliargs');
        yield from self::exampleCases(ReferenceAcme::root() . '/examples');

        foreach (self::SUITES as $suite => $flagSets) {
            $files = glob($testing . '/' . $suite . '/*.a');
            foreach ($files === false ? [] : $files as $file) {
                $entry = basename($file);
                if ($suite === 'cpus' && strncmp($entry, 'test-', strlen('test-')) !== 0) {
                    continue;
                }

                foreach ($flagSets as $flags) {
                    $label = $suite . '/' . $entry . ($flags === [] ? '' : ' ' . implode(' ', $flags));
                    yield $label => [$testing . '/' . $suite, $entry, $flags, null];
                }
            }
        }
    }

    /**
     * Cases from examples/Makefile.
     *
     * @return iterable<string, array{string, string, list<string>, string|null}>
     */
    private static function exampleCases(string $directory): iterable
    {
        $flags = ['-Wtype-mismatch', '--strict'];
        $programs = [
            ['c64doubledabble.a', ['-f', 'cbm']],
            ['c64misc.a', ['-f', 'cbm']],
            ['ddrv.a', ['-f', 'cbm', '-DSYSTEM=128']],
            ['ddrv.a', ['-f', 'cbm', '-DSYSTEM=64']],
            ['macedit.a', ['-f', 'cbm']],
            ['reu-detect.a', ['-f', 'cbm']],
            ['trigono.a', ['-f', 'plain']],
        ];
        foreach ($programs as [$entry, $extra]) {
            $all = array_merge($flags, $extra);
            yield 'examples/' . $entry . ' ' . implode(' ', $all) => [$directory, $entry, $all, null];
        }
    }

    /**
     * Cases from testing/cliargs/Makefile and outformats.sh.
     *
     * @return iterable<string, array{string, string, list<string>, string|null}>
     */
    private static function cliargsCases(string $directory): iterable
    {
        $dialects = ['085' => '0.85', '086' => '0.86', '09406' => '0.94.6', '09408' => '0.94.8', '09412' => '0.94.12', '097' => '0.97'];
        foreach ($dialects as $file => $dialect) {
            $flags = ['--strict', '--dialect', $dialect];
            yield 'cliargs/dialect' . $file . '.a ' . implode(' ', $flags) => [$directory, 'dialect' . $file . '.a', $flags, null];
        }

        yield 'cliargs/future.a --dialect future' => [$directory, 'future.a', ['--dialect', 'future'], null];
        foreach ([0, 1, 2, 3] as $format) {
            // without -o and -f, the format from "!to" is used
            yield 'cliargs/outformats.a -DFORMAT=' . $format => [$directory, 'outformats.a', ['-DFORMAT=' . $format], 'test.o'];
            foreach (['plain', 'cbm', 'apple'] as $name) {
                $flags = ['-DFORMAT=' . $format, '-f', $name];
                yield 'cliargs/outformats.a ' . implode(' ', $flags) => [$directory, 'outformats.a', $flags, 'test.o'];
                yield 'cliargs/outformats.a ' . implode(' ', $flags) . ' -o' => [$directory, 'outformats.a', $flags, null];
            }

            yield 'cliargs/outformats.a -DFORMAT=' . $format . ' -o' => [$directory, 'outformats.a', ['-DFORMAT=' . $format], null];
        }
    }

    /**
     * @param list<string> $flags
     * @dataProvider caseProvider
     */
    public function testMatchesReference(string $directory, string $entry, array $flags, ?string $sourceOutputFile): void
    {
        if (!ReferenceAcme::isAvailable() || $directory === '') {
            if (getenv('ACMEPHP_REQUIRE_REFERENCE') === '1') {
                self::fail('Reference ACME not built, run tools/fetch-acme.sh');
            }

            self::markTestSkipped('Reference ACME not built, run tools/fetch-acme.sh');
        }

        $workDir = $this->copyToTemp($directory);

        try {
            $expected = ReferenceAcme::run($workDir, $entry, $flags, $sourceOutputFile);
            $assembler = $this->configure($workDir, $entry, $flags, $sourceOutputFile === null);
        } finally {
            $this->removeTree($workDir);
        }

        $result = $assembler->assemble();

        self::assertSame($expected->exitCode === 0, $result->isSuccess(), 'success');
        self::assertSame($expected->diagnostics, array_map(\Closure::fromCallable('strval'), $result->diagnostics()), 'diagnostics');
        if ($expected->binary !== null) {
            self::assertSame(bin2hex($expected->binary), bin2hex($result->toString()), 'binary');
        }

        if ($expected->symbolList !== null) {
            self::assertSame($expected->symbolList, ($nullsafeVariable1 = $result->symbolList()) ? $nullsafeVariable1->toString() : null, 'symbol list');
        }

        if ($expected->viceLabels !== null) {
            self::assertSame($expected->viceLabels, ($nullsafeVariable2 = $result->viceLabels()) ? $nullsafeVariable2->toString() : null, 'vice labels');
        }

        if ($expected->report !== null) {
            self::assertSame($expected->report, ($nullsafeVariable3 = $result->report()) ? $nullsafeVariable3->toString() : null, 'report');
        }
    }

    /**
     * Register every file of the test directory as a source. The sources are
     * read before the temp copy is removed, so nothing is read lazily later.
     *
     * @param list<string> $flags
     */
    private function configure(string $workDir, string $entry, array $flags, bool $usesOutfileOption): Assembler
    {
        $assembler = new Assembler();
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($workDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }

            $name = (string) substr($file->getPathname(), strlen($workDir) + 1);
            if (in_array($name, ReferenceAcme::GENERATED, true)) {
                continue;
            }

            $assembler->addSource($name, Source::binary((string) file_get_contents($file->getPathname())));
        }

        $library = ReferenceAcme::root() . '/ACME_Lib';
        $assembler->setLibraryPath($library);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($library, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $name = (string) substr($file->getPathname(), strlen($library) + 1);
                $assembler->addLibrarySource($name, Source::binary((string) file_get_contents($file->getPathname())));
            }
        }

        // system files used by the test suite (acmephp never opens files itself)
        $assembler->addSource('/dev/null', Source::binary(''));
        $assembler->setEntry($entry)
            ->enableSymbolList()
            ->enableViceLabels()
            ->enableReport();
        // "-o" makes the C version ignore the format given by "!to"
        $format = $usesOutfileOption ? OutputFormat::Plain : null;
        for ($i = 0, $count = count($flags); $i < $count; ++$i) {
            $flag = $flags[$i];
            if ($flag === '--strict') {
                $assembler->setStrict();
            } elseif ($flag === '-Wtype-mismatch') {
                $assembler->warnTypeMismatch();
            } elseif ($flag === '--dialect') {
                $assembler->setDialect($flags[++$i]);
            } elseif ($flag === '-f') {
                $format = \AcmePhp\Internal\EnumCompat::from(\AcmePhp\OutputFormat::class, $flags[++$i]);
            } elseif (preg_match('/^-D(\w+)=(-?\d+)$/', $flag, $match) === 1) {
                $assembler->setVariable($match[1], (int) $match[2]);
            } else {
                self::fail('Unsupported flag in test case: ' . $flag);
            }
        }

        return $assembler->setOutputFormat($format);
    }

    private function copyToTemp(string $directory): string
    {
        $workDir = sys_get_temp_dir() . '/acmephp-e2e-' . bin2hex(random_bytes(6));
        mkdir($workDir);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }

            $target = $workDir . '/' . substr($file->getPathname(), strlen($directory) + 1);
            if ($file->isDir()) {
                mkdir($target);
            } else {
                copy($file->getPathname(), $target);
            }
        }

        return $workDir;
    }

    private function removeTree(string $directory): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo) {
                continue;
            }

            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($directory);
    }
}
