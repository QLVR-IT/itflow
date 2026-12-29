<?php
/*
 * Client Portal
 * Invite people - the primary contact puts in addresses (several at once,
 * each with a name if they like) and what else they see. Each is emailed a
 * link to join, where they put in their own name, phone and password, and
 * become a contact when they do (functions/portal_invite.php). Posts
 * portal_invites_send to post.php; the invites waiting are on Contacts.
 *
 * SCOPING: the primary contact only (contactCan('contacts_manage')), for
 * $session_client_id.
 */

header("Content-Security-Policy: default-src 'self'");

require_once "includes/inc_all.php";

enforceContactCan('contacts_manage');

$ready = portalInvitesReady() && portalMailReady();
$typed = (string) ($_SESSION['portal_invite_form'] ?? '');
unset($_SESSION['portal_invite_form']);
?>

<a class="itflow-portal-back" href="contacts.php"><i class="fas fa-chevron-left"></i>Contacten</a>

<div class="itflow-portal-page-head">
    <div>
        <h1>Mensen uitnodigen</h1>
        <p>Voor het portaal van <?= escapeHtml($session_client_name) ?> - zij vullen zelf naam, telefoon en wachtwoord in</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <?php if (!$ready) { ?>
            <section class="itflow-portal-panel">
                <?= emptyStateHtml(['title' => "Uitnodigingen kunnen nu niet worden verstuurd", 'text' => 'Voeg de persoon toe bij Contacten, of vraag ons dat te doen.', 'icon' => 'fa-paper-plane', 'filtered' => false,
                    'actions' => [['label' => 'Persoon toevoegen', 'href' => 'contact.php?new=1', 'icon' => 'fa-user-plus']]]) ?>
            </section>
        <?php } else { ?>
            <form class="itflow-portal-panel" action="post.php" method="post" autocomplete="off" data-portal-once>
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <div class="itflow-portal-panel-head">
                    <h2><i class="fas fa-paper-plane"></i>Wie wilt u uitnodigen</h2>
                </div>
                <div class="itflow-portal-panel-body">
                    <div class="mb-3">
                        <label class="form-label" for="inviteEmails">E-mailadressen <strong class="text-danger">*</strong></label>
                        <div class="input-group">
                            <span class="input-group-text align-items-start pt-2"><i class="fas fa-fw fa-envelope"></i></span>
                            <textarea class="form-control" id="inviteEmails" name="emails" rows="4" maxlength="20000" placeholder="jamie@example.com&#10;Sam Lee &lt;sam@example.com&gt;" required autofocus><?= escapeHtml($typed) ?></textarea>
                        </div>
                        <div class="form-text">Eén per regel, of gescheiden door komma's - maximaal <?= PORTAL_INVITE_MAX ?>. Een naam ervoor mag, maar hoeft niet.</div>
                    </div>

                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">Wat zij nog meer zien</legend>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="inviteTechnical" name="technical" value="1">
                            <label class="form-check-label" for="inviteTechnical">Technisch <span class="d-block small text-body-secondary">Alle tickets van <?= escapeHtml($session_client_name) ?>, en de apparaten, licenties en documenten</span></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="inviteBilling" name="billing" value="1">
                            <label class="form-check-label" for="inviteBilling">Facturatie <span class="d-block small text-body-secondary">Facturen, offertes en overzichten, en de mails over facturatie</span></label>
                        </div>
                        <div class="form-text">Zonder deze opties zien zij alleen hun eigen tickets.</div>
                    </fieldset>

                    <button type="submit" class="btn btn-primary" name="portal_invites_send"><i class="fas fa-paper-plane me-2"></i>Uitnodigingen versturen</button>
                </div>
            </form>
        <?php } ?>
    </div>
    <div class="col-lg-4">
        <section class="itflow-portal-panel">
            <div class="itflow-portal-panel-head">
                <h2><i class="fas fa-info-circle"></i>Zo werkt het</h2>
            </div>
            <div class="itflow-portal-panel-body small text-body-secondary">
                <p>Iedereen krijgt van ons een mail met een link. Zij vullen naam, functie, telefoon en een wachtwoord in en kunnen direct inloggen.</p>
                <p>De link werkt <?= PORTAL_INVITE_LINK_DAYS ?> dagen. Tot die is gebruikt, staan zij bij <a href="contacts.php">Contacten</a>, waar u de uitnodiging opnieuw kunt sturen of intrekken.</p>
                <p class="mb-0">Wij laten u weten wanneer zij zich aanmelden.</p>
            </div>
        </section>
    </div>
</div>

<?php
require_once "includes/footer.php";
