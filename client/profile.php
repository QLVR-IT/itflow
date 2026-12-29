<?php
/*
 * Client Portal
 * Your account - who the contact is to us, their phone numbers, the emails
 * they get from us, and how they sign in: their password, two-step sign-in
 * with an authenticator app, the browsers it remembers, and their phone PIN.
 * Their recent sign-ins, with the rest on activity.php.
 *
 * ?mfa=setup opens setting up two-step sign-in. When an admin requires it
 * (Admin > Client Portal) a contact signing in with a password is kept here
 * until it is on (includes/check_login.php).
 *
 * SCOPING: everything is the session contact's own - no id is read from the
 * request. The forms post to post.php.
 */

// intl-tel-input for the phone numbers - see includes/header.php
$portal_load_phone_inputs = true;

header("Content-Security-Policy: default-src 'self'");

require_once 'includes/inc_all.php';

$me = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contact_name, contact_title, contact_department, contact_email, contact_extension,
        contact_mobile, contact_mobile_country_code, contact_phone, contact_phone_country_code, contact_pin, contact_billing, contact_technical, contact_primary,
        contact_ticket_emails, contact_company_ticket_emails, " . contactUnsubscribeColumns() . "
    FROM contacts
    WHERE contact_id = $session_contact_id AND contact_client_id = $session_client_id
    LIMIT 1"));

$password_account = $session_auth_method === 'local';
$microsoft_account = $session_auth_method === 'azure';
$mfa_required = intval($config_client_portal_require_mfa) === 1;
$mfa_setup = $password_account && !$session_mfa_on && (($_GET['mfa'] ?? '') === 'setup' || $portal_mfa_setup_needed) && !portalViewingAs();
$remembered = $session_mfa_on ? portalRememberedBrowsers($session_user_id) : 0;
// Passkeys, once the database has them (functions/passkey.php)
$passkeys_ready = $password_account && passkeysReady();
$passkeys_on = $passkeys_ready && passkeysOn();
$my_passkeys = $passkeys_ready ? passkeyList($session_user_id) : [];
$sees_company = $session_contact_primary || $session_contact_is_technical_contact; // they see every ticket at their company

// Setting up two-step sign-in: one secret, kept until a code from it is checked
$mfa_secret = '';
$mfa_qr = '';
if ($mfa_setup && !portalViewingAs()) {
    if (empty($_SESSION['portal_mfa_secret'])) {
        $_SESSION['portal_mfa_secret'] = generateTotpSecret();
    }
    $mfa_secret = $_SESSION['portal_mfa_secret'];
    $mfa_qr = portalMfaQrSvg($mfa_secret, $me['contact_email'] ?? '');
}

