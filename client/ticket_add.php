<?php
/*
 * Client Portal
 * New ticket - what's wrong, how much it is getting in the way, which device,
 * and any screenshots or files, with what happens next alongside. ?subject=
 * fills the subject in - the Ask us links on invoices and quotes - and ?asset=
 * picks the device, from Report a problem on a device's page.
 *
 * With request forms offered to this contact (ticket templates offered in the
 * portal - ticketTemplatePortalForms()) it starts with a choice: report a
 * problem (?form=problem, the form above) or one of the forms (?form=ID):
 * what it asks the client - its fill-ins - and anything else they want to
 * add. add_ticket_from_form in post.php raises it as the template says.
 *
 * No Content-Security-Policy here: the editor needs inline styles.
 */

require_once 'includes/inc_all.php';

// The devices they can pick: their own, or the company's for a primary or
// technical contact - add_ticket in post.php holds the choice to the same rule
$sees_all = portalSeesAllTickets();
$assets = [];
$sql = mysqli_query($mysqli, "SELECT asset_id, asset_name, asset_type, " . assetsOfContactSql($session_contact_id) . " AS mine FROM assets
    WHERE asset_client_id = $session_client_id AND asset_archived_at IS NULL" . ($sees_all ? '' : ' AND ' . assetsOfContactSql($session_contact_id)) . "
    ORDER BY mine DESC, asset_name ASC");
while ($row = mysqli_fetch_assoc($sql)) {
    $assets[] = $row;
}

// The request forms they may use, and which one - if any - is open
$forms = ticketTemplatePortalForms($session_client_id, $sees_all);
$form_key = (string) ($_GET['form'] ?? '');
$form = $form_key !== '' && $form_key !== 'problem' ? ticketTemplatePortalForm(intval($form_key), $session_client_id, $sees_all) : null;
$choosing = $forms && $form_key === '' && !isset($_GET['subject']) && !isset($_GET['asset']);
$back = $forms && !$choosing ? ['ticket_add.php', 'Nieuw ticket'] : ['tickets.php', 'Tickets'];

$categories = mysqli_query($mysqli, "SELECT category_id, category_name, category_color, category_icon FROM categories
    WHERE category_type = 'Ticket' AND category_archived_at IS NULL ORDER BY category_name ASC");

$priorities = [
    'Low' => ['var(--bs-info)', 'Wanneer het u uitkomt'],
    'Medium' => ['var(--bs-warning)', 'Ik heb er last van'],
    'High' => ['var(--bs-danger)', 'Ik kan niet werken'],
    'Urgent' => ['var(--bs-emphasis-color)', 'Niemand kan werken'],
];

$company = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT company_phone, company_phone_country_code FROM companies WHERE company_id = 1"));

// How soon each priority hears back, from the SLAs - in the priority list and What happens next
$reply_times = portalReplyTimes();
?>

<a class="itflow-portal-back" href="<?= $back[0] ?>"><i class="fas fa-chevron-left"></i><?= $back[1] ?></a>

<?php if ($form_key !== '' && $form_key !== 'problem' && !$form) { ?>

    <?= emptyStateHtml(['title' => "Dit formulier staat hier niet", 'text' => 'Het is misschien verwijderd, of niet voor u bedoeld. Vertel ons wat u nodig heeft.', 'icon' => 'fa-clipboard-list', 'filtered' => false,
        'actions' => [['label' => 'Nieuw ticket', 'href' => 'ticket_add.php', 'icon' => 'fa-plus']]]) ?>

<?php } elseif ($choosing) { ?>

    <div class="itflow-portal-page-head">
        <div>
            <h1>Nieuw ticket</h1>
            <p>Waarmee kunnen wij helpen?</p>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="itflow-portal-requests mb-4">
                <a class="itflow-portal-request" href="ticket_add.php?form=problem">
                    <span class="itflow-portal-tile"><i class="fas fa-fw fa-life-ring"></i></span>
                    <span class="min-w-0">
                        <span class="itflow-portal-request-title">Probleem melden</span>
                        <span class="itflow-portal-request-text">Werkt er iets niet? Vertel ons wat er mis is en wij gaan ermee aan de slag.</span>
                    </span>
                </a>
            </div>
            <h2 class="h6 text-body-secondary mb-2">Of vraag iets aan</h2>
            <div class="itflow-portal-requests">
                <?php foreach ($forms as $row) { ?>
                    <a class="itflow-portal-request" href="ticket_add.php?form=<?= intval($row['ticket_template_id']) ?>">
                        <span class="itflow-portal-tile"><i class="fas fa-fw <?= ticketTemplatePortalIcon($row) ?>"></i></span>
                        <span class="min-w-0">
                            <span class="itflow-portal-request-title"><?= escapeHtml(ticketTemplatePortalTitle($row)) ?></span>
                            <?php if (trim((string) $row['ticket_template_portal_description']) !== '') { ?>
                                <span class="itflow-portal-request-text"><?= escapeHtml($row['ticket_template_portal_description']) ?></span>
                            <?php } ?>
                        </span>
                    </a>
                <?php } ?>
            </div>
        </div>
        <div class="col-lg-4">
            <?php require __DIR__ . '/includes/ticket_next_steps.php'; ?>
        </div>
    </div>

<?php } elseif ($form) {
    $form_id = intval($form['ticket_template_id']);
    $form_tasks = ticketTemplateTasks($form_id);
    $asked = array_values(array_filter(ticketTemplateFillIns($form, $form_tasks, ticketTemplateFillInRowsFor([$form_id])[$form_id]), function ($fill_in) {
        return $fill_in['client'];
    }));
    $asks_device = $assets && ticketTemplateMentionsAsset($form, $form_tasks);
    ?>

    <div class="itflow-portal-page-head">
        <div class="d-flex align-items-center gap-3 min-w-0">
            <span class="itflow-portal-tile itflow-portal-tile-lg"><i class="fas fa-fw <?= ticketTemplatePortalIcon($form) ?>"></i></span>
            <div class="min-w-0">
                <h1><?= escapeHtml(ticketTemplatePortalTitle($form)) ?></h1>
                <?php if (trim((string) $form['ticket_template_portal_description']) !== '') { ?>
                    <p><?= escapeHtml($form['ticket_template_portal_description']) ?></p>
                <?php } ?>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-8">
            <form class="itflow-portal-panel itflow-portal-panel-body" action="post.php" method="post" enctype="multipart/form-data" data-portal-once>
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" name="form" value="<?= $form_id ?>">

                <?php if ($asked) { ?>
                    <div class="row g-3 mb-3">
                        <?php foreach ($asked as $fill_in) { ?>
                            <div class="col-md-6"><?= ticketFillInFieldHtml($fill_in, '') ?></div>
                        <?php } ?>
                    </div>
                <?php } ?>

                <?php if ($asks_device) { ?>
                    <div class="mb-3">
                        <label class="form-label">Welk apparaat?</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-desktop"></i></span>
                            <select class="form-select select2" name="asset">
                                <option value="0">Geen, of weet ik niet</option>
                                <?php foreach ($assets as $asset) { ?>
                                    <option value="<?= intval($asset['asset_id']) ?>" data-icon="fas fa-<?= getAssetIcon($asset['asset_type']) ?>"
                                        data-description="<?= escapeHtml($asset['asset_type'] . ($asset['mine'] ? ' - van u' : '')) ?>"><?= escapeHtml($asset['asset_name']) ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                <?php } ?>

                <div class="mb-3">
                    <label class="form-label" for="requestNotes">Moeten wij nog iets weten?</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-fw fa-comment"></i></span>
                        <textarea class="form-control" id="requestNotes" name="notes" rows="4" maxlength="5000" placeholder="Optioneel"></textarea>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label">Bestanden</label>
                    <div class="itflow-portal-drop" data-portal-drop>
                        <input type="file" name="file[]" multiple id="ticketFiles" accept="<?= escapeHtml(ticketAttachmentAccept()) ?>">
                        <i class="fas fa-paperclip me-2"></i>Sleep bestanden hierheen, of <label for="ticketFiles">kies bestanden</label>
                        <div class="itflow-portal-files" data-portal-files hidden></div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" name="add_ticket_from_form"><i class="fas fa-paper-plane me-2"></i>Aanvraag versturen</button>
            </form>
        </div>

        <div class="col-lg-4">
            <?php require __DIR__ . '/includes/ticket_next_steps.php'; ?>
        </div>
    </div>

<?php } else { ?>

<div class="itflow-portal-page-head">
    <div>
        <h1>Nieuw ticket</h1>
        <p>Vertel ons wat er mis is en wij gaan ermee aan de slag.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <form class="itflow-portal-panel itflow-portal-panel-body" action="post.php" method="post" enctype="multipart/form-data" data-portal-once>
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

            <div class="mb-3">
                <label class="form-label" for="ticketSubject">Onderwerp <strong class="text-danger">*</strong></label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-fw fa-tag"></i></span>
                    <input type="text" class="form-control" id="ticketSubject" name="subject" placeholder="In een paar woorden - &quot;Outlook blijft om mijn wachtwoord vragen&quot;" maxlength="500" required autofocus value="<?= escapeHtml(mb_substr(trim((string) ($_GET['subject'] ?? '')), 0, 500)) ?>">
                </div>
                <?php if (kbClientHas($session_client_id)) { ?>
                    <!-- The Help articles that might answer it, as the subject is typed (js/portal.js) -->
                    <div class="itflow-portal-kb-suggest" data-portal-kb-suggest="ticketSubject" hidden>
                        <div class="small fw-semibold mb-1"><i class="fas fa-fw fa-book me-1"></i>Misschien helpt dit</div>
                        <ul class="itflow-portal-kb-suggest-list" data-portal-kb-suggest-list></ul>
                    </div>
                <?php } ?>
            </div>

            <div class="mb-3">
                <label class="form-label">Wat is er aan de hand? <strong class="text-danger">*</strong></label>
                <textarea class="form-control tinymce" name="details" data-required placeholder="Wat u aan het doen was, een eventuele foutmelding en wanneer het begon"></textarea>
                <div class="invalid-feedback d-block" data-editor-required-note hidden>Vertel ons wat er aan de hand is.</div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Hoeveel last heeft u ervan?</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-fw fa-thermometer-half"></i></span>
                        <select class="form-select select2" name="priority" required>
                            <?php foreach ($priorities as $priority => [$color, $hint]) { ?>
                                <option value="<?= $priority ?>" data-color="<?= $color ?>" data-description="<?= escapeHtml($hint . (isset($reply_times[$priority]) ? ' - een reactie ' . $reply_times[$priority] : '')) ?>"<?= $priority === 'Medium' ? ' selected' : '' ?>><?= strtr($priority, ['Low' => 'Laag', 'Medium' => 'Normaal', 'High' => 'Hoog', 'Urgent' => 'Dringend']) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Waar gaat het over?</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-fw fa-layer-group"></i></span>
                        <select class="form-select select2" name="category">
                            <option value="0">Weet ik niet</option>
                            <?php while ($row = mysqli_fetch_assoc($categories)) { ?>
                                <option value="<?= intval($row['category_id']) ?>"<?= selectOptionColor($row['category_color'] ?? '', $row['category_icon'] ?? '') ?>><?= escapeHtml($row['category_name']) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </div>
            </div>

            <?php if ($assets) { ?>
                <div class="mb-3">
                    <label class="form-label">Welk apparaat?</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-fw fa-desktop"></i></span>
                        <select class="form-select select2" name="asset">
                            <option value="0">Geen, of weet ik niet</option>
                            <?php foreach ($assets as $asset) { ?>
                                <option value="<?= intval($asset['asset_id']) ?>"<?= intval($asset['asset_id']) === intval($_GET['asset'] ?? 0) ? ' selected' : '' ?> data-icon="fas fa-<?= getAssetIcon($asset['asset_type']) ?>"
                                    data-description="<?= escapeHtml($asset['asset_type'] . ($asset['mine'] ? ' - van u' : '')) ?>"><?= escapeHtml($asset['asset_name']) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </div>
            <?php } ?>

            <div class="mb-4">
                <label class="form-label">Schermafbeeldingen of bestanden</label>
                <div class="itflow-portal-drop" data-portal-drop>
                    <input type="file" name="file[]" multiple id="ticketFiles" accept="<?= escapeHtml(ticketAttachmentAccept()) ?>">
                    <i class="fas fa-paperclip me-2"></i>Sleep bestanden hierheen, of <label for="ticketFiles">kies bestanden</label>
                    <div class="itflow-portal-files" data-portal-files hidden></div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary" name="add_ticket"><i class="fas fa-paper-plane me-2"></i>Ticket versturen</button>
        </form>
    </div>

    <div class="col-lg-4">
        <?php require __DIR__ . '/includes/ticket_next_steps.php'; ?>
    </div>
</div>

<?php } ?>

<?php
require_once 'includes/footer.php';
