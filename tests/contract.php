<?php
// The contract document, in all its wordings. ITFlow compares it by its hash with what was sent and signed,
// so it has to come out of the Dutch version exactly as it does upstream.
require __DIR__ . '/boot.php';
$row = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT * FROM contracts LEFT JOIN clients ON client_id = contract_client_id LIMIT 1'));
foreach ([[12, 1, 30, 4, 30], [1, 0, 0, 0, 0], [18, 1, 60, 0, 14], [24, 1, 1, 12.5, 30]] as $values) {
    foreach ([0, 1] as $unlimited) {
        $contract = array_combine(['contract_term_months', 'contract_auto_renew', 'contract_notice_days', 'contract_monthly_hours', 'contract_net_terms'], $values)
            + ['contract_unlimited_hours' => $unlimited] + $row;
        foreach ([0, 1, 2] as $wording) {
            echo contractDocumentHtml($contract, '2026-06-01', $wording), "\n";
        }
    }
}
