<?php
/*
 * Client Portal
 * A contact - how to reach them, their roles and the devices they use. The
 * primary contact changes their details and roles here, and their portal
 * access: give access and email an invite, send it again, or turn it off.
 * When someone has left, Left the company turns their access off and opens
 * a ticket for us to close their accounts. ?new=1 adds a person.
 *
 * SCOPING: primary and technical contacts see a contact
 * (contactCan('contacts')); only the primary contact changes anything
 * (contactCan('contacts_manage')), never their own record or another
 * primary contact's - the handlers in post.php check the same.
 */

header("Content-Security-Policy: default-src 'self'");
$portal_load_phone_inputs = true;

require_once "includes/inc_all.php";

enforceContactCan('contacts');

$manage = contactCan('contacts_manage');
$new = !empty($_GET['new']) && $manage;
$contact = null;

if (!$new) {
    $contact_id = intval($_GET['id'] ?? 0);
    $contact = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT contact_id, contact_name, contact_title, contact_email, contact_phone, contact_phone_country_code,
            contact_extension, contact_mobile, contact_mobile_country_code, contact_photo, contact_primary, contact_billing, contact_technical,
            contact_department, contact_created_at, " . contactLocationNamesSql() . " AS location_name, user_id, user_auth_method, user_status, user_archived_at
        FROM contacts
        LEFT JOIN users ON user_id = contact_user_id
        WHERE contact_id = $contact_id AND contact_client_id = $session_client_id AND contact_archived_at IS NULL LIMIT 1"));
    if (!$contact) { ?>
        <a class="itflow-portal-back" href="contacts.php"><i class="fas fa-chevron-left"></i>Contacten</a>
        <section class="itflow-portal-panel">
            <?= emptyStateHtml(['title' => "Deze persoon staat hier niet", 'text' => 'De persoon is misschien verwijderd uit de contacten van uw bedrijf.', 'icon' => 'fa-address-book', 'filtered' => false,
                'actions' => [['label' => 'Alle contacten', 'href' => 'contacts.php', 'icon' => 'fa-arrow-left']]]) ?>
        </section>
        <?php
        require_once "includes/footer.php";
        exit;
    }
}

$self = $contact && intval($contact['contact_id']) === $session_contact_id;
$editable = $new || ($manage && !$self && !intval($contact['contact_primary']));
$methods = portalSignInMethods();

// What was typed, when the form came back with a problem
$form = $_SESSION['portal_contact_form'] ?? null;
unset($_SESSION['portal_contact_form']);
if ($form && intval($form['contact_id'] ?? -1) !== intval($contact['contact_id'] ?? 0)) {
    $form = null;
}
$value = function ($field, $fallback = '') use ($form, $contact) {
    if ($form && array_key_exists($field, $form)) {
        return (string) $form[$field];
    }
    return (string) ($contact[$field] ?? $fallback);
};
?>

<a class="itflow-portal-back" href="contacts.php"><i class="fas fa-chevron-left"></i>Contacten</a>

