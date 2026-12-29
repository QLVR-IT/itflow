<?php

/*
 * Your own wording for the emails about a ticket to clients - the 15 under "Tickets - to clients" in Admin > Settings >
 * Mail > Previews, each changed there with Edit Wording (admin/modals/email_template/email_template_edit.php,
 * admin/post/email_template.php). Database 4.3.4, table email_templates, by its preview's key.
 *
 * Two of them are a message only - 'message' below - kept on the ticket as a public note as well as emailed, and
 * filled in as a canned response is (cannedResponsePlaceholders()): "ticket assigned", sent as a ticket moves into a
 * status that counts as the first response (ticketAssignedMessage(), functions/ticket_status.php), and Resolve - no
 * response's (ticketNoResponseMessage(), functions/ticket.php). Admin > Settings > Tickets had them until the 4.5.0
 * update moved them here, as their opening text.
 *
 * Each can have its own subject, heading, opening text and closing text - plain text with the words in square brackets
 * filled in, as canned responses are: [Ticket], [Subject], [Contact], [First Name], [Client], [Agent], [Company],
 * [Status], [Priority], and the email's own (EMAIL_TEMPLATES' extra) - [By], [When], [Task] and so on. A part not
 * changed - NULL, or saved as ITFlow's own words - is ITFlow's own, as before. The opening and closing text can be
 * left empty to leave them out; a blank line starts a new paragraph. The message, the summary, the button and the
 * earlier messages are always there.
 *
 * The subject of every email about a ticket starts with its number in brackets - [TCK-123] - however it is worded, so
 * a reply finds its ticket and the client's mail program keeps them together. To someone who isn't a contact, the
 * "we have your email" answer keeps its fixed subject, and [Subject] is left empty in it: anyone can send an email
 * that says it is from someone else, and their words would go to that person.
 *
 * Applied by emailTemplateApply() where each is made - ticketEmailContent(), ticketMailCcsAdded(),
 * ticketMailColleaguesNew(), ticketMailTaskApproval() and ticketMailClosedReply() (functions/ticket.php) - and the
 * subject by emailTemplateSubject(). The default words here are ITFlow's own, written with the placeholders - kept in
 * step with those functions by hand.
 */

const EMAIL_TEMPLATE_PLACEHOLDERS = [
    'Ticket' => 'its number - TCK-123',
    'Subject' => "the ticket's subject",
    'Contact' => "the contact's name",
    'First Name' => "the contact's first name",
    'Client' => "the client's name",
    'Agent' => 'the agent it is assigned to',
    'Company' => 'your company',
    'Status' => "the ticket's status",
    'Priority' => "the ticket's priority",
];

