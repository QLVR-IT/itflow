<?php
/*
 * Client Portal
 * New document - written in the editor or in Markdown, picked above it and
 * switched either way as it is written (includes/document_editors.php, as an
 * agent's New Document has), or ?upload=1 a file (a PDF, Word or text
 * document) with a name and a line on what it is. Both are shared with the
 * agents straight away and show in Documents.
 *
 * No Content-Security-Policy here: the editor needs inline styles, and the
 * Markdown box an inline script.
 *
 * SCOPING: primary and technical contacts (portalItGate()); post.php
 * (client_add_document, client_upload_document) checks the same.
 */

require_once "includes/inc_all.php";

portalItGate();

$upload = !empty($_GET['upload']);

// Writing it - Markdown turned into HTML and back at post.php (client/includes/footer.php)
$portal_document_writer = !$upload;
?>

<a class="itflow-portal-back" href="documents.php"><i class="fas fa-chevron-left"></i>Documenten</a>

<div class="itflow-portal-page-head">
    <div>
        <h1><?= $upload ? 'Bestand uploaden' : 'Nieuw document' ?></h1>
        <p><?= $upload ? 'Een PDF-, Word- of tekstdocument om bij uw andere te bewaren' : 'Leg iets vast voor uw team en het onze - een handleiding, een lijst, een verslag' ?></p>
    </div>
    <div class="btn-group" role="group" aria-label="Schrijven of uploaden">
        <a class="btn btn-outline-secondary<?= !$upload ? ' active' : '' ?>" href="document_add.php"><i class="fas fa-pen me-2"></i>Schrijven</a>
        <a class="btn btn-outline-secondary<?= $upload ? ' active' : '' ?>" href="document_add.php?upload=1"><i class="fas fa-upload me-2"></i>Uploaden</a>
    </div>
</div>

<div class="row">
    <div class="col-lg-9">
        <form class="itflow-portal-panel itflow-portal-panel-body" action="post.php" method="post"<?= $upload ? ' enctype="multipart/form-data"' : '' ?> autocomplete="off" data-portal-once>
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

            <div class="mb-3">
                <label class="form-label" for="documentName">Naam <strong class="text-danger">*</strong></label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-fw fa-file-alt"></i></span>
                    <input type="text" class="form-control" id="documentName" name="document_name" placeholder="<?= $upload ? 'Wat het bestand is - &quot;Plattegrond kantoor&quot;' : 'In een paar woorden - &quot;Printer instellen&quot;' ?>" required maxlength="200" autofocus>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label" for="documentDescription">Omschrijving</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-fw fa-align-left"></i></span>
                    <input type="text" class="form-control" id="documentDescription" name="document_description" placeholder="Optioneel - een regel over waar het voor is" maxlength="255">
                </div>
            </div>

            <?php if ($upload) { ?>
                <div class="mb-4">
                    <label class="form-label">Bestand <strong class="text-danger">*</strong></label>
                    <div class="itflow-portal-drop" data-portal-drop>
                        <input type="file" name="document_file" id="documentFile" accept=".pdf,.doc,.docx,.txt,.md,.odt,.rtf" required>
                        <i class="fas fa-paperclip me-2"></i>Sleep het bestand hierheen, of <label for="documentFile">kies een bestand</label>
                        <div class="itflow-portal-files" data-portal-files hidden></div>
                    </div>
                    <div class="form-text">PDF, Word, OpenDocument, RTF of tekst.</div>
                </div>
                <button type="submit" class="btn btn-primary" name="client_upload_document"><i class="fas fa-upload me-2"></i>Uploaden</button>
            <?php } else { ?>
                <div class="mb-4">
                    <label class="form-label">Inhoud <strong class="text-danger">*</strong></label>
                    <?php
                    $document_content = '';
                    $document_markdown = null;
                    $document_format_remember = true;
                    $document_editor_required = true;
                    require __DIR__ . '/../includes/document_editors.php';
                    ?>
                </div>
                <button type="submit" class="btn btn-primary" name="client_add_document"><i class="fas fa-check me-2"></i>Document opslaan</button>
            <?php } ?>
        </form>
    </div>
</div>

<?php
require_once "includes/footer.php";
