<?php

/*
 * The guest side of a shared link (functions/share.php, js/guest_share.js) -
 * JSON in, JSON out, POST only. Every call carries the link's id and its
 * secret (key - and ek for a link made before 2.9.0), so it needs nothing
 * else to prove who may ask.
 *
 *   open        what the link is and what it needs - uses nothing up
 *   passphrase  check the passphrase
 *   send_code   email a 6-digit code to the recipient
 *   code        check the code
 *   reveal      the login, note or document - this uses a view
 *   totp        the current 2FA code, for the browser that revealed it
 *   destroy     end the link, for the browser that revealed it
 *   submit      a request answered - the login they send us
 *
 * Files, and IT documentation, come down through guest_download_file.php. What this browser has
 * passed (passphrase, code) and opened is kept in its session, for
 * SHARE_GRACE_MINUTES - opening again in that time uses no view.
 */

require_once "../config.php";
require_once "../includes/inc_set_timezone.php";
require_once "../functions.php";
require_once "../includes/load_global_settings.php";
require_once "../includes/session_init.php";
require_once "../libs/totp/totp.php";

header('Content-Type: application/json');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

// IT documentation switched off (Admin > Settings > Modules) - what was shared is its, and doesn't open while it is off
if (!moduleOn('itdoc')) {
    exit(json_encode(['state' => 'gone', 'reason' => 'Dit is niet beschikbaar.']));
}

// logAudit() reads these - guest rows record where the request came from
$session_ip = escapeSql(getIP());
$session_user_agent = escapeSql($_SERVER['HTTP_USER_AGENT'] ?? '');
$session_user_id = 0;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['error' => 'Dat kan niet.']));
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$action = (string) ($input['action'] ?? '');
$item_id = intval($input['id'] ?? 0);
$secret = (string) ($input['key'] ?? '');
$legacy_ek = (string) ($input['ek'] ?? '');

/** Stop, with the reason the link no longer works. */
function shareGuestGone($reason) {
    exit(json_encode(['state' => 'gone', 'reason' => $reason]));
}

/** Why a link in this state no longer works, in words for the person holding it. */
function shareGuestReason($row, $state) {
    $reasons = [
        'expired' => 'De link verliep op ' . date('d-m-Y H:i', strtotime((string) $row['item_expire_at'])) . '.',
        'used' => intval($row['item_view_limit']) === 1 ? 'De link kon één keer worden geopend, en dat is gebeurd.' : 'Het maximale aantal keren openen is bereikt.',
        'revoked' => 'De link is uitgezet.',
        'locked' => 'De link is vergrendeld na te veel verkeerde pogingen.',
        'destroyed' => 'De link is na het openen vernietigd.',
        'received' => 'De link is al gebruikt om het gevraagde te versturen.',
        'saved' => 'De link is al gebruikt om het gevraagde te versturen.',
        'discarded' => 'De link is uitgezet.',
    ];
    return $reasons[$state] ?? 'De link is misschien verlopen, opgebruikt of uitgezet.';
}

/** "j***@example.com" - enough to know which address, not enough to harvest it. */
function shareGuestMaskEmail($email) {
    [$user, $domain] = array_pad(explode('@', (string) $email, 2), 2, '');
    return mb_substr($user, 0, 1) . str_repeat('*', max(3, min(8, mb_strlen($user) - 1))) . '@' . $domain;
}

/** "Works until Oct 17 at 9:00 AM. Opens once." */
function shareGuestLimits($row) {
    $limit = intval($row['item_view_limit']);
    $left = $limit - intval($row['item_views']);
    $text = 'Werkt tot ' . date('d-m-Y H:i', strtotime((string) $row['item_expire_at'])) . '. ';
    if ($row['item_type'] === 'Request') {
        return $text . 'U kunt de link één keer gebruiken.';
    }
    if (!$limit) {
        return $text . 'Tot die tijd kunt u de link onbeperkt openen.';
    }
    if ($limit === 1) {
        return $text . 'De link kan één keer worden geopend.';
    }
    return $text . "Openen kan nog $left " . ($left === 1 ? 'keer' : 'keer') . '.';
}

