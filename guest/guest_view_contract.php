<?php

/*
 * A contract as the client opens it from the email asking them to sign -
 * the document as it was sent, on the left; on the right (under it, on a
 * phone) where it stands and, while it waits, the signing form: full name, job title, a signature
 * drawn or typed, and the box to tick. Then: signed, waiting for us to
 * countersign; signed by both, with the PDF; or withdrawn. Opening it the
 * first time tells the agents.
 *
 * The round's id and key are the only proof (contractSignatureByKey()),
 * matched exactly. guest_post.php takes the signature and the PDF.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/guest/includes/inc_all_guest.php';

$round = contractSignaturesReady() ? contractSignatureByKey(intval($_GET['id'] ?? 0), $_GET['key'] ?? '') : null;

if (!$round) {
    echo guestDeadEndHtml('fa-file-signature', "Deze contractlink werkt niet", "De link is misschien verkeerd overgenomen, of het contract is verwijderd. Vraag de afzender om een nieuwe link.");
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
    exit();
}

$contract = contractRow(intval($round['contract_id']));
$state = contractSignatureState($round);
$company = billingCompany();
$query = 'id=' . intval($round['contract_signature_id']) . '&key=' . rawurlencode((string) $round['contract_signature_url_key']);
$waiting = in_array($state['key'], ['sent', 'viewed'], true);

contractSignatureViewed($round);

$contract_paper = [
    'row' => $contract,
    'round' => $round,
    'document' => (string) $round['contract_signature_document'],
];
$signature_pad = [
    'id' => 'sign',
    'name' => (string) $round['contract_signature_sent_to_name'],
    'title' => intval($round['contract_signature_contact_id']) ? (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT contact_title FROM contacts WHERE contact_id = " . intval($round['contract_signature_contact_id'])))[0] ?? '') : '',
    'agree' => 'Ik heb dit contract gelezen en ga ermee akkoord namens ' . $round['client_name'] . ', en met elektronisch ondertekenen',
];

?>

<?php if ($waiting) { ?>
    <a class="btn btn-success w-100 mt-3 d-lg-none d-print-none" href="#sign"><i class="fas fa-file-signature me-2"></i>Lees het door - u tekent onderaan</a>
<?php } ?>

<div class="row g-3 my-1">

    <div class="col-lg-8 itflow-paper-col">
        <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/contract_paper.php'; ?>
    </div>

    <div class="col-lg-4 d-print-none" id="sign">
        <div class="card mb-3" data-contract-sign-panel>
            <div class="card-body">
                <div class="itflow-billing-stat-label">Contract</div>
                <div class="fs-5 fw-semibold mb-1"><?= escapeHtml($round['contract_name']) ?></div>
                <div class="small text-body-secondary mb-3">Voor <?= escapeHtml($round['client_name']) ?> · van <?= escapeHtml($company['company_name'] ?? '') ?></div>

                <?php if ($waiting) { ?>
                    <p class="small mb-3">Lees het door en teken hieronder - het duurt een minuut. Daarna tekenen wij ook en krijgt u een door beide partijen getekend exemplaar.</p>
                    <form action="guest_post.php" method="post" autocomplete="off" data-contract-sign-form>
                        <input type="hidden" name="contract_signature_id" value="<?= intval($round['contract_signature_id']) ?>">
                        <input type="hidden" name="key" value="<?= escapeHtml($round['contract_signature_url_key']) ?>">
                        <input type="hidden" name="document_hash" value="<?= escapeHtml($round['contract_signature_document_hash']) ?>">
                        <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/contract_signature_pad.php'; ?>
                        <button type="submit" name="sign_contract" class="btn btn-success btn-lg w-100 mt-3"><i class="fas fa-file-signature me-2"></i>Ondertekenen</button>
                    </form>
                <?php } elseif ($state['key'] === 'countersign') { ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="itflow-asset-icon bg-success-subtle text-success-emphasis" aria-hidden="true"><i class="fas fa-check"></i></span>
                        <div>
                            <div class="fw-semibold">Ondertekend - dank u wel</div>
                            <div class="small text-body-secondary"><?= escapeHtml($round['contract_signature_client_name']) ?> heeft getekend op <?= escapeHtml(date('d-m-Y', strtotime($round['contract_signature_client_signed_at']))) ?>. Wij tekenen het ook en mailen u een door beide partijen getekend exemplaar.</div>
                        </div>
                    </div>
                <?php } elseif ($state['key'] === 'signed') { ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="itflow-asset-icon bg-success-subtle text-success-emphasis" aria-hidden="true"><i class="fas fa-file-signature"></i></span>
                        <div>
                            <div class="fw-semibold">Door beide partijen getekend</div>
                            <div class="small text-body-secondary"><?= escapeHtml($state['when']) ?>. Bewaar de PDF voor uw administratie.</div>
                        </div>
                    </div>
                <?php } else { ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="itflow-asset-icon bg-secondary-subtle text-secondary-emphasis" aria-hidden="true"><i class="fas fa-undo"></i></span>
                        <div>
                            <div class="fw-semibold">Dit verzoek is ingetrokken</div>
                            <div class="small text-body-secondary">
                                <?= $round['contract_signature_withdrawn_reason'] === 'Replaced by a new request' ? 'Er is een nieuwere versie verstuurd - teken vanuit de laatste mail.' : 'Ondertekenen kan niet meer. Verwachtte u dat wel? Vraag ons dan om een nieuwe link.' ?>
                            </div>
                        </div>
                    </div>
                <?php } ?>

                <div class="d-flex gap-2 mt-3">
                    <a class="btn btn-outline-primary flex-fill" href="guest_post.php?export_contract_pdf=1&<?= escapeHtml($query) ?>"><i class="fas fa-file-pdf me-2"></i>PDF downloaden</a>
                    <button type="button" class="btn btn-outline-secondary" onclick="window.print();" title="Afdrukken"><i class="fas fa-print"></i></button>
                </div>
            </div>
        </div>

        <?php if (!empty($company['company_email']) || !empty($company['phone_display'])) { ?>
            <div class="small text-body-secondary px-1">
                Vragen over dit contract? Neem contact op met <?= escapeHtml($company['company_name']) ?>
                <?php if (!empty($company['company_email'])) { ?> via <a href="mailto:<?= escapeHtml($company['company_email']) ?>?subject=<?= rawurlencode('Contract: ' . $round['contract_name']) ?>"><?= escapeHtml($company['company_email']) ?></a><?php } ?>
                <?php if (!empty($company['phone_display'])) { ?> of <?= escapeHtml($company['phone_display']) ?><?php } ?>.
            </div>
        <?php } ?>
    </div>

</div>

<script src="<?= staticFileUrl('/js/signature_pad.js') ?>"></script>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
