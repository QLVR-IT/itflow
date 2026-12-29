<?php
/*
 * Client Portal
 * An invoice - as it prints, with what is owed and by when alongside, Pay,
 * the PDF, autopay offered when the recurring invoice it came from has none
 * (with what is past due from it to pay now too), or, when it has autopay
 * and this is past its due date, that autopay won't pay it,
 * the payments made with their receipts, and the recurring invoice it came
 * from. On a phone, what is owed comes first.
 *
 * SCOPING: the invoice must be the session's client's, and not a draft.
 */

header("Content-Security-Policy: default-src 'self'");

require_once "includes/inc_all.php";

portalBillingGate();

$invoice = billingRow('invoice', intval($_GET['id'] ?? 0), false);
if (!$invoice || intval($invoice['client_id']) !== $session_client_id || $invoice['invoice_status'] === 'Draft') { ?>
    <a class="itflow-portal-back" href="invoices.php"><i class="fas fa-chevron-left"></i>Facturen</a>
    <section class="itflow-portal-panel">
        <?= emptyStateHtml(['title' => "Deze factuur staat hier niet", 'text' => 'De factuur is misschien vervangen, of de link klopt niet helemaal.', 'icon' => 'fa-file-invoice-dollar', 'filtered' => false,
            'actions' => [['label' => 'Alle facturen', 'href' => 'invoices.php', 'icon' => 'fa-arrow-left']]]) ?>
    </section>
    <?php
    require_once "includes/footer.php";
    exit;
}

$invoice_id = intval($invoice['invoice_id']);
$number = billingNumber('invoice', $invoice);
$currency = (string) $invoice['invoice_currency_code'];

portalBillingViewed('invoice', $invoice);

$items = billingItems('invoice', $invoice_id);
$totals = billingTotals('invoice', $invoice, $items);
$payments = invoicePayments($invoice_id);
$state = portalInvoiceState($invoice, invoicePaid($invoice_id));
$company = billingCompany();
$owing = in_array($state['state'], ['open', 'overdue'], true) && invoiceCanPay($invoice, $state);
$cards = billingStripeProvider() !== null;
$can_pay = $owing && $cards && billingOnlinePayAllowed($state['balance']);
// The card fee on paying the balance by card, when the client pays one - autopay adds it too
$fee_rates = $cards ? billingCardFeeFor($session_client_id) : null;
$card_fee = billingCardFeeCents(intval(round($state['balance'] * 100)), $fee_rates) / 100;

// The other invoices still owed, to pay with this one
$others = array_filter(billingClientOpenInvoices($session_client_id), function ($row) use ($invoice_id) {
    return intval($row['invoice_id']) !== $invoice_id;
});

// The recurring invoice it came from - and the card that pays it, when autopay is on
$recurring = intval($invoice['invoice_recurring_invoice_id'] ?? 0) ? billingRow('recurring', $invoice['invoice_recurring_invoice_id'], false) : null;
if ($recurring && intval($recurring['client_id']) !== $session_client_id) {
    $recurring = null;
}
$autopay_card = null;
if ($recurring && $owing && intval($recurring['recurring_payment_saved_payment_id']) && invoiceAutopayWillPay($invoice, invoiceAutopay($invoice))) {
    foreach (billingSavedCards($session_client_id) as $card) {
        if (intval($card['saved_payment_id']) === intval($recurring['recurring_payment_saved_payment_id'])) {
            $autopay_card = $card['card'];
        }
    }
}
// Autopay on, but this is past its due date - autopay only charges on the day
$autopay_missed = $recurring && $owing && intval($recurring['recurring_payment_id'] ?? 0) && !invoiceAutopayWillPay($invoice, ['problem' => '', 'failed' => null]);
// No autopay on it - offered: turned on with a card they have saved, or set up from the invoice's own link with a new one (functions/billing_pay.php)
$autopay_offer = $recurring ? autopayOffer($invoice) : null;
$offer_cards = $autopay_offer ? array_filter(billingSavedCards($session_client_id), function ($card) {
    return !$card['card']['expired'];
}) : [];
$offer_past_due = $offer_cards ? autopayPastDue($autopay_offer['recurring']) : null;

$paper = [
    'type' => 'invoice',
    'row' => $invoice,
    'items' => $items,
    'totals' => $totals,
    'paid' => $state['paid'],
    'balance' => $state['balance'],
    'client' => true,
];
?>

<a class="itflow-portal-back d-print-none" href="invoices.php"><i class="fas fa-chevron-left"></i>Facturen</a>

<div class="itflow-portal-page-head d-print-none">
    <div>
        <h1>Factuur <?= escapeHtml($number) ?></h1>
        <p><?= trim((string) $invoice['invoice_scope']) !== '' ? escapeHtml($invoice['invoice_scope']) : 'Datum ' . escapeHtml(date('d-m-Y', strtotime($invoice['invoice_date']))) ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="pdf.php?invoice=<?= $invoice_id ?>"><i class="fas fa-file-pdf me-2"></i>PDF downloaden</a>
        <button type="button" class="btn btn-outline-secondary" data-portal-print title="Afdrukken"><i class="fas fa-print"></i><span class="visually-hidden">Afdrukken</span></button>
    </div>