const EMAIL_TEMPLATES = [
    'ticket_created' => [
        'title' => 'Wij hebben een ticket voor u aangemaakt',
        'intro' => 'Wij hebben ticket [Ticket] voor u aangemaakt. Wij houden u hier op de hoogte - beantwoord deze mail om iets toe te voegen.',
    ],
    'ticket_created_email' => [
        'title' => 'Wij hebben uw mail ontvangen',
        'intro' => 'Dank u wel - uw mail is nu ticket [Ticket] en u krijgt hier antwoord. Beantwoord deze mail om iets toe te voegen.',
        'note' => 'To someone who isn\'t a contact, the subject is always [TCK-123] We have your email, and [Subject] is left out - anyone can send an email that says it is from someone else.',
    ],
    'ticket_created_scheduled' => [
        'title' => 'Er is een gepland ticket voor u aangemaakt',
        'intro' => 'Ticket [Ticket] is volgens planning voor u aangemaakt. Wij houden u hier op de hoogte - beantwoord deze mail om iets toe te voegen.',
    ],
    'ticket_reply' => [
        'title' => '[Subject]',
        'intro' => 'Er is een nieuwe reactie op uw ticket [Ticket].',
        'after' => 'Beantwoord deze mail om te reageren.',
        'extra' => ['By' => 'who replied'],
    ],
    'ticket_resolved' => [
        'title' => 'Uw ticket is opgelost',
        'intro' => "We hebben ticket [Ticket] als opgelost gemarkeerd.\n\nIs het daarmee opgelost, dan hoeft u niets te doen - het ticket sluit vanzelf na [Closes After]. Zo niet, reageer dan op deze mail of heropen het ticket en laat ons weten wat er nog niet goed gaat.",
        'extra' => ['By' => 'who resolved it', 'Closes After' => 'how long until it closes by itself - 3 days'],
        'note' => 'Resolve - no response sends the agent\'s message in place of the opening text.',
    ],
    'ticket_closed' => [
        'title' => 'Uw ticket is gesloten',
        'intro' => 'Ticket [Ticket] is gesloten. Wij hopen dat het naar wens is opgelost.',
        'after' => 'Heeft u hier nog hulp bij nodig? Maak een nieuw ticket aan - een antwoord op deze mail wordt niet behandeld, omdat het ticket gesloten is.',
    ],
    'ticket_client_reply' => [
        'title' => '[Subject]',
        'intro' => '[By] heeft gereageerd op ticket [Ticket].',
        'after' => 'Beantwoord deze mail om te reageren.',
        'extra' => ['By' => 'who replied'],
    ],
    'ticket_cc' => [
        'title' => 'U bent toegevoegd aan een ticket',
        'intro' => '[By] heeft u toegevoegd aan ticket [Ticket] voor [Client], dus u krijgt de updates. Beantwoord deze mail om iets toe te voegen.',
        'extra' => ['By' => 'who added them'],
    ],
    'ticket_colleague_new' => [
        'title' => 'Nieuw ticket bij [Client]',
        'intro' => '[Raised By] heeft een ticket aangemaakt bij [Client].',
        'extra' => ['Raised By' => 'who raised it - We, when it was your team'],
    ],
    'ticket_approval' => [
        'subject' => 'Goedkeuring nodig voor een taak - [Subject]',
        'title' => 'Uw goedkeuring is nodig',
        'intro' => '[By] heeft uw goedkeuring nodig voor een taak op ticket [Ticket] voordat het werk begint.',
        'after' => 'Wilt u eerst meer weten? Beantwoord dan deze mail.',
        'extra' => ['By' => 'who asked', 'Task' => 'the task to approve'],
    ],
    'ticket_scheduled' => [
        'title' => 'Uw ticket is ingepland',
        'intro' => 'Wij hebben het werk voor ticket [Ticket] ingepland op [When]. Met het agendabestand bij deze mail zet u het in uw agenda.',
        'extra' => ['When' => 'when it is booked for', 'Where' => 'where - the site\'s address, or Remote'],
    ],
    'ticket_schedule_cancelled' => [
        'title' => 'Het geplande werk is geannuleerd',
        'intro' => 'Het geplande werk voor ticket [Ticket] is geannuleerd - het agendabestand bij deze mail haalt het uit uw agenda. Wij nemen contact op om het opnieuw in te plannen.',
    ],
    'ticket_assigned' => [
        'message' => true,
        'intro' => "Bedankt voor uw bericht. Uw ticket [Ticket] - [Subject] is in behandeling bij [Agent], die binnenkort contact met u opneemt.\n\n"
            . "Wilt u in de tussentijd nog iets toevoegen, reageer dan op deze mail.",
        'note' => 'Sent as an agent moves a ticket nobody has answered yet into a status that counts as the first response by emailing the client - Admin > Settings > Tickets > Statuses. It is kept on the ticket as a public note. [Agent] is who it is assigned to.',
    ],
    'ticket_no_response' => [
        'message' => true,
        'intro' => "We hebben u een paar keer geprobeerd te bereiken over dit ticket, maar nog niets gehoord. Daarom markeren we het voorlopig als opgelost.\n\n"
            . "Hebt u nog hulp nodig, reageer dan op deze mail en we pakken het weer op.\n\nMet vriendelijke groet,\n[Agent]",
        'note' => 'The arrow beside a ticket\'s Resolve button has Resolve - No Response, which sends this - changed for the ticket first, if need be - in place of the usual resolved email\'s opening text, and closes the ticket later without asking how we did. [Agent] is whoever sends it.',
    ],
    'ticket_closed_reply' => [
        'title' => 'Dit ticket is gesloten',
        'intro' => "U hebt gereageerd op ticket [Ticket] - \"[Subject]\" - maar dat is gesloten. Uw reactie is erbij bewaard, maar het ticket wordt niet heropend, dus er wordt niets mee gedaan.\n\nStuur voor een nieuw ticket een nieuwe mail naar [Support Email].",
        'extra' => ['Support Email' => 'the ticket mailbox\'s address'],
    ],
];

