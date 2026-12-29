<?php

/*
 * A quote as the client opens it from its link - the quote on the left, as
 * it prints; on the right what it comes to (up front, and each month,
 * quarter or year for its recurring lines), how long it is good for, and
 * Accept and Decline while it waits for an answer - accepting is signing it,
 * in a window with the signing pad (includes/contract_signature_pad.php).
 * Once accepted, the client can send back a purchase order. Opening it marks
 * a sent quote viewed and tells the agents.
 */

require_once $_SERVER['DOCUMENT_ROOT'] . '/guest/includes/inc_all_guest.php';

$quote = billingRow('quote', intval($_GET['quote_id'] ?? 0), false);
$url_key = (string) ($_GET['url_key'] ?? '');

if (!$quote || (string) $quote['quote_url_key'] === '' || !hash_equals((string) $quote['quote_url_key'], $url_key)) {
    echo guestDeadEndHtml('fa-comment-dollar', "Deze offertelink werkt niet", "De link is misschien verkeerd overgenomen of vervangen. Vraag de afzender om een nieuwe link.");
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
    exit();
}

// Answered, or ran out, long enough ago - its link has stopped working (functions/guest_link.php)
if (guestLinkExpired('quote', $quote['quote_id'])) {
    echo guestLinkExpiredHtml('quote');
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
    exit();
}

$quote_id = intval($quote['quote_id']);
$number = billingNumber('quote', $quote);
$status = (string) $quote['quote_status'];
$currency = (string) $quote['quote_currency_code'];

billingGuestViewed('quote', $quote);

$items = billingItems('quote', $quote_id);
$totals = billingTotals('quote', $quote, $items);
$company = billingCompany();
$expired = quoteExpired($quote);
$awaiting = in_array($status, ['Sent', 'Viewed'], true) && !$expired;
$query_key = rawurlencode($url_key);
$days_left = intval(round((strtotime((string) $quote['quote_expire']) - strtotime(date('Y-m-d'))) / 86400));

$paper = [
    'type' => 'quote',
    'row' => $quote,
    'items' => $items,
    'totals' => $totals,
];

// Accepting is signing - the pad, and what the quote says as it is open
$signing = $awaiting && quoteSignaturesReady();
$signature_pad = [
    'id' => 'quoteSign',
    'agree' => 'Ik heb deze offerte gelezen en accepteer die namens ' . $quote['client_name'] . ', en ga akkoord met elektronisch ondertekenen',
];

?>

