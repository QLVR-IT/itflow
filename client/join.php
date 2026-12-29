<?php
/*
 * Client Portal
 * Joining - from an invite (ours, or a colleague's in the portal) or the link
 * to finish signing up: ?invite=&token=. The person puts in their name, job
 * title, phone and a password - or, when an identity provider signs in their address,
 * chooses that instead; no password where their mail server checks it (IMAP) or a
 * provider is required for their domain - and is made a contact who can sign in
 * (portalInviteAccept(), functions/portal_invite.php). Then they sign in on
 * the usual page. A link that has run out, been used or cancelled says so,
 * and what to do instead.
 */

header("Content-Security-Policy: default-src 'self'; img-src 'self' data:");
header("X-Frame-Options: DENY");
header("Referrer-Policy: no-referrer");

require_once '../config.php';
require_once '../functions.php';
require_once '../includes/load_global_settings.php';

if (intval($config_client_portal_enable) !== 1 || !portalInvitesReady()) {
    redirect("/login.php");
}

require_once __DIR__ . "/../includes/session_init.php";
require_once "../includes/inc_set_timezone.php";

// Nobody is signed in here - the history notes where it came from
$session_ip = escapeSql(getIP());
$session_user_agent = escapeSql($_SERVER['HTTP_USER_AGENT'] ?? '');
$session_user_id = 0;

$company = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT company_name, company_logo FROM companies WHERE company_id = 1"));
$company_name = (string) ($company['company_name'] ?? '');
$methods = portalSignInMethods();

$invite_id = intval($_POST['invite'] ?? ($_GET['invite'] ?? 0));
$token = $_POST['token'] ?? ($_GET['token'] ?? '');
$token = is_string($token) ? $token : '';
$link = portalInviteByLink($invite_id, $token);
$invite = $link['row'];
$error = '';
$in = ['name' => '', 'title' => '', 'phone' => ''];

// Whether a password is chosen here - not where their mail server checks it, or a provider is required for them (functions/identity_provider.php)
$password_use = $invite ? identityProviderPasswordUse($invite['invite_email'], 2)['use'] : 'password';

if ($invite && $link['state'] === 'pending') {
    // Only an identity provider that signs in their address (functions/identity_provider.php)
    $methods = portalSignInMethods($invite['invite_email']);
    $who = portalInviteWho($invite['invite_email'], $invite['invite_client_id']);
    $in['name'] = trim((string) $invite['invite_name']) !== '' ? (string) $invite['invite_name'] : (string) ($who['name'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['portal_join'])) {
        $in = [
            'name' => (string) ($_POST['name'] ?? ''),
            'title' => (string) ($_POST['title'] ?? ''),
            'phone' => (string) ($_POST['phone'] ?? ''),
        ];
        $method = (string) ($_POST['method'] ?? 'local');
        $contact_id = portalInviteAccept($invite, $in + [
            'method' => $method,
            'password' => (string) ($_POST['new_password'] ?? ''),
            'confirm' => (string) ($_POST['confirm_password'] ?? ''),
        ], $error);
        if ($contact_id) {
            $first = strtok(trim(preg_replace('/\s+/', ' ', $in['name'])), ' ');
            $how = portalSignInHow($invite['invite_email'], isset($methods[$method]) ? $method : array_key_first($methods));
            $_SESSION['login_message'] = "Welkom, $first - uw account is klaar. " . ($how !== '' ? $how : 'Log in met ' . $invite['invite_email'] . ' en uw nieuwe wachtwoord.');
            $_SESSION['login_message_type'] = 'success';
            redirect("/login.php");
        }
        // Used in the meantime - say so rather than show the form again
        $link = portalInviteByLink($invite_id, $token);
        $invite = $link['row'];
    }
}

