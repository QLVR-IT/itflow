<?php
// Sample records - ITFlow's own for its mail previews, and one of each for the rest of the client portal
require __DIR__ . '/boot.php';
$insert = function ($sql) use ($mysqli) {
    mysqli_query($mysqli, $sql);
    return mysqli_insert_id($mysqli);
};
$ids = emailPreviewSample();
$client = $ids['client_id'];
$insert("UPDATE users SET user_password = '" . password_hash($argv[2], PASSWORD_DEFAULT) . "' WHERE user_id = " . $ids['alex_user']);
$insert("INSERT INTO invoices SET invoice_prefix = 'INV-', invoice_number = 900, invoice_scope = 'Beheer', invoice_status = 'Sent', invoice_date = CURDATE() - INTERVAL 60 DAY,
    invoice_due = CURDATE() - INTERVAL 40 DAY, invoice_amount = 500, invoice_currency_code = 'EUR', invoice_url_key = 'x', invoice_category_id = 0, invoice_client_id = $client");
$ids['recurring_invoice'] = $insert("INSERT INTO recurring_invoices SET recurring_invoice_prefix = 'REC-', recurring_invoice_number = 1, recurring_invoice_scope = 'Beheer',
    recurring_invoice_frequency = 'month', recurring_invoice_next_date = CURDATE() + INTERVAL 5 DAY, recurring_invoice_status = 1, recurring_invoice_amount = 99,
    recurring_invoice_currency_code = 'EUR', recurring_invoice_category_id = 0, recurring_invoice_client_id = $client");
$ids['asset'] = $insert("INSERT INTO assets SET asset_type = 'Laptop', asset_name = 'LT-001', asset_make = 'Dell', asset_status = 'Deployed',
    asset_warranty_expire = CURDATE() + INTERVAL 40 DAY, asset_client_id = $client");
$insert("INSERT INTO domains SET domain_name = 'example.com', domain_expire = CURDATE() + INTERVAL 20 DAY, domain_client_id = $client");
$insert("INSERT INTO certificates SET certificate_name = 'www', certificate_domain = 'www.example.com', certificate_issued_by = 'CA', certificate_expire = CURDATE() + INTERVAL 10 DAY, certificate_client_id = $client");
$insert("INSERT INTO software SET software_name = 'Office', software_type = 'Software', software_expire = CURDATE() + INTERVAL 10 DAY, software_client_id = $client");
$ids['contract'] = $insert("INSERT INTO contracts SET contract_name = 'Beheercontract', contract_status = 'Active', contract_type = 'managed',
    contract_details = '<p>[SLA]</p><p>[Term] - [Renewal] - [Net Terms] - [Date] - [Monthly Hours] - [Notice]</p>', contract_client_id = $client, contract_contact_id = {$ids['alex']},
    contract_start_date = '2026-01-01', contract_term_months = 12, contract_auto_renew = 1, contract_notice_days = 30, contract_monthly_hours = 4, contract_net_terms = 30,
    contract_rate_standard = 95, contract_rate_after_hours = 140");
$key = fn($table, $column, $id_column, $id) => mysqli_fetch_row(mysqli_query($mysqli, "SELECT $column FROM $table WHERE $id_column = " . intval($id)))[0];
$ids['pages'] = [
    '/guest/guest_view_invoice.php?invoice_id=' . $ids['invoice'] . '&url_key=' . $key('invoices', 'invoice_url_key', 'invoice_id', $ids['invoice']),
    '/guest/guest_view_quote.php?quote_id=' . $ids['quote'] . '&url_key=' . $key('quotes', 'quote_url_key', 'quote_id', $ids['quote']),
    '/guest/guest_view_ticket.php?ticket_id=' . $ids['ticket'] . '&url_key=' . $key('tickets', 'ticket_url_key', 'ticket_id', $ids['ticket']),
    '/guest/guest_approve_ticket_task.php?task_approval_id=' . $ids['approval'] . '&url_key=' . $key('task_approvals', 'approval_url_key', 'approval_id', $ids['approval']),
];
echo json_encode($ids);