/** What the person sees after it opens - whether it will open again. */
function shareGuestAfter($row, $again) {
    $row = shareRow($row['item_id']) ?: $row;
    $limit = intval($row['item_view_limit']);
    $left = $limit - intval($row['item_views']);
    $grace = SHARE_GRACE_MINUTES;
    if ($limit && $left <= 0) {
        return "Dit was de laatste keer dat deze link opent - kopieer nu wat u nodig heeft. Op dit apparaat kunt u er nog $grace minuten bij.";
    }
    if ($limit) {
        return "Openen kan nog $left " . ($left === 1 ? 'keer' : 'keer') . ' voor ' . date('d-m-Y H:i', strtotime((string) $row['item_expire_at'])) . '.';
    }
    return 'De link blijft werken tot ' . date('d-m-Y H:i', strtotime((string) $row['item_expire_at'])) . '.';
}

/** Log it against the link, with this request's address - and tell whoever made it, when there is something to tell. */
function shareGuestRecord($row, $action, $description, $notify_title = '', $notify_details = '') {
    logAudit('Share', $action, escapeSql($description), intval($row['item_client_id']), intval($row['item_id']));
    if ($notify_title !== '') {
        // A login sent back is waiting on someone - that one is emailed too
        shareNotifyCreator($row, $notify_title, $notify_details . ' - ' . $row['client_name'], $action === 'Receive', $action === 'Lock');
    }
}

/** Who opened it, as far as we know - the recipient when they proved it with the emailed code. */
function shareGuestWho($row) {
    if (shareProtection($row) === 'code' && shareVerified($row)) {
        return ' by ' . $row['item_recipient'] . ' (emailed code)';
    }
    if (shareProtection($row) === 'passphrase') {
        return ' with the passphrase';
    }
    return '';
}

/** The link's details for the page, before anything is revealed. */
function shareGuestOpen($row) {
    $company = shareCompany();
    $verified = shareVerified($row);
    $type = $row['item_type'];
    $from = trim((string) $row['creator_name']) !== '' ? $row['creator_name'] . ' at ' . $company['name'] : $company['name'];
    $what = ['Credential' => 'inloggegevens', 'Note' => 'een beveiligde notitie', 'Document' => 'een document', 'File' => 'een bestand', 'Export' => 'uw IT-documentatie'][$type] ?? 'something';

    $response = [
        'state' => 'ready',
        'type' => $type,
        'protect' => shareProtection($row),
        'verified' => $verified,
        'title' => $verified ? shareName($row) : 'Iets van ' . $company['name'],
        'intro' => $type === 'Request' ? "$from vraagt u om inloggegevens te sturen." : "$from heeft u $what gestuurd.",
    ];
    if ($response['protect'] === 'code') {
        $response['masked_email'] = shareGuestMaskEmail($row['item_recipient']);
    }
    if (!$verified) {
        return $response;
    }

    $again = shareOpenedHere($row);
    $response['note'] = (string) $row['item_note'];
    $response['limits'] = $again ? 'U heeft dit net op dit apparaat geopend - opnieuw openen telt niet mee.' : shareGuestLimits($row);
    if ($type === 'Request') {
        $response['title'] = 'Stuur ons: ' . shareName($row);
        $response['intro'] = "$from vraagt u om deze inloggegevens. Vul in wat u heeft - het wordt versleuteld en gaat direct naar hen, nooit per mail.";
    } elseif (!$again && intval($row['item_view_limit']) === 1 && in_array($type, ['Credential', 'Note'], true)) {
        $response['hint'] = 'Dit wordt maar één keer getoond - zorg voor een veilige plek om het te bewaren, zoals uw wachtwoordbeheerder.';
    }
    if ($type === 'File') {
        global $mysqli;
        $file = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT file_name, file_size, file_ext FROM files WHERE file_id = " . intval($row['item_related_id']) . " AND file_client_id = " . intval($row['item_client_id']) . " LIMIT 1"));
        if (!$file) {
            shareGuestGone('Het gedeelde bestand is verwijderd.');
        }
        $response['file_name'] = $file['file_name'];
        $response['title'] = $file['file_name'];
        $response['intro'] = "$from heeft u een bestand gestuurd - " . formatBytes(intval($file['file_size'])) . '.';
    }
    if ($type === 'Export') {
        // The PDF made with the link, kept encrypted until it stops working
        global $secret;
        $size = shareExportSize($row['item_id']);
        $meta = shareUnseal($row['item_payload'], shareContentKey($secret));
        if (!$size || !$meta) {
            shareGuestGone('De gedeelde documentatie is er niet meer - vraag om een nieuwe link.');
        }
        $response['file_name'] = shareName($row);
        $response['title'] = 'IT-documentatie voor ' . $row['client_name'];
        $response['intro'] = "$from heeft u uw IT-documentatie gestuurd, als PDF - " . formatBytes($size) . ', gemaakt op ' . date('d-m-Y', strtotime((string) $row['item_created_at'])) . '.';
        if (!empty($meta['locked'])) {
            $response['hint'] = 'Er staan wachtwoorden in, dus de PDF vraagt bij het openen om een eigen wachtwoord - ' . (trim((string) $row['creator_name']) !== '' ? $row['creator_name'] : $company['name']) . ' geeft u dat op een andere manier.';
        }
    }
    return $response;
}