$signup = $invite && $invite['invite_kind'] === 'signup';
$by = $invite ? portalInviteBy($invite) : '';
$ask = $by !== '' ? "Vraag $by om de uitnodiging opnieuw te sturen." : 'Vraag het hoofdcontact van uw bedrijf of ons om u uit te nodigen.';
$notes = [
    'gone' => ["Deze link werkt niet", 'De link is misschien niet volledig gekopieerd, of vervangen door een nieuwere mail. Gebruik de link in de laatste mail.'],
    'expired' => ['Deze link is verlopen', $signup ? 'Links om de aanmelding af te ronden werken ' . PORTAL_SIGNUP_LINK_HOURS . ' uur - vraag een nieuwe aan.' : 'Uitnodigingen werken ' . PORTAL_INVITE_LINK_DAYS . " dagen. $ask"],
    'accepted' => ["U bent al aangemeld", $password_use === 'password'
        ? 'Log in met ' . ($invite['invite_email'] ?? 'uw e-mailadres') . '. Wachtwoord vergeten? Kies Wachtwoord vergeten op de inlogpagina.'
        : portalSignInHow($invite['invite_email'], 'local')],
    'cancelled' => ['Deze uitnodiging is ingetrokken', $ask],
];
$state = $link['state'];
$title = $state === 'pending' ? ($signup ? 'Aanmelding afronden' : 'Aanmelden ' . $invite['client_name']) : $notes[$state][0];
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light" data-lte-color-mode="off">
<head>
    <meta charset="utf-8">
    <title><?= escapeHtml($company_name) ?> | <?= escapeHtml($title) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?= staticFileUrl('/libs/fontawesome-free/css/all.min.css') ?>">
    <?= faviconHtml() ?>
    <link rel="stylesheet" href="<?= staticFileUrl('/libs/adminlte/css/adminlte.min.css') ?>">
    <link rel="stylesheet" href="<?= staticFileUrl('/css/itflow_custom.css') ?>">
</head>
<body class="hold-transition login-page">

