<?php
// The same emails to the same people as upstream, whole, and in Dutch
[, $en, $nl] = array_map(fn($f) => is_file($f) ? json_decode(file_get_contents($f), true) : null, $argv);
$failed = [];
if (!$en || !$nl || array_keys($en) !== array_keys($nl)) {
    echo "Not the same emails\n";
    exit(1);
}
$dutch = 0;
foreach ($en as $key => $mail) {
    if ($nl[$key]['error'] !== $mail['error']) { $failed[] = "$key: {$nl[$key]['error']}"; }
    if (array_column($nl[$key]['mails'], 'to') !== array_column($mail['mails'], 'to')) { $failed[] = "$key: other recipients"; continue; }
    foreach ($mail['mails'] as $i => $was) {
        $now = $nl[$key]['mails'][$i];
        $text = $now['subject'] . $now['html'];
        if (trim($now['subject']) === '' || trim($now['html']) === '') { $failed[] = "$key: empty"; }
        if (preg_match('/\{\d+\}|[\x{E000}-\x{E010}]/u', $text)) { $failed[] = "$key: a placeholder was left in"; }
        // [Words] of the email templates, links and the reply marker
        foreach (['/\[[A-Z][a-zA-Z]*(?: [A-Z][a-zA-Z]*)*\]/', '/href="[^"]*"/', '/##- Please type your reply above this line -##/'] as $pattern) {
            if (preg_match_all($pattern, $text) !== preg_match_all($pattern, $was['subject'] . $was['html'])) { $failed[] = "$key: differs in $pattern"; }
        }
        $dutch += preg_match('/\b(uw|voor|deze|ontvangt|Bekijken)\b/i', strip_tags($now['html']));
    }
}
echo $failed ? implode("\n", $failed) . "\n" : count($nl) . " kinds of email, $dutch in Dutch\n";
exit($failed || $dutch < 40 ? 1 : 0);
