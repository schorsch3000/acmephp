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

/**
 * @return mixed
 */
function pick(array $items)
{
    return $items[mt_rand(0, count($items) - 1)];
}

function number(): string
{
    global $clean;
    if ($clean) {
        switch (mt_rand(0, 6)) {
            case 0:
                return (string) mt_rand(0, 255);
            case 1:
                return '$' . dechex(mt_rand(0, 0xFF));
            case 2:
                return '%' . str_pad(decbin(mt_rand(0, 255)), 8, '0', STR_PAD_LEFT);
            case 3:
                return "'" . chr(mt_rand(0x41, 0x5A)) . "'";
            case 4:
                return pick(['sym1', 'sym2', 'label1', 'label2', 'label3']);
            case 5:
                return '<' . pick(['label1', 'label2', '*', 'fwd']);
            default:
                return mt_rand(1, 9) . '.' . mt_rand(0, 9);
        }
    }

    switch (mt_rand(0, 12)) {
        case 0:
            return (string) mt_rand(0, 255);
        case 1:
            return (string) mt_rand(0, 70000);
        case 2:
            return '$' . dechex(mt_rand(0, 0xFFFF));
        case 3:
            return '$' . str_pad(dechex(mt_rand(0, 255)), mt_rand(1, 6), '0', STR_PAD_LEFT);
        case 4:
            return '%' . decbin(mt_rand(0, 255));
        case 5:
            return '&' . decoct(mt_rand(0, 4095));
        case 6:
            return mt_rand(0, 100) . '.' . mt_rand(0, 999);
        case 7:
            return "'" . chr(mt_rand(0x41, 0x5A)) . "'";
        case 8:
            return '0x' . dechex(mt_rand(0, 0xFFFFFFFF));
        case 9:
            return (string) mt_rand(2000000000, 2147483647);
        case 10:
            return pick(['sym1', 'sym2', 'label1', '.local', 'undefined_sym', '*', 'fl']);
        case 11:
            return '"' . pick(['', 'a', 'abc', 'Hello']) . '"';
        default:
            return '[' . number() . ', ' . number() . ']';
    }
}

function expression(int $depth = 0): string
{
    global $clean;
    if ($clean) {
        if ($depth > 2 || mt_rand(0, 2) === 0) {
            return number();
        }

        switch (mt_rand(0, 3)) {
            case 0:
                return '(' . expression($depth + 1) . ' ' . pick(['+', '-', '&', '|', 'xor', '<<', '>>']) . ' ' . expression($depth + 1) . ') & 255';
            case 1:
                return '<(' . expression($depth + 1) . ' * ' . expression($depth + 1) . ')';
            case 2:
                return 'int(' . expression($depth + 1) . ') & 127';
            default:
                return '(' . expression($depth + 1) . ' = ' . expression($depth + 1) . ')';
        }
    }

    if ($depth > 3 || mt_rand(0, 3) === 0) {
        return number();
    }

    switch (mt_rand(0, 6)) {
        case 0:
        case 1:
        case 2:
            return expression($depth + 1) . ' ' . pick(['+', '-', '*', '/', '%', '^', '<<', '>>', '>>>', '&', '|', 'xor', 'div', 'mod', '=', '!=', '<', '<=', '>', '>=', '<>']) . ' ' . expression($depth + 1);
        case 3:
            return pick(['-', '!', '<', '>', '^', 'not ']) . expression($depth + 1);
        case 4:
            return '(' . expression($depth + 1) . ')';
        case 5:
            return pick(['int', 'float', 'sin', 'cos', 'arctan', 'len', 'is_number', 'is_string', 'is_list', 'chr', 'dec', 'hex', 'addr', 'reverse']) . '(' . expression($depth + 1) . ')';
        default:
            return expression($depth + 1) . '[' . mt_rand(-2, 2) . ']';
    }
}

function statement(): string
{
    switch (mt_rand(0, 19)) {
        case 0:
        case 1:
            return "\t!by " . expression();
        case 2:
            return "\t!wo " . expression() . ', ' . expression();
        case 3:
            return "\t!info " . expression();
        case 4:
            return "\tsym" . mt_rand(1, 2) . ' = ' . expression();
        case 5:
            return "\t!set fl = " . expression();
        case 6:
            return 'label' . mt_rand(1, 3);
        case 7:
            return "\t" . pick(['lda', 'sta', 'ldx', 'cmp', 'adc', 'jmp', 'jsr', 'inc', 'bit', 'asl', 'bne', 'beq'])
                . ' ' . pick(['#', '', '(', '']) . expression() . pick(['', ',x', ',y', '),y', ',x)', ')']);
        case 8:
            return "\t" . pick(['nop', 'rts', 'tax', 'pha', 'clc', 'sec']);
        case 9:
            return "\t!text " . expression();
        case 10:
            return "\t!if " . expression() . " {\n\t\tnop\n\t} else {\n\t\t!by 1\n\t}";
        case 11:
            return "\t!for i, " . mt_rand(0, 3) . ', ' . mt_rand(0, 3) . " {\n\t\t!by i\n\t}";
        case 12:
            return "\t!fill " . mt_rand(0, 4) . ', ' . expression();
        case 13:
            return "-\t!by <-";
        case 14:
            return "\t!32 " . expression();
        default:
            return pick([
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
            ]);
    }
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

    if ($expected->diagnostics !== array_map(\Closure::fromCallable('strval'), $result->diagnostics())) {
        $problems[] = 'diagnostics';
    }

    if ($expected->binary !== null && $expected->binary !== $result->toString()) {
        $problems[] = 'binary';
    }

    if ($expected->symbolList !== null && $expected->symbolList !== (($nullsafeVariable1 = $result->symbolList()) ? $nullsafeVariable1->toString() : null)) {
        $problems[] = 'symbol list';
    }

    if ($problems !== []) {
        ++$mismatches;
        @mkdir($outDir, 0777, true);
        $file = sprintf('%s/case-%d-%d.a', $outDir, $seed, $n);
        file_put_contents($file, $code);
        echo 'MISMATCH (' . implode(', ', $problems) . "): $file\n";
    }
}

echo "$count cases ($succeeded assembled without errors), $mismatches mismatches\n";
exit($mismatches === 0 ? 0 : 1);