/** The parts of a template, and the longest each may be. */
const EMAIL_TEMPLATE_PARTS = ['subject' => 255, 'title' => 255, 'intro' => 5000, 'after' => 5000];

/** Whether the 4.3.4 update has run - email_templates is there. */
function emailTemplateReady() {
    return function_exists('guestLinkReady') && guestLinkReady();
}

/** A template's own default words for $part - its subject, heading, opening or closing text - with the placeholders. */
function emailTemplateDefault($key, $part) {
    if (!isset(EMAIL_TEMPLATES[$key])) {
        return '';
    }
    if ($part === 'subject') {
        return EMAIL_TEMPLATES[$key]['subject'] ?? '[Subject]';
    }
    return (string) (EMAIL_TEMPLATES[$key][$part] ?? '');
}

/** The wording saved for every template - key => [part => text, or null for ITFlow's own], read once. */
function emailTemplatesSaved($reload = false) {
    global $mysqli;
    static $saved = null;
    if ($saved === null || $reload) {
        $saved = [];
        if (emailTemplateReady()) {
            $sql = mysqli_query($mysqli, "SELECT email_template_key, email_template_subject, email_template_title, email_template_intro, email_template_after FROM email_templates");
            while ($sql && ($row = mysqli_fetch_assoc($sql))) {
                $saved[(string) $row['email_template_key']] = ['subject' => $row['email_template_subject'], 'title' => $row['email_template_title'],
                    'intro' => $row['email_template_intro'], 'after' => $row['email_template_after']];
            }
        }
    }
    return $saved;
}

/** Whether a template has any wording of your own. */
function emailTemplateEdited($key) {
    return !empty(array_filter(emailTemplatesSaved()[$key] ?? [], function ($text) { return $text !== null; }));
}

/** The placeholders a template takes - name => what it becomes. A message takes a canned response's. */
function emailTemplatePlaceholders($key) {
    if (!empty(EMAIL_TEMPLATES[$key]['message'])) {
        return CANNED_RESPONSE_PLACEHOLDERS;
    }
    return EMAIL_TEMPLATE_PLACEHOLDERS + (array) (EMAIL_TEMPLATES[$key]['extra'] ?? []);
}

/*
 * A message template's words ('message' in EMAIL_TEMPLATES) - yours, else, until the 4.5.0 update has moved it here,
 * the one Admin > Settings > Tickets kept ($old_column, while $old_ready says the database has it), else ITFlow's own.
 * Plain text with the placeholders, for cannedResponsePlaceholders().
 */
