<?php
/*
 * Client Portal - New ticket's "What happens next" panel, beside each of its
 * forms (client/ticket_add.php). Reads $company - its phone - and $reply_times,
 * how soon each priority hears back (portalReplyTimes()).
 */

isset($company) || die("Direct file access is not allowed");
?>
<section class="itflow-portal-panel">
    <div class="itflow-portal-panel-head">
        <h2><i class="fas fa-route"></i>Wat gebeurt er hierna</h2>
    </div>
    <div class="itflow-portal-panel-body">
        <ol class="ps-3 mb-0 small">
            <li class="mb-2">Wij krijgen uw ticket direct binnen en pakken het op.</li>
            <li class="mb-2">U hoort van ons per mail, en elke reactie staat hier bij het ticket.</li>
            <li class="mb-2">Reageer door de mail te beantwoorden of hier op het ticket - wat u het makkelijkst vindt.</li>
            <li>Als het klaar is, zetten wij het op opgelost en sluit u het - of u heropent het als het nog niet werkt.</li>
        </ol>
        <?php if (!empty($reply_times)) { ?>
            <hr>
            <p class="small fw-semibold mb-1">Hoe snel wij reageren</p>
            <ul class="list-unstyled small mb-0" data-reply-times>
                <?php foreach (array_reverse($reply_times, true) as $priority => $within) { ?>
                    <li class="d-flex justify-content-between gap-3"><span><?= escapeHtml($priority) ?></span><span class="text-body-secondary text-end"><?= escapeHtml($within) ?></span></li>
                <?php } ?>
            </ul>
        <?php } ?>
        <?php if (!empty($company['company_phone'])) { ?>
            <hr>
            <p class="small mb-1"><strong>Kan niemand werken?</strong> Bel ons ook:</p>
            <a href="tel:<?= escapeHtml(phoneDialNumber($company['company_phone'], $company['company_phone_country_code'])) ?>"><i class="fas fa-phone me-2"></i><?= escapeHtml(formatPhoneNumber($company['company_phone'], $company['company_phone_country_code'])) ?></a>
        <?php } ?>
    </div>
</section>
