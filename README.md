# acmephp

> This is the build for PHP 7.4 to 8.1, generated automatically from the
> PHP 8.2 sources. The enums `Cpu`, `OutputFormat` and `Severity` are classes
> with string constants here, e.g. `Cpu::Wdc65c02` is the string `"65c02"`.

[![CI](https://github.com/schorsch3000/acmephp/actions/workflows/ci.yml/badge.svg)](https://github.com/schorsch3000/acmephp/actions/workflows/ci.yml)

A PHP port of [ACME](https://sourceforge.net/projects/acme-crossass/), the
cross-assembler for the 6502 and related CPUs, used as a library. The port
follows ACME SVN trunk r517 and aims for byte-identical output.

acmephp never opens files on its own: every input is either registered in the
configuration or supplied by a `SourceResolver`.

The complete assembler (all CPUs, macros, zones, loops, pseudo opcodes,
symbol list, VICE labels and report listing) is ported. Its output is checked
against the C version: every test of ACME's own test suite and the upstream
example programs produce identical binaries, messages, symbol lists, VICE
label files and report listings, and a differential fuzzer has compared tens of
thousands of random programs.

## Installation

```sh
composer require schorsch3000/acmephp
```

Requires PHP 7.4 or newer and no extensions. The code is written for PHP 8.2;
for every release `X.Y.Z` CI also publishes `X.Y.Z.74`, a build downgraded with
Rector for PHP 7.4 to 8.1. Composer picks the matching one automatically. In
that build the enums (`Cpu`, `OutputFormat`, `Severity`, `SourceKind`,
`SourceOrigin`) are classes with string constants, so comparisons like
`$diagnostic->severity === Severity::Warning` work with both, but `->value`
does not exist there.

## Usage

```php
use AcmePhp\Assembler;
use AcmePhp\OutputFormat;
use AcmePhp\Source\Source;

$result = (new Assembler())
    ->setCpu('6510')
    ->setOutputFormat(OutputFormat::Cbm)
    ->setVariable('DEBUG', 1)
    ->setVariables(['VERSION' => 3, 'NAME' => 'demo'])
    ->addSource('main.a', Source::text($code))
    ->addSource('macros.a', Source::path('/src/macros.a'))
    ->addSource('font.bin', Source::binary($fontBytes))
    ->addSource('music.sid', Source::handle($stream))
    ->addLibrarySource('cbm/basic.a', Source::path('/acme-lib/cbm/basic.a'))
    ->addResolver($myResolver)            // optional, for names not registered
    ->setEntry('main.a')
    ->enableSymbolList()
    ->assemble();

if (!$result->isSuccess()) {
    foreach ($result->diagnostics() as $diagnostic) {
        echo $diagnostic, "\n";
    }
}

$bytes = $result->toString();          // return as string
$result->writeTo('/out/demo.prg');     // or to a file path / open stream
$result->output();                     // or echo to the output buffer
$result->symbolList()?->writeTo($fh);  // same for symbol list, VICE labels, report
```

Messages are `Diagnostic` objects with severity, file, line and zone, and
format themselves exactly like ACME does. `!to` and `!symbollist` in the source
never write files; their names are available as `$result->outputFilename()`
and `$result->symbolListFilename()`.

Sources are read once, lazily, and cached for all passes, so non-seekable
streams work. A `SourceResolver` is asked at most once per name and run and
gets the requested name, library flag, kind (text or binary), the including
file and all sources bound so far.

## Development

```sh
composer install
composer check          # phpstan (level max) + rector (dry run) + unit tests
composer rector:fix     # apply rector changes

tools/fetch-acme.sh     # fetch and build the C reference ACME (r517) into var/
composer test:e2e       # run ACME's test suite and examples against both and compare
php tools/fuzz.php 1000 [SEED] [clean]   # differential fuzzing against the C version
composer test:all       # unit and e2e tests
tools/build-php74.sh    # build the PHP 7.4 version into var/build/php74
```

CI runs PHPStan, Rector, the unit tests, the e2e comparison and a short
fuzzing run on every supported PHP version, for the PHP 7.4 build too. With
`ACMEPHP_REQUIRE_REFERENCE=1` the e2e tests fail instead of being skipped when
the C version is not built.

Differences to the C version, by design:

- No file is opened unless it is registered or supplied by a resolver;
  `!to`/`!sl` do not write files, `-I`/`--libpath` only map names.
- The output is always available, even without `!to`; without `setOutputFormat()`
  the format from `!to` is used (plain if there is none).
- Fatal problems are reported as diagnostics instead of terminating the process.

## License and credits

acmephp is a port of ACME, Copyright (C) 1998-2026 Marco Baye, to PHP by Dirk
Heilig. Like ACME, it is free software under the GNU General Public License,
version 2 or (at your option) any later version; see [LICENSE](LICENSE).

acmephp is not related to the Let's Encrypt client `acmephp/acmephp`.
