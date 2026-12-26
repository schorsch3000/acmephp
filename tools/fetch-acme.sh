#!/bin/sh
# Fetch the C reference implementation of ACME (sources and test suite) from
# SourceForge SVN at a pinned revision and build it. Used by the e2e tests.
#
# Usage: tools/fetch-acme.sh [REVISION]
set -eu

REV="${1:-517}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/var/acme-upstream/r$REV"
BASE="https://svn.code.sf.net/p/acme-crossass/code-0/!svn/bc/$REV/trunk"

if [ -x "$DEST/src/acme" ]; then
    echo "ACME r$REV already built: $DEST/src/acme"
    exit 0
fi

rm -rf "$DEST"
mkdir -p "$DEST"
for dir in src testing examples ACME_Lib; do
    wget -q -e robots=off -r -np -nH --cut-dirs=7 -R 'index.html*' -P "$DEST" "$BASE/$dir/"
done
find "$DEST" -name 'index.html*' -delete

# No FMA contraction: gcc fuses a*b+c into one fused multiply-add when the
# target has FMA (e.g. -march=native, or some CI runners), which rounds once
# instead of twice and changes float results (examples/trigono.a). acmephp
# follows strict IEEE double semantics, like the default x86-64 build.
make -s -C "$DEST/src" CFLAGS="-O3 -Wall -Wstrict-prototypes -ffp-contract=off" acme
echo "ACME r$REV built: $DEST/src/acme"
