<?php
// ITFlow sometimes decides by a text it shows ($email['kind'] === 'Payment reminder'). Where that text is
// translated, the comparison has to be too - in nl/code.json. Texts of two words or more; single words are
// only translated by hand, for one file (README.md). Usage: compared.php <texts from translate.php extract> <itflow-dir>
$done = [];
foreach (file($argv[1]) as $line) {
    $text = json_decode($line, true);
    if ($text['state'] === 'done' && str_contains($text['text'], ' ') && !str_contains($text['text'], '{')) { $done[$text['text']] = $text['file']; }
}
$quoted = '(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")';
$pattern = "/(?:[!=]==?\\s*|\\bcase\\s+|\\b(?:str_contains|str_starts_with|str_ends_with|strpos|stripos|strcasecmp|str_replace)\\([^;\\n]{0,120}?)$quoted|$quoted\\s*[!=]==?/";
$found = $checked = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[2], FilesystemIterator::SKIP_DOTS)) as $path => $info) {
    if (!preg_match('/\.(php|js)$/', $path) || str_contains($path, '/libs/') || str_contains($path, '/admin/database_updates/')) { continue; }
    $checked++;
    foreach (file($path) as $number => $line) {
        if (preg_match('~^\s*(\*|//|#|/\*)~', $line)) { continue; }
        preg_match_all($pattern, $line, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $text = trim(implode('', array_slice($match, 1)));
            if (isset($done[$text])) { echo substr($path, strlen($argv[2])), ':', $number + 1, " compares with \"$text\", translated in {$done[$text]}\n"; $found++; }
        }
    }
}
if (!$found) { echo count($done), " texts, $checked files\n"; }
exit($found || !$done || $checked < 500 ? 1 : 0);
