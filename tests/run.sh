#!/usr/bin/env bash
# Installs the translated ITFlow in throwaway containers and checks it next to upstream.
# Usage: tests/run.sh <upstream-dir> <translated-dir>
set -uo pipefail
en=$(realpath "$1"); nl=$(realpath "$2")
cd "$(dirname "$0")/.." || exit 1
name=itflow-nl-$$
work=$(mktemp -d)
password=een-lang-testwachtwoord

cleanup() {
    docker rm -fv "$name" "$name-db" >/dev/null 2>&1
    docker network rm "$name" >/dev/null 2>&1
    rm -rf "$work"
}
trap cleanup EXIT

failed=0
check() { # check <description> <command...>
    local what=$1 out; shift
    if out=$("$@" 2>&1); then echo "OK    $what${out:+ - $(tail -1 <<<"$out")}"; else echo "FAIL  $what"; tail -30 <<<"$out"; failed=1; fi
}
run() { docker exec "$name" "$@"; }

docker build -q -t itflow-nl-test - <tests/Dockerfile >/dev/null || exit 1
# No way out, so a test never mails or calls anyone
docker network create --internal "$name" >/dev/null || exit 1
docker run -d --name "$name-db" --network "$name" --network-alias db -e MARIADB_ROOT_PASSWORD=test-root -e MARIADB_DATABASE=itflow \
    -e MARIADB_USER=itflow -e MARIADB_PASSWORD=test-db mariadb:10.11.20 >/dev/null || exit 1
docker run -d --name "$name" --network "$name" itflow-nl-test sleep 1800 >/dev/null || exit 1
run mkdir -p /srv/en /srv/nl /srv/tool /tmp/out
docker cp -q "$en/." "$name:/srv/en" && docker cp -q "$nl/." "$name:/srv/nl" && docker cp -q tests "$name:/srv/tests" && docker cp -q tools "$name:/srv/tool/tools" && docker cp -q nl "$name:/srv/tool/nl" || exit 1

lint='cd /srv; diff -rq en nl | awk "/ differ\$/ {print \$4}" >/tmp/changed; test -s /tmp/changed || exit 1
    grep "\.php\$" /tmp/changed | xargs -n1 -P8 php -d error_reporting=4 -l >/tmp/lint 2>&1 || { grep -v "^No syntax" /tmp/lint; exit 1; }
    for f in $(grep "\.js\$" /tmp/changed); do node --check "$f" || exit 1; done; echo "$(wc -l </tmp/changed) files"'
check "PHP and JavaScript of the changed files" run sh -c "$lint"

check "No translated text is compared with in English" run sh -c 'php /srv/tool/tools/translate.php extract /srv/en 2>/dev/null >/tmp/texts && php /srv/tests/compared.php /tmp/texts /srv/nl'

for _ in $(seq 60); do docker exec "$name-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && break; sleep 1; done
check "Installing ITFlow" run sh -c "cd /srv/nl && php scripts/setup_cli.php --non-interactive --host=db --username=itflow --password=test-db --database=itflow \
    --base-url=itflow.example.com --company-name=Test --country=Netherlands --user-name=Test --user-email=test@example.com --user-password=$password >/tmp/setup.log 2>&1 || { tail -5 /tmp/setup.log; exit 1; }
    sed -i 's/config_https_only = TRUE/config_https_only = FALSE/' config.php; cp config.php /srv/en/"
check "Sample records" run sh -c "php /srv/tests/seed.php /srv/nl $password >/tmp/ids.json"
check "The contract document is upstream's, to the letter" run sh -c 'for v in en nl; do php /srv/tests/contract.php /srv/$v >/tmp/contract.$v || exit 1; done
    test $(wc -c </tmp/contract.en) -gt 10000 && cmp /tmp/contract.en /tmp/contract.nl'
check "Emails" run sh -c '(php /srv/tests/mails.php /srv/en >/tmp/mails.en) & php /srv/tests/mails.php /srv/nl >/tmp/mails.nl; wait; php /srv/tests/compare_mails.php /tmp/mails.en /tmp/mails.nl'
check "Client portal" run sh /srv/tests/portal.sh /srv/nl /tmp/ids.json "$password"
if [ -n "${KEEP:-}" ]; then docker cp -q "$name:/tmp/out" "$KEEP"; fi
exit "$failed"