<?php if ($new) { ?>

    <div class="itflow-portal-page-head">
        <div>
            <h1>Persoon toevoegen</h1>
            <p>Een nieuwe collega bij <?= escapeHtml($session_client_name) ?> - en of die hier kan inloggen</p>
        </div>
    </div>
    <div class="row">
        <div class="col-lg-8">
            <?php require __DIR__ . '/includes/contact_form.php'; ?>
        </div>
    </div>

<?php } else {
    $access = portalContactAccess($contact);
    $last = $contact['user_id'] ? portalContactLastSignIn($contact['user_id']) : null;
    $roles = portalContactRoles($contact);
    $devices = [];
    if ($config_module_enable_itdoc && contactCan('itdoc')) {
        $sql = mysqli_query($mysqli, "SELECT asset_id, asset_name, asset_type, asset_make, asset_model FROM assets
            WHERE " . assetsOfContactSql($contact['contact_id']) . " AND asset_client_id = $session_client_id AND asset_archived_at IS NULL ORDER BY asset_name ASC");
        while ($row = mysqli_fetch_assoc($sql)) {
            $devices[] = $row;
        }
    } ?>

    <div class="itflow-portal-page-head">
        <div class="d-flex align-items-center gap-3 min-w-0">
            <?= portalAvatarHtml((string) $contact['contact_name'], !empty($contact['contact_photo']) ? "/uploads/clients/$session_client_id/" . rawurlencode(basename($contact['contact_photo'])) : '', 'lg') ?>
            <div class="min-w-0">
                <h1 class="text-truncate"><?= escapeHtml($contact['contact_name']) ?><?= $self ? '<span class="fw-normal text-body-secondary fs-5"> (u)</span>' : '' ?></h1>
                <p><?= escapeHtml(implode(' · ', array_filter(array_merge([$contact['contact_title']], $roles)))) ?: 'Contact' ?></p>
            </div>
        </div>
        <?php if ($self) { ?>
            <a class="btn btn-outline-secondary" href="profile.php"><i class="fas fa-user me-2"></i>Uw account</a>
        <?php } ?>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <?php if ($editable) { ?>
                <?php require __DIR__ . '/includes/contact_form.php'; ?>
            <?php } else {
                $phone = !empty($contact['contact_phone']) ? formatPhoneNumber($contact['contact_phone'], $contact['contact_phone_country_code']) . (!empty($contact['contact_extension']) ? ' x' . $contact['contact_extension'] : '') : '';
                $mobile = !empty($contact['contact_mobile']) ? formatPhoneNumber($contact['contact_mobile'], $contact['contact_mobile_country_code']) : '';
                $facts = array_filter([
                    'E-mail' => !empty($contact['contact_email']) ? '<a href="mailto:' . escapeHtml($contact['contact_email']) . '">' . escapeHtml($contact['contact_email']) . '</a>' : '',
                    'Telefoon' => $phone !== '' ? '<a href="tel:' . escapeHtml(phoneDialNumber($contact['contact_phone'], $contact['contact_phone_country_code'])) . '">' . escapeHtml($phone) . '</a>' : '',
                    'Mobiel' => $mobile !== '' ? '<a href="tel:' . escapeHtml(phoneDialNumber($contact['contact_mobile'], $contact['contact_mobile_country_code'])) . '">' . escapeHtml($mobile) . '</a>' : '',
                    'Functie' => escapeHtml($contact['contact_title']),
                    'Afdeling' => escapeHtml($contact['contact_department']),
                    'Werkt bij' => escapeHtml($contact['location_name'] ?? ''),
                    'Rollen' => escapeHtml(implode(', ', $roles)),
                ], function ($v) { return trim((string) $v) !== ''; }); ?>
                <section class="itflow-portal-panel">
                    <div class="itflow-portal-panel-head">
                        <h2><i class="fas fa-address-card"></i>Details</h2>
                    </div>
                    <div class="itflow-portal-panel-body">
                        <dl class="itflow-portal-facts">
                            <?php foreach ($facts as $label => $fact) { ?>
                                <div><dt><?= $label ?></dt><dd><?= $fact ?></dd></div>
                            <?php } ?>
                        </dl>
                        <?php if ($manage && !$self) { ?>
                            <p class="small text-body-secondary mt-3 mb-0">Dit is het hoofdcontact van het bedrijf - <a href="<?= escapeHtml(portalAskUrl('Hoofdcontact wijzigen')) ?>">vraag het ons</a> om dat te wijzigen.</p>
                        <?php } elseif ($self) { ?>
                            <p class="small text-body-secondary mt-3 mb-0">Wijzig uw eigen telefoonnummers en inloggegevens in <a href="profile.php">Uw account</a>.</p>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>
        </div>

        <div class="col-lg-5">
            <?php if ($editable) { ?>
                <section class="itflow-portal-panel mb-4">
                    <div class="itflow-portal-panel-head">
                        <h2><i class="fas fa-key"></i>Toegang tot het portaal</h2>
                    </div>
                    <div class="itflow-portal-panel-body">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <?= portalStateBadge($access) ?>
                            <?php if (in_array($access['key'], ['local', 'azure'], true)) { ?>
                                <span class="small text-body-secondary"><?= $last ? 'Laatst ingelogd <span title="' . formatDateTime($last) . '">' . escapeHtml(timeAgo($last)) . '</span>' : "Heeft nog niet ingelogd" ?></span>
                            <?php } ?>
                        </div>
                        <?php if (in_array($access['key'], ['local', 'azure'], true)) { ?>
                            <p class="small text-body-secondary">Deze persoon kan hier inloggen als <strong><?= escapeHtml($contact['contact_email']) ?></strong> en ziet <?= $contact['contact_technical'] ? 'alle tickets van ' . escapeHtml($session_client_name) : 'de eigen tickets' ?><?= $contact['contact_billing'] ? ', en de facturatie' : '' ?>.</p>
                            <form action="post.php" method="post" class="d-flex flex-wrap gap-2">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="contact_id" value="<?= intval($contact['contact_id']) ?>">
                                <input type="hidden" name="method" value="<?= escapeHtml($access['key']) ?>">
                                <button type="submit" class="btn btn-outline-primary" name="portal_contact_access" value="invite"><i class="fas fa-paper-plane me-2"></i>Uitnodiging opnieuw mailen</button>
                                <button type="submit" class="btn btn-outline-danger confirm-link" name="portal_contact_access" value="off"
                                    data-confirm-title="Toegang van <?= escapeHtml($contact['contact_name']) ?> uitzetten?" data-confirm-text="De persoon wordt direct uitgelogd en kan pas weer inloggen als u opnieuw toegang geeft." data-confirm-button="Uitzetten"><i class="fas fa-ban me-2"></i>Toegang uitzetten</button>
                            </form>
                        <?php } else { ?>
                            <p class="small text-body-secondary">Geef toegang en wij mailen <strong><?= escapeHtml($contact['contact_email'] ?: 'them') ?></strong> een link om in te loggen.</p>
                            <form action="post.php" method="post">
                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                <input type="hidden" name="contact_id" value="<?= intval($contact['contact_id']) ?>">
                                <?php if (count($methods) > 1) { ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="accessMethod">Inloggen gaat</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-fw fa-sign-in-alt"></i></span>
                                            <select class="form-select select2" id="accessMethod" name="method">
                                                <?php foreach ($methods as $key => $label) { ?>
                                                    <option value="<?= $key ?>"><?= escapeHtml($label) ?></option>
                                                <?php } ?>
                                            </select>
                                        </div>
                                    </div>
                                <?php } else { ?>
                                    <input type="hidden" name="method" value="local">
                                <?php } ?>
                                <button type="submit" class="btn btn-primary" name="portal_contact_access" value="invite"<?= empty($contact['contact_email']) ? ' disabled' : '' ?>><i class="fas fa-paper-plane me-2"></i>Toegang geven en uitnodiging mailen</button>
                            </form>
                        <?php } ?>
                    </div>
                </section>

                <section class="itflow-portal-panel mb-4">
                    <div class="itflow-portal-panel-head">
                        <h2><i class="fas fa-door-open"></i>Uit dienst?</h2>
                    </div>
                    <div class="itflow-portal-panel-body">
                        <p class="small text-body-secondary">Wij zetten de toegang tot het portaal nu uit. In een ticket geeft u aan wat er nog meer dicht moet: e-mail, accounts en apparaten.</p>
                        <form action="post.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="contact_id" value="<?= intval($contact['contact_id']) ?>">
                            <button type="submit" class="btn btn-outline-danger confirm-link" name="portal_contact_left" value="1"
                                data-confirm-title="Is <?= escapeHtml($contact['contact_name']) ?> uit dienst?" data-confirm-text="De toegang tot het portaal wordt uitgezet en er opent een nieuw ticket waarin u aangeeft wat er nog meer dicht moet." data-confirm-button="Ja, uit dienst"><i class="fas fa-user-slash me-2"></i><?= escapeHtml(strtok($contact['contact_name'], ' ')) ?> is uit dienst</button>
                        </form>
                    </div>
                </section>
            <?php } ?>

            <?php if ($devices) { ?>
                <section class="itflow-portal-panel">
                    <div class="itflow-portal-panel-head">
                        <h2><i class="fas fa-desktop"></i>Apparaten in gebruik</h2>
                    </div>
                    <ul class="itflow-portal-list">
                        <?php foreach ($devices as $device) { ?>
                            <li>
                                <a class="itflow-portal-todo" href="asset.php?id=<?= intval($device['asset_id']) ?>">
                                    <?= portalTile('fa-' . getAssetIcon($device['asset_type']), 'sm') ?>
                                    <span class="itflow-portal-todo-main">
                                        <div><?= escapeHtml($device['asset_name']) ?></div>
                                        <div><?= escapeHtml(trim($device['asset_make'] . ' ' . $device['asset_model']) ?: $device['asset_type']) ?></div>
                                    </span>
                                    <i class="fas fa-chevron-right text-body-secondary small"></i>
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                </section>
            <?php } ?>
        </div>
    </div>

<?php } ?>

<?php
require_once "includes/footer.php";
