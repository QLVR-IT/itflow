<?php

/*
 * An invoice as the client opens it from its link - the invoice on the
 * left, as it prints; on the right what is owed and by when, that autopay
 * pays it on its due date when it does, Pay Now when it can be paid online, the PDF, Set up autopay when the recurring
 * invoice it came from offers it, the payments made, and everything else
 * they owe with a link to each. Opening it marks a sent invoice viewed and
 * tells the agents.
 */

require_once "includes/inc_all_guest.php";

$invoice = billingRow('invoice', intval($_GET['invoice_id'] ?? 0), false);
$url_key = (string) ($_GET['url_key'] ?? '');

if (!$invoice || (string) $invoice['invoice_url_key'] === '' || !hash_equals((string) $invoice['invoice_url_key'], $url_key)) {
    echo guestDeadEndHtml('fa-file-invoice-dollar', "Deze factuurlink werkt niet", "De link is misschien verkeerd overgenomen of vervangen. Vraag de afzender om een nieuwe link.");
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
    exit();
}

// Paid long enough ago - its link has stopped working (functions/guest_link.php)
if (guestLinkExpired('invoice', $invoice['invoice_id'])) {
    echo guestLinkExpiredHtml('invoice');
    require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
    exit();
}

$invoice_id = intval($invoice['invoice_id']);
$client_id = intval($invoice['client_id']);
$number = billingNumber('invoice', $invoice);
$status = (string) $invoice['invoice_status'];
$currency = (string) $invoice['invoice_currency_code'];
$money = function ($amount) use ($currency) {
    return escapeHtml(billingMoney($amount, $currency));
};

billingGuestViewed('invoice', $invoice);

$items = billingItems('invoice', $invoice_id);
$totals = billingTotals('invoice', $invoice, $items);
$payments = invoicePayments($invoice_id);
$state = invoiceState($invoice, invoicePaid($invoice_id));
$company = billingCompany();
$open_invoices = billingClientOpenInvoices($client_id);
$open_total = 0;
foreach ($open_invoices as $open) {
    $open_total += floatval($open['invoice_amount']) - floatval($open['paid']);
}
$query_key = rawurlencode($url_key);

// Paying online - through Stripe, under its limit, when there is something to pay
$stripe = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT payment_provider_id, payment_provider_threshold FROM payment_providers WHERE payment_provider_active = 1 AND payment_provider_name = 'Stripe' LIMIT 1"));
$pay_url = '';
if ($stripe && invoiceCanPay($invoice, $state) && (floatval($stripe['payment_provider_threshold']) == 0 || floatval($stripe['payment_provider_threshold']) > floatval($invoice['invoice_amount']))) {
    $stripe_customer = mysqli_fetch_row(mysqli_query($mysqli, "SELECT payment_provider_client FROM client_payment_provider WHERE client_id = $client_id AND payment_provider_id = " . intval($stripe['payment_provider_id']) . " LIMIT 1"));
    $pay_url = ($stripe_customer ? 'guest_pay_invoice_stripe.php' : 'guest_pay_setup_stripe_customer.php') . "?invoice_id=$invoice_id&url_key=$query_key";
}
// The card fee on paying by card, when the client pays one (functions/billing_pay.php)
$card_fee = $pay_url ? billingCardFeeCents(intval(round($state['balance'] * 100)), billingCardFeeFor($client_id)) / 100 : 0;
// Paid by its recurring invoice's autopay on the due date - said, so it isn't paid twice, while that will go through
$autopay = $state['state'] === 'open' ? invoiceAutopay($invoice) : null;
if ($autopay && !invoiceAutopayWillPay($invoice, $autopay)) {
    $autopay = null;
}
// Autopay on, but this is past its due date - autopay only charges on the day
$autopay_missed = !$autopay && invoiceCanPay($invoice, $state) && invoiceAutopay($invoice) && !invoiceAutopayWillPay($invoice, ['problem' => '', 'failed' => null]);
// No autopay on the recurring invoice it came from - offered, to set up from here (functions/billing_pay.php)
$autopay_offer = autopayOffer($invoice);

$paper = [
    'type' => 'invoice',
    'row' => $invoice,
    'items' => $items,
    'totals' => $totals,
    'paid' => $state['paid'],
    'balance' => $state['balance'],
];

?>

