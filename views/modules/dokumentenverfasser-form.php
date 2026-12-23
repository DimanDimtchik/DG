<?php
/**
 * Dokumentenverfasser D2 — Neu/Bearbeiten + Briefpapier-Rahmen.
 *
 * @var array<string, mixed> $writerForm
 * @var int|null $writerDocumentId
 * @var list<array<string, mixed>> $writerVersions
 * @var array<string, bool> $writerExportFormats
 * @var array{contact: ?Contact, voucher: ?array<string, mixed>} $writerLinkContext
 * @var bool $writerCanLinkVoucher
 * @var string|null $formError
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$isEdit = ($writerDocumentId ?? 0) > 0;
$form = $writerForm ?? WriterDocument::empty();
$status = WriterDocument::normalizeStatus((string) ($form['status'] ?? WriterDocument::STATUS_DRAFT));
$isDraft = $status === WriterDocument::STATUS_DRAFT;
$readOnly = !($canEdit ?? false) || !$isDraft;
$paragraphs = WriterDocument::paragraphTexts($form);
$info = is_array($form['info'] ?? null) ? $form['info'] : WriterDocument::emptyInfo();
$infoFields = LetterheadSettings::infoFieldsSorted(null, true);
$recipientText = implode("\n", array_map('strval', is_array($form['recipient_lines'] ?? null) ? $form['recipient_lines'] : ['']));
$versions = $writerVersions ?? [];
$exportFormats = $writerExportFormats ?? ['pdf' => true, 'txt' => true, 'md' => false, 'docx' => false];
$linkCtx = $writerLinkContext ?? ['contact' => null, 'voucher' => null];
$linkedContact = $linkCtx['contact'] ?? null;
$linkedVoucher = $linkCtx['voucher'] ?? null;
$canLinkVoucher = !empty($writerCanLinkVoucher);
$previewUrl = $isEdit
    ? '/app?page=dokumentenverfasser-form&writer_preview=1&id=' . (int) $writerDocumentId
    : '/app?page=dokumentenverfasser-form&writer_preview=1&sample=1';
$disabled = $readOnly ? ' disabled' : '';
?>
<div class="dg-wrap">
  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=dokumentenverfasser',
        'label' => CommunicationUiText::shown('Zurück zur Liste'),
    ]);
  ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= $isEdit ? CommunicationUiText::shown('Dokument bearbeiten') : CommunicationUiText::shown('Neues Dokument') ?></h1>
      <p class="dg-lead">
        <?= CommunicationUiText::e('Briefpapier aus den Einstellungen · Status:') ?>
        <strong><?= View::escape(WriterDocument::statusOptions()[$status] ?? $status) ?></strong>
        <?php if ($isEdit) : ?> · Version v<?= (int) ($form['version'] ?? 1) ?><?php endif; ?>
      </p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('briefpapier')) ?>"><?= CommunicationUiText::e('Briefpapier') ?></a>
      <?php if ($isEdit) : ?>
        <a class="dg-button" href="<?= View::escape($previewUrl) ?>" target="_blank" rel="noopener"><?= CommunicationUiText::e('Vorschau neuem Tab') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php View::render('partials/flash', compact('flash')); ?>
  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape($formError) ?></div>
  <?php endif; ?>
  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= CommunicationUiText::e('Datenbank nicht verbunden — Speichern nicht möglich.') ?></div>
  <?php endif; ?>
  <?php if ($isEdit && !$isDraft) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= CommunicationUiText::e('Dieses Dokument ist') ?> <?= $status === 'archived' ? 'archiviert' : CommunicationUiText::shown('final') ?>.
      Inhalt ist schreibgeschützt (GoBD). Zum Ändern bitte erneut als Entwurf öffnen.
    </div>
  <?php endif; ?>

  <div class="dg-writer-layout">
    <div class="dg-writer-layout__form">
      <form method="post" action="/app?page=dokumentenverfasser-form" class="dg-form" id="dg-writer-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <?php if ($isEdit) : ?>
          <input type="hidden" name="id" value="<?= (int) $writerDocumentId ?>">
        <?php endif; ?>

        <fieldset class="dg-fieldset"<?= $disabled ?>>
          <legend><?= CommunicationUiText::e('Kopf') ?></legend>
          <label class="dg-field">
            <span><?= CommunicationUiText::e('Listentitel (optional)') ?></span>
            <input name="title" maxlength="191" value="<?= View::escape((string) ($form['title'] ?? '')) ?>" placeholder="<?= CommunicationUiText::e('Leer = Betreff') ?>">
          </label>
          <?php
          $helpFieldPage = 'dokumentenverfasser-form';
          $helpFieldTab = '';
          $helpFieldName = 'title';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= CommunicationUiText::e('Betreff') ?></span>
            <input name="subject" maxlength="500" value="<?= View::escape((string) ($form['subject'] ?? '')) ?>" required spellcheck="true" lang="de">
          </label>
          <?php
          $helpFieldPage = 'dokumentenverfasser-form';
          $helpFieldTab = '';
          $helpFieldName = 'subject';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </fieldset>

        <fieldset class="dg-fieldset" id="dg-writer-recipient-fieldset"<?= $disabled ?>>
          <legend><?= CommunicationUiText::e('Empfänger (Anschriftenfeld)') ?></legend>
          <input type="hidden" name="contact_id" id="dg-writer-contact-id" value="<?= (int) ($form['contact_id'] ?? 0) ?>">
          <?php if (!$readOnly) : ?>
            <label class="dg-field dg-field--wide">
              <span><?= CommunicationUiText::e('Kontakt suchen') ?></span>
              <input
                type="search"
                id="dg-writer-contact-search"
                autocomplete="off"
                placeholder="Name, Firma, E-Mail, Kd.-Nr. …"
                value="<?= $linkedContact instanceof Contact ? View::escape($linkedContact->listLabel()) : '' ?>"
              >
              <span class="dg-field-hint"><?= CommunicationUiText::e('Auswahl füllt die Adresse und verknüpft den Kontakt. Manuelle Adresse bleibt möglich.') ?></span>
              <div id="dg-writer-contact-results" class="dg-voucher-contact-results" hidden></div>
            </label>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'dg-writer-contact-search';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <p class="dg-btn-row dg-mt-2 dg-mb-3" id="dg-writer-contact-actions">
              <button type="button" class="dg-button dg-button--small" id="dg-writer-contact-open"
                data-has-contact="<?= ($linkedContact instanceof Contact || (int) ($form['contact_id'] ?? 0) > 0) ? '1' : '0' ?>"
                data-contact-id="<?= $linkedContact instanceof Contact ? (int) $linkedContact->id : (int) ($form['contact_id'] ?? 0) ?>"
              ><?= ($linkedContact instanceof Contact || (int) ($form['contact_id'] ?? 0) > 0) ? CommunicationUiText::shown('Kontakt öffnen') : CommunicationUiText::shown('Kontakt wählen') ?></button>
              <button type="button" class="dg-button dg-button--small" id="dg-writer-contact-clear"<?= ($linkedContact instanceof Contact || (int) ($form['contact_id'] ?? 0) > 0) ? '' : ' hidden' ?><?= CommunicationUiText::e('Kontakt lösen') ?></button>
              <button type="button" class="dg-button dg-button--small" id="dg-writer-contact-refill"<?= ($linkedContact instanceof Contact || (int) ($form['contact_id'] ?? 0) > 0) ? '' : ' hidden' ?><?= CommunicationUiText::e('Adresse erneut übernehmen') ?></button>
            </p>
          <?php elseif ($linkedContact instanceof Contact) : ?>
            <p class="dg-field-hint">
              <?= CommunicationUiText::e('Kontakt:') ?>
              <a href="/app?page=kontakte&amp;action=edit&amp;id=<?= (int) $linkedContact->id ?>"><?= View::escape($linkedContact->listLabel()) ?></a>
            </p>
          <?php endif; ?>
          <label class="dg-field">
            <span><?= CommunicationUiText::e('Zeilen (eine pro Zeile)') ?></span>
            <textarea name="recipient_lines" id="dg-writer-recipient-lines" rows="5" spellcheck="true" lang="de"<?= $disabled ?>><?= View::escape($recipientText) ?></textarea>
          </label>
          <?php
          $helpFieldPage = 'dokumentenverfasser-form';
          $helpFieldTab = '';
          $helpFieldName = 'recipient_lines';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </fieldset>

        <fieldset class="dg-fieldset"<?= $disabled ?>>
          <legend><?= CommunicationUiText::e('Infoblock') ?></legend>
          <div class="dg-form-grid">
            <?php foreach ($infoFields as $field) : ?>
              <?php $key = (string) ($field['key'] ?? ''); ?>
              <label class="dg-field">
                <span><?= View::escape((string) ($field['label'] ?? $key)) ?></span>
                <input name="info[<?= View::escape($key) ?>]" maxlength="200" value="<?= View::escape((string) ($info[$key] ?? '')) ?>">
              </label>
              <?php
              $helpFieldPage = 'dokumentenverfasser-form';
              $helpFieldTab = '';
              $helpFieldName = 'info[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <fieldset class="dg-fieldset"<?= $disabled ?>>
          <legend><?= CommunicationUiText::e('Anrede &amp; Gruß') ?></legend>
          <div class="dg-form-grid">
            <label class="dg-field dg-field--wide">
              <span><?= CommunicationUiText::e('Anrede') ?></span>
              <select class="dg-select" id="dg-writer-greeting-presets" data-dg-phrase-fill="dg-writer-greeting"<?= $disabled ?>>
                <option value=""><?= CommunicationUiText::e('Vorlage übernehmen …') ?></option>
                <?php
                  $greetingContact = $linkedContact instanceof Contact ? $linkedContact : null;
                  foreach (WriterDocument::greetingPresets($greetingContact) as $text => $lbl) :
                ?>
                  <option value="<?= View::escape($text) ?>" data-text="<?= View::escape($text) ?>"><?= View::escape($lbl) ?></option>
                <?php endforeach; ?>
              </select>
              <input name="greeting" id="dg-writer-greeting" maxlength="255" value="<?= View::escape((string) ($form['greeting'] ?? '')) ?>" spellcheck="true" lang="de"<?= $disabled ?>>
            </label>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'dg-writer-greeting-presets';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'greeting';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'dg-writer-greeting-presets';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--wide">
              <span><?= CommunicationUiText::e('Grußformel') ?></span>
              <select class="dg-select" data-dg-phrase-fill="dg-writer-closing"<?= $disabled ?>>
                <option value=""><?= CommunicationUiText::e('Vorlage übernehmen …') ?></option>
                <?php foreach (WriterDocument::closingPresets() as $text => $lbl) : ?>
                  <option value="<?= View::escape($text) ?>" data-text="<?= View::escape($text) ?>"><?= View::escape($lbl) ?></option>
                <?php endforeach; ?>
              </select>
              <textarea name="closing" id="dg-writer-closing" rows="3" maxlength="255" spellcheck="true" lang="de"<?= $disabled ?>><?= View::escape((string) ($form['closing'] ?? '')) ?></textarea>
              <span class="dg-field-hint"><?= CommunicationUiText::e('Standard aus Briefpapier-Einstellungen · Mehrzeilig möglich') ?></span>
            </label>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'dg-select';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'closing';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'dg-select';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= CommunicationUiText::e('Unterschrift / Name') ?></span>
              <input name="signature" maxlength="255" value="<?= View::escape((string) ($form['signature'] ?? '')) ?>" placeholder="<?= CommunicationUiText::e('Leer = Firmenname') ?>">
              <span class="dg-field-hint"><?= CommunicationUiText::e('Textzeile unter dem Brief. Das Bild kommt nur aus Ihrer aktiven Unterschrift am eigenen Kontakt — keine Auswahl fremder Signaturen, kein QES.') ?></span>
            </label>
            <?php
            $helpFieldPage = 'dokumentenverfasser-form';
            $helpFieldTab = '';
            $helpFieldName = 'signature';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </fieldset>

        <fieldset class="dg-fieldset">
          <legend><?= CommunicationUiText::e('Text (TipTap)') ?></legend>
          <p class="dg-field-hint"><?= CommunicationUiText::e('Absätze mit Enter · Formatierung, Tabelle, Emoji, Icon und Mediathek über die Leiste. Rechtschreibung: Browser (DE). Klartext/LanguageTool: Assist darunter (nie Pflicht).') ?></p>
          <?php
            $tipTapDoc = WriterDocument::tipTapDocument($form);
            $tipTapJson = json_encode($tipTapDoc, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
            $bodyHtmlCache = (string) ($form['body_html_cache'] ?? '');
          ?>
          <input type="hidden" name="body_tiptap" id="dg-writer-body-tiptap" value="<?= View::escape((string) $tipTapJson) ?>">
          <input type="hidden" name="body_html_cache" id="dg-writer-body-html" value="<?= View::escape($bodyHtmlCache) ?>">
          <div id="dg-writer-paragraphs-sync" hidden>
            <?php foreach ($paragraphs as $text) : ?>
              <textarea name="paragraphs[]"><?= View::escape($text) ?></textarea>
              <?php
              $helpFieldPage = 'dokumentenverfasser-form';
              $helpFieldTab = '';
              $helpFieldName = 'paragraphs[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            <?php endforeach; ?>
          </div>
          <?php if (!$readOnly) : ?>
            <div class="dg-writer-toolbar" role="toolbar" aria-label="<?= CommunicationUiText::e('Textformatierung') ?>">
              <div class="dg-writer-toolbar__group">
                <button type="button" class="dg-writer-toolbar__btn dg-writer-toolbar__btn--b" id="dg-writer-cmd-bold" title="<?= CommunicationUiText::e('Fett (Strg+B)') ?>" aria-label="<?= CommunicationUiText::e('Fett') ?>"><span aria-hidden="true">B</span></button>
                <button type="button" class="dg-writer-toolbar__btn dg-writer-toolbar__btn--i" id="dg-writer-cmd-italic" title="<?= CommunicationUiText::e('Kursiv (Strg+I)') ?>" aria-label="<?= CommunicationUiText::e('Kursiv') ?>"><span aria-hidden="true">I</span></button>
                <button type="button" class="dg-writer-toolbar__btn dg-writer-toolbar__btn--u" id="dg-writer-cmd-underline" title="<?= CommunicationUiText::e('Unterstreichen') ?>" aria-label="<?= CommunicationUiText::e('Unterstreichen') ?>"><span aria-hidden="true">U</span></button>
                <button type="button" class="dg-writer-toolbar__btn dg-writer-toolbar__btn--s" id="dg-writer-cmd-strike" title="<?= CommunicationUiText::e('Durchstreichen') ?>" aria-label="<?= CommunicationUiText::e('Durchstreichen') ?>"><span aria-hidden="true">S</span></button>
              </div>
              <div class="dg-writer-toolbar__group">
                <label class="dg-writer-toolbar__select" title="<?= CommunicationUiText::e('Schriftart') ?>">
                  <span class="dg-visually-hidden"><?= CommunicationUiText::e('Schriftart') ?></span>
                  <select id="dg-writer-font-family" aria-label="<?= CommunicationUiText::e('Schriftart') ?>">
                    <option value=""><?= CommunicationUiText::e('Schriftart') ?></option>
                    <option value="Segoe UI, Helvetica Neue, Arial, sans-serif"><?= CommunicationUiText::e('Segoe UI') ?></option>
                    <option value="Arial, Helvetica, sans-serif"><?= CommunicationUiText::e('Arial') ?></option>
                    <option value="Helvetica, Arial, sans-serif"><?= CommunicationUiText::e('Helvetica') ?></option>
                    <option value="'Times New Roman', Times, serif">Times New Roman</option>
                    <option value="Georgia, serif"><?= CommunicationUiText::e('Georgia') ?></option>
                    <option value="'Courier New', Courier, monospace">Courier New</option>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'dokumentenverfasser-form';
                $helpFieldTab = '';
                $helpFieldName = 'dg-writer-font-family';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-writer-toolbar__select dg-writer-toolbar__select--size" title="<?= CommunicationUiText::e('Schriftgröße') ?>">
                  <span class="dg-visually-hidden"><?= CommunicationUiText::e('Schriftgröße') ?></span>
                  <select id="dg-writer-font-size" aria-label="<?= CommunicationUiText::e('Schriftgröße') ?>">
                    <option value=""><?= CommunicationUiText::e('Größe') ?></option>
                    <?php foreach ([9, 10, 11, 12, 14, 16, 18, 20, 24] as $pt) : ?>
                      <option value="<?= (int) $pt ?>pt"><?= (int) $pt ?> pt</option>
                    <?php endforeach; ?>
                  </select>
                </label>
                <?php
                $helpFieldPage = 'dokumentenverfasser-form';
                $helpFieldTab = '';
                $helpFieldName = 'dg-writer-font-size';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-writer-toolbar__color" title="<?= CommunicationUiText::e('Textfarbe') ?>">
                  <span class="dg-writer-toolbar__color-label" aria-hidden="true">A</span>
                  <input type="color" id="dg-writer-text-color" value="#1a1a1a" aria-label="<?= CommunicationUiText::e('Textfarbe') ?>">
                </label>
                <?php
                $helpFieldPage = 'dokumentenverfasser-form';
                $helpFieldTab = '';
                $helpFieldName = 'dg-writer-text-color';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-writer-toolbar__color dg-writer-toolbar__color--mark" title="<?= CommunicationUiText::e('Hervorhebung') ?>">
                  <span class="dg-writer-toolbar__color-label" aria-hidden="true">▮</span>
                  <input type="color" id="dg-writer-highlight-color" value="#fff59d" aria-label="<?= CommunicationUiText::e('Hervorhebung') ?>">
                </label>
                <?php
                $helpFieldPage = 'dokumentenverfasser-form';
                $helpFieldTab = '';
                $helpFieldName = 'dg-writer-highlight-color';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
              <div class="dg-writer-toolbar__group">
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-align-left" title="<?= CommunicationUiText::e('Linksbündig') ?>" aria-label="<?= CommunicationUiText::e('Linksbündig') ?>"><span class="dg-writer-ico dg-writer-ico--align-left" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-align-center" title="<?= CommunicationUiText::e('Zentriert') ?>" aria-label="<?= CommunicationUiText::e('Zentriert') ?>"><span class="dg-writer-ico dg-writer-ico--align-center" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-align-right" title="<?= CommunicationUiText::e('Rechtsbündig') ?>" aria-label="<?= CommunicationUiText::e('Rechtsbündig') ?>"><span class="dg-writer-ico dg-writer-ico--align-right" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-align-justify" title="<?= CommunicationUiText::e('Blocksatz') ?>" aria-label="<?= CommunicationUiText::e('Blocksatz') ?>"><span class="dg-writer-ico dg-writer-ico--align-justify" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-bullet" title="<?= CommunicationUiText::e('Aufzählung') ?>" aria-label="<?= CommunicationUiText::e('Aufzählung') ?>"><span class="dg-writer-ico dg-writer-ico--bullet" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-ordered" title="<?= CommunicationUiText::e('Nummerierung') ?>" aria-label="<?= CommunicationUiText::e('Nummerierung') ?>"><span aria-hidden="true">1.</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-indent-less" title="<?= CommunicationUiText::e('Einzug verringern') ?>" aria-label="<?= CommunicationUiText::e('Einzug verringern') ?>"><span aria-hidden="true">«</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-indent-more" title="<?= CommunicationUiText::e('Einzug vergrößern') ?>" aria-label="<?= CommunicationUiText::e('Einzug vergrößern') ?>"><span aria-hidden="true">»</span></button>
              </div>
              <div class="dg-writer-toolbar__group">
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-link" title="<?= CommunicationUiText::e('Link') ?>" aria-label="<?= CommunicationUiText::e('Link') ?>"><span aria-hidden="true">🔗</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-unlink" title="<?= CommunicationUiText::e('Link entfernen') ?>" aria-label="<?= CommunicationUiText::e('Link entfernen') ?>"><span aria-hidden="true">✕🔗</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-table" title="<?= CommunicationUiText::e('Tabelle einfügen') ?>" aria-label="<?= CommunicationUiText::e('Tabelle') ?>"><span aria-hidden="true">▦</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-table-add-row" title="<?= CommunicationUiText::e('Zeile hinzufügen') ?>" aria-label="<?= CommunicationUiText::e('Zeile') ?>"><span aria-hidden="true">+Z</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-table-add-col" title="<?= CommunicationUiText::e('Spalte hinzufügen') ?>" aria-label="<?= CommunicationUiText::e('Spalte') ?>"><span aria-hidden="true">+S</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-table-delete" title="<?= CommunicationUiText::e('Tabelle löschen') ?>" aria-label="<?= CommunicationUiText::e('Tabelle löschen') ?>"><span aria-hidden="true">⌫▦</span></button>
                <button type="button" class="dg-writer-toolbar__btn dg-writer-toolbar__btn--emoji" id="dg-writer-cmd-emoji" title="<?= CommunicationUiText::e('Emoji') ?>" aria-label="<?= CommunicationUiText::e('Emoji') ?>"><span aria-hidden="true">😀</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-lucide" title="<?= CommunicationUiText::e('Icon einfügen') ?>" aria-label="<?= CommunicationUiText::e('Icon') ?>"><span class="dg-writer-toolbar__svg" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2"/><path d="M5 3 2 6"/><path d="m22 6-3-3"/><path d="M6.38 18.7 4 21"/><path d="M17.64 18.67 20 21"/></svg></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-media" title="<?= CommunicationUiText::e('Bild aus Mediathek') ?>" aria-label="<?= CommunicationUiText::e('Mediathek') ?>"><span class="dg-writer-toolbar__svg" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="m21 17-5.5-5.5a1.5 1.5 0 0 0-2.12 0L3 19"/></svg></span></button>
              </div>
              <div class="dg-writer-toolbar__group">
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-clear" title="<?= CommunicationUiText::e('Formatierung entfernen') ?>" aria-label="<?= CommunicationUiText::e('Formatierung entfernen') ?>"><span aria-hidden="true">T<sub>x</sub></span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-undo" title="<?= CommunicationUiText::e('Rückgängig (Strg+Z)') ?>" aria-label="<?= CommunicationUiText::e('Rückgängig') ?>"><span aria-hidden="true">↶</span></button>
                <button type="button" class="dg-writer-toolbar__btn" id="dg-writer-cmd-redo" title="<?= CommunicationUiText::e('Wiederholen (Strg+Y)') ?>" aria-label="<?= CommunicationUiText::e('Wiederholen') ?>"><span aria-hidden="true">↷</span></button>
              </div>
            </div>
            <div id="dg-writer-selection-bar" class="dg-writer-selection-bar" hidden>
              <span class="dg-writer-selection-bar__label" id="dg-writer-sel-label"><?= CommunicationUiText::e('Auswahl') ?></span>
              <label class="dg-writer-selection-bar__field" id="dg-writer-sel-size-wrap" hidden>
                <span><?= CommunicationUiText::e('Größe') ?></span>
                <select id="dg-writer-sel-size" aria-label="<?= CommunicationUiText::e('Größe') ?>">
                  <option value="12px">S</option>
                  <option value="16px" selected>M</option>
                  <option value="22px">L</option>
                  <option value="32px">XL</option>
                  <option value="48px">XXL</option>
                </select>
              </label>
              <?php
              $helpFieldPage = 'dokumentenverfasser-form';
              $helpFieldTab = '';
              $helpFieldName = 'dg-writer-sel-size';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-writer-selection-bar__field" id="dg-writer-sel-width-wrap" hidden>
                <span><?= CommunicationUiText::e('Breite') ?></span>
                <select id="dg-writer-sel-width" aria-label="<?= CommunicationUiText::e('Bildbreite') ?>">
                  <option value=""><?= CommunicationUiText::e('Auto') ?></option>
                  <option value="80">80 px</option>
                  <option value="120">120 px</option>
                  <option value="200">200 px</option>
                  <option value="320">320 px</option>
                  <option value="480">480 px</option>
                  <option value="100%"><?= CommunicationUiText::e('Volle Breite') ?></option>
                </select>
              </label>
              <?php
              $helpFieldPage = 'dokumentenverfasser-form';
              $helpFieldTab = '';
              $helpFieldName = 'dg-writer-sel-width';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-writer-selection-bar__field dg-writer-selection-bar__color" id="dg-writer-sel-color-wrap" hidden title="<?= CommunicationUiText::e('Farbe') ?>">
                <span><?= CommunicationUiText::e('Farbe') ?></span>
                <input type="color" id="dg-writer-sel-color" value="#1a1a1a" aria-label="<?= CommunicationUiText::e('Farbe') ?>">
              </label>
              <?php
              $helpFieldPage = 'dokumentenverfasser-form';
              $helpFieldTab = '';
              $helpFieldName = 'dg-writer-sel-color';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <div class="dg-writer-selection-bar__align" id="dg-writer-sel-align-wrap" hidden>
                <button type="button" class="dg-writer-toolbar__btn" data-sel-align="left" title="<?= CommunicationUiText::e('Linksbündig') ?>" aria-label="<?= CommunicationUiText::e('Linksbündig') ?>"><span class="dg-writer-ico dg-writer-ico--align-left" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" data-sel-align="center" title="<?= CommunicationUiText::e('Zentriert') ?>" aria-label="<?= CommunicationUiText::e('Zentriert') ?>"><span class="dg-writer-ico dg-writer-ico--align-center" aria-hidden="true"></span></button>
                <button type="button" class="dg-writer-toolbar__btn" data-sel-align="right" title="<?= CommunicationUiText::e('Rechtsbündig') ?>" aria-label="<?= CommunicationUiText::e('Rechtsbündig') ?>"><span class="dg-writer-ico dg-writer-ico--align-right" aria-hidden="true"></span></button>
              </div>
            </div>
            <div id="dg-writer-emoji-panel" class="dg-writer-picker" hidden></div>
            <div id="dg-writer-lucide-panel" class="dg-writer-picker" hidden></div>
            <div id="dg-writer-media-panel" class="dg-writer-picker" hidden></div>
          <?php endif; ?>
          <div id="dg-writer-editor" class="dg-writer-editor<?= $readOnly ? ' dg-writer-editor--readonly' : '' ?>"></div>
          <?php
            $assistCfg = WriterAssistSettings::config();
            $assistKlartext = !empty($assistCfg['klartext_enabled']);
            $assistLt = WriterAssistSettings::languageToolReady($assistCfg);
          ?>
          <?php if (!$readOnly && ($assistKlartext || $assistLt)) : ?>
            <div class="dg-writer-assist" id="dg-writer-assist">
              <h3 class="dg-subsection-title"><?= CommunicationUiText::e('Text-Assist') ?></h3>
              <p class="dg-field-hint"><?= CommunicationUiText::e('Hinweise sind optional. Speichern und Finalisieren gehen immer ohne Assist.') ?></p>
              <p class="dg-btn-row dg-mt-2">
                <?php if ($assistKlartext) : ?>
                  <button type="button" class="dg-button" id="dg-writer-assist-klartext"><?= CommunicationUiText::e('Klartext prüfen') ?></button>
                <?php endif; ?>
                <?php if ($assistLt) : ?>
                  <button type="button" class="dg-button" id="dg-writer-assist-lt"><?= CommunicationUiText::e('Rechtschreibung (LanguageTool)') ?></button>
                <?php endif; ?>
              </p>
              <div id="dg-writer-assist-result" class="dg-writer-assist__result" hidden></div>
            </div>
          <?php elseif (!$readOnly) : ?>
            <p class="dg-field-hint"><?= CommunicationUiText::e('Text-Assist ist aus. Admin: Einstellungen → Briefpapier → Text-Assist.') ?></p>
          <?php endif; ?>
        </fieldset>

        <div class="dg-form-actions">
          <?php if ($canEdit && $dbConnected && $isDraft) : ?>
            <button type="submit" name="writer_save" value="1" class="dg-button dg-button--primary"><?= CommunicationUiText::e('Entwurf speichern') ?></button>
            <?php if ($isEdit) : ?>
              <button type="submit" name="writer_finalize" value="1" class="dg-button" onclick="return confirm(<?= json_encode(CommunicationUiText::shown('Dokument finalisieren? Danach keine stillen Änderungen mehr.'), JSON_UNESCAPED_UNICODE) ?>);"><?= CommunicationUiText::e('Finalisieren') ?></button>
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($canEdit && $dbConnected && $isEdit && !$isDraft) : ?>
            <button type="submit" name="writer_reopen" value="1" class="dg-button dg-button--primary" onclick="return confirm(<?= json_encode(CommunicationUiText::shown('Als neuen Entwurf öffnen? Die finale Fassung bleibt in der Versionshistorie.'), JSON_UNESCAPED_UNICODE) ?>);"><?= CommunicationUiText::e('Als Entwurf öffnen') ?></button>
          <?php endif; ?>
          <?php if ($canEdit && $dbConnected && $isEdit && $status !== WriterDocument::STATUS_ARCHIVED) : ?>
            <button type="submit" name="writer_archive" value="1" class="dg-button" onclick="return confirm(<?= json_encode(CommunicationUiText::shown('Dokument archivieren?'), JSON_UNESCAPED_UNICODE) ?>);"><?= CommunicationUiText::e('Archivieren') ?></button>
          <?php endif; ?>
        </div>

        <fieldset class="dg-fieldset dg-writer-export">
          <legend><?= CommunicationUiText::e('Export') ?></legend>
          <p class="dg-field-hint">
            <?= CommunicationUiText::e('Formate aus Einstellungen → Briefpapier.') ?>
            <?php if (!$isEdit) : ?>
              Zuerst „Entwurf speichern“ — danach ist PDF aktiv.
            <?php else : ?>
              PDF als Datei-Download (Dompdf). TXT/MD/DOCX starten ebenfalls einen Download.
            <?php endif; ?>
          </p>
          <p class="dg-form-actions">
            <?php foreach (WriterExportService::formatLabels() as $key => $lbl) : ?>
              <?php if (empty($exportFormats[$key])) {
                  continue;
              } ?>
              <?php if ($isEdit) : ?>
                <a class="dg-button" href="/app?page=dokumentenverfasser-form&amp;writer_export=1&amp;id=<?= (int) $writerDocumentId ?>&amp;format=<?= View::escape($key) ?>"><?= View::escape($lbl) ?></a>
              <?php else : ?>
                <button type="button" class="dg-button" disabled title="<?= CommunicationUiText::e('Zuerst Entwurf speichern') ?>"><?= View::escape($lbl) ?></button>
              <?php endif; ?>
            <?php endforeach; ?>
            <?php if (isset($user) && $user instanceof User && SettingsRegistry::canAccess($user)) : ?>
              <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('briefpapier')) ?>"><?= CommunicationUiText::e('Formate einstellen') ?></a>
            <?php endif; ?>
          </p>
        </fieldset>
      </form>

      <?php if ($isEdit && $canEdit) : ?>
        <section class="dg-panel dg-writer-crm-links dg-mt-4">
          <h2 class="dg-subsection-title"><?= CommunicationUiText::e('CRM-Verknüpfung') ?></h2>
          <p class="dg-field-hint"><?= CommunicationUiText::e('Kontakt und Beleg für die Nachvollziehbarkeit — Verknüpfungen werden auditiert (auch bei finalen Dokumenten).') ?></p>

          <div class="dg-writer-crm-links__block">
            <h3 class="dg-subsection-title" style="font-size:1rem"><?= CommunicationUiText::e('Kontakt') ?></h3>
            <?php if ($linkedContact instanceof Contact) : ?>
              <p>
                <?= CommunicationUiText::e('Verknüpft:') ?>
                <a href="/app?page=kontakte&amp;action=edit&amp;id=<?= (int) $linkedContact->id ?>"><?= View::escape($linkedContact->listLabel()) ?></a>
              </p>
              <form method="post" action="/app?page=dokumentenverfasser-form" class="dg-inline-form">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="id" value="<?= (int) $writerDocumentId ?>">
                <button type="submit" name="writer_unlink_contact" value="1" class="dg-button"><?= CommunicationUiText::e('Verknüpfung lösen') ?></button>
                <a class="dg-button" href="/app?page=dokumentenverfasser&amp;contact=<?= (int) $linkedContact->id ?>">Dokumente dieses Kontakts</a>
              </form>
            <?php else : ?>
              <p class="dg-field-hint"><?= CommunicationUiText::e('Kontakt bevorzugt oben unter Empfänger suchen. Alternativ per ID/E-Mail:') ?></p>
              <form method="post" action="/app?page=dokumentenverfasser-form" class="dg-form">
                <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                <input type="hidden" name="id" value="<?= (int) $writerDocumentId ?>">
                <label class="dg-field dg-field--wide">
                  <span><?= CommunicationUiText::e('Kontakt-ID oder E-Mail') ?></span>
                  <input type="text" name="contact_ref" required placeholder="123 oder name@firma.de">
                </label>
                <?php
                $helpFieldPage = 'dokumentenverfasser-form';
                $helpFieldTab = '';
                $helpFieldName = 'contact_ref';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <p class="dg-field-hint"><?= CommunicationUiText::e('Ist das Anschriftenfeld leer, werden Name und Adresse des Kontakts übernommen (nur Entwurf).') ?></p>
                <div class="dg-form-actions">
                  <button type="submit" name="writer_link_contact" value="1" class="dg-button dg-button--primary"><?= CommunicationUiText::e('Kontakt verknüpfen') ?></button>
                </div>
              </form>
            <?php endif; ?>
          </div>

          <?php if ($canLinkVoucher) : ?>
            <div class="dg-writer-crm-links__block dg-mt-4">
              <h3 class="dg-subsection-title" style="font-size:1rem"><?= CommunicationUiText::e('Beleg') ?></h3>
              <?php if (is_array($linkedVoucher) && (int) ($linkedVoucher['id'] ?? 0) > 0) : ?>
                <p>
                  <?= CommunicationUiText::e('Verknüpft:') ?>
                  <a href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= (int) $linkedVoucher['id'] ?>">
                    <?= View::escape((string) ($linkedVoucher['type_label'] ?? 'Beleg')) ?>
                    <?= View::escape(trim((string) ($linkedVoucher['invoice_number'] ?? '')) !== ''
                        ? (string) $linkedVoucher['invoice_number']
                        : '#' . (int) $linkedVoucher['id']) ?>
                  </a>
                </p>
                <form method="post" action="/app?page=dokumentenverfasser-form" class="dg-inline-form">
                  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                  <input type="hidden" name="id" value="<?= (int) $writerDocumentId ?>">
                  <button type="submit" name="writer_unlink_voucher" value="1" class="dg-button"><?= CommunicationUiText::e('Verknüpfung lösen') ?></button>
                </form>
              <?php else : ?>
                <form method="post" action="/app?page=dokumentenverfasser-form" class="dg-form">
                  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                  <input type="hidden" name="id" value="<?= (int) $writerDocumentId ?>">
                  <label class="dg-field dg-field--wide">
                    <span><?= CommunicationUiText::e('Beleg-ID oder Belegnummer') ?></span>
                    <input type="text" name="voucher_ref" required placeholder="<?= CommunicationUiText::e('z. B. 42 oder RE-2026-001') ?>">
                  </label>
                  <?php
                  $helpFieldPage = 'dokumentenverfasser-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'voucher_ref';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                  <div class="dg-form-actions">
                    <button type="submit" name="writer_link_voucher" value="1" class="dg-button"><?= CommunicationUiText::e('Beleg verknüpfen') ?></button>
                  </div>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </section>
      <?php elseif ($isEdit && !$canEdit) : ?>
        <?php if ($linkedContact instanceof Contact || (is_array($linkedVoucher) && (int) ($linkedVoucher['id'] ?? 0) > 0)) : ?>
          <section class="dg-panel dg-mt-4">
            <h2 class="dg-subsection-title"><?= CommunicationUiText::e('CRM-Verknüpfung') ?></h2>
            <?php if ($linkedContact instanceof Contact) : ?>
              <p><?= CommunicationUiText::e('Kontakt:') ?> <a href="/app?page=kontakte&amp;action=edit&amp;id=<?= (int) $linkedContact->id ?>"><?= View::escape($linkedContact->listLabel()) ?></a></p>
            <?php endif; ?>
            <?php if (is_array($linkedVoucher) && (int) ($linkedVoucher['id'] ?? 0) > 0) : ?>
              <p><?= CommunicationUiText::e('Beleg:') ?> <a href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= (int) $linkedVoucher['id'] ?>"><?= View::escape((string) ($linkedVoucher['invoice_number'] ?? ('#' . $linkedVoucher['id']))) ?></a></p>
            <?php endif; ?>
          </section>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($isEdit && $versions !== []) : ?>
        <section class="dg-panel dg-mt-4">
          <h2 class="dg-subsection-title"><?= CommunicationUiText::e('Versionshistorie') ?></h2>
          <div class="dg-table-wrap">
            <table class="dg-table">
              <thead>
                <tr>
                  <th><?= CommunicationUiText::e('Version') ?></th>
                  <th><?= CommunicationUiText::e('Status') ?></th>
                  <th><?= CommunicationUiText::e('Notiz') ?></th>
                  <th><?= CommunicationUiText::e('Wann') ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($versions as $ver) : ?>
                  <tr>
                    <td>v<?= (int) ($ver['version'] ?? 0) ?></td>
                    <td><?= View::escape(WriterDocument::statusOptions()[WriterDocument::normalizeStatus((string) ($ver['status'] ?? ''))] ?? '') ?></td>
                    <td><?= View::escape((string) ($ver['note'] ?? '')) ?></td>
                    <td><?= View::escape(View::formatDateTimeLabel((string) ($ver['created_at'] ?? ''))) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>
      <?php endif; ?>
    </div>

    <aside class="dg-writer-layout__preview">
      <h2 class="dg-subsection-title"><?= CommunicationUiText::e('Briefpapier-Rahmen') ?></h2>
      <p class="dg-field-hint"><?= CommunicationUiText::e('A4-Vorschau aus gespeichertem Stand') ?><?= $isEdit ? '' : ' (Muster bis zum ersten Speichern)' ?>.</p>
      <div class="dg-letterhead-preview__frame-wrap dg-writer-preview-wrap">
        <iframe
          class="dg-letterhead-preview__frame dg-writer-preview-frame"
          name="dg-writer-preview-frame"
          title="<?= CommunicationUiText::e('Dokument-Vorschau A4') ?>"
          src="<?= View::escape($previewUrl) ?>"
        ></iframe>
      </div>
      <?php if ($isEdit && $isDraft && $canEdit) : ?>
        <p class="dg-field-hint dg-mt-2"><?= CommunicationUiText::e('Nach „Entwurf speichern“ wird die Vorschau aktualisiert.') ?></p>
      <?php endif; ?>
    </aside>
  </div>
</div>

<?php if (!$readOnly) : ?>
  <script type="application/json" id="dg-menu-icon-catalog"><?= json_encode([
      'featured' => WebsiteMenuIcons::pickerFeaturedIds(),
      'special' => [],
      'icons' => WebsiteMenuIcons::pickerCatalog(),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?></script>
  <script>
  (function () {
    document.querySelectorAll('[data-dg-phrase-fill]').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var id = sel.getAttribute('data-dg-phrase-fill');
        var target = id ? document.getElementById(id) : null;
        var opt = sel.selectedOptions && sel.selectedOptions[0];
        if (!target || !sel.value || !opt) return;
        // data-text behält Zeilenumbrüche (option.value kollabiert \n oft zu Leerzeichen)
        target.value = opt.getAttribute('data-text') || sel.value;
        sel.selectedIndex = 0;
        target.dispatchEvent(new Event('input', { bubbles: true }));
      });
    });
  })();
  </script>
<?php endif; ?>
