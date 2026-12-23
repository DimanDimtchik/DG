<?php
/** @var array<string, mixed> $form */
/** @var int|null $websitePageId */
/** @var string|null $formError */
/** @var bool $canEdit */
/** @var array{type: string, message: string}|null $flash */
$isEdit = ($websitePageId ?? 0) > 0;
$readOnly = !($canEdit ?? false);
$form = $form ?? WebsitePageRepository::emptyForm();
$flash = $flash ?? null;
try {
    $layoutJson = json_encode(
        $form['layout'] ?? WebsitePageRepository::emptyLayout(),
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
    );
} catch (Throwable $e) {
    $layoutJson = json_encode(WebsitePageRepository::emptyLayout(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (empty($formError)) {
        $formError = 'Seiteninhalt konnte nicht geladen werden. Bitte speichern Sie die Seite erneut oder stellen Sie eine ältere Version wieder her.';
    }
}
$statusOptions = WebsitePageRepository::statusOptions();
$initialSlug = WebsitePageRepository::sanitizeSlug((string) ($form['slug'] ?? ''));
$previewPath = $initialSlug !== '' ? '/vorschau/' . $initialSlug : '';
?>
<div class="dg-wrap dg-website-editor">
  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=website-seiten',
        'label' => WebsiteUiText::shown('Zurück zu den Seiten'),
    ]);
  ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= $isEdit ? 'Seite bearbeiten' : 'Neue Seite' ?></h1>
      <p class="dg-lead"><?= WebsiteUiText::e('Titel und Status oben, Inhalt in der Vorschau. Block markieren → Plus oben/unten/links/rechts zum Einfügen.') ?></p>
    </div>
    <?php if ($isEdit && $previewPath !== '') : ?>
      <div class="dg-page-header__actions">
        <a
          class="dg-button"
          id="dg-website-preview-link"
          data-preview-path="<?= View::escape($previewPath) ?>"
          href="<?= View::escape($previewPath) ?>"
          target="_blank"
          rel="noopener"
        ><?= WebsiteUiText::e('Vorschau öffnen') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <?php View::render('partials/flash', ['flash' => $flash]); ?>

  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape($formError) ?></div>
  <?php endif; ?>

  <?php if (WebsitePageRepository::isOnlineBookingPage($form)) : ?>
    <div class="dg-flash dg-flash--info">
      <strong><?= WebsiteUiText::e('Online-Terminbuchung.') ?></strong><?= WebsiteUiText::e('Gestalten Sie die Seite wie jede andere: Texte, Bilder, Videos und Galerien ober- oder unterhalb des Buchungsformulars. Der Block') ?><em><?= WebsiteUiText::e('Online-Terminbuchung') ?></em><?= WebsiteUiText::e('zeigt das Kundenformular — bitte nicht entfernen. Einstellungen: Termine → Kalender-Einbindung und Artikel & Leistungen.') ?></div>
  <?php endif; ?>

  <?php if (class_exists('RecruitingPublicService') && RecruitingPublicService::isRecruitingWebsitePage($form)) : ?>
    <div class="dg-flash dg-flash--info">
      <strong><?= WebsiteUiText::e('Karriere / Bewerbungen.') ?></strong><?= WebsiteUiText::e('Die öffentliche Stellenliste und die Bewerbungsformulare laufen unter') ?><a href="/rekrut" target="_blank" rel="noopener"><?= WebsiteUiText::e('/rekrut') ?></a><?= WebsiteUiText::e('(auch im Wartungsmodus). Diesen Listeneintrag brauchen Sie für Übersicht und Website-Menü — den Slug bitte auf') ?><code><?= WebsiteUiText::e('rekrut') ?></code><?= WebsiteUiText::e('belassen. Stellen pflegen: HR → Stellen.') ?></div>
  <?php endif; ?>

  <form class="dg-form dg-website-editor__form" method="post" action="/app?page=website-seite-form" id="dg-website-page-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="website_page_save" value="1">
    <?php if ($isEdit) : ?><input type="hidden" name="id" value="<?= (int) $websitePageId ?>"><?php endif; ?>
    <textarea name="layout" id="dg-website-layout" hidden><?= View::escape($layoutJson) ?></textarea>

    <section class="dg-panel dg-website-editor__meta">
      <h2><?= WebsiteUiText::e('Seite') ?></h2>
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= WebsiteUiText::e('Titel *') ?></span>
          <input name="title" id="dg-website-title" value="<?= View::escape((string) ($form['title'] ?? '')) ?>" required<?= $readOnly ? ' readonly' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'website-seite-form';
        $helpFieldTab = '';
        $helpFieldName = 'title';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= WebsiteUiText::e('URL') ?></span>
          <input name="slug" id="dg-website-slug" value="<?= View::escape((string) ($form['slug'] ?? '')) ?>" placeholder="<?= WebsiteUiText::e('start') ?>"<?= $readOnly ? ' readonly' : '' ?>>
          <small class="dg-field-hint"><?= WebsiteUiText::e('Nur Kleinbuchstaben, Zahlen und Bindestriche. Leer lassen zum automatischen Erzeugen.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'website-seite-form';
        $helpFieldTab = '';
        $helpFieldName = 'slug';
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
        $helpFieldPage = 'website-seite-form';
        $helpFieldTab = '';
        $helpFieldName = 'status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </section>

    <div class="dg-website-builder" id="dg-website-builder"<?= $readOnly ? ' data-readonly="1"' : '' ?>>
      <?php if (!$readOnly) : ?>
        <aside class="dg-panel dg-website-builder__palette" aria-label="<?= WebsiteUiText::e('Blöcke') ?>">
          <h2><?= WebsiteUiText::e('Blöcke') ?></h2>
          <p class="dg-field-hint" data-palette-hint><?= WebsiteUiText::e('Spalte oder Block in der Vorschau anklicken — Plus-Zeichen erscheinen am Rand. Bild über einer Überschrift: Überschrift markieren → Plus oben → Bild.') ?></p>
          <div class="dg-website-builder__palette-list">
            <button type="button" class="dg-website-tool" data-add-block="heading"><?= WebsiteUiText::e('Überschrift') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="text"><?= WebsiteUiText::e('Text') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="list"><?= WebsiteUiText::e('Liste') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="image"><?= WebsiteUiText::e('Bild') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="button"><?= WebsiteUiText::e('Button') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="spacer"><?= WebsiteUiText::e('Abstand') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="video"><?= WebsiteUiText::e('Video') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="divider"><?= WebsiteUiText::e('Trennlinie') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="html"><?= WebsiteUiText::e('HTML') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="form"><?= WebsiteUiText::e('Formular') ?></button>
            <button type="button" class="dg-website-tool" data-add-block="gallery"><?= WebsiteUiText::e('Galerie') ?></button>
          </div>
          <h2><?= WebsiteUiText::e('Zeile') ?></h2>
          <div class="dg-website-builder__palette-list">
            <button type="button" class="dg-website-tool" data-add-row="12"><?= WebsiteUiText::e('1 Spalte') ?></button>
            <button type="button" class="dg-website-tool" data-add-row="6-6"><?= WebsiteUiText::e('2 Spalten') ?></button>
            <button type="button" class="dg-website-tool" data-add-row="4-4-4"><?= WebsiteUiText::e('3 Spalten') ?></button>
          </div>
          <?php if (WebsitePageRepository::isOnlineBookingPage($form)) : ?>
            <h2><?= WebsiteUiText::e('Terminbuchung') ?></h2>
            <div class="dg-website-builder__palette-list">
              <button type="button" class="dg-website-tool" data-add-block="online_booking"><?= WebsiteUiText::e('Online-Terminbuchung') ?></button>
            </div>
          <?php endif; ?>
          <h2><?= WebsiteUiText::e('Katalog') ?></h2>
          <div class="dg-website-builder__palette-list">
            <button type="button" class="dg-website-tool" data-add-block="price_list"><?= WebsiteUiText::e('Preisliste (live)') ?></button>
          </div>
          <h2><?= WebsiteUiText::e('Vorlagen') ?></h2>
          <p class="dg-field-hint"><?= WebsiteUiText::e('Fertige Abschnitte einfügen — danach anpassen.') ?></p>
          <div class="dg-website-builder__palette-list" id="dg-website-pattern-list"></div>
          <h2><?= WebsiteUiText::e('Seite') ?></h2>
          <div class="dg-website-builder__palette-list">
            <button type="button" class="dg-website-tool" data-edit-page-style><?= WebsiteUiText::e('Hintergrund') ?></button>
          </div>
        </aside>
      <?php endif; ?>

      <section class="dg-website-builder__canvas-wrap" aria-label="<?= WebsiteUiText::e('Seiteninhalt') ?>">
        <div class="dg-website-builder__canvas" id="dg-website-canvas"></div>
      </section>

      <?php if (!$readOnly) : ?>
        <aside class="dg-panel dg-website-builder__inspector" aria-label="<?= WebsiteUiText::e('Einstellungen') ?>">
          <h2><?= WebsiteUiText::e('Einstellungen') ?></h2>
          <div id="dg-website-inspector">
            <p class="dg-field-hint"><?= WebsiteUiText::e('Einen Block oder eine Spalte in der Vorschau auswählen.') ?></p>
          </div>
        </aside>
      <?php endif; ?>
    </div>

    <?php if (!$readOnly) : ?>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= WebsiteUiText::e('Seite speichern') ?></button>
        <a class="dg-button" href="/app?page=website-seiten"><?= WebsiteUiText::e('Abbrechen') ?></a>
        <?php if ($isEdit) : ?>
          <button type="submit" name="website_page_delete" value="1" class="dg-button dg-button--danger" onclick="return confirm(<?= json_encode(WebsiteUiText::shown('Diese Seite wirklich löschen?'), JSON_UNESCAPED_UNICODE) ?>);"><?= WebsiteUiText::e('Löschen') ?></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </form>
</div>