<div class="row g-3 my-1">

    <div class="col-lg-8 itflow-paper-col">
        <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/billing_paper.php'; ?>
    </div>

    <div class="col-lg-4 d-print-none">

        <div class="card mb-3">
            <div class="card-body">
                <?php if ($totals['recurring']) { ?>
                    <div class="d-flex flex-wrap gap-4 mb-3">
                        <?php foreach ($totals['groups'] as $frequency => $group) {
                            if ($frequency === '' && !$group['items'] && $group['discount'] == 0) {
                                continue;
                            } ?>
                            <div>
                                <div class="itflow-billing-stat-label"><?= $frequency === '' ? 'Vooraf' : escapeHtml($group['label']) ?></div>
                                <div class="itflow-billing-stat-value"><?= escapeHtml(billingMoney($group['total'], $currency)) ?></div>
                            </div>
                        <?php } ?>
                    </div>
                <?php } else { ?>
                    <div class="itflow-billing-stat-label">Totaal offerte</div>
                    <div class="itflow-billing-stat-value mb-3"><?= escapeHtml(billingMoney($totals['total'], $currency)) ?></div>
                <?php } ?>

                <?php if ($awaiting) { ?>
                    <p class="small text-body-secondary mb-3">
                        Geldig tot <?= formatDate($quote['quote_expire']) ?><?= $days_left === 0 ? ' - vandaag is de laatste dag' : ' - nog ' . $days_left . ' ' . ($days_left === 1 ? 'dag' : 'dagen') ?>. Laat ons weten of u akkoord gaat.
                    </p>
                    <?php /* Buttons that post, not links - a mail scanner or link preview opening links on the page must not answer the quote */ ?>
                    <form class="d-grid gap-2 mb-3" action="guest_post.php" method="post">
                        <input type="hidden" name="quote_id" value="<?= $quote_id ?>">
                        <input type="hidden" name="url_key" value="<?= escapeHtml($url_key) ?>">
                        <?php if ($signing) { ?>
                            <button type="button" class="btn btn-success btn-lg" data-bs-toggle="modal" data-bs-target="#acceptQuoteModal">
                                <i class="fas fa-file-signature me-2"></i>Accepteren en ondertekenen
                            </button>
                        <?php } else { ?>
                            <button type="submit" name="accept_quote" value="1" class="btn btn-success btn-lg confirm-link"
                                data-confirm-title="<?= escapeHtml($number) ?> accepteren?" data-confirm-text="<?= $totals['recurring'] ? 'Dat zijn ' . escapeHtml(quoteAmountText($totals['groups'], $currency)) . '. ' : '' ?>Wij krijgen direct bericht en nemen contact op om te beginnen." data-confirm-button="Accepteren">
                                <i class="fas fa-thumbs-up me-2"></i>Accepteren
                            </button>
                        <?php } ?>
                        <button type="submit" name="decline_quote" value="1" class="btn btn-outline-danger confirm-link"
                            data-confirm-title="<?= escapeHtml($number) ?> afwijzen?" data-confirm-text="Wij krijgen bericht. Moet er iets anders? Beantwoord dan onze mail voor een nieuwe offerte." data-confirm-button="Afwijzen">
                            <i class="fas fa-thumbs-down me-2"></i>Afwijzen
                        </button>
                    </form>
                <?php } elseif ($expired) { ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="itflow-asset-icon bg-warning-subtle text-warning-emphasis" aria-hidden="true"><i class="fas fa-hourglass-end"></i></span>
                        <div>
                            <div class="fw-semibold">Deze offerte is verlopen</div>
                            <div class="small text-body-secondary">De offerte was geldig tot <?= formatDate($quote['quote_expire']) ?> - vraag ons om een bijgewerkte offerte.</div>
                        </div>
                    </div>
                <?php } elseif (in_array($status, ['Accepted', 'Invoiced'], true)) { ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="itflow-asset-icon bg-success-subtle text-success-emphasis" aria-hidden="true"><i class="fas fa-check"></i></span>
                        <div>
                            <div class="fw-semibold">Geaccepteerd - dank u wel</div>
                            <div class="small text-body-secondary">
                                <?php if (!empty($quote['quote_signed_at'])) { ?>Ondertekend door <?= escapeHtml($quote['quote_signed_name']) ?> op <?= escapeHtml(date('d-m-Y', strtotime($quote['quote_signed_at']))) ?>. <?php } ?>
                                Wij nemen contact op om te beginnen.
                            </div>
                        </div>
                    </div>
                    <?php if ($status === 'Accepted') { ?>
                        <button type="button" class="btn btn-outline-success w-100 mb-3" data-bs-toggle="modal" data-bs-target="#uploadFileModal">
                            <i class="fas fa-file-upload me-2"></i>Inkooporder sturen
                        </button>
                    <?php } ?>
                <?php } elseif ($status === 'Declined') { ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <span class="itflow-asset-icon bg-secondary-subtle text-secondary-emphasis" aria-hidden="true"><i class="fas fa-times"></i></span>
                        <div>
                            <div class="fw-semibold">Afgewezen</div>
                            <div class="small text-body-secondary">Moet er iets anders? Laat het ons weten, dan sturen wij een nieuwe.</div>
                        </div>
                    </div>
                <?php } else { ?>
                    <p class="small text-body-secondary mb-3">Aan deze offerte wordt nog gewerkt; er kan nog iets wijzigen.</p>
                <?php } ?>

                <div class="d-flex gap-2">
                    <a class="btn btn-outline-primary flex-fill" href="guest_post.php?export_quote_pdf=<?= $quote_id ?>&url_key=<?= $query_key ?>"><i class="fas fa-file-pdf me-2"></i>PDF downloaden</a>
                    <button type="button" class="btn btn-outline-secondary" onclick="window.print();" title="Afdrukken"><i class="fas fa-print"></i></button>
                </div>
            </div>
        </div>

        <?php if (!empty($company['company_email']) || !empty($company['phone_display'])) { ?>
            <div class="small text-body-secondary px-1">
                Vragen over deze offerte? Neem contact op met <?= escapeHtml($company['company_name']) ?>
                <?php if (!empty($company['company_email'])) { ?> via <a href="mailto:<?= escapeHtml($company['company_email']) ?>?subject=<?= rawurlencode("Offerte $number") ?>"><?= escapeHtml($company['company_email']) ?></a><?php } ?>
                <?php if (!empty($company['phone_display'])) { ?> of <?= escapeHtml($company['phone_display']) ?><?php } ?>.
            </div>
        <?php } ?>

    </div>