<div class="login-box itflow-join-box">
    <div class="login-logo">
        <?php if (!empty($company['company_logo'])) { ?>
            <img alt="Logo van <?= escapeHtml($company_name) ?>" height="110" width="380" class="img-fluid" src="/uploads/settings/<?= escapeHtml($company['company_logo']) ?>">
        <?php } else { ?>
            <span class="fw-semibold"><?= escapeHtml($company_name) ?></span>
        <?php } ?>
    </div>

    <div class="card">
        <div class="card-body login-card-body">

            <?php if ($state === 'pending') { ?>

                <h1 class="h5 mb-1" data-join="<?= $signup ? 'signup' : 'invite' ?>"><?= escapeHtml($title) ?></h1>
                <p class="text-body-secondary small mb-3">
                    <?php if ($signup) { ?>
                        Uw account voor het klantportaal van <?= escapeHtml($invite['client_name']) ?>, als <strong><?= escapeHtml($invite['invite_email']) ?></strong>.
                    <?php } else { ?>
                        <?= $by !== '' ? escapeHtml($by) . ' invited' : 'U bent uitgenodigd als' ?> <strong><?= escapeHtml($invite['invite_email']) ?></strong> voor het klantportaal van <?= escapeHtml($company_name) ?> - daar maakt en volgt u supporttickets.
                    <?php } ?>
                </p>

                <?php if ($error !== '') { ?>
                    <div class="alert alert-danger small" data-join-error><?= escapeHtml($error) ?></div>
                <?php } ?>

                <form method="post" autocomplete="off">
                    <input type="hidden" name="invite" value="<?= intval($invite['invite_id']) ?>">
                    <input type="hidden" name="token" value="<?= escapeHtml($token) ?>">
                    <input type="hidden" name="portal_join" value="1">
                    <input type="hidden" name="method" value="local">
                    <input type="text" class="d-none" name="username" value="<?= escapeHtml($invite['invite_email']) ?>" autocomplete="username" aria-hidden="true" tabindex="-1">

                    <label class="form-label small mb-1" for="joinName">Uw naam <strong class="text-danger">*</strong></label>
                    <div class="input-group mb-3">
                        <span class="input-group-text"><i class="fas fa-fw fa-user"></i></span>
                        <input type="text" class="form-control" id="joinName" name="name" value="<?= escapeHtml($in['name']) ?>" maxlength="200" autocomplete="name" required<?= $in['name'] === '' ? ' autofocus' : '' ?>>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small mb-1" for="joinTitle">Functie</label>
                            <div class="input-group mb-3">
                                <span class="input-group-text"><i class="fas fa-fw fa-id-badge"></i></span>
                                <input type="text" class="form-control" id="joinTitle" name="title" value="<?= escapeHtml($in['title']) ?>" maxlength="200" autocomplete="organization-title">
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small mb-1" for="joinPhone">Telefoon</label>
                            <div class="input-group mb-3">
                                <span class="input-group-text"><i class="fas fa-fw fa-phone"></i></span>
                                <input type="tel" class="form-control" id="joinPhone" name="phone" value="<?= escapeHtml($in['phone']) ?>" maxlength="40" autocomplete="tel">
                            </div>
                        </div>
                    </div>

                    <?php if ($password_use === 'provider') { ?>
                        <!-- A provider is required on their domain - no password here -->
                        <p class="small text-body-secondary mb-3" data-join-password-use="provider"><i class="fas fa-fw fa-id-badge me-1"></i>Accounts van <?= escapeHtml(identityProviderEmailDomain($invite['invite_email'])) ?> loggen hier in met <?= escapeHtml(identityProviderContactsWording($invite['invite_email'])) ?>. U hoeft dus geen wachtwoord te kiezen.</p>
                        <button type="submit" class="btn btn-primary w-100 mb-3" name="method" value="azure" data-join-microsoft><i class="fas fa-check me-2"></i><?= $signup ? 'Mijn account aanmaken' : 'Aanmelden' ?></button>
                    <?php } else { ?>
                        <?php if ($password_use === 'mail') { ?>
                            <!-- Their mail server checks the password typed on the sign-in page -->
                            <p class="small text-body-secondary mb-3" data-join-password-use="mail"><i class="fas fa-fw fa-envelope me-1"></i>U logt in met uw e-mailwachtwoord - dat van uw mailbox <?= escapeHtml($invite['invite_email']) ?>. U hoeft hier dus geen wachtwoord te kiezen.</p>
                        <?php } else { ?>
                            <label class="form-label small mb-1" for="joinPassword">Kies een wachtwoord <span class="text-body-secondary">- minimaal <?= USER_PASSWORD_MIN ?> tekens</span></label>
                            <div class="input-group mb-3">
                                <span class="input-group-text"><i class="fas fa-fw fa-lock"></i></span>
                                <input type="password" class="form-control" id="joinPassword" name="new_password" minlength="<?= USER_PASSWORD_MIN ?>" autocomplete="new-password" required<?= $in['name'] !== '' ? ' autofocus' : '' ?>>
                            </div>
                            <div class="input-group mb-3">
                                <span class="input-group-text"><i class="fas fa-fw fa-check-double"></i></span>
                                <input type="password" class="form-control" name="confirm_password" minlength="<?= USER_PASSWORD_MIN ?>" autocomplete="new-password" placeholder="Nogmaals hetzelfde" aria-label="Wachtwoord herhalen" required>
                            </div>
                        <?php } ?>

                        <button type="submit" class="btn btn-primary w-100 mb-2"><i class="fas fa-check me-2"></i><?= $signup ? 'Mijn account aanmaken' : 'Aanmelden' ?></button>
                        <?php if (isset($methods['azure'])) { ?>
                            <div class="text-center small text-body-secondary my-2">of, zonder wachtwoord hier</div>
                            <button type="submit" class="btn btn-outline-secondary w-100 mb-3" name="method" value="azure" formnovalidate data-join-microsoft><i class="fas fa-id-badge me-2"></i>Mijn <?= escapeHtml(identityProviderContactsWording($invite['invite_email'])) ?>-account gebruiken</button>
                        <?php } ?>
                    <?php } ?>
                </form>

            <?php } else { ?>

                <h1 class="h5 mb-1" data-join-state="<?= escapeHtml($state) ?>"><?= escapeHtml($title) ?></h1>
                <p class="text-body-secondary small mb-3"><?= escapeHtml($notes[$state][1]) ?></p>
                <?php if ($state === 'accepted') { ?>
                    <a class="btn btn-primary w-100 mb-3" href="/login.php"><i class="fas fa-sign-in-alt me-2"></i>Inloggen</a>
                <?php } elseif ($signup && portalSignupOpen()) { ?>
                    <a class="btn btn-primary w-100 mb-3" href="/client/signup.php"><i class="fas fa-paper-plane me-2"></i>Nieuwe link aanvragen</a>
                <?php } ?>

            <?php } ?>

            <a href="/login.php"><i class="fas fa-arrow-left me-1"></i>Terug naar inloggen</a>

        </div>
    </div>
</div>

<script src="<?= staticFileUrl('/js/login_prevent_resubmit.js') ?>"></script>

</body>
</html>
