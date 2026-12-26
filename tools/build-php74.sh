#!/bin/sh
# Build the PHP 7.4 version of acmephp: the code is downgraded with Rector
# (enums become classes with string constants), composer.json requires
# PHP >=7.4 <8.2. CI publishes it as tag "X.Y.Z.74" next to every release
# "X.Y.Z", so composer picks the build matching the PHP version.
#
# Usage: tools/build-php74.sh [DESTINATION]   (default: var/build/php74)
set -eu

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="${1:-$ROOT/var/build/php74}"
RECTOR="$ROOT/vendor/bin/rector"

rm -rf "$DEST"
mkdir -p "$DEST/tools"
cp -R "$ROOT/src" "$ROOT/tests" "$ROOT/LICENSE" "$DEST/"
cp "$ROOT/tools/fetch-acme.sh" "$ROOT/tools/fuzz.php" "$ROOT/tools/ci-annotate.php" "$DEST/tools/"
cp "$ROOT/tools/php74/EnumCompat.php" "$DEST/src/Internal/"
cp "$ROOT/tools/php74/phpunit.xml.dist" "$DEST/"
php "$ROOT/tools/php74/composer.php" "$ROOT/composer.json" "$DEST/composer.json"

php "$ROOT/tools/php74/annotations.php" $(grep -rl "#\[DataProvider" "$DEST/tests")

# enum API first, while the enums still exist, then the downgrade sets
for config in rector-enums.php rector-downgrade.php; do
    # Rector reports crashes in a file, but still exits with 0
    "$RECTOR" process "$DEST/src" "$DEST/tests" "$DEST/tools" \
        --config "$ROOT/tools/php74/$config" --clear-cache --no-progress-bar --no-diffs > "$DEST/rector.log" 2>&1 \
        || { cat "$DEST/rector.log"; exit 1; }
    if grep -q 'ERROR' "$DEST/rector.log"; then
        cat "$DEST/rector.log"
        exit 1
    fi
done
rm "$DEST/rector.log"

{
    sed -n '1,/^$/p' "$ROOT/README.md"
    printf '> This is the build for PHP 7.4 to 8.1, generated automatically from the\n'
    printf '> PHP 8.2 sources. The enums `Cpu`, `OutputFormat` and `Severity` are classes\n'
    printf '> with string constants here, e.g. `Cpu::Wdc65c02` is the string `"65c02"`.\n\n'
    sed '1,/^$/d' "$ROOT/README.md"
} > "$DEST/README.md"

cat > "$DEST/.gitattributes" <<'ATTRIBUTES'
* text=auto eol=lf

/tests              export-ignore
/tools              export-ignore
/.gitattributes     export-ignore
/phpunit.xml.dist   export-ignore
ATTRIBUTES

echo "PHP 7.4 build written to $DEST"