$roles = portalContactRoles($me ?: []);
// Where they work - each site, with its address
$location = '';
$sql_locations = mysqli_query($mysqli, "SELECT location_name, location_address, location_city, location_state, location_zip, location_country
    FROM contact_locations JOIN locations USING (location_id)
    WHERE contact_id = $session_contact_id AND location_client_id = $session_client_id AND location_archived_at IS NULL
    ORDER BY location_primary DESC, location_name ASC");
while ($row = mysqli_fetch_assoc($sql_locations)) {
    $location .= '<div>' . escapeHtml($row['location_name']);
    $address = formatAddress($row['location_address'], $row['location_city'], $row['location_state'], $row['location_zip'], $row['location_country']);
    if (trim(strip_tags((string) $address)) !== '') {
        $location .= '<div class="small text-body-secondary">' . nl2br(escapeHtml($address)) . '</div>';
    }
    $location .= '</div>';
}

$facts = [
    'Naam' => escapeHtml($me['contact_name'] ?? ''),
    'E-mail' => escapeHtml($me['contact_email'] ?? '') . ($password_account || $microsoft_account ? '<div class="small text-body-secondary">U logt hiermee in</div>' : ''),
];
if (trim((string) ($me['contact_title'] ?? '')) !== '') {
    $facts['Functie'] = escapeHtml($me['contact_title']);
}
if (trim((string) ($me['contact_department'] ?? '')) !== '') {
    $facts['Afdeling'] = escapeHtml($me['contact_department']);
}
$facts['Bedrijf'] = escapeHtml($session_client_name);
if ($location !== '') {
    $facts['Werkt bij'] = '<div class="d-flex flex-column gap-2">' . $location . '</div>';
}
$facts['Rollen'] = $roles
    ? '<span class="itflow-portal-roles">' . implode('', array_map(function ($role) { return '<span>' . escapeHtml($role) . '</span>'; }, $roles)) . '</span>'
    : '<span class="text-body-secondary">Geen - u ziet uw eigen tickets</span>';

$sql_logins = mysqli_query($mysqli, "SELECT log_created_at, log_ip, log_user_agent FROM logs
    WHERE log_type = 'Client Login' AND log_action = 'Success' AND log_user_id = $session_user_id AND log_client_id = $session_client_id AND $session_user_id > 0
    ORDER BY log_id DESC LIMIT 5");

$phone_input = ($me['contact_phone'] ?? '') !== '' ? formatPhoneNumber($me['contact_phone'], $me['contact_phone_country_code'], false) : '';
$mobile_input = ($me['contact_mobile'] ?? '') !== '' ? formatPhoneNumber($me['contact_mobile'], $me['contact_mobile_country_code'], false) : '';
$ticket_pref = isset(PORTAL_TICKET_EMAILS[$me['contact_ticket_emails'] ?? '']) ? $me['contact_ticket_emails'] : 'all';
$company_pref = isset(PORTAL_COMPANY_TICKET_EMAILS[$me['contact_company_ticket_emails'] ?? '']) ? $me['contact_company_ticket_emails'] : 'none';
$csrf = escapeHtml($_SESSION['csrf_token']);
?>

<div class="itflow-portal-page-head">
    <div class="d-flex align-items-center gap-3 min-w-0">
        <?= portalAvatarHtml((string) ($me['contact_name'] ?? ''), $session_contact_photo ? "/uploads/clients/$session_client_id/$session_contact_photo" : '', 'lg') ?>
        <div class="min-w-0">
            <h1>Uw account</h1>
            <p>Uw gegevens, de mails die u van ons krijgt en hoe u inlogt</p>
        </div>
    </div>
</div>

<?php if ($portal_mfa_setup_needed) { ?>
    <div class="alert alert-warning d-flex gap-2 align-items-start">
        <i class="fas fa-shield-alt mt-1"></i>
        <div><strong><?= escapeHtml($session_company_name) ?> vraagt iedereen om in twee stappen in te loggen.</strong> Stel het hieronder in om verder te gaan - het duurt een minuut met een authenticator-app op uw telefoon.</div>
    </div>
<?php } ?>

<div class="row g-4">
    <div class="col-lg-7">

        <section class="itflow-portal-panel mb-4">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-id-card"></i>Uw gegevens</h2>
                <a href="<?= escapeHtml(portalAskUrl('Verzoek om mijn gegevens aan te passen')) ?>">Vraag ons om ze te wijzigen</a>
            </div>
            <div class="itflow-portal-panel-body">
                <dl class="itflow-portal-facts mb-0">
                    <?php foreach ($facts as $label => $value) { ?>
                        <div><dt><?= $label ?></dt><dd><?= $value ?></dd></div>
                    <?php } ?>
                </dl>
            </div>
        </section>

        <form class="itflow-portal-panel mb-4" action="post.php" method="post" autocomplete="off" data-portal-once>
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-phone"></i>Uw telefoonnummers</h2>
            </div>
            <div class="itflow-portal-panel-body">
                <p class="small text-body-secondary">Zodat wij u snel kunnen bereiken over een ticket. Maak een veld leeg om het nummer te verwijderen.</p>
                <div class="row">
                    <div class="col-sm-8 mb-3">
                        <label class="form-label" for="contactPhone">Telefoon</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-phone"></i></span>
                            <input type="hidden" name="phone_country_code" value="<?= escapeHtml($me['contact_phone_country_code'] ?? '') ?>">
                            <input type="tel" class="form-control" id="contactPhone" name="phone" maxlength="200" value="<?= escapeHtml($phone_input) ?>" data-itflow-phone="phone_country_code">
                        </div>
                    </div>
                    <div class="col-sm-4 mb-3">
                        <label class="form-label" for="contactExtension">Toestel</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-hashtag"></i></span>
                            <input type="text" class="form-control" id="contactExtension" name="extension" inputmode="numeric" maxlength="20" value="<?= escapeHtml($me['contact_extension'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="contactMobile">Mobiel</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-fw fa-mobile-alt"></i></span>
                        <input type="hidden" name="mobile_country_code" value="<?= escapeHtml($me['contact_mobile_country_code'] ?? '') ?>">
                        <input type="tel" class="form-control" id="contactMobile" name="mobile" maxlength="200" value="<?= escapeHtml($mobile_input) ?>" data-itflow-phone="mobile_country_code">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" name="set_contact_phone"><i class="fas fa-check me-2"></i>Nummers opslaan</button>
            </div>
        </form>

        <form class="itflow-portal-panel mb-4" action="post.php" method="post" autocomplete="off" data-portal-once id="emails">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-envelope"></i>Mails van ons</h2>
            </div>
            <div class="itflow-portal-panel-body">
                <fieldset class="mb-3">
                    <legend class="form-label fs-6 fw-semibold">Over uw tickets</legend>
                    <?php foreach (PORTAL_TICKET_EMAILS as $key => $option) { ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="radio" name="ticket_emails" id="ticketEmails-<?= $key ?>" value="<?= $key ?>"<?= $ticket_pref === $key ? ' checked' : '' ?>>
                            <label class="form-check-label" for="ticketEmails-<?= $key ?>"><?= escapeHtml($option['label']) ?> <span class="d-block small text-body-secondary"><?= escapeHtml($option['text']) ?></span></label>
                        </div>
                    <?php } ?>
                </fieldset>
                <?php if ($sees_company) { ?>
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 fw-semibold">Over andere tickets van <?= escapeHtml($session_client_name) ?></legend>
                        <?php foreach (PORTAL_COMPANY_TICKET_EMAILS as $key => $option) { ?>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="company_ticket_emails" id="companyEmails-<?= $key ?>" value="<?= $key ?>"<?= $company_pref === $key ? ' checked' : '' ?>>
                                <label class="form-check-label" for="companyEmails-<?= $key ?>"><?= escapeHtml($option['label']) ?> <span class="d-block small text-body-secondary"><?= escapeHtml($option['text']) ?></span></label>
                            </div>
                        <?php } ?>
                    </fieldset>
                <?php } ?>
                <?php if (contactUnsubscribeReady() && trim((string) ($me['contact_email'] ?? '')) !== '') { ?>
                    <!-- Bulk email - left by the link in one, here, or by us (functions/contact_unsubscribe.php) -->
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6 fw-semibold">Nieuws van ons</legend>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="bulk_email" id="bulkEmail" value="1"<?= contactUnsubscribed($me) === null ? ' checked' : '' ?>>
                            <label class="form-check-label" for="bulkEmail">De mails die wij aan al onze klanten sturen <span class="d-block small text-body-secondary">Berichten en nieuws - sluitingsdagen, wijzigingen in onze dienstverlening. In elke mail staat een link om u af te melden.</span></label>
                        </div>
                    </fieldset>
                <?php } ?>
                <?php if ($session_contact_is_billing_contact || $session_contact_primary) { ?>
                    <p class="small text-body-secondary">Facturen, offertes, betaalbewijzen en overzichten gaan naar de factuurcontacten van <?= escapeHtml($session_client_name) ?> - laat het ons weten als ze ergens anders heen moeten.</p>
                <?php } ?>
                <button type="submit" class="btn btn-primary" name="portal_email_prefs"><i class="fas fa-check me-2"></i>Opslaan</button>
            </div>
        </form>

        <?php
        // Texts from us - once texting is set up (functions/sms.php)
        $my_texts = smsContactTextState(intval($session_contact_id));
        if ($my_texts['ready']) {
            $texting_number = smsNumberText(smsProvider()['sms_provider_number']); ?>
            <form class="itflow-portal-panel mb-4" action="post.php" method="post" autocomplete="off" data-portal-once id="texts">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div class="itflow-portal-panel-head">
                    <h2><i class="fas fa-sms"></i>Sms'jes van ons</h2>
                </div>
                <div class="itflow-portal-panel-body">
                    <?php if ($my_texts['number'] === '') { ?>
                        <p class="small text-body-secondary mb-0">Voeg hierboven uw mobiele nummer toe om sms'jes over uw tickets, bezoeken en facturen te kunnen ontvangen.</p>
                    <?php } else { ?>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" name="sms_opt_in" value="1" id="portalSmsOptIn" <?= $my_texts['on'] && !$my_texts['stopped'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="portalSmsOptIn">Stuur mij sms'jes over mijn tickets, bezoeken en facturen</label>
                        </div>
                        <p class="small text-body-secondary">Naar <?= escapeHtml(smsNumberText($my_texts['number'])) ?>, vanaf <?= escapeHtml($texting_number) ?>. Beantwoord een sms over een ticket om iets toe te voegen. Antwoord STOP om geen sms'jes meer te krijgen. Er kunnen kosten in rekening worden gebracht.</p>
                        <?php if ($my_texts['stopped']) { ?>
                            <p class="small text-warning-emphasis">U heeft STOP geantwoord, dus wij sturen geen sms'jes. Zet dit aan om ze weer te krijgen.</p>
                        <?php } ?>
                        <button type="submit" class="btn btn-primary" name="portal_sms_prefs"><i class="fas fa-check me-2"></i>Opslaan</button>
                    <?php } ?>
                </div>
            </form>
        <?php } ?>

    </div>
    <div class="col-lg-5">

        <section class="itflow-portal-panel mb-4" id="security">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-shield-alt"></i>Inloggen</h2>
            </div>

            <?php if ($microsoft_account) { ?>
                <div class="itflow-portal-panel-body">
                    <p class="mb-0">U logt in met uw <?= escapeHtml(identityProviderContactsWording(stripslashes($session_contact_email))) ?>-account - dat regelt uw wachtwoord en de inlogcontrole.</p>
                </div>
            <?php } elseif (!$password_account) { ?>
                <div class="itflow-portal-panel-body">
                    <p class="mb-0 text-body-secondary">Dit contact kan niet inloggen in het klantportaal.</p>
                </div>
            <?php } else { ?>

                <ul class="itflow-portal-list">
                    <li class="itflow-portal-ticket">
                        <?= portalTile('fa-key') ?>
                        <span class="itflow-portal-ticket-main">
                            <span class="itflow-portal-ticket-subject d-block">Wachtwoord</span>
                            <span class="itflow-portal-ticket-meta"><span>Minimaal <?= USER_PASSWORD_MIN ?> tekens</span></span>
                        </span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#passwordForm" aria-expanded="false" aria-controls="passwordForm">Wijzigen</button>
                    </li>
                </ul>
                <form class="collapse itflow-portal-panel-body border-top" id="passwordForm" action="post.php" method="post" autocomplete="off" data-portal-once>
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="text" class="d-none" name="username" value="<?= escapeHtml($me['contact_email'] ?? '') ?>" autocomplete="username" aria-hidden="true" tabindex="-1">
                    <div class="mb-3">
                        <label class="form-label" for="currentPassword">Uw huidige wachtwoord</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-lock"></i></span>
                            <input type="password" class="form-control" id="currentPassword" name="current_password" autocomplete="current-password" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="newPassword">Nieuw wachtwoord</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-lock"></i></span>
                            <input type="password" class="form-control" id="newPassword" name="new_password" minlength="<?= USER_PASSWORD_MIN ?>" autocomplete="new-password" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="confirmPassword">Nogmaals hetzelfde</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-check-double"></i></span>
                            <input type="password" class="form-control" id="confirmPassword" name="confirm_password" minlength="<?= USER_PASSWORD_MIN ?>" autocomplete="new-password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" name="portal_password_change"><i class="fas fa-check me-2"></i>Wachtwoord wijzigen</button>
                </form>

                <ul class="itflow-portal-list border-top">
                    <li class="itflow-portal-ticket">
                        <?= portalTile('fa-mobile-alt') ?>
                        <span class="itflow-portal-ticket-main">
                            <span class="itflow-portal-ticket-subject d-block">Inloggen in twee stappen
                                <span class="itflow-portal-state <?= $session_mfa_on ? 'itflow-portal-state-resolved' : 'itflow-portal-state-hold' ?> ms-1"><i class="fas fa-fw fa-<?= $session_mfa_on ? 'check' : 'minus' ?>"></i><?= $session_mfa_on ? 'Aan' : 'Uit' ?></span>
                            </span>
                            <span class="itflow-portal-ticket-meta"><span><?= $session_mfa_on ? 'Bij het inloggen wordt een code uit uw authenticator-app gevraagd' : 'Een code uit een app op uw telefoon, naast uw wachtwoord' ?></span></span>
                        </span>
                        <?php if (!$session_mfa_on && !$mfa_setup) { ?>
                            <a class="btn btn-sm btn-primary text-nowrap" href="profile.php?mfa=setup#security">Aanzetten</a>
                        <?php } elseif ($session_mfa_on && !$mfa_required) { ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" data-bs-toggle="collapse" data-bs-target="#mfaOffForm" aria-expanded="false" aria-controls="mfaOffForm">Uitzetten</button>
                        <?php } ?>
                    </li>
                </ul>

                <?php if ($mfa_setup) { ?>
                    <form class="itflow-portal-panel-body border-top" action="post.php" method="post" autocomplete="off" data-portal-once>
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <ol class="small ps-3 mb-3">
                            <li>Open een authenticator-app op uw telefoon - Microsoft of Google Authenticator, 1Password, Authy, Bitwarden - en voeg een account toe.</li>
                            <li>Scan deze code<?= $mfa_qr ? '' : ' - of typ de sleutel in, omdat de code hier niet getoond kan worden' ?>:</li>
                        </ol>
                        <div class="text-center mb-3">
                            <?php if ($mfa_qr) { ?>
                                <div class="itflow-mfa-qr-box"><?= $mfa_qr ?></div>
                            <?php } ?>
                            <div class="small text-body-secondary mt-2">Lukt scannen niet? Typ deze sleutel in:</div>
                            <div class="font-monospace fw-semibold user-select-all"><?= escapeHtml(trim(chunk_split($mfa_secret, 4, ' '))) ?></div>
                        </div>
                        <ol class="small ps-3 mb-2" start="3">
                            <li>Vul de 6-cijferige code in die de app toont:</li>
                        </ol>
                        <?= otpCodeInput('verify_code', ['class' => 'mb-3', 'submit' => true, 'autofocus' => true]) ?>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary" name="portal_mfa_enable"><i class="fas fa-check me-2"></i>Aanzetten</button>
                            <?php if (!$portal_mfa_setup_needed) { ?>
                                <a class="btn btn-light" href="profile.php">Niet nu</a>
                            <?php } ?>
                        </div>
                    </form>
                <?php } ?>

                <?php if ($session_mfa_on && !$mfa_required) { ?>
                    <form class="collapse itflow-portal-panel-body border-top" id="mfaOffForm" action="post.php" method="post" autocomplete="off" data-portal-once>
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <p class="small text-body-secondary">Bij het inloggen wordt dan alleen uw wachtwoord gevraagd.</p>
                        <div class="mb-3">
                            <label class="form-label" for="mfaOffPassword">Uw huidige wachtwoord</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-fw fa-lock"></i></span>
                                <input type="password" class="form-control" id="mfaOffPassword" name="current_password" autocomplete="current-password" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-outline-danger" name="portal_mfa_disable"><i class="fas fa-times me-2"></i>Inloggen in twee stappen uitzetten</button>
                    </form>
                <?php } elseif ($session_mfa_on) { ?>
                    <div class="itflow-portal-panel-body border-top small text-body-secondary py-2"><?= escapeHtml($session_company_name) ?> vraagt iedereen om dit te gebruiken, dus het blijft aan. Telefoon kwijt? Vraag ons om het te herstellen.</div>
                <?php } ?>

                <?php if ($passkeys_ready && ($passkeys_on || $my_passkeys)) { ?>
                    <!-- Passkeys - signing in without the password (js/passkey.js) -->
                    <ul class="itflow-portal-list border-top">
                        <li class="itflow-portal-ticket">
                            <?= portalTile('fa-fingerprint') ?>
                            <span class="itflow-portal-ticket-main">
                                <span class="itflow-portal-ticket-subject d-block">Passkeys</span>
                                <span class="itflow-portal-ticket-meta"><span><?= $my_passkeys ? 'Log in met uw vingerafdruk, gezicht of pincode - zonder wachtwoord' : 'Log in met uw vingerafdruk, gezicht of pincode in plaats van uw wachtwoord' ?></span></span>
                            </span>
                            <?php if ($passkeys_on && !portalViewingAs()) { ?>
                                <button type="button" class="btn btn-sm btn-primary text-nowrap" data-bs-toggle="collapse" data-bs-target="#passkeyForm" aria-expanded="false" aria-controls="passkeyForm">Toevoegen</button>
                            <?php } ?>
                        </li>
                        <?php foreach ($my_passkeys as $passkey) { ?>
                            <li class="itflow-portal-ticket">
                                <span class="itflow-portal-ticket-main ps-1">
                                    <span class="itflow-portal-ticket-subject d-block text-truncate"><i class="fas fa-fw fa-key text-body-secondary me-1"></i><?= escapeHtml($passkey['passkey_name']) ?></span>
                                    <span class="itflow-portal-ticket-meta"><span><?= passkeyMetaHtml($passkey, false) ?></span></span>
                                </span>
                                <?php if (!portalViewingAs()) { ?>
                                    <a class="btn btn-sm btn-outline-secondary text-nowrap confirm-link" data-confirm-title="Deze passkey verwijderen?" href="post.php?portal_passkey_remove=<?= intval($passkey['passkey_id']) ?>&csrf_token=<?= $csrf ?>">Verwijderen</a>
                                <?php } ?>
                            </li>
                        <?php } ?>
                    </ul>
                    <?php if ($passkeys_on && !portalViewingAs()) { ?>
                        <form class="collapse itflow-portal-panel-body border-top" id="passkeyForm" action="post.php" method="post" autocomplete="off" data-passkey-add data-options-url="post.php" data-csrf="<?= $csrf ?>">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="portal_passkey_add" value="1">
                            <input type="hidden" name="passkey_client_data" value="">
                            <input type="hidden" name="passkey_attestation" value="">
                            <input type="hidden" name="passkey_transports" value="">
                            <input type="hidden" name="passkey_prf" value="">
                            <p class="small text-body-secondary">Uw browser vraagt waar de passkey moet worden bewaard - dit apparaat, uw telefoon, een beveiligingssleutel of uw wachtwoordbeheerder - en om uw vingerafdruk, gezicht of pincode.</p>
                            <div data-passkey-message></div>
                            <div class="mb-3">
                                <label class="form-label" for="passkeyName">Naam</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-fw fa-tag"></i></span>
                                    <input type="text" class="form-control" id="passkeyName" name="passkey_name" maxlength="<?= PASSKEY_NAME_MAX ?>" placeholder="<?= escapeHtml(passkeyDefaultName($_SERVER['HTTP_USER_AGENT'] ?? '')) ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="passkeyPassword">Uw huidige wachtwoord</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-fw fa-lock"></i></span>
                                    <input type="password" class="form-control" id="passkeyPassword" name="current_password" autocomplete="current-password" required>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-fingerprint me-2"></i>Passkey toevoegen</button>
                        </form>
                    <?php } ?>
                <?php } ?>

                <?php if ($session_mfa_on && $remembered) { ?>
                    <form class="itflow-portal-panel-body border-top d-flex align-items-center justify-content-between gap-2" action="post.php" method="post" data-portal-once>
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <span class="small text-body-secondary"><?= $remembered ?> <?= $remembered === 1 ? 'browser slaat' : 'browsers slaan' ?> de code <?= intval($config_login_remember_me_expire) ?> <?= intval($config_login_remember_me_expire) === 1 ? 'dag' : 'dagen' ?> over na het inloggen</span>
                        <button type="submit" class="btn btn-sm btn-outline-secondary text-nowrap" name="portal_forget_browsers">Vergeten</button>
                    </form>
                <?php } ?>

            <?php } ?>
        </section>

        <section class="itflow-portal-panel mb-4">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-hashtag"></i>Telefonische pincode</h2>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#pinForm" aria-expanded="false" aria-controls="pinForm"><?= empty($me['contact_pin']) ? 'Ingesteld' : 'Wijzigen' ?></button>
            </div>
            <div class="itflow-portal-panel-body">
                <p class="small text-body-secondary mb-0">Als u belt, vragen wij hiernaar om zeker te weten dat u het bent. <?= empty($me['contact_pin']) ? 'U heeft er nog geen ingesteld.' : 'Uw pincode is <span class="font-monospace fw-semibold">' . escapeHtml($me['contact_pin']) . '</span>.' ?></p>
            </div>
            <form class="collapse itflow-portal-panel-body border-top" id="pinForm" action="post.php" method="post" autocomplete="off" data-portal-once>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <?php if ($password_account) { ?>
                    <div class="mb-3">
                        <label class="form-label" for="pinCurrentPassword">Uw huidige wachtwoord</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-lock"></i></span>
                            <input type="password" class="form-control" id="pinCurrentPassword" name="current_password" autocomplete="current-password" required>
                        </div>
                    </div>
                <?php } ?>
                <div class="mb-3">
                    <label class="form-label" for="contactPin"><?= empty($me['contact_pin']) ? 'Nieuwe pincode' : 'Vervangen door' ?></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-fw fa-hashtag"></i></span>
                        <input type="text" class="form-control" id="contactPin" name="pin" minlength="4" maxlength="255" placeholder="Minimaal 4 tekens" autocomplete="off" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" name="set_contact_pin"><i class="fas fa-check me-2"></i>Pincode opslaan</button>
            </form>
        </section>

        <section class="itflow-portal-panel mb-4">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-history"></i>Recent ingelogd</h2>
                <a href="activity.php">Al uw activiteit</a>
            </div>
            <?php if (!mysqli_num_rows($sql_logins)) { ?>
                <div class="itflow-portal-panel-body small text-body-secondary">Nog niet ingelogd.</div>
            <?php } else { ?>
                <ul class="itflow-portal-list">
                    <?php while ($row = mysqli_fetch_assoc($sql_logins)) { ?>
                        <li class="itflow-portal-ticket">
                            <span class="itflow-portal-ticket-main">
                                <span class="d-block"><?= portalDateTime($row['log_created_at']) ?></span>
                                <span class="itflow-portal-ticket-meta"><span><?= userDeviceHtml($row['log_user_agent']) ?></span><span class="font-monospace"><?= escapeHtml($row['log_ip']) ?></span></span>
                            </span>
                        </li>
                    <?php } ?>
                </ul>
                <div class="itflow-portal-panel-body border-top small text-body-secondary py-2">Herkent u een locatie niet? Wijzig uw wachtwoord en laat het ons weten.</div>
            <?php } ?>
        </section>

    </div>
</div>

<?php
if ($passkeys_on) { ?>
    <script src="<?= staticFileUrl('/js/passkey.js') ?>"></script>
<?php }

require_once 'includes/footer.php';
