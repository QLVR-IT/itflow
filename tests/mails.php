<?php
// Every email ITFlow can send, made by its own previews, as JSON
require __DIR__ . '/boot.php';
$mails = [];
foreach (array_keys(emailPreviewCatalog()) as $key) {
    $preview = emailPreview($key);
    $mails[$key] = ['error' => $preview['error'], 'mails' => array_map(fn($m) => ['to' => $m['to'], 'subject' => $m['subject'], 'html' => $m['body'] ?? $m['html'] ?? ''], $preview['emails'])];
}
echo json_encode($mails, JSON_INVALID_UTF8_SUBSTITUTE);
