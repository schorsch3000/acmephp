<?php

declare(strict_types=1);

/**
 * Differential fuzzer: generates random source code, assembles it with the C
 * reference ACME (see tools/fetch-acme.sh) and with acmephp, and reports any
 * difference in success, diagnostics, binary or symbol list.
 *
 * Usage: php tools/fuzz.php [COUNT] [SEED] [clean]  (empty SEED: random)
 * "clean" generates mostly valid programs, so binaries get compared more often.
 * Mismatching sources are saved to var/fuzz/.
 */

use AcmePhp\Assembler;
use AcmePhp\OutputFormat;
use AcmePhp\Source\Source;
use AcmePhp\Tests\E2E\ReferenceAcme;

require dirname(__DIR__) . '/vendor/autoload.php';

$count = (int) ($argv[1] ?? 200);
$seed = ($argv[2] ?? '') === '' ? random_int(0, PHP_INT_MAX) : (int) $argv[2];
mt_srand($seed);
$clean = ($argv[3] ?? '') === 'clean';
echo "seed $seed\n";

if (!ReferenceAcme::isAvailable()) {
    fwrite(STDERR, "Reference ACME not built, run tools/fetch-acme.sh\n");
    exit(1);
}

function pick(array $items): mixed
{
    return $items[mt_rand(0, count($items) - 1)];
}

function number(): string
{
    global $clean;
    if ($clean) {
        return match (mt_rand(0, 6)) {
            0 => (string) mt_rand(0, 255),
            1 => '$' . dechex(mt_rand(0, 0xFF)),
            2 => '%' . str_pad(decbin(mt_rand(0, 255)), 8, '0', STR_PAD_LEFT),
            3 => "'" . chr(mt_rand(0x41, 0x5A)) . "'",
            4 => pick(['sym1', 'sym2', 'label1', 'label2', 'label3']),
            5 => '<' . pick(['label1', 'label2', '*', 'fwd']),
            default => mt_rand(1, 9) . '.' . mt_rand(0, 9),
        };
    }

    return match (mt_rand(0, 12)) {
        0 => (string) mt_rand(0, 255),
        1 => (string) mt_rand(0, 70000),
        2 => '$' . dechex(mt_rand(0, 0xFFFF)),
        3 => '$' . str_pad(dechex(mt_rand(0, 255)), mt_rand(1, 6), '0', STR_PAD_LEFT),
        4 => '%' . decbin(mt_rand(0, 255)),
        5 => '&' . decoct(mt_rand(0, 4095)),
        6 => mt_rand(0, 100) . '.' . mt_rand(0, 999),
        7 => "'" . chr(mt_rand(0x41, 0x5A)) . "'",
        8 => '0x' . dechex(mt_rand(0, 0xFFFFFFFF)),
        9 => (string) mt_rand(2000000000, 2147483647),
        10 => pick(['sym1', 'sym2', 'label1', '.local', 'undefined_sym', '*', 'fl']),
        11 => '"' . pick(['', 'a', 'abc', 'Hello']) . '"',
        default => '[' . number() . ', ' . number() . ']',
    };
}

function expression(int $depth = 0): string
{
    global $clean;
    if ($clean) {
        if ($depth > 2 || mt_rand(0, 2) === 0) {
            return number();
        }

        return match (mt_rand(0, 3)) {
            0 => '(' . expression($depth + 1) . ' ' . pick(['+', '-', '&', '|', 'xor', '<<', '>>']) . ' ' . expression($depth + 1) . ') & 255',
            1 => '<(' . expression($depth + 1) . ' * ' . expression($depth + 1) . ')',
            2 => 'int(' . expression($depth + 1) . ') & 127',
            default => '(' . expression($depth + 1) . ' = ' . expression($depth + 1) . ')',
        };
    }

    if ($depth > 3 || mt_rand(0, 3) === 0) {
        return number();
    }

    return match (mt_rand(0, 6)) {
        0, 1, 2 => expression($depth + 1) . ' ' . pick(['+', '-', '*', '/', '%', '^', '<<', '>>', '>>>', '&', '|', 'xor', 'div', 'mod', '=', '!=', '<', '<=', '>', '>=', '<>']) . ' ' . expression($depth + 1),
        3 => pick(['-', '!', '<', '>', '^', 'not ']) . expression($depth + 1),
        4 => '(' . expression($depth + 1) . ')',
        5 => pick(['int', 'float', 'sin', 'cos', 'arctan', 'len', 'is_number', 'is_string', 'is_list', 'chr', 'dec', 'hex', 'addr', 'reverse']) . '(' . expression($depth + 1) . ')',
        default => expression($depth + 1) . '[' . mt_rand(-2, 2) . ']',
    };
}