</div>

<div class="row g-4">

    <div class="col-lg-4 order-lg-2 d-print-none">

        <section class="itflow-portal-panel mb-4">
            <div class="itflow-portal-panel-body">
                <?php if ($state['state'] === 'paid') { ?>
                    <div class="itflow-portal-outcome">
                        <span class="itflow-portal-outcome-icon is-success" aria-hidden="true"><i class="fas fa-check"></i></span>
                        <div>
                            <div class="fw-semibold">Volledig betaald</div>
                            <div class="small text-body-secondary"><?= $payments ? 'Op ' . escapeHtml(date('d-m-Y', strtotime($payments[0]['payment_date']))) . ' - dank u wel.' : 'Dank u wel.' ?></div>
                        </div>
                    </div>
                <?php } elseif (!$owing) { ?>
                    <div class="itflow-portal-outcome">
                        <span class="itflow-portal-outcome-icon" aria-hidden="true"><i class="fas fa-ban"></i></span>
                        <div>
                            <div class="fw-semibold"><?= $state['state'] === 'cancelled' ? 'Geannuleerd' : 'Niets te betalen' ?></div>
                            <div class="small text-body-secondary">Op deze factuur staat niets meer open.</div>
                        </div>
                    </div>
                <?php } else { ?>
                    <div class="itflow-billing-stat-label">Te betalen</div>
                    <div class="itflow-portal-big-amount itflow-money<?= $state['state'] === 'overdue' ? ' text-danger-emphasis' : '' ?>"><?= escapeHtml(billingMoney($state['balance'], $currency)) ?></div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <?= portalStateBadge($state) ?>
                        <?php if ($state['class'] !== 'itflow-portal-state-new') { // "Due Nov 30" already says when ?>
                            <span class="small text-body-secondary">Vervalt <?= escapeHtml(date('d-m-Y', strtotime($invoice['invoice_due']))) ?></span>
                        <?php } ?>
                    </div>
                    <?php if ($state['paid'] > 0) { ?>
                        <p class="small text-body-secondary mb-3"><?= escapeHtml(billingMoney($state['paid'], $currency)) ?> van <?= escapeHtml(billingMoney($invoice['invoice_amount'], $currency)) ?> al betaald.</p>
                    <?php } ?>
                    <?php if ($autopay_card) { ?>
                        <div class="itflow-portal-note mb-3">
                            <i class="<?= escapeHtml($autopay_card['icon']) ?> fa-fw"></i>
                            <span>Automatisch betalen schrijft <?= escapeHtml($autopay_card['label']) ?><?= $card_fee > 0 ? ' ' . escapeHtml(billingMoney($state['balance'] + $card_fee, $currency)) . ', met ' . escapeHtml(billingMoney($card_fee, $currency)) . ' kaartkosten,' : '' ?> af op <?= escapeHtml(date('d-m', strtotime($invoice['invoice_due']))) ?> - u hoeft niets te doen, tenzij u liever nu betaalt.</span>
                        </div>
                    <?php } ?>
                    <?php if ($autopay_missed) { ?>
                        <div class="itflow-portal-note mb-3">
                            <i class="fas fa-exclamation-triangle fa-fw text-warning"></i>
                            <span>Automatisch betalen werkt alleen op de vervaldatum en betaalt deze factuur dus niet<?= $can_pay ? ' - betaal hier' : '' ?>.</span>
                        </div>
                    <?php } ?>
                    <?php if ($can_pay) { ?>
                        <a class="btn btn-success btn-lg w-100" href="unpaid_invoices.php?select=<?= $invoice_id ?>"><i class="fas fa-credit-card me-2"></i><?= escapeHtml(billingMoney($state['balance'], $currency)) ?> betalen</a>
                        <?php if ($card_fee > 0) { ?>
                            <div class="small text-body-secondary text-center mt-2" title="<?= escapeHtml(billingCardFeeTerms($fee_rates, $currency)) ?>">Plus <?= escapeHtml(billingMoney($card_fee, $currency)) ?> kaartkosten</div>
                        <?php } ?>
                        <?php if ($others) { ?>
                            <div class="text-center mt-2"><a class="small" href="unpaid_invoices.php">Of betaal samen met uw <?= count($others) ?> andere open <?= count($others) === 1 ? 'factuur' : 'facturen' ?></a></div>
                        <?php } ?>
                    <?php } elseif ($cards) { ?>
                        <p class="small text-body-secondary mb-0">Deze factuur is te hoog om hier met een kaart te betalen - betaal op een andere manier, of <a href="<?= escapeHtml(portalAskUrl("Factuur $number betalen")) ?>">vraag het ons</a>.</p>
                    <?php } else { ?>
                        <p class="small text-body-secondary mb-0">Gebruik voor de betaling de gegevens op de factuur, of <a href="<?= escapeHtml(portalAskUrl("Factuur $number betalen")) ?>">vraag het ons</a> hoe het kan.</p>
                    <?php } ?>
                <?php } ?>
            </div>
        </section>

        <?php if ($autopay_offer) { ?>
            <section class="itflow-portal-panel mb-4" data-autopay-offer>
                <div class="itflow-portal-panel-body">
                    <div class="fw-semibold mb-1"><i class="fas fa-sync-alt text-primary me-2"></i>Voortaan automatisch betalen</div>
                    <p class="small text-body-secondary mb-3">Stel automatisch betalen één keer in. De factuur voor <?= escapeHtml($autopay_offer['title']) ?> wordt dan per <?= escapeHtml($autopay_offer['period']) ?> op de vervaldatum van uw kaart afgeschreven<?= $autopay_offer['this_invoice'] ? ' - deze ook' : '' ?>.</p>
                    <?php if ($offer_cards) { ?>
                        <form action="post.php" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                            <input type="hidden" name="set_recurring_payment" value="1">
                            <input type="hidden" name="recurring_invoice_id" value="<?= intval($recurring['recurring_invoice_id']) ?>">
                            <div class="input-group mb-2">
                                <span class="input-group-text"><i class="fas fa-fw fa-credit-card"></i></span>
                                <select class="form-select select2" name="saved_payment_id" aria-label="Kaart voor de afschrijving">
                                    <?php foreach (array_reverse($offer_cards) as $card) { ?>
                                        <option value="<?= intval($card['saved_payment_id']) ?>">Betalen met <?= escapeHtml($card['card']['label']) ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <?php if ($offer_past_due) { ?>
                                <div class="mb-3"><?= autopayPastDueCheckHtml($offer_past_due, 'autopayPastDue') ?></div>
                            <?php } ?>
                            <button type="submit" class="btn btn-outline-primary w-100"><i class="fas fa-sync-alt me-2"></i>Automatisch betalen aanzetten</button>
                            <div class="form-text"><?= escapeHtml(autopayConsentText($autopay_offer)) ?> <a href="<?= escapeHtml($autopay_offer['url']) ?>">Andere kaart gebruiken</a></div>
                        </form>
                    <?php } else { ?>
                        <a class="btn btn-outline-primary w-100" href="<?= escapeHtml($autopay_offer['url']) ?>"><i class="fas fa-sync-alt me-2"></i>Automatisch betalen instellen</a>
                    <?php } ?>
                </div>
            </section>
        <?php } ?>

        <?php if ($payments) { ?>
            <section class="itflow-portal-panel mb-4">
                <div class="itflow-portal-panel-head">
                    <h2><i class="fas fa-receipt"></i>Betalingen</h2>
                </div>
                <ul class="itflow-portal-list">
                    <?php foreach ($payments as $payment) { ?>
                        <li>
                            <a class="itflow-portal-todo" href="receipt.php?id=<?= intval($payment['payment_id']) ?>">
                                <span class="itflow-portal-todo-main">
                                    <div class="itflow-money"><?= escapeHtml(billingMoney($payment['payment_amount'], $payment['payment_currency_code'])) ?></div>
                                    <div><?= escapeHtml(billingPaymentMethodText($payment['payment_method'], $payment['payment_reference'])) ?> · <?= escapeHtml(date('d-m-Y', strtotime($payment['payment_date']))) ?></div>
                                </span>
                                <span class="small text-body-secondary">Betaalbewijs<i class="fas fa-chevron-right ms-2"></i></span>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            </section>
        <?php } ?>

        <?php if ($recurring) { ?>
            <section class="itflow-portal-panel mb-4">
                <a class="itflow-portal-todo" href="recurring_invoice.php?id=<?= intval($recurring['recurring_invoice_id']) ?>">
                    <span class="itflow-portal-todo-icon is-info"><i class="fas fa-redo-alt"></i></span>
                    <span class="itflow-portal-todo-main">
                        <div><?= escapeHtml(trim((string) $recurring['recurring_invoice_scope']) !== '' ? $recurring['recurring_invoice_scope'] : billingNumber('recurring', $recurring)) ?></div>
                        <div><?= escapeHtml(strtolower(recurringInvoiceFrequencies()[$recurring['recurring_invoice_frequency']] ?? $recurring['recurring_invoice_frequency'])) ?> gefactureerd - bekijk wat eronder valt</div>
                    </span>
                    <i class="fas fa-chevron-right text-body-secondary small"></i>
                </a>
            </section>
        <?php } ?>

        <p class="small text-body-secondary px-1">
            Vragen over deze factuur? <a href="<?= escapeHtml(portalAskUrl("Vraag over factuur $number")) ?>">Stel uw vraag</a><?php if (!empty($company['phone_display'])) { ?> of bel <?= escapeHtml($company['phone_display']) ?><?php } ?>.
        </p>

    </div>

    <div class="col-lg-8 order-lg-1 itflow-paper-col">
        <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/billing_paper.php'; ?>
    </div>

</div>

<?php
require_once "includes/footer.php";