</div>

<?php if ($signing) { ?>
    <!-- Accepting is signing it -->
    <div class="modal fade" id="acceptQuoteModal" tabindex="-1" aria-labelledby="acceptQuoteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" action="guest_post.php" method="post" autocomplete="off">
                <input type="hidden" name="quote_id" value="<?= $quote_id ?>">
                <input type="hidden" name="url_key" value="<?= escapeHtml($url_key) ?>">
                <input type="hidden" name="quote_hash" value="<?= escapeHtml(quoteSignHash($quote, $items)) ?>">
                <div class="modal-header bg-dark">
                    <h5 class="modal-title" id="acceptQuoteTitle"><i class="fas fa-fw fa-file-signature me-2"></i><?= escapeHtml($number) ?> accepteren en ondertekenen</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Sluiten"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">
                        Dat zijn <strong><?= escapeHtml($totals['recurring'] ? quoteAmountText($totals['groups'], $currency) : billingMoney($totals['total'], $currency)) ?></strong>. Teken hieronder om te accepteren - wij krijgen direct bericht en nemen contact op om te beginnen.
                    </p>
                    <div class="mb-3">
                        <label class="form-label" for="acceptNote">Opmerking voor ons</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-comment"></i></span>
                            <textarea class="form-control" id="acceptNote" name="note" rows="2" maxlength="2000" placeholder="Optioneel - een inkoopordernummer, wanneer te beginnen, wie de contactpersoon is"></textarea>
                        </div>
                    </div>
                    <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/contract_signature_pad.php'; ?>
                </div>
                <div class="modal-footer">
                    <button type="submit" name="accept_quote" value="1" class="btn btn-success fw-bold"><i class="fas fa-file-signature me-2"></i>Accepteren en ondertekenen</button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Annuleren</button>
                </div>
            </form>
        </div>
    </div>
    <script src="<?= staticFileUrl('/js/signature_pad.js') ?>"></script>
<?php } ?>

<?php if ($status === 'Accepted') { ?>
    <!-- A purchase order, back to us -->
    <div class="modal fade" id="uploadFileModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-dark">
                    <h5 class="modal-title"><i class="fas fa-fw fa-file-upload me-2"></i>Inkooporder sturen</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Sluiten"></button>
                </div>
                <form action="guest_post.php" method="post" enctype="multipart/form-data" autocomplete="off">
                    <input type="hidden" name="quote_id" value="<?= $quote_id ?>">
                    <input type="hidden" name="url_key" value="<?= escapeHtml($url_key) ?>">
                    <div class="modal-body">
                        <label class="form-label" for="quoteUploadFile">PDF-bestand</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-fw fa-file-pdf"></i></span>
                            <input type="file" class="form-control" name="file[]" id="quoteUploadFile" accept=".pdf" required>
                        </div>
                        <div class="form-text">Een inkooporder, of iets anders voor ons bij <?= escapeHtml($number) ?> - het komt direct bij ons binnen.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" name="guest_quote_upload_file" class="btn btn-primary fw-bold"><i class="fas fa-upload me-2"></i>Versturen</button>
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal"><i class="fas fa-times me-2"></i>Annuleren</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php } ?>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