function statement(): string
{
    return match (mt_rand(0, 19)) {
        0, 1 => "\t!by " . expression(),
        2 => "\t!wo " . expression() . ', ' . expression(),
        3 => "\t!info " . expression(),
        4 => "\tsym" . mt_rand(1, 2) . ' = ' . expression(),
        5 => "\t!set fl = " . expression(),
        6 => 'label' . mt_rand(1, 3),
        7 => "\t" . pick(['lda', 'sta', 'ldx', 'cmp', 'adc', 'jmp', 'jsr', 'inc', 'bit', 'asl', 'bne', 'beq'])
            . ' ' . pick(['#', '', '(', '']) . expression() . pick(['', ',x', ',y', '),y', ',x)', ')']),
        8 => "\t" . pick(['nop', 'rts', 'tax', 'pha', 'clc', 'sec']),
        9 => "\t!text " . expression(),
        10 => "\t!if " . expression() . " {\n\t\tnop\n\t} else {\n\t\t!by 1\n\t}",
        11 => "\t!for i, " . mt_rand(0, 3) . ', ' . mt_rand(0, 3) . " {\n\t\t!by i\n\t}",
        12 => "\t!fill " . mt_rand(0, 4) . ', ' . expression(),
        13 => "-\t!by <-",
        14 => "\t!32 " . expression(),
        default => pick([
            "\t!macro m" . mt_rand(1, 2) . " .a {\n\t\t!by .a\n.l\tnop\n\t}",
            "\t+m" . mt_rand(1, 2) . ' ' . expression(),
            "\t!zone z" . mt_rand(1, 2) . " {\n.x\t!by .x\n\t}",
            '.loc' . mt_rand(1, 2) . "\t!by .loc1",
            '@c' . mt_rand(1, 2) . "\t!wo @c1",
            "\t!pseudopc $" . dechex(mt_rand(0, 0xFFFF)) . " {\nlbl\t!wo *, &lbl\n\t}",
            "\t!cpu " . pick(['6502', '65c02', '65816', '65ce02', 'm65', 'nmos6502', 'c64dtv2']) . " {\n\t\t" . pick(['lda (1),z', 'bra *', 'lax 1', 'ldq 1', 'rep #3', 'stz 4', 'brl *']) . "\n\t}",
            "\t!cpu 65816 {\n\t!al\n\t\tlda #" . expression() . "\n\t}",
            "\t!text \"a\\n\\x41\\\\" . pick(['', '\\q', '\\x4']) . "\"",
            "\t!hex " . pick(['00ff', '0 1', 'abc', 'de ad be ef']),
            "\t!align " . pick(['1', '3', '255']) . ', 0',
            "\t!skip " . mt_rand(0, 3),
            "\t" . pick(['!scr', '!pet', '!raw']) . ' "Hello@[]", ' . expression(),
            "\t!ct pet {\n\t\t!tx \"AbC\", 'x'\n\t}",
            "\tbne +\n\tnop\n+\tnop",
            "\t!ifdef sym" . mt_rand(1, 3) . " { !by 1 } else { !by 2 }",
            "\t!for x in " . expression() . " {\n\t\t!by x\n\t}",
            "\t!info ?(sym1)",
            "\t!do while " . expression() . " { !break }",
            "\t!xor $" . dechex(mt_rand(0, 255)) . " { !by 1, 2 }",
            "\t!be16 " . expression() . "\n\t!le24 " . expression(),
        ]),
    };
}

function program(): string
{
    global $clean;
    $lines = ["\t*=\$" . dechex(mt_rand(0, 0xFF00))];
    if ($clean) {
        $lines[] = "sym1 = " . mt_rand(0, 255) . "\nsym2 = \$" . dechex(mt_rand(0, 255));
    }
    $statements = mt_rand(1, 12);
    for ($i = 0; $i < $statements; ++$i) {
        $lines[] = statement();
    }

    if ($clean) {
        $lines[] = "label1\tnop\nlabel2\tnop\nlabel3\tnop\nfwd\trts";
    }

    return implode("\n", $lines) . "\n";
}

$mismatches = 0;
$succeeded = 0;
$outDir = dirname(__DIR__) . '/var/fuzz';
for ($n = 0; $n < $count; ++$n) {
    $code = program();
    $workDir = sys_get_temp_dir() . '/acmephp-fuzz-' . bin2hex(random_bytes(6));
    mkdir($workDir);
    file_put_contents($workDir . '/main.a', $code);
    $expected = ReferenceAcme::run($workDir, 'main.a', []);
    array_map('unlink', glob($workDir . '/*') ?: []);
    rmdir($workDir);

    $result = (new Assembler())
        ->addSource('main.a', Source::text($code))
        ->setEntry('main.a')
        ->setOutputFormat(OutputFormat::Plain)
        ->enableSymbolList()
        ->assemble();

    if ($expected->exitCode === 0) {
        ++$succeeded;
    }

    $problems = [];
    if (($expected->exitCode === 0) !== $result->isSuccess()) {
        $problems[] = 'success';
    }

    if ($expected->diagnostics !== ReferenceAcme::asParsed($result->diagnostics())) {
        $problems[] = 'diagnostics';
    }

    if ($expected->binary !== null && $expected->binary !== $result->toString()) {
        $problems[] = 'binary';
    }

    if ($expected->symbolList !== null && $expected->symbolList !== $result->symbolList()?->toString()) {
        $problems[] = 'symbol list';
    }

    if ($problems !== []) {
        ++$mismatches;
        @mkdir($outDir, 0777, true);
        $file = sprintf('%s/case-%d-%d.a', $outDir, $seed, $n);
        file_put_contents($file, $code);
        echo 'MISMATCH (' . implode(', ', $problems) . "): $file\n";
        if (getenv('GITHUB_ACTIONS') === 'true' && $mismatches <= 5) {
            // annotations can be read without logging in, unlike job logs
            $details = $code . "\n--- C:\n" . implode("\n", $expected->diagnostics)
                . "\n--- acmephp:\n" . implode("\n", array_map(strval(...), $result->diagnostics()));
            $escape = static fn (string $text): string => str_replace(['%', "\r", "\n"], ['%25', '%0D', '%0A'], $text);
            echo '::error title=Fuzz mismatch (' . str_replace([':', ','], ['%3A', '%2C'], implode(' ', $problems)) . ")::"
                . $escape(substr($details, 0, 4000)) . "\n";
        }
    }
}

echo "$count cases ($succeeded assembled without errors), $mismatches mismatches\n";
exit($mismatches === 0 ? 0 : 1);
