#!/usr/bin/env bash
# Exports upstream and puts the Dutch texts in. Usage: tools/build.sh <upstream-clone> <out>
# Leaves <out>/en (untouched), <out>/nl (translated) and <out>/report.md
set -euo pipefail
upstream=$(realpath "$1"); mkdir -p "$2"; out=$(realpath "$2")
root=$(realpath "$(dirname "$0")/..")
rm -rf "$out/en" "$out/nl" "$out/plain"
mkdir "$out/en" "$out/nl" "$out/plain"
for d in en nl plain; do git -C "$upstream" archive HEAD | tar x -C "$out/$d"; done
php() { docker run --rm -u "$(id -u):$(id -g)" -e NO_TEXTS -v "$root:/tool:ro" -v "$out:/out" php:8.5-apache php -d memory_limit=1G /tool/tools/translate.php "$@"; }
# Without texts the tool may not change a single byte
NO_TEXTS=1 php build /out/plain /out/plain.md >/dev/null
diff -r "$out/en" "$out/plain" >/dev/null || { echo "The tool changes code by itself" >&2; exit 1; }
rm -rf "$out/plain" "$out/plain.md"
php build /out/nl /out/report.md
