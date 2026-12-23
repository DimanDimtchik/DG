<?php
/** @var array<string, mixed> $form */
/** @var int|null $websiteFormId */
/** @var string|null $formError */
/** @var bool $canEdit */
/** @var array{type: string, message: string}|null $flash */
$isEdit = ($websiteFormId ?? 0) > 0;
$readOnly = !($canEdit ?? false);
$form = $form ?? WebsiteFormRepository::emptyForm();
$definitionJson = json_encode($form['definition'] ?? WebsiteFormRepository::emptyDefinition(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
$statusOptions = WebsiteFormRepository::statusOptions();
$formUserEmails = [];
foreach (UserRepository::all() as $u) {
    $email = trim((string) ($u->email ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        continue;
    }
    $formUserEmails[] = [
        'email' => $email,
        'label' => trim((string) ($u->displayName ?? $u->username ?? '')),
    ];
}
$formArticles = [];
if (Database::isConfigured()) {
    foreach (CalendarArticleRepository::all(true) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $formArticles[] = [
            'id' => (int) ($row['id'] ?? 0),
            'title' => (string) ($row['title'] ?? ''),
        ];
    }
}
?>
<div class="dg-wrap dg-website-editor">
  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=website-formulare',
        'label' => WebsiteUiText::shown('Zurück zu den Formularen'),
    ]);
  ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= $isEdit ? 'Formular bearbeiten' : 'Neues Formular' ?></h1>
      <p class="dg-lead"><?= WebsiteUiText::e('Felder links wählen, in der Vorschau anordnen, rechts konfigurieren — wie beim Seiten-Editor.') ?></p>
    </div>
    <?php if ($isEdit) : ?>
      <div class="dg-page-header__actions">
        <a class="dg-button" href="/app?page=website-formular-inbox&amp;id=<?= (int) $websiteFormId ?>"><?= WebsiteUiText::e('Eingänge') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <?php View::render('partials/flash', compact('flash')); ?>
  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape($formError) ?></div>
  <?php endif; ?>

  <form class="dg-form dg-website-editor__form" method="post" action="/app?page=website-formular-form" id="dg-website-form-editor">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="website_form_save" value="1">
    <?php if ($isEdit) : ?><input type="hidden" name="id" value="<?= (int) $websiteFormId ?>"><?php endif; ?>
    <textarea name="definition" id="dg-website-form-definition" hidden><?= View::escape($definitionJson) ?></textarea>

    <section class="dg-panel dg-website-editor__meta">
      <h2><?= WebsiteUiText::e('Formular') ?></h2>
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= WebsiteUiText::e('Titel *') ?></span>
          <input name="title" value="<?= View::escape((string) ($form['title'] ?? '')) ?>" required<?= $readOnly ? ' readonly' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'website-formular-form';
        $helpFieldTab = '';
        $helpFieldName = 'title';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= WebsiteUiText::e('Status') ?></span>
          <select name="status"<?= $readOnly ? ' disabled' : '' ?>>
            <?php foreach ($statusOptions as $value => $label) : ?>
              <option value="<?= View::escape($value) ?>"<?= ($form['status'] ?? '') === $value ? ' selected' : '' ?>><?= WebsiteUiText::e((string) $label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'website-formular-form';
        $helpFieldTab = '';
        $helpFieldName = 'status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <?php if ($isEdit) : ?>
        <p class="dg-field-hint"><?= WebsiteUiText::e('Einbinden: Seiten-Block „Formular“ oder Shortcode') ?><code>[dg-form id="<?= (int) $websiteFormId ?>"]</code></p>
      <?php endif; ?>
    </section>

    <div class="dg-website-builder dg-website-form-builder" id="dg-website-form-builder"<?= $readOnly ? ' data-readonly="1"' : '' ?>
         data-user-emails="<?= View::escape(json_encode($formUserEmails, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"
         data-articles="<?= View::escape(json_encode($formArticles, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
      <?php if (!$readOnly) : ?>
        <aside class="dg-panel dg-website-builder__palette" aria-label="<?= WebsiteUiText::e('Felder') ?>">
          <h2><?= WebsiteUiText::e('Felder') ?></h2>
          <p class="dg-field-hint"><?= WebsiteUiText::e('Klicken zum Anhängen. Markiertes Feld: Plus darüber/darunter.') ?></p>
          <div class="dg-website-builder__palette-list">
            <button type="button" class="dg-website-tool" data-add-field="text"><?= WebsiteUiText::e('Text') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="email"><?= WebsiteUiText::e('E-Mail') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="tel"><?= WebsiteUiText::e('Telefon') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="textarea"><?= WebsiteUiText::e('Textarea') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="select"><?= WebsiteUiText::e('Dropdown') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="intent"><?= WebsiteUiText::e('Anliegen (Termin/Artikel)') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="article"><?= WebsiteUiText::e('Artikel / DL') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="appointment"><?= WebsiteUiText::e('Buchungsnummer') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="checkbox"><?= WebsiteUiText::e('Checkboxen') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="radio"><?= WebsiteUiText::e('Radio') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="file"><?= WebsiteUiText::e('Datei-Upload') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="consent"><?= WebsiteUiText::e('Datenschutz') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="heading"><?= WebsiteUiText::e('Überschrift') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="paragraph"><?= WebsiteUiText::e('Hinweistext') ?></button>
            <button type="button" class="dg-website-tool" data-add-field="submit"><?= WebsiteUiText::e('Absenden-Button') ?></button>
          </div>
        </aside>
      <?php endif; ?>

      <section class="dg-website-builder__canvas-wrap" aria-label="<?= WebsiteUiText::e('Formularvorschau') ?>">
        <div class="dg-website-builder__canvas" id="dg-website-form-canvas"></div>
      </section>

      <?php if (!$readOnly) : ?>
        <aside class="dg-panel dg-website-builder__inspector" aria-label="<?= WebsiteUiText::e('Einstellungen') ?>">
          <h2><?= WebsiteUiText::e('Einstellungen') ?></h2>
          <div id="dg-website-form-inspector">
            <p class="dg-field-hint"><?= WebsiteUiText::e('Feld anklicken oder Formular-Einstellungen bearbeiten.') ?></p>
          </div>
        </aside>
      <?php endif; ?>
    </div>

    <?php if (!$readOnly) : ?>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= WebsiteUiText::e('Formular speichern') ?></button>
        <a class="dg-button" href="/app?page=website-formulare"><?= WebsiteUiText::e('Abbrechen') ?></a>
        <?php if ($isEdit) : ?>
          <button type="submit" name="website_form_delete" value="1" class="dg-button dg-button--danger" onclick="return confirm(<?= json_encode(WebsiteUiText::shown('Dieses Formular und alle Eingänge wirklich löschen?'), JSON_UNESCAPED_UNICODE) ?>);"><?= WebsiteUiText::e('Löschen') ?></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </form>
</div>
