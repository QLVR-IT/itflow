#!/bin/sh
# Signs in to the client portal and opens every page. Usage: portal.sh <itflow-dir> <ids.json> <password>
cd "$1" || exit 1
php -d display_errors=1 -d error_reporting=22519 -S 127.0.0.1:8080 -t . >/tmp/server.log 2>&1 &
sleep 2
failed=0
base=http://127.0.0.1:8080
get() { curl -s -L -m 20 -b /tmp/cookies -c /tmp/cookies -o /tmp/page -w '%{http_code} %{url_effective}' "$@"; }
page() { # page <path> [text that must be there]
    result=$(get "$base$1")
    if [ "${result%% *}" != 200 ] || grep -qE '(Fatal|Parse) error|<b>Warning</b>|Uncaught' /tmp/page || ! grep -q '</html>' /tmp/page || { [ -n "$2" ] && ! grep -q "$2" /tmp/page; }; then
        echo "FAIL $1 ($result)"; grep -m3 -E 'error|Warning|Uncaught' /tmp/page | cut -c1-300; failed=1
    fi
}
id() { php -r '$j = json_decode(file_get_contents($argv[1]), true); echo $j[$argv[2]];' "$2" "$1"; }
ids=$2
page /login.php Wachtwoord
get --data-urlencode email=alex.morgan@example.com --data-urlencode "password=$3" -d login=1 "$base/login.php" >/dev/null
page /client/index.php 'Nieuw ticket'
for p in tickets ticket_add invoices quotes statement payments recurring_invoices saved_payment_methods contracts contacts invite documents kb assets licenses domains certificates profile activity unpaid_invoices; do
    page "/client/$p.php" 'Uitloggen'
done
for p in "ticket $(id ticket "$ids")" "invoice $(id invoice "$ids")" "invoice $(id paid "$ids")" "quote $(id quote "$ids")" "recurring_invoice $(id recurring_invoice "$ids")" "contract $(id contract "$ids")" "contact $(id jamie "$ids")" "asset $(id asset "$ids")"; do
    page "/client/${p% *}.php?id=${p#* }" 'Uitloggen'
done
page '/client/search.php?q=printer' 'gevonden'
for p in $(php -r 'echo implode("\n", json_decode(file_get_contents($argv[1]), true)["pages"]);' "$ids"); do page "$p"; done
for p in "invoice=$(id invoice "$ids")" "quote=$(id quote "$ids")" "contract=$(id contract "$ids")"; do
    result=$(get "$base/client/pdf.php?$p")
    head -c 5 /tmp/page | grep -q '%PDF-' || { echo "FAIL PDF $p ($result)"; head -c 300 /tmp/page; failed=1; }
    cp /tmp/page "/tmp/out/${p%%=*}.pdf" 2>/dev/null
done
get "$base/client/statement.php" >/dev/null
link=$(grep -o 'post.php?export_statement_pdf=1[^"]*' /tmp/page | head -1 | sed 's/&amp;/\&/g')
result=$(get "$base/client/$link")
head -c 5 /tmp/page | grep -q '%PDF-' || { echo "FAIL PDF statement ($result)"; failed=1; }
cp /tmp/page /tmp/out/statement.pdf
[ "$failed" = 0 ] && echo "Portal: every page and PDF opens"
exit "$failed"