<div class="row g-3 my-1">

    <div class="col-lg-8 itflow-paper-col">
        <?php require $_SERVER['DOCUMENT_ROOT'] . '/includes/billing_paper.php'; ?>
    </div>

    <div class="col-lg-4 d-print-none">

        <!-- What is owed, and paying it -->
        <div class="card mb-3">
            <div class="card-body">
                <?php if ($state['state'] === 'paid') { ?>
                    <div class="d-flex align-items-center gap-3">
                        <span class="itflow-asset-icon bg-success-subtle text-success-emphasis" aria-hidden="true"><i class="fas fa-check"></i></span>
                        <div>
                            <div class="fw-semibold">Volledig betaald</div>
                            <div class="small text-body-secondary"><?= $payments ? 'Op ' . formatDate($payments[0]['payment_date']) . ' - dank u wel.' : 'Dank u wel.' ?></div>
                        </div>
                    </div>
                <?php } elseif (in_array($state['state'], ['cancelled', 'nonbillable'], true)) { ?>
                    <div class="d-flex align-items-center gap-3">
                        <span class="itflow-asset-icon bg-secondary-subtle text-secondary-emphasis" aria-hidden="true"><i class="fas fa-ban"></i></span>
                        <div>
                            <div class="fw-semibold"><?= $state['state'] === 'cancelled' ? 'Geannuleerd' : 'Niets te betalen' ?></div>
                            <div class="small text-body-secondary">Op deze factuur staat niets meer open.</div>
                        </div>
                    </div>
                <?php } else { ?>
                    <div class="itflow-billing-stat-label">Te betalen</div>
                    <div class="itflow-billing-stat-value mb-1 <?= $state['state'] === 'overdue' ? 'text-danger-emphasis' : '' ?>"><?= $money($state['balance']) ?></div>
                    <div class="mb-3"><?= invoiceDuePill($state) ?: '<span class="small text-body-secondary">Vervalt ' . formatDate($invoice['invoice_due']) . '</span>' ?></div>
                    <?php if ($autopay) { ?>
                        <div class="alert alert-success py-2 small d-flex align-items-start gap-2 mb-3">
                            <i class="<?= escapeHtml($autopay['icon']) ?> fa-fw mt-1"></i>
                            <span><?= $autopay['card'] ? 'Automatisch betalen schrijft af van ' . escapeHtml($autopay['method']) . ($card_fee > 0 ? ' ' . $money($state['balance'] + $card_fee) . ', met ' . $money($card_fee) . ' kaartkosten,' : '') : 'Dit wordt automatisch betaald met ' . escapeHtml($autopay['method']) ?>
 op <?= escapeHtml(date('d-m', strtotime($invoice['invoice_due']))) ?> - u hoeft niets te doen, tenzij u liever nu betaalt.</span>
                        </div>
                    <?php } elseif ($autopay_missed) { ?>
                        <div class="alert alert-warning py-2 small d-flex align-items-start gap-2 mb-3">
                            <i class="fas fa-exclamation-triangle fa-fw mt-1"></i>
                            <span>Automatisch betalen werkt alleen op de vervaldatum en betaalt deze factuur dus niet<?= $pay_url ? ' - betaal hier' : '' ?>.</span>
                        </div>
                    <?php } ?>
                    <?php if ($pay_url) { ?>
                        <a class="btn btn-success btn-lg w-100 mb-2" href="<?= escapeHtml($pay_url) ?>"><i class="fas fa-credit-card me-2"></i>Nu betalen</a>
                        <div class="small text-body-secondary text-center mb-3"><i class="fas fa-lock me-1"></i>Veilig, met kaart<?= $card_fee > 0 ? ' - plus ' . $money($card_fee) . ' kaartkosten' : '' ?></div>
                    <?php } ?>
                <?php } ?>
                <div class="d-flex gap-2 <?= $state['state'] === 'paid' || in_array($state['state'], ['cancelled', 'nonbillable'], true) ? 'mt-3' : '' ?>">
                    <a class="btn btn-outline-primary flex-fill" href="guest_post.php?export_invoice_pdf=<?= $invoice_id ?>&url_key=<?= $query_key ?>"><i class="fas fa-file-pdf me-2"></i>PDF downloaden</a>
                    <button type="button" class="btn btn-outline-secondary" onclick="window.print();" title="Afdrukken"><i class="fas fa-print"></i></button>
                </div>
            </div>
        </div>

        <?php if ($autopay_offer) { ?>
            <div class="card mb-3 border-primary-subtle" data-autopay-offer>
                <div class="card-body d-flex align-items-start gap-3">
                    <span class="itflow-asset-icon bg-primary-subtle text-primary-emphasis" aria-hidden="true"><i class="fas fa-sync-alt"></i></span>
                    <div>
                        <div class="fw-semibold">Voortaan automatisch betalen</div>
                        <p class="small text-body-secondary mb-2">Stel automatisch betalen één keer in. De factuur voor <?= escapeHtml($autopay_offer['title']) ?> wordt dan per <?= escapeHtml($autopay_offer['period']) ?> op de vervaldatum van uw kaart afgeschreven<?= $autopay_offer['this_invoice'] ? ' - deze ook' : '' ?>. Het duurt een minuut, zonder inloggen.</p>
                        <a class="btn btn-outline-primary btn-sm" href="guest_autopay.php?invoice_id=<?= $invoice_id ?>&url_key=<?= $query_key ?>"><i class="fas fa-sync-alt me-2"></i>Automatisch betalen instellen</a>
                    </div>
                </div>
            </div>
        <?php } ?>

        <?php if ($payments) { ?>
            <div class="card mb-3">
                <div class="card-header"><h3 class="card-title mb-0"><i class="fas fa-fw fa-receipt text-secondary me-2"></i>Betalingen</h3></div>
                <div class="list-group list-group-flush">
                    <?php foreach ($payments as $payment) { ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-semibold itflow-money"><?= escapeHtml(billingMoney($payment['payment_amount'], $payment['payment_currency_code'])) ?></div>
                                <div class="small text-body-secondary"><?= escapeHtml(implode(' · ', array_filter([$payment['payment_method'], $payment['payment_reference']]))) ?></div>
                            </div>
                            <span class="small text-body-secondary"><?= formatDate($payment['payment_date']) ?></span>
                        </div>
                    <?php } ?>
                </div>
            </div>
        <?php } ?>

        <?php if ($open_invoices && !(count($open_invoices) === 1 && intval($open_invoices[0]['invoice_id']) === $invoice_id)) { ?>
            <!-- Everything else they owe -->
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center">
                    <h3 class="card-title mb-0 me-auto"><i class="fas fa-fw fa-file-alt text-secondary me-2"></i>Uw account</h3>
                    <span class="fw-semibold itflow-money"><?= escapeHtml(billingMoney($open_total, $currency)) ?></span>
                </div>
                <div class="list-group list-group-flush">
                    <?php foreach ($open_invoices as $open) {
                        $open_id = intval($open['invoice_id']);
                        $open_state = invoiceState($open, $open['paid']); ?>
                        <a class="list-group-item list-group-item-action d-flex align-items-center gap-2 <?= $open_id === $invoice_id ? 'active' : '' ?>"
                            href="guest_view_invoice.php?invoice_id=<?= $open_id ?>&url_key=<?= rawurlencode((string) $open['invoice_url_key']) ?>">
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold"><?= escapeHtml($open['invoice_prefix'] . $open['invoice_number']) ?></div>
                                <div class="small text-truncate <?= $open_id === $invoice_id ? '' : 'text-body-secondary' ?>"><?= escapeHtml($open['invoice_scope']) ?: 'Datum ' . formatDate($open['invoice_date']) ?></div>
                            </div>
                            <div class="text-end">
                                <div class="itflow-money small fw-semibold"><?= escapeHtml(billingMoney($open_state['balance'], $open['invoice_currency_code'])) ?></div>
                                <?php if ($open_id !== $invoice_id) { ?><?= invoiceDuePill($open_state) ?><?php } ?>
                            </div>
                        </a>
                    <?php } ?>
                </div>
            </div>
        <?php } ?>

        <?php if (!empty($company['company_email']) || !empty($company['phone_display'])) { ?>
            <div class="small text-body-secondary px-1">
                Vragen over deze factuur? Neem contact op met <?= escapeHtml($company['company_name']) ?>
                <?php if (!empty($company['company_email'])) { ?> via <a href="mailto:<?= escapeHtml($company['company_email']) ?>?subject=<?= rawurlencode("Factuur $number") ?>"><?= escapeHtml($company['company_email']) ?></a><?php } ?>
                <?php if (!empty($company['phone_display'])) { ?> of <?= escapeHtml($company['phone_display']) ?><?php } ?>.
            </div>
        <?php } ?>

    </div>
</div>

<?php require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/footer.php';