// Secrets no longer needed go first, then find the link
shareSweep();
$row = shareFind($item_id, $secret);
if (!$row) {
    shareGuestGone('De link klopt niet - controleer of u de hele link heeft, ook alles na de #.');
}
$state = shareState($row);
$again = shareOpenedHere($row);

// Still usable: open, or used up but opened on this device a moment ago
$usable = in_array($state, ['active', 'waiting'], true) || ($state === 'used' && $again);
if (!$usable && !in_array($action, ['totp'], true)) {
    shareGuestGone(shareGuestReason($row, $state));
}

if ($action === 'open') {
    exit(json_encode(shareGuestOpen($row)));
}

if ($action === 'passphrase') {
    if (shareProtection($row) !== 'passphrase') {
        exit(json_encode(shareGuestOpen($row)));
    }
    $passphrase = trim((string) ($input['passphrase'] ?? ''));
    if (!shareTakeAttempt($row['item_id'])) {
        shareGuestGone(shareGuestReason($row, 'locked'));
    }
    if ($passphrase !== '' && password_verify($passphrase, $row['item_passphrase'])) {
        mysqli_query($mysqli, "UPDATE shared_items SET item_failed_attempts = 0 WHERE item_id = " . intval($row['item_id']));
        shareSessionMark($row['item_id'], 'verified');
        shareGuestRecord($row, 'Verify', 'The passphrase was entered');
        exit(json_encode(shareGuestOpen(shareRow($row['item_id']))));
    }
    $attempts = intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT item_failed_attempts FROM shared_items WHERE item_id = " . intval($row['item_id'])))[0] ?? SHARE_ATTEMPTS);
    shareGuestRecord($row, 'Fail', 'A wrong passphrase was entered');
    if ($attempts >= SHARE_ATTEMPTS) {
        shareEnd($row['item_id'], 'Locked');
        shareGuestRecord($row, 'Lock', 'Locked after ' . SHARE_ATTEMPTS . ' wrong passphrases', 'Shared link locked', shareName($row) . ' locked after ' . SHARE_ATTEMPTS . ' wrong passphrases');
        shareGuestGone(shareGuestReason($row, 'locked'));
    }
    $left = SHARE_ATTEMPTS - $attempts;
    exit(json_encode(['error' => "Deze wachtzin klopt niet. Nog $left " . ($left === 1 ? 'poging' : 'pogingen') . ' voordat de link vergrendelt.']));
}

