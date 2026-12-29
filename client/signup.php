<?php
/*
 * Client Portal
 * Create an account - someone puts in their work email, and is emailed a link
 * to finish (client/join.php) when it is at one of the Domains of a client
 * that lets people sign up (portalSignupRequest(), functions/portal_invite.php).
 * What the page says never depends on the address, so it can't be used to
 * find out who has an account here. Open only while signing up is
 * (portalSignupOpen()); otherwise it goes to the sign-in page.
 */

header("Content-Security-Policy: default-src 'self'; img-src 'self' data:");
header("X-Frame-Options: DENY");

require_once '../config.php';
require_once '../functions.php';
require_once '../includes/load_global_settings.php';

if (!portalSignupOpen()) {
    redirect("/login.php");
}

require_once __DIR__ . "/../includes/session_init.php";
require_once "../includes/inc_set_timezone.php";

$company = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT company_name, company_logo FROM companies WHERE company_id = 1"));
$company_name = (string) ($company['company_name'] ?? '');

$message = '';
$asked = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['portal_signup'])) {
    $email = trim(mb_substr((string) ($_POST['email'] ?? ''), 0, 200));
    $form_ok = !empty($_SESSION['portal_signup_form']) && hash_equals((string) $_SESSION['portal_signup_form'], (string) ($_POST['form'] ?? ''));
    if (!$form_ok) {
        $message = 'Dat duurde even - vul uw e-mailadres opnieuw in.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Dat is geen e-mailadres.';
    } else {
        // Filled in the field people can't see - a robot. It is told the same, and nothing is sent.
        if (trim((string) ($_POST['website'] ?? '')) === '') {
            portalSignupRequest($email, getIP(), $_SERVER['HTTP_USER_AGENT'] ?? '');
        }
        $asked = $email;
        unset($_SESSION['portal_signup_form']);
    }
}
if (empty($_SESSION['portal_signup_form'])) {
    $_SESSION['portal_signup_form'] = bin2hex(random_bytes(16));
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light" data-lte-color-mode="off">
<head>
    <meta charset="utf-8">
    <title><?= escapeHtml($company_name) ?> | Account aanmaken</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?= staticFileUrl('/libs/fontawesome-free/css/all.min.css') ?>">
    <?= faviconHtml() ?>
    <link rel="stylesheet" href="<?= staticFileUrl('/libs/adminlte/css/adminlte.min.css') ?>">
    <link rel="stylesheet" href="<?= staticFileUrl('/css/itflow_custom.css') ?>">
</head>
<body class="hold-transition login-page">

<div class="login-box">
    <div class="login-logo">
        <?php if (!empty($company['company_logo'])) { ?>
            <img alt="Logo van <?= escapeHtml($company_name) ?>" height="110" width="380" class="img-fluid" src="/uploads/settings/<?= escapeHtml($company['company_logo']) ?>">
        <?php } else { ?>
            <span class="fw-semibold"><?= escapeHtml($company_name) ?></span>
        <?php } ?>
    </div>

    <div class="card">
        <div class="card-body login-card-body">

            <h1 class="h5 mb-1">Account aanmaken</h1>

            <?php if ($asked !== '') { ?>

                <div class="alert alert-success small mt-3" data-signup-asked>
                    Als <strong><?= escapeHtml($asked) ?></strong> zich hier kan aanmelden, is er een link onderweg om dat af te ronden - die werkt <?= PORTAL_SIGNUP_LINK_HOURS ?> uur.
                </div>
                <p class="text-body-secondary small">Na een paar minuten nog niets? Kijk bij uw ongewenste mail - of vraag de IT-contactpersoon van uw bedrijf om u uit te nodigen.</p>

            <?php } else { ?>

                <p class="text-body-secondary small mb-3">Voor het klantportaal van <?= escapeHtml($company_name) ?> - daar maakt en volgt u supporttickets. Vul uw zakelijke e-mailadres in, dan mailen wij u een link om de aanmelding af te ronden.</p>

                <?php if ($message !== '') { ?>
                    <div class="alert alert-danger small"><?= escapeHtml($message) ?></div>
                <?php } ?>

                <form method="post" autocomplete="off">
                    <input type="hidden" name="form" value="<?= escapeHtml($_SESSION['portal_signup_form']) ?>">
                    <div class="d-none" aria-hidden="true">
                        <label for="signupWebsite">Laat dit leeg</label>
                        <input type="text" id="signupWebsite" name="website" value="" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="input-group mb-3">
                        <span class="input-group-text"><i class="fas fa-fw fa-envelope"></i></span>
                        <input type="email" class="form-control" placeholder="Uw zakelijke e-mailadres" name="email" maxlength="200" autocomplete="email" aria-label="Uw zakelijke e-mailadres" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 mb-3" name="portal_signup" value="1"><i class="fas fa-paper-plane me-2"></i>Mail mij een link</button>
                </form>

                <p class="text-body-secondary small">Heeft u al een account? Log hieronder in - of kies daar Wachtwoord vergeten.</p>

            <?php } ?>

            <a href="/login.php"><i class="fas fa-arrow-left me-1"></i>Terug naar inloggen</a>

        </div>
    </div>
</div>

<script src="<?= staticFileUrl('/js/login_prevent_resubmit.js') ?>"></script>

</body>
</html>