function emailTemplateMessage($key, $old_column = '', $old_ready = false) {
    global $mysqli;
    $saved = emailTemplatesSaved()[$key]['intro'] ?? null;
    if ($saved !== null && trim($saved) !== '') {
        return (string) $saved;
    }
    if ($old_column !== '' && $old_ready && !settingsMovedReady()) {
        $text = (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT `$old_column` FROM settings WHERE company_id = 1"))[0] ?? '');
        if (trim($text) !== '') {
            return $text;
        }
    }
    return emailTemplateDefault($key, 'intro');
}

/*
 * The values for a ticket's placeholders - lower case name => raw text - with $extra (name => value) for the email's
 * own. Every one a template takes is there, empty when there is nothing to put in, so none is left showing.
 */
function emailTemplateValues(array $ticket, array $extra = []) {
    global $mysqli;
    $values = ticketPlaceholderValues($ticket['ticket_id'] ?? 0);
    $contact = trim((string) ($ticket['contact_name'] ?? $values['contact'] ?? ''));
    $agent = trim((string) ($ticket['user_name'] ?? ''));
    if ($agent === '' && intval($ticket['ticket_assigned_to'] ?? 0)) {
        $agent = (string) (mysqli_fetch_row(mysqli_query($mysqli, "SELECT user_name FROM users WHERE user_id = " . intval($ticket['ticket_assigned_to'])))[0] ?? '');
    }
    $out = [
        'ticket' => ticketReference($ticket),
        'subject' => (string) ($ticket['ticket_subject'] ?? ''),
        'contact' => $contact,
        'first name' => $contact !== '' ? preg_split('/\s+/u', $contact)[0] : '',
        'client' => (string) ($ticket['client_name'] ?? $values['client'] ?? ''),
        'agent' => $agent,
        'company' => (string) (billingCompany()['company_name'] ?? ''),
        'status' => (string) ($ticket['ticket_status_name'] ?? ''),
        'priority' => (string) ($ticket['ticket_priority'] ?? ''),
    ];
    foreach ($extra as $name => $value) {
        $out[strtolower($name)] = (string) $value;
    }
    return $out;
}

/* $text with the placeholders of $values filled in, whatever their case - each name in square brackets. Raw text. */
function emailTemplateFill($text, array $values) {
    if (!$values) {
        return (string) $text;
    }
    $names = array_map(function ($name) {
        return implode('\s+', array_map(function ($word) { return preg_quote($word, '/'); }, preg_split('/\s+/', $name)));
    }, array_keys($values));
    return preg_replace_callback('/\[(' . implode('|', $names) . ')\]/iu', function ($match) use ($values) {
        return $values[strtolower(preg_replace('/\s+/u', ' ', $match[1]))] ?? $match[0];
    }, (string) $text);
}

/* Paragraphs - a blank line between them - each trimmed, the empty ones dropped. */
function emailTemplateParagraphs($text) {
    return array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', str_replace("\r", '', (string) $text))), function ($paragraph) {
        return $paragraph !== '';
    }));
}

/*
 * $email (emailHtml()'s fields) with your own wording for template $key, where you changed it: the heading, the
 * opening text (intro) and the closing text (after), filled in from $values (emailTemplateValues()). $skip names parts
 * not to change. The subject goes in $email['template_subject'], for emailTemplateSubject().
 */
function emailTemplateApply($key, array $email, array $values, array $skip = []) {
    $saved = emailTemplatesSaved()[$key] ?? null;
    if (!$saved) {
        return $email;
    }
    if ($saved['title'] !== null && trim($saved['title']) !== '' && !in_array('title', $skip, true)) {
        $email['title'] = trim(emailTemplateFill($saved['title'], $values));
    }
    foreach (['intro', 'after'] as $part) {
        if ($saved[$part] !== null && !in_array($part, $skip, true)) {
            $email[$part] = emailTemplateParagraphs(emailTemplateFill($saved[$part], $values));
        }
    }
    if ($saved['subject'] !== null && trim($saved['subject']) !== '' && !in_array('subject', $skip, true)) {
        $email['template_subject'] = trim(preg_replace('/\s+/u', ' ', emailTemplateFill($saved['subject'], $values)));
    }
    return $email;
}

/*
 * The subject of an email about a ticket ($ticket): your own (emailTemplateApply()'s template_subject in $email), with
 * the ticket's number in brackets first when it hasn't it already - else $built_in. Takes template_subject out of $email.
 */
function emailTemplateSubject(array $ticket, array &$email, $built_in) {
    $subject = trim((string) ($email['template_subject'] ?? ''));
    unset($email['template_subject']);
    if ($subject === '') {
        return (string) $built_in;
    }
    $reference = '[' . ticketReference($ticket) . ']';
    return mb_stripos($subject, $reference) !== false ? $subject : "$reference $subject";
}