if ($action === 'send_code') {
    if (shareProtection($row) !== 'code') {
        exit(json_encode(shareGuestOpen($row)));
    }
    if ($row['item_code_sent_at'] && strtotime($row['item_code_sent_at']) > time() - SHARE_CODE_RESEND_SECONDS) {
        exit(json_encode(['error' => 'Er is net een code verstuurd - wacht een minuut voordat u een nieuwe aanvraagt.']));
    }
    if (!shareMailReady()) {
        exit(json_encode(['error' => 'De code kon niet worden verstuurd - vraag ' . shareCompany()['name'] . ' om een wachtzin.']));
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    mysqli_query($mysqli, "UPDATE shared_items SET item_code = '" . escapeSql(password_hash($code, PASSWORD_DEFAULT)) . "', item_code_sent_at = NOW() WHERE item_id = " . intval($row['item_id']));
    shareEmailCode($row, $code);
    shareGuestRecord($row, 'Code', 'A code was emailed to ' . $row['item_recipient']);
    exit(json_encode(['sent' => true]));
}

if ($action === 'code') {
    if (shareProtection($row) !== 'code') {
        exit(json_encode(shareGuestOpen($row)));
    }
    $code = preg_replace('/\D/', '', (string) ($input['code'] ?? ''));
    if (empty($row['item_code']) || !$row['item_code_sent_at'] || strtotime($row['item_code_sent_at']) < time() - SHARE_CODE_MINUTES * 60) {
        exit(json_encode(['error' => 'Deze code is verlopen - vraag een nieuwe aan.']));
    }
    if (!shareTakeAttempt($row['item_id'])) {
        shareGuestGone(shareGuestReason($row, 'locked'));
    }
    if (strlen($code) === 6 && password_verify($code, $row['item_code'])) {
        mysqli_query($mysqli, "UPDATE shared_items SET item_failed_attempts = 0, item_code = NULL WHERE item_id = " . intval($row['item_id']));
        shareSessionMark($row['item_id'], 'verified');
        shareGuestRecord($row, 'Verify', $row['item_recipient'] . ' entered the emailed code');
        exit(json_encode(shareGuestOpen(shareRow($row['item_id']))));
    }
    $attempts = intval(mysqli_fetch_row(mysqli_query($mysqli, "SELECT item_failed_attempts FROM shared_items WHERE item_id = " . intval($row['item_id'])))[0] ?? SHARE_ATTEMPTS);
    shareGuestRecord($row, 'Fail', 'A wrong code was entered');
    if ($attempts >= SHARE_ATTEMPTS) {
        shareEnd($row['item_id'], 'Locked');
        shareGuestRecord($row, 'Lock', 'Locked after ' . SHARE_ATTEMPTS . ' wrong codes', 'Shared link locked', shareName($row) . ' locked after ' . SHARE_ATTEMPTS . ' wrong codes');
        shareGuestGone(shareGuestReason($row, 'locked'));
    }
    $left = SHARE_ATTEMPTS - $attempts;
    exit(json_encode(['error' => "Deze code klopt niet. Nog $left " . ($left === 1 ? 'poging' : 'pogingen') . ' voordat de link vergrendelt.']));
}

// Everything below needs the passphrase or code passed, when the link has one
if (!shareVerified($row)) {
    exit(json_encode(shareGuestOpen($row)));
}

if ($action === 'reveal') {
    $type = $row['item_type'];
    if (!in_array($type, ['Credential', 'Note', 'Document'], true)) {
        exit(json_encode(['error' => 'Hier is niets te tonen.']));
    }

    // Read what it shows before using a view, so a link whose record has gone is not used up
    $key = shareContentKey($secret);
    $content = ['state' => 'shown', 'type' => $type];
    if ($type === 'Credential' && intval($row['item_version']) >= 2) {
        $data = shareUnseal($row['item_payload'], $key);
        if (!$data) {
            shareGuestGone(shareGuestReason($row, $state === 'active' ? 'revoked' : $state));
        }
        $content += ['name' => $data['name'], 'uri' => $data['uri'], 'username' => $data['username'], 'password' => $data['password'], 'has_otp' => $data['otp'] !== ''];
    } elseif ($type === 'Credential') {
        // A link made before 2.9.0 - the login under the ek in the link, the rest live. Its 2FA code
        // only while the key is not yet encrypted: a guest has no vault to decrypt it with
        $credential = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT credential_name, credential_uri, credential_otp_secret FROM credentials WHERE credential_id = " . intval($row['item_related_id']) . " AND credential_client_id = " . intval($row['item_client_id']) . " LIMIT 1"));
        $legacy = function ($stored) use ($legacy_ek) {
            $stored = (string) $stored;
            return $stored === '' || $legacy_ek === '' ? false : openssl_decrypt(substr($stored, 16), 'aes-128-cbc', $legacy_ek, 0, substr($stored, 0, 16));
        };
        $username = $legacy($row['item_encrypted_username']);
        $password = $legacy($row['item_encrypted_credential']);
        if (!$credential || $password === false || $username === false) {
            shareGuestGone('De gedeelde inloggegevens zijn er niet meer - vraag om een nieuwe link.');
        }
        $content += ['name' => $credential['credential_name'], 'uri' => $credential['credential_uri'], 'username' => $username, 'password' => $password, 'has_otp' => (string) credentialOtpSeed($credential['credential_otp_secret']) !== ''];
    } elseif ($type === 'Note') {
        $data = shareUnseal($row['item_payload'], $key);
        if (!$data) {
            shareGuestGone(shareGuestReason($row, $state === 'active' ? 'revoked' : $state));
        }
        $content += ['name' => shareName($row), 'text' => $data['text']];
    } else {
        $document = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT document_name, document_content FROM documents WHERE document_id = " . intval($row['item_related_id']) . " AND document_client_id = " . intval($row['item_client_id']) . " LIMIT 1"));
        if (!$document) {
            shareGuestGone('Het gedeelde document is verwijderd.');
        }
        $content += ['name' => $document['document_name'], 'html' => documentHtmlPurify($document['document_content'])];
    }

    if (!$again) {
        // The claim - racing requests cannot both win the last view
        if (!shareClaim($row['item_id'])) {
            shareGuestGone(shareGuestReason($row, 'used'));
        }
        shareSessionMark($row['item_id'], 'opened');
        $label = shareTypes()[$type]['label'];
        shareGuestRecord($row, 'Open', 'Opened' . shareGuestWho($row), 'Shared link opened', "$label " . shareName($row) . ' was opened' . shareGuestWho($row));
    }
    $content['after'] = shareGuestAfter($row, $again);
    exit(json_encode($content));
}

if ($action === 'totp') {
    // Only for the browser that revealed it, and only while the link has not been ended or expired
    if ($row['item_type'] !== 'Credential' || !$again || !in_array($state, ['active', 'used'], true)) {
        exit(json_encode(['error' => 'ended']));
    }
    if (intval($row['item_version']) >= 2) {
        $data = shareUnseal($row['item_payload'], shareContentKey($secret));
        $seed = $data['otp'] ?? '';
    } else {
        $seed = (string) credentialOtpSeed(mysqli_fetch_row(mysqli_query($mysqli, "SELECT credential_otp_secret FROM credentials WHERE credential_id = " . intval($row['item_related_id']) . " AND credential_client_id = " . intval($row['item_client_id']) . " LIMIT 1"))[0] ?? '');
    }
    if ($seed === '') {
        exit(json_encode(['error' => 'ended']));
    }
    exit(json_encode(['code' => TokenAuth6238::getTokenCode($seed), 'expires_in' => 30 - (time() % 30)]));
}

if ($action === 'destroy') {
    if (!$again) {
        exit(json_encode(['error' => 'Open het eerst.']));
    }
    if (shareEnd($row['item_id'], 'Destroyed')) {
        shareGuestRecord($row, 'Destroy', 'Destroyed by the person who opened it');
    }
    unset($_SESSION['itflow_shares'][intval($row['item_id'])]);
    exit(json_encode(['state' => 'destroyed']));
}

if ($action === 'submit') {
    if ($row['item_type'] !== 'Request' || $state !== 'waiting') {
        shareGuestGone(shareGuestReason($row, $state));
    }
    $fields = [
        'uri' => trim((string) ($input['uri'] ?? '')),
        'username' => trim((string) ($input['username'] ?? '')),
        'password' => (string) ($input['password'] ?? ''),
        'otp' => trim((string) ($input['otp'] ?? '')),
        'note' => trim((string) ($input['note'] ?? '')),
    ];
    $limits = ['uri' => 500, 'username' => 350, 'password' => 350, 'otp' => 200, 'note' => 2000];
    foreach ($limits as $field => $max) {
        if (mb_strlen($fields[$field]) > $max) {
            exit(json_encode(['error' => 'Een van de velden is te lang - houd elk veld korter.']));
        }
    }
    if ($fields['username'] === '' && $fields['password'] === '') {
        exit(json_encode(['error' => 'Vul de gebruikersnaam, het wachtwoord of beide in.']));
    }
    if ($fields['otp'] !== '' && credentialOtpSeed($fields['otp']) === false) {
        exit(json_encode(['error' => 'Deze 2FA-sleutel lijkt niet te kloppen - het is de sleutel bij "kan de code niet scannen". U mag het veld ook leeg laten.']));
    }
    if (!shareClaim($row['item_id'])) {
        shareGuestGone(shareGuestReason($row, 'used'));
    }
    $payload = shareSeal($fields, shareContentKey($secret));
    mysqli_query($mysqli, "UPDATE shared_items SET item_payload = '" . escapeSql($payload) . "', item_received_at = NOW() WHERE item_id = " . intval($row['item_id']));
    $row = shareRow($row['item_id']);
    shareGuestRecord($row, 'Receive', 'The credential was sent back', 'Credential sent back', shareName($row) . ' was sent back - save it to the credentials');
    exit(json_encode(['state' => 'sent']));
}

exit(json_encode(['error' => 'Dat kan niet met deze link.']));
