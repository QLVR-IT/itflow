<?php

/** Stripe's checkout session on its return - checkout, or session_id from before (a web application firewall takes session_id with no Referer for session fixation) */
function guestCheckoutSessionId() {
    foreach (['checkout', 'session_id'] as $name) {
        if (isset($_GET[$name]) && is_string($_GET[$name])) {
            return $_GET[$name];
        }
    }
    return '';
}

require_once "../config.php";
require_once "../functions.php";
require_once "../includes/load_global_settings.php";

require_once __DIR__ . "/../includes/session_init.php";

require_once "../includes/inc_set_timezone.php"; // Must be included after session_start to work

// logAudit() reads these globals - without them guest audit rows have no IP
$session_ip = escapeSql(getIP());
$session_user_agent = escapeSql($_SERVER['HTTP_USER_AGENT'] ?? '');

/*
 * A quote accepted or declined from its guest page (guest_view_quote.php) -
 * posted, never a link: mail scanners and link previews open links, and must
 * not answer a quote. Its link key is the only proof, matched exactly.
 * Accepting is signing it - the pad's fields, checked by
 * contractSignatureFromInput(), and the quote's fingerprint as it was open.
 */
if (isset($_POST['quote_id'], $_POST['url_key']) && (isset($_POST['accept_quote']) || isset($_POST['decline_quote']))) {

    // The answer and what follows it - functions/billing.php, shared with the client portal
    $accept = isset($_POST['accept_quote']);
    $quote_id = intval($_POST['quote_id']);
    $url_key = is_string($_POST['url_key']) ? $_POST['url_key'] : '';
    $quote_key = (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT quote_url_key FROM quotes WHERE quote_id = $quote_id"))[0] ?? '');

    if ($quote_key !== '' && hash_equals($quote_key, $url_key)) {

        $by = ['via' => 'link', 'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000)];
        if ($accept) {
            [$signed, $error] = contractSignatureFromInput($_POST);
            if ($error !== '') {
                flashAlert(escapeHtml($error) . ' De offerte is nog niet geaccepteerd.', 'error');
                redirect();
            }
            $by += ['signed' => $signed, 'hash' => (string) ($_POST['quote_hash'] ?? '')];
        }
        $answer = billingQuoteAnswer($quote_id, $accept, $by);

        if (!$answer['ok']) {
            flashAlert($answer['error'], 'error');
            redirect();
        }

        $number = escapeHtml(billingNumber('quote', billingRow('quote', $quote_id, false)));
        flashAlert($accept ? "Dank u wel - offerte <strong>$number</strong> is geaccepteerd en ons team weet ervan" : "Offerte <strong>$number</strong> afgewezen - bedankt dat u het laat weten");

        redirect();

    } else {
        exit("Deze offertelink werkt niet - open hem opnieuw vanuit de mail.");
    }

}

/*
 * A contract signed from its link (guest_view_contract.php) - the round's id
 * and key are the only proof, matched exactly. Signed once, and only the
 * version on the page: a request withdrawn or replaced meanwhile isn't
 * signed. Who signed is the name given, noted as from the link.
 */
if (isset($_POST['sign_contract'])) {

    $round = contractSignaturesReady() ? contractSignatureByKey($_POST['contract_signature_id'] ?? 0, $_POST['key'] ?? '') : null;
    if (!$round) {
        http_response_code(404);
        exit("Deze contractlink werkt niet - open hem opnieuw vanuit de mail.");
    }
    $back = '/guest/guest_view_contract.php?id=' . intval($round['contract_signature_id']) . '&key=' . rawurlencode((string) $round['contract_signature_url_key']);
    $state = contractSignatureState($round);
    if (!in_array($state['key'], ['sent', 'viewed'], true)) {
        flashAlert($state['key'] === 'withdrawn' ? "Dit verzoek is ingetrokken, dus er is niet getekend" : "Het is al ondertekend", 'error');
        redirect($back);
    }
    if (!hash_equals((string) $round['contract_signature_document_hash'], (string) ($_POST['document_hash'] ?? ''))) {
        flashAlert("Het contract is gewijzigd terwijl u het open had - lees het opnieuw voordat u tekent", 'error');
        redirect($back);
    }
    [$f, $error] = contractSignatureFromInput($_POST);
    if ($error !== '') {
        flashAlert(escapeHtml($error) . ' Het is nog niet ondertekend.', 'error');
        redirect($back);
    }
    if (!contractSignatureClientSign($round, $f, 'link')) {
        flashAlert("Ondertekenen is niet gelukt - het is misschien net ingetrokken", 'error');
        redirect($back);
    }
    flashAlert("Ondertekend - dank u wel. Wij tekenen het ook en mailen u een exemplaar.");
    redirect($back);

}

if (isset($_GET['export_contract_pdf'])) {

    $round = contractSignaturesReady() ? contractSignatureByKey($_GET['id'] ?? 0, $_GET['key'] ?? '') : null;
    if (!$round) {
        http_response_code(404);
        exit("Deze contractlink werkt niet - open hem opnieuw vanuit de mail.");
    }
    billingPdfSend(contractPdf(contractRow(intval($round['contract_id'])), $round), true);

}

/*
 * The guest ticket page's buttons (guest_view_ticket.php): close or reopen a
 * resolved ticket, rate a closed one. Posted, never links - mail scanners and
 * link previews open links, and must not close a ticket. The ticket's link
 * key is the only proof, matched exactly (ticketByGuestKey()). Who pressed
 * it isn't known - the link goes to CCs too - so it is noted as from
 * the guest link, never as the contact. Each happens once: a second press,
 * or a ticket an agent has moved on since, just goes back to the page.
 */
if (isset($_POST['close_ticket']) || isset($_POST['reopen_ticket']) || isset($_POST['add_ticket_feedback'])) {

    $row = ticketByGuestKey($_POST['ticket_id'] ?? 0, $_POST['url_key'] ?? '');
    if (!$row) {
        http_response_code(404);
        exit("Deze ticketlink werkt niet - open hem opnieuw vanuit de mail.");
    }

    $ticket_id = intval($row['ticket_id']);
    $client_id = intval($row['ticket_client_id']);
    $reference = escapeSql(ticketReference($row));
    $back = ticketGuestPath($row);

    if (isset($_POST['close_ticket'])) {

        mysqli_query($mysqli, "UPDATE tickets SET ticket_status = 5, ticket_closed_at = NOW() WHERE ticket_id = $ticket_id AND ticket_resolved_at IS NOT NULL AND ticket_closed_at IS NULL");
        if (mysqli_affected_rows($mysqli) === 1) {
            syncTicketSlaClock($ticket_id);
            logTicketHistory($ticket_id, "The client closed the ticket from the guest link");
            mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Ticket closed by client (guest URL).', ticket_reply_type = 'Internal', ticket_reply_by = 0, ticket_reply_ticket_id = $ticket_id");
            logAudit("Ticket", "Edit", "Ticket $reference closed from its guest link", $client_id, $ticket_id);
            triggerCustomAction('ticket_close', $ticket_id);
            flashAlert("Ticket gesloten - dank u wel");
        }

    } elseif (isset($_POST['reopen_ticket'])) {

        mysqli_query($mysqli, "UPDATE tickets SET ticket_status = 2, ticket_resolved_at = NULL WHERE ticket_id = $ticket_id AND ticket_resolved_at IS NOT NULL AND ticket_closed_at IS NULL");
        if (mysqli_affected_rows($mysqli) === 1) {
            // The resolution clock runs again, as when the portal or an emailed reply reopens it
            resetTicketResolutionSla($ticket_id);
            syncTicketSlaClock($ticket_id);
            logTicketHistory($ticket_id, "The client reopened the ticket from the guest link");
            mysqli_query($mysqli, "INSERT INTO ticket_replies SET ticket_reply = 'Ticket reopened by client (guest URL).', ticket_reply_type = 'Internal', ticket_reply_by = 0, ticket_reply_ticket_id = $ticket_id");
            logAudit("Ticket", "Edit", "Ticket $reference reopened from its guest link", $client_id, $ticket_id);
            // Nothing else tells you - no reply came with it
            appNotify("Ticket", "Ticket $reference was reopened from its guest link - " . escapeSql($row['ticket_subject']), "/agent/ticket.php?ticket_id=$ticket_id" . ($client_id ? "&client_id=$client_id" : ''), $client_id, $ticket_id);
            triggerCustomAction('ticket_update', $ticket_id);
            flashAlert("Ticket heropend - vertel ons wat er nog mis is: beantwoord onze mail, of bel ons");
        }

    } else {

        // Only the two ratings the page offers - the reports count Good against Bad - and only the first one
        $feedback = $_POST['add_ticket_feedback'] === 'Bad' ? 'Bad' : 'Good';
        mysqli_query($mysqli, "UPDATE tickets SET ticket_feedback = '$feedback' WHERE ticket_id = $ticket_id AND ticket_closed_at IS NOT NULL AND (ticket_feedback IS NULL OR ticket_feedback = '')");
        if (mysqli_affected_rows($mysqli) === 1) {
            logTicketHistory($ticket_id, "The client rated the ticket " . ($feedback === 'Bad' ? 'not good' : 'good') . " from the guest link");
            if ($feedback === 'Bad') {
                appNotify("Feedback", "The client rated Ticket $reference - " . $row['ticket_subject'] . " Not Good from its guest link", "/agent/ticket.php?ticket_id=$ticket_id" . ($client_id ? "&client_id=$client_id" : ''), $client_id, $ticket_id);
            }
            triggerCustomAction('ticket_feedback', $ticket_id);
            flashAlert("Feedback ontvangen - dank u wel");
        }

    }

    redirect($back);

}

/*
 * Add to calendar on the guest ticket page - the calendar file the booking
 * email carried (ticketScheduleIcs()), for work booked on an open ticket.
 * The same event, so it updates one already in the calendar.
 */
if (isset($_GET['ticket_calendar'])) {

    $row = ticketByGuestKey($_GET['ticket_calendar'], $_GET['url_key'] ?? '');
    if (!$row || empty($row['ticket_schedule']) || !ticketIsOpen($row)) {
        http_response_code(404);
        exit('Er is niets ingepland voor dit ticket.');
    }

    $ics = ticketScheduleIcs(ticketScheduleRow($row['ticket_id']), $row['ticket_schedule'], $row['ticket_schedule_end'] ?? null);
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_-]/', '', ticketReference($row)) . '.ics"');
    header('Content-Length: ' . strlen($ics));
    echo $ics;
    exit;

}

if (isset($_GET['approve_ticket_task'])) {

    $task_id = intval($_GET['approve_ticket_task']);
    $approval_id = intval($_GET['approval_id']);
    $url_key = escapeSql($_GET['approval_url_key']);

    $approval_row = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT approval_created_by, approval_required_user_id, approval_scope, approval_type, task_name,
        task_ticket_id FROM task_approvals LEFT JOIN tasks on task_id = approval_task_id WHERE approval_id = $approval_id AND approval_task_id = $task_id AND approval_url_key = '$url_key' AND approval_status = 'pending'"));

    if (!$approval_row) {
        exit("Deze taak wacht niet op uw goedkeuring");
    }

    $task_name = escapeSql($approval_row['task_name']);
    $scope = escapeHtml($approval_row['approval_scope']);
    $type = escapeHtml($approval_row['approval_type']);
    $required_user = intval($approval_row['approval_required_user_id']);
    $created_by = intval($approval_row['approval_created_by']);
    $ticket_id = intval($approval_row['task_ticket_id']);

    // Approve
    mysqli_query($mysqli, "UPDATE task_approvals SET approval_status = 'approved', approval_approved_by = $required_user WHERE approval_id = $approval_id AND approval_task_id = $task_id AND approval_url_key = '$url_key' AND approval_status = 'pending'");

    // Notify tech
    mysqli_query($mysqli, "INSERT INTO notifications SET notification_type = 'Ticket', notification = 'Guest approved ticket task $task_name', notification_action = 'ticket.php?ticket_id=$ticket_id', notification_user_id = $created_by");

    // Logging
    logAudit("Task", "Edit", "Guest user approved task $task_name via link (approval $approval_id)", 0, $task_id);

    flashAlert("Taak goedgekeurd - dank u wel");
    redirect();

}

if (isset($_GET['export_quote_pdf'])) {

    // The quote's own link key is the only way in - the same one its guest page checks
    $quote = billingRow('quote', intval($_GET['export_quote_pdf']), false);
    if (!$quote || (string) $quote['quote_url_key'] === '' || !hash_equals((string) $quote['quote_url_key'], (string) ($_GET['url_key'] ?? ''))) {
        http_response_code(404);
        exit('Deze offerte is niet beschikbaar.');
    }
    if (guestLinkExpired('quote', $quote['quote_id'])) {
        http_response_code(410);
        exit('Deze offertelink is verlopen.');
    }

    billingPdfSend(billingPdf('quote', $quote));

}

if (isset($_GET['export_invoice_pdf'])) {

    // The invoice's own link key is the only way in - the same one its guest page checks
    $invoice = billingRow('invoice', intval($_GET['export_invoice_pdf']), false);
    if (!$invoice || (string) $invoice['invoice_url_key'] === '' || !hash_equals((string) $invoice['invoice_url_key'], (string) ($_GET['url_key'] ?? ''))) {
        http_response_code(404);
        exit('Deze factuur is niet beschikbaar.');
    }
    if (guestLinkExpired('invoice', $invoice['invoice_id'])) {
        http_response_code(410);
        exit('Deze factuurlink is verlopen.');
    }

    billingPdfSend(billingPdf('invoice', $invoice));

}

if (isset($_POST['guest_quote_upload_file'])) {

    $quote_id = intval($_POST['quote_id']);
    $url_key = escapeSql($_POST['url_key']);

    // Select only the necessary fields
    $sql = mysqli_query($mysqli, "SELECT quote_id FROM quotes WHERE quote_id = $quote_id AND quote_url_key = '$url_key'");

    if (mysqli_num_rows($sql) == 1 && !guestLinkExpired('quote', $quote_id)) {

        // Each PDF to the client's Client Uploads and onto the quote - functions/billing.php, shared with the client portal
        if (!empty($_FILES['file'])) {
            $upload = billingQuoteAddFiles($quote_id, $_FILES['file']);
            if ($upload['added'] && !$upload['failed']) {
                flashAlert('Verstuurd - dank u wel. ' . escapeHtml(implode(', ', $upload['added'])) . ' is bij ons binnen');
            } elseif ($upload['added']) {
                flashAlert('Sent ' . escapeHtml(implode(', ', $upload['added'])) . ' - maar ' . $upload['failed'] . ' kon niet worden verwerkt. U kunt alleen PDF\'s sturen', 'error');
            } else {
                flashAlert('Dit bestand kon niet worden verwerkt - u kunt alleen PDF\'s sturen', 'error');
            }
            if ($upload['failed']) {
                logApp("Guest", "error", "Error uploading file to quote");
            }
        }

        redirect();

    } else {
        exit("Deze offertelink werkt niet - open hem opnieuw vanuit de mail.");
    }

}

/*
 * Back from Stripe's form on guest_autopay.php - the card is checked with
 * Stripe and autopay turned on with it (autopayCheckoutFinish(),
 * functions/billing_pay.php), then back to that page, which says so.
 */
if (isset($_GET['guest_autopay_done'])) {

    $invoice = billingRow('invoice', intval($_GET['invoice_id'] ?? 0), false);
    $url_key = is_string($_GET['url_key'] ?? null) ? $_GET['url_key'] : '';
    $back = 'guest_autopay.php?invoice_id=' . intval($_GET['invoice_id'] ?? 0) . '&url_key=' . rawurlencode($url_key);

    // A link that isn't right comes back to the page, which says so
    if (!$invoice || (string) $invoice['invoice_url_key'] === '' || !hash_equals((string) $invoice['invoice_url_key'], $url_key) || guestLinkExpired('invoice', $invoice['invoice_id'])) {
        redirect($back);
    }

    $result = autopayCheckoutFinish($invoice, guestCheckoutSessionId());
    if (!$result['ok']) {
        flashAlert(escapeHtml($result['error']), 'error');
    } elseif (!$result['again']) {
        flashAlert('Dank u wel - automatisch betalen staat aan' . ($result['card'] !== '' ? ', met <strong>' . escapeHtml($result['card']) . '</strong>' : '') . '.'
            . ($result['paid'] !== '' ? ' Uw betaling van <strong>' . escapeHtml($result['paid']) . '</strong> is gelukt' : '')
            . ($result['pay_error'] !== '' ? ' Wat over de vervaldatum was, is niet betaald: ' . escapeHtml($result['pay_error']) . '.' : '')
            . ($result['emailed'] ? ' Een bevestiging is per mail onderweg' : ''), $result['pay_error'] !== '' ? 'warning' : 'success');
    }
    redirect($back);
}

// Back from Stripe with the new card for one running out (cardUpdateFinish()) - to the page, which then has nothing left to do
if (isset($_GET['guest_card_update_done'])) {

    $key = is_string($_GET['key'] ?? null) ? $_GET['key'] : '';
    $back = 'guest_card_update.php?card=' . intval($_GET['card'] ?? 0) . '&key=' . rawurlencode($key);
    $card = cardUpdateRow($_GET['card'] ?? 0, $key);

    // Done already - the key went with it, so it is the session that says so - or a link that isn't right
    if (!$card) {
        redirect($back . (cardUpdateDone(guestCheckoutSessionId()) !== null ? '&done=1' : ''));
    }

    $result = cardUpdateFinish($card, guestCheckoutSessionId());
    if (!$result['ok']) {
        flashAlert(escapeHtml($result['error']), 'error');
    } elseif (!$result['again']) {
        flashAlert('Dank u wel - automatisch betalen gebruikt nu <strong>' . escapeHtml($result['card']) . '</strong>.' . ($result['emailed'] ? ' Een bevestiging is per mail onderweg' : ''));
    }
    redirect($back . ($result['ok'] ? '&done=1' : ''));
}

if (isset($_POST['create_stripe_customer'])) {

    $invoice_url_key = escapeSql($_POST['url_key']);
    $invoice_id      = intval($_POST['invoice_id']);
    // As typed - they go to Stripe and the audit log, not into a query
    $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';

    // Query invoice details
    $sql = mysqli_query(
        $mysqli,
        "SELECT client_id, client_name, invoice_amount, invoice_currency_code, invoice_date,
            invoice_discount_amount, invoice_due, invoice_id, invoice_number, invoice_prefix,
            invoice_status FROM invoices
         LEFT JOIN clients ON invoice_client_id = client_id
         WHERE invoice_id = $invoice_id
         AND invoice_url_key = '$invoice_url_key'
         AND invoice_status NOT IN ('Draft', 'Paid', 'Cancelled')
         LIMIT 1"
    );

    // Ensure valid invoice
    if (!$sql || mysqli_num_rows($sql) !== 1) {
        error_log("Stripe payment error - Invoice with ID $invoice_id not found or not eligible.");
        exit("Deze factuurlink werkt niet - open hem opnieuw vanuit de mail.");
    }

    $row = mysqli_fetch_assoc($sql);
    $invoice_id            = intval($row['invoice_id']);
    $invoice_prefix        = escapeHtml($row['invoice_prefix']);
    $invoice_number        = intval($row['invoice_number']);
    $client_id             = intval($row['client_id']);
    // As it is - it goes to Stripe and the logs, not onto a page
    $client_name           = (string) $row['client_name'];

    // Get Stripe provider config
    $stripe_provider_result = mysqli_query($mysqli, "
        SELECT payment_provider_id, payment_provider_private_key
        FROM payment_providers
        WHERE payment_provider_name = 'Stripe'
        AND payment_provider_active = 1
        LIMIT 1
    ");

    $stripe_provider = mysqli_fetch_assoc($stripe_provider_result);
    if (!$stripe_provider) {
        flashAlert('Kaartbetalingen zijn niet ingesteld', 'error');
        redirect('guest_view_invoice.php?invoice_id=' . $invoice_id . '&url_key=' . urlencode($invoice_url_key));
    }

    $stripe_provider_id = intval($stripe_provider['payment_provider_id']);
    $stripe_secret_key = escapeHtml($stripe_provider['payment_provider_private_key']);

    if (empty($stripe_secret_key)) {
        flashAlert('Kaartbetalingen zijn niet ingesteld', 'error');
        redirect('guest_view_invoice.php?invoice_id=' . $invoice_id . '&url_key=' . urlencode($invoice_url_key));
    }

    // Check if client already has a Stripe customer
    $existing_customer = mysqli_fetch_assoc(mysqli_query($mysqli, "
        SELECT payment_provider_client
        FROM client_payment_provider
        WHERE client_id = $client_id
        AND payment_provider_id = $stripe_provider_id
        LIMIT 1
    "));

    if (!$existing_customer) {
        try {
            // Initialize Stripe
            require_once '../includes/stripe_init.php';
            $stripe = new \Stripe\StripeClient($stripe_secret_key);

            // Create new customer in Stripe
            $customer = $stripe->customers->create([
                'name' => $client_name,
                'email' => $email,
                'metadata' => [
                    'itflow_client_id' => $client_id,
                    'consent_by' => $name,
                ]
            ]);

            $stripe_customer_id = escapeSql($customer->id);

            // Insert customer into client_payment_provider
            mysqli_query($mysqli, "
                INSERT INTO client_payment_provider
                SET client_id = $client_id,
                    payment_provider_id = $stripe_provider_id,
                    payment_provider_client = '$stripe_customer_id',
                    client_payment_provider_created_at = NOW()
            ");

            logAudit("Stripe", "Create", "Guest $name created Stripe customer for $client_name as $stripe_customer_id and authorized future automatic payments", $client_id);

            flashAlert("Dank u wel - u kunt nu met een kaart betalen");

        } catch (Exception $e) {
            $error = $e->getMessage();

            error_log("Stripe error while creating customer for $client_name: $error");

            logApp("Stripe", "error", "Failed to create Stripe customer for $client_name: $error");

            flashAlert("Kaartbetalingen konden nu niet worden ingesteld - probeer het opnieuw", 'error');

        }

    } else {
        flashAlert("Kaartbetalingen zijn al ingesteld - u kunt nu met een kaart betalen", 'info');
    }

    redirect('guest_view_invoice.php?invoice_id=' . $invoice_id . '&url_key=' . urlencode($invoice_url_key));
}

