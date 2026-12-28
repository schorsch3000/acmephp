<?php

declare(strict_types=1);

namespace AcmePhp\Tests\E2E;

use AcmePhp\Diagnostic;

/**
 * Runs the C reference implementation built by tools/fetch-acme.sh.
 */
final class ReferenceAcme
{
    public const REVISION = 517;

    public const OUTPUT_FILE = '__acmephp_reference.out';

    public const SYMBOL_FILE = '__acmephp_reference.sym';

    public const VICE_FILE = '__acmephp_reference.vice';

    public const REPORT_FILE = '__acmephp_reference.rep';

    public const GENERATED = [self::OUTPUT_FILE, self::SYMBOL_FILE, self::VICE_FILE, self::REPORT_FILE];

    public static function root(): string
    {
        return dirname(__DIR__, 2) . '/var/acme-upstream/r' . self::REVISION;
    }

    public static function binary(): string
    {
        return self::root() . '/src/acme';
    }

    public static function isAvailable(): bool
    {
        return is_executable(self::binary());
    }

    /**
     * Run "acme -v0 [flags] -o OUTPUT_FILE entry" inside $workDir.
     * If $sourceOutputFile is given, "-o" is not used and the output file
     * chosen by "!to" in the source is read instead.
     *
     * @param list<string> $flags
     */
    public static function run(string $workDir, string $entry, array $flags, ?string $sourceOutputFile = null): ReferenceRun
    {
        $output = $sourceOutputFile === null ? ['-o', self::OUTPUT_FILE] : [];
        $command = array_merge([self::binary(), '-v0'], $flags, $output, [
            '-l', self::SYMBOL_FILE,
            '--vicelabels', self::VICE_FILE,
            '-r', self::REPORT_FILE,
            $entry,
        ]);
        $environment = ['ACME' => self::root() . '/ACME_Lib', 'PATH' => (string) getenv('PATH')];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $workDir, $environment);
        if (!is_resource($process)) {
            throw new \RuntimeException('Cannot start reference acme.');
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $read = static function (string $name) use ($workDir): ?string {
            $path = $workDir . '/' . $name;

            return is_file($path) ? (string) file_get_contents($path) : null;
        };

        return new ReferenceRun(
            $exitCode,
            self::parseDiagnostics($stdout . $stderr),
            $read($sourceOutputFile ?? self::OUTPUT_FILE),
            $exitCode === 0 ? $read(self::SYMBOL_FILE) : null,
            $exitCode === 0 ? $read(self::VICE_FILE) : null,
            $exitCode === 0 ? $read(self::REPORT_FILE) : null,
        );
    }

    /**
     * The diagnostics of acmephp, as they would appear after parsing ACME's
     * output: a message containing a line break (e.g. "!info chr(10)")
     * ends at the line break there.
     *
     * @param list<Diagnostic> $diagnostics
     *
     * @return list<string>
     */
    public static function asParsed(array $diagnostics): array
    {
        return self::parseDiagnostics(implode("\n", array_map(strval(...), $diagnostics)));
    }

    /**
     * @return list<string> diagnostic lines in ACME format, without colors
     */
    private static function parseDiagnostics(string $text): array
    {
        $text = (string) preg_replace('/\e\[[0-9;]*m/', '', $text);
        $lines = [];
        foreach (explode("\n", $text) as $line) {
            // bug codes are printed directly in front of the message
            $line = (string) preg_replace('/^\(0x[0-9a-f]+:\)/', '', $line);
            if (preg_match('/^(Debug|Info|Warning|Error|Serious error) - File /', $line) === 1) {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
