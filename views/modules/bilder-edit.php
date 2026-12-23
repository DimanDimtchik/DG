<?php
/** @var array<string, mixed>|null $mediaItem */
/** @var bool $mediaIsNew */
/** @var array{type: string, message: string}|null $flash */

$mediaId = $mediaIsNew ? '' : (string) ($mediaItem['media_id'] ?? '');
$isSvg = !$mediaIsNew && ($mediaItem['mime_type'] ?? '') === 'image/svg+xml';
$isLogo = $mediaId !== '' && AppearanceSettings::logoMediaId() === $mediaId;
$isFavicon = $mediaId !== '' && AppearanceSettings::faviconMediaId() === $mediaId;
$previewUrl = $mediaIsNew ? '' : MediaStorage::adminPreviewUrl(
    $mediaId,
    !$mediaIsNew ? strtotime((string) ($mediaItem['updated_at'] ?? '')) ?: null : null
);
$previewAlt = $mediaIsNew ? '' : trim((string) ($mediaItem['alt_text'] ?? ''));
if ($previewAlt === '' && !$mediaIsNew) {
    $previewAlt = trim((string) ($mediaItem['title'] ?? ''));
}
if ($previewAlt === '' && !$mediaIsNew) {
    $previewAlt = 'Bildvorschau';
}
$usages = (!$mediaIsNew && is_array($mediaItem['usages'] ?? null)) ? $mediaItem['usages'] : [];
$formatUsageDate = static function (?string $value): string {
    return View::formatDateTimeLabel($value);
};
?>
<div class="dg-wrap dg-media-edit" data-media-new="<?= $mediaIsNew ? '1' : '0' ?>">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <?php View::partial('partials/back-nav', [
        'href' => '/app?page=bilder',
        'label' => 'Zurück zur Liste',
    ]); ?>
    <h1 class="dg-page-title"><?= $mediaIsNew ? 'Bild hochladen' : 'Bild bearbeiten' ?></h1>
    <?php if (!$mediaIsNew && $mediaId !== '') : ?>
      <dl class="dg-media-edit-ids">
        <div>
          <dt>ID</dt>
          <dd><code><?= View::escape($mediaId) ?></code></dd>
        </div>
        <div>
          <dt>URL</dt>
          <dd><a href="<?= View::escape(MediaStorage::publicUrl($mediaId)) ?>" target="_blank" rel="noopener noreferrer"><code><?= View::escape(MediaStorage::publicUrl($mediaId)) ?></code></a></dd>
        </div>
      </dl>
    <?php else : ?>
      <p class="dg-lead">Datei wählen, Metadaten pflegen und mit einem Klick speichern.</p>
    <?php endif; ?>
  </header>

  <div class="dg-media-edit-layout">
    <section class="dg-panel dg-media-edit-preview">
      <?php if ($mediaIsNew) : ?>
        <h2 class="dg-media-edit-preview__title">Vorschau</h2>
        <label class="dg-field dg-field--wide">
          <span>Bilddatei *</span>
          <input type="file" id="dg-media-upload" accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml" required>
          <small class="dg-field-hint">JPG, PNG, WebP, GIF oder SVG — keine PDFs oder Office-Dateien.</small>
        </label>
        <?php
        $helpFieldPage = 'bilder';
        $helpFieldTab = '';
        $helpFieldName = 'dg-media-upload';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-media-edit-preview__frame">
          <img id="dg-media-preview" class="dg-media-preview--empty<?= $isSvg ? ' dg-media-thumb--svg' : '' ?>" src="" alt="" hidden>
          <p class="dg-media-edit-preview__placeholder" id="dg-media-preview-placeholder">Noch kein Bild gewählt</p>
        </div>
      <?php else : ?>
        <h2 class="dg-media-edit-preview__title">Vorschau</h2>
        <div class="dg-media-edit-preview__frame">
          <img id="dg-media-preview" class="<?= $isSvg ? 'dg-media-thumb--svg' : '' ?>" src="<?= View::escape($previewUrl) ?>" alt="<?= View::escape($previewAlt) ?>">
        </div>
        <p class="dg-media-edit-preview__open">
          <a href="<?= View::escape($previewUrl) ?>" target="_blank" rel="noopener noreferrer">Vollbild in neuem Tab öffnen</a>
        </p>
        <dl class="dg-media-meta-dl">
          <div><dt>Abmessungen</dt><dd><?= !empty($mediaItem['width']) ? (int) $mediaItem['width'] . '×' . (int) $mediaItem['height'] . ' px' : '—' ?></dd></div>
          <div><dt>Dateigröße</dt><dd><?= View::escape(number_format(((int) ($mediaItem['size_bytes'] ?? 0)) / 1024, 1, ',', '.') . ' KB') ?></dd></div>
          <div><dt>Format</dt><dd><?= View::escape(strtoupper((string) ($mediaItem['extension'] ?? ''))) ?></dd></div>
          <div><dt>Hochgeladen</dt><dd><?= View::escape(View::formatDateTimeLabel((string) ($mediaItem['uploaded_at'] ?? ''))) ?></dd></div>
        </dl>
        <label class="dg-field dg-field--checkbox dg-field--wide dg-media-favicon-toggle">
          <span>
            <input type="checkbox" id="dg-media-use-logo"<?= $isLogo ? ' checked' : '' ?>>
            Als CRM-Logo in Kopfzeile
          </span>
          <small class="dg-field-hint">Zeigt dieses Bild in der CRM-Kopfzeile und auf der Login-Seite — nur wenn Sie es aktivieren.</small>
        </label>
        <?php
        $helpFieldPage = 'bilder';
        $helpFieldTab = '';
        $helpFieldName = 'dg-media-use-logo';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox dg-field--wide dg-media-favicon-toggle">
          <span>
            <input type="checkbox" id="dg-media-use-favicon"<?= $isFavicon ? ' checked' : '' ?>>
            Als Favicon für Browser benutzen
          </span>
          <small class="dg-field-hint">Erzeugt 16×16, 32×32 und 48×48 px für Browser-Tabs — nur wenn Sie es aktivieren.</small>
        </label>
        <?php
        $helpFieldPage = 'bilder';
        $helpFieldTab = '';
        $helpFieldName = 'dg-media-use-favicon';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <?php endif; ?>
    </section>

    <div class="dg-media-edit-forms">
      <form class="dg-form dg-panel" id="dg-media-meta-form">
        <h2><?= $mediaIsNew ? 'Bild &amp; Metadaten' : 'Metadaten' ?></h2>
        <input type="hidden" name="media_id" value="<?= View::escape($mediaId) ?>">
        <label class="dg-field dg-field--wide">
          <span>Titel</span>
          <input type="text" name="title" value="<?= View::escape((string) ($mediaItem['title'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'bilder';
        $helpFieldTab = '';
        $helpFieldName = 'title';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span>Alt-Text</span>
          <input type="text" name="alt_text" value="<?= View::escape((string) ($mediaItem['alt_text'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'bilder';
        $helpFieldTab = '';
        $helpFieldName = 'alt_text';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span>Quelle / Rechte</span>
          <textarea name="source_note" rows="4" placeholder="Freitext, URL (https://…) oder HTML — z. B. &lt;a href=&quot;…&quot;&gt;Lizenz&lt;/a&gt;"><?= View::escape((string) ($mediaItem['source_note'] ?? '')) ?></textarea>
          <small class="dg-field-hint">Freitext, URLs und HTML erlaubt. In der Bilderliste wird nur der Klartext-Vorschau angezeigt.</small>
        </label>
        <?php
        $helpFieldPage = 'bilder';
        $helpFieldTab = '';
        $helpFieldName = 'source_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary" id="dg-media-save-primary"><?= $mediaIsNew ? 'Hochladen &amp; speichern' : 'Metadaten speichern' ?></button>
          <a class="dg-button" href="/app?page=bilder">Zurück zur Liste</a>
        </div>
      </form>

      <?php if (!$mediaIsNew) : ?>
        <?php if (!$isSvg) : ?>
          <form
            class="dg-form dg-panel"
            id="dg-media-transform-form"
            data-orig-width="<?= !empty($mediaItem['width']) ? (int) $mediaItem['width'] : '' ?>"
            data-orig-height="<?= !empty($mediaItem['height']) ? (int) $mediaItem['height'] : '' ?>"
          >
            <h2>Größe &amp; Format</h2>
            <input type="hidden" name="media_id" value="<?= View::escape($mediaId) ?>">
            <div class="dg-form-grid">
              <label class="dg-field">
                <span>Breite (px)</span>
                <input type="number" name="max_width" min="1" max="10000" placeholder="z. B. 1200">
              </label>
              <?php
              $helpFieldPage = 'bilder';
              $helpFieldTab = '';
              $helpFieldName = 'max_width';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-field">
                <span>Höhe (px)</span>
                <input type="number" name="max_height" min="1" max="10000" placeholder="z. B. 800">
              </label>
              <?php
              $helpFieldPage = 'bilder';
              $helpFieldTab = '';
              $helpFieldName = 'max_height';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-field">
                <span>Zielformat</span>
                <select name="target_format">
                  <option value="keep">Behalten</option>
                  <option value="webp">WebP (empfohlen)</option>
                  <option value="jpeg">JPEG</option>
                  <option value="png">PNG</option>
                </select>
              </label>
              <?php
              $helpFieldPage = 'bilder';
              $helpFieldTab = '';
              $helpFieldName = 'target_format';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <label class="dg-field dg-field--checkbox dg-field--wide dg-media-favicon-toggle">
              <span>
                <input type="checkbox" name="keep_aspect" id="dg-media-keep-aspect" value="1" checked>
                Verhältnis beibehalten
              </span>
              <small class="dg-field-hint">Angehakt: der andere Wert folgt dem gleichen Faktor wie das Original, z.&nbsp;B. Höhe = 89 × (174 ÷ 87). Ohne Haken: Breite und Höhe unabhängig.</small>
            </label>
            <?php
            $helpFieldPage = 'bilder';
            $helpFieldTab = '';
            $helpFieldName = 'keep_aspect';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <p class="dg-field-hint dg-media-transform-calc" id="dg-media-transform-calc" hidden></p>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary">Als neues Bild anlegen</button>
            </div>
            <p class="dg-field-hint">Erzeugt einen neuen Eintrag in der Liste. Das Original bleibt unverändert.</p>
          </form>

          <section class="dg-panel">
            <h2>Zuschneiden</h2>
            <p class="dg-field-hint">Legt ein neues Bild mit dem Zuschnitt an — das Original bleibt erhalten.</p>
            <button type="button" class="dg-button" id="dg-media-crop-open">Zuschneiden …</button>
          </section>

          <section class="dg-panel">
            <h2>Hintergrund entfernen / Freistellen</h2>
            <p class="dg-field-hint">Kostenlos im Browser (WASM). Erzeugt ein neues freigestelltes Bild; das Original bleibt erhalten.</p>
            <p class="dg-field-hint" id="dg-media-bg-status">Beim ersten Mal kann das Laden etwas dauern.</p>
            <button type="button" class="dg-button" id="dg-media-bg-remove">Hintergrund entfernen</button>
          </section>
        <?php else : ?>
          <?php
            $svgMarkup = '';
            $svgAnalysis = [
                'colors' => [],
                'stroke_widths' => [],
                'size' => ['width' => null, 'height' => null, 'width_raw' => null, 'height_raw' => null, 'view_box' => null],
            ];
            try {
                $svgPath = MediaStorage::absolutePath($mediaId, (string) ($mediaItem['stored_name'] ?? ''));
                if (is_file($svgPath)) {
                    $svgMarkup = MediaSvgEditor::readFile($svgPath);
                    $svgAnalysis = MediaSvgEditor::analyze($svgMarkup);
                }
            } catch (Throwable $e) {
                $svgMarkup = '';
            }
            $svgSizeW = (int) ($svgAnalysis['size']['width'] ?? 0);
            $svgSizeH = (int) ($svgAnalysis['size']['height'] ?? 0);
            if ($svgSizeW <= 0) {
                $svgSizeW = 150;
            }
            if ($svgSizeH <= 0) {
                $svgSizeH = $svgSizeW;
            }
          ?>
          <form class="dg-form dg-panel" id="dg-media-svg-form" data-media-id="<?= View::escape($mediaId) ?>">
            <h2>SVG bearbeiten</h2>
            <p class="dg-field-hint">Größe, Farben und Linienbreiten aus der Datei. Änderungen erscheinen sofort in der Vorschau — erst mit „SVG speichern“ werden sie in die Datei geschrieben und auf der Website sichtbar.</p>

            <?php if ($svgMarkup === '') : ?>
              <p class="dg-lead">SVG-Inhalt konnte nicht geladen werden.</p>
            <?php else : ?>
              <script type="application/json" id="dg-media-svg-data"><?= json_encode([
                  'markup' => $svgMarkup,
                  'colors' => $svgAnalysis['colors'],
                  'stroke_widths' => $svgAnalysis['stroke_widths'],
                  'size' => $svgAnalysis['size'],
                  'size_presets' => MediaSvgEditor::SIZE_PRESETS,
                  'size_min' => MediaSvgEditor::SIZE_MIN,
                  'size_max' => MediaSvgEditor::SIZE_MAX,
              ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?></script>

              <div class="dg-media-svg-section" id="dg-media-svg-size">
                <h3 class="dg-media-svg-subtitle">Größe</h3>
                <p class="dg-field-hint">
                  Anzeigegröße der SVG (width/height). Die Zeichenfläche (viewBox) bleibt erhalten, damit Linien und Formen nicht verzerrt werden.
                  <?php if (($svgAnalysis['size']['width'] ?? null) !== null && ($svgAnalysis['size']['height'] ?? null) !== null) : ?>
                    Aktuell: <?= (int) $svgAnalysis['size']['width'] ?>×<?= (int) $svgAnalysis['size']['height'] ?> px.
                  <?php endif; ?>
                </p>
                <div class="dg-btn-row dg-media-svg-size-presets" role="group" aria-label="Größen-Vorlagen">
                  <?php foreach (MediaSvgEditor::SIZE_PRESETS as $preset) : ?>
                    <button type="button" class="dg-button dg-button--small" data-svg-size-preset="<?= (int) $preset ?>"><?= (int) $preset ?>×<?= (int) $preset ?></button>
                  <?php endforeach; ?>
                </div>
                <div class="dg-form-grid dg-media-svg-size-fields">
                  <label class="dg-field">
                    <span>Breite (px)</span>
                    <input
                      type="number"
                      id="dg-media-svg-size-w"
                      class="dg-media-svg-size-input"
                      value="<?= (int) $svgSizeW ?>"
                      min="<?= (int) MediaSvgEditor::SIZE_MIN ?>"
                      max="<?= (int) MediaSvgEditor::SIZE_MAX ?>"
                      step="1"
                      required
                    >
                  </label>
                  <?php
                  $helpFieldPage = 'bilder';
                  $helpFieldTab = '';
                  $helpFieldName = 'dg-media-svg-size-w';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                  <label class="dg-field">
                    <span>Höhe (px)</span>
                    <input
                      type="number"
                      id="dg-media-svg-size-h"
                      class="dg-media-svg-size-input"
                      value="<?= (int) $svgSizeH ?>"
                      min="<?= (int) MediaSvgEditor::SIZE_MIN ?>"
                      max="<?= (int) MediaSvgEditor::SIZE_MAX ?>"
                      step="1"
                      required
                    >
                  </label>
                  <?php
                  $helpFieldPage = 'bilder';
                  $helpFieldTab = '';
                  $helpFieldName = 'dg-media-svg-size-h';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                  <label class="dg-field dg-field--checkbox">
                    <span>
                      <input type="checkbox" id="dg-media-svg-size-square" checked>
                      Quadratisch (Breite = Höhe)
                    </span>
                  </label>
                  <?php
                  $helpFieldPage = 'bilder';
                  $helpFieldTab = '';
                  $helpFieldName = 'dg-media-svg-size-square';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
              </div>

              <div class="dg-media-svg-section" id="dg-media-svg-colors">
                <?php if ($svgAnalysis['colors'] === []) : ?>
                  <p class="dg-field-hint">Keine editierbaren Farben gefunden.</p>
                <?php else : ?>
                  <h3 class="dg-media-svg-subtitle">Farben</h3>
                  <div class="dg-media-svg-list">
                    <?php foreach ($svgAnalysis['colors'] as $color) : ?>
                      <?php
                        $colorId = (string) $color['id'];
                        $colorValue = (string) $color['value'];
                        $colorHex = $color['hex'] ?? null;
                        $pickerValue = is_string($colorHex) ? $colorHex : '#000000';
                      ?>
                      <label class="dg-media-svg-row">
                        <span class="dg-media-svg-row__swatch" style="background: <?= View::escape($colorHex ?? $colorValue) ?>"></span>
                        <span class="dg-media-svg-row__meta">
                          <strong><?= View::escape($colorValue) ?></strong>
                          <small><?= (int) $color['count'] ?>×</small>
                        </span>
                        <input
                          type="color"
                          class="dg-media-svg-color"
                          data-svg-color-from="<?= View::escape($colorValue) ?>"
                          data-svg-color-id="<?= View::escape($colorId) ?>"
                          value="<?= View::escape($pickerValue) ?>"
                         <?= $colorHex === null ? ' disabled title="Nur Hex/RGB über Textfeld"' : '' ?>
                        >
                        <input
                          type="text"
                          class="dg-media-svg-color-text"
                          data-svg-color-from="<?= View::escape($colorValue) ?>"
                          data-svg-color-id="<?= View::escape($colorId) ?>"
                          value="<?= View::escape($colorValue) ?>"
                          spellcheck="false"
                        >
                      </label>
                      <?php
                      $helpFieldPage = 'bilder';
                      $helpFieldTab = '';
                      $helpFieldName = 'dg-media-svg-color';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <?php
                      $helpFieldPage = 'bilder';
                      $helpFieldTab = '';
                      $helpFieldName = 'dg-media-svg-color-text';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <?php
                      $helpFieldPage = 'bilder';
                      $helpFieldTab = '';
                      $helpFieldName = 'dg-media-svg-color';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <div class="dg-media-svg-section" id="dg-media-svg-widths">
                <?php if ($svgAnalysis['stroke_widths'] === []) : ?>
                  <p class="dg-field-hint">Keine Linienbreiten gefunden.</p>
                <?php else : ?>
                  <h3 class="dg-media-svg-subtitle">Linienbreiten</h3>
                  <div class="dg-media-svg-list">
                    <?php foreach ($svgAnalysis['stroke_widths'] as $width) : ?>
                      <label class="dg-media-svg-row dg-media-svg-row--width">
                        <span class="dg-media-svg-row__meta">
                          <strong>stroke-width</strong>
                          <small><?= (int) $width['count'] ?>× · bisher <?= View::escape((string) $width['value']) ?></small>
                        </span>
                        <input
                          type="number"
                          class="dg-media-svg-width"
                          data-svg-width-from="<?= View::escape((string) $width['value']) ?>"
                          data-svg-width-id="<?= View::escape((string) $width['id']) ?>"
                          value="<?= View::escape(preg_replace('/[^0-9.]/', '', (string) $width['value']) ?: (string) $width['value']) ?>"
                          min="0"
                          step="any"
                        >
                      </label>
                      <?php
                      $helpFieldPage = 'bilder';
                      $helpFieldTab = '';
                      $helpFieldName = 'dg-media-svg-width';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <p class="dg-field-hint" id="dg-media-svg-dirty" hidden>Ungespeicherte Änderungen — bitte „SVG speichern“ klicken.</p>
              <div class="dg-form-actions">
                <button type="submit" class="dg-button dg-button--primary" id="dg-media-svg-save">SVG speichern</button>
                <button type="button" class="dg-button" id="dg-media-svg-reset">Zurücksetzen</button>
              </div>
            <?php endif; ?>
          </form>

          <form
            class="dg-form dg-panel"
            id="dg-media-svg-export-form"
            data-media-id="<?= View::escape($mediaId) ?>"
            data-orig-width="<?= (int) $svgSizeW ?>"
            data-orig-height="<?= (int) $svgSizeH ?>"
          >
            <h2>Als Rasterbild exportieren</h2>
            <p class="dg-field-hint">Erzeugt ein neues PNG-, JPEG- oder WebP-Bild in der Mediathek. Das SVG bleibt unverändert. Offene Farb-/Größenänderungen aus dem Editor oben fließen mit ein (auch ohne „SVG speichern“).</p>
            <div class="dg-form-grid">
              <label class="dg-field">
                <span>Breite (px)</span>
                <input type="number" name="max_width" id="dg-media-svg-export-w" min="1" max="10000" value="<?= (int) $svgSizeW ?>" required>
              </label>
              <?php
              $helpFieldPage = 'bilder';
              $helpFieldTab = '';
              $helpFieldName = 'max_width';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-field">
                <span>Höhe (px)</span>
                <input type="number" name="max_height" id="dg-media-svg-export-h" min="1" max="10000" value="<?= (int) $svgSizeH ?>" required>
              </label>
              <?php
              $helpFieldPage = 'bilder';
              $helpFieldTab = '';
              $helpFieldName = 'max_height';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-field">
                <span>Zielformat</span>
                <select name="target_format" id="dg-media-svg-export-format">
                  <option value="png">PNG (mit Transparenz)</option>
                  <option value="webp">WebP</option>
                  <option value="jpeg">JPEG</option>
                </select>
              </label>
              <?php
              $helpFieldPage = 'bilder';
              $helpFieldTab = '';
              $helpFieldName = 'target_format';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <label class="dg-field dg-field--checkbox dg-field--wide">
              <span>
                <input type="checkbox" name="keep_aspect" id="dg-media-svg-export-aspect" value="1" checked>
                Verhältnis beibehalten
              </span>
            </label>
            <?php
            $helpFieldPage = 'bilder';
            $helpFieldTab = '';
            $helpFieldName = 'keep_aspect';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary" id="dg-media-svg-export-submit">Als neues Bild anlegen</button>
            </div>
          </form>
        <?php endif; ?>

        <section class="dg-panel dg-panel--danger">
          <h2>Löschen</h2>
          <button type="button" class="dg-button dg-button--danger" id="dg-media-delete">Bild löschen</button>
        </section>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$mediaIsNew) : ?>
    <section class="dg-panel dg-media-edit-usage">
      <div class="dg-media-edit-usage__head">
        <h2>Verwendung</h2>
        <button type="button" class="dg-button dg-button--small" id="dg-media-scan-inline">Verwendung scannen</button>
      </div>
      <?php if ($usages === []) : ?>
        <p class="dg-lead">Noch keine Referenz im CRM gefunden. Klicken Sie auf <strong>Verwendung scannen</strong>, um Seiten und Einstellungen zu prüfen.</p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact dg-media-usage-table">
            <thead>
              <tr>
                <th>Verwendung</th>
                <th>Beginn</th>
                <th>Ende</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($usages as $usage) : ?>
                <?php $isActive = empty($usage['used_until']); ?>
                <tr class="<?= $isActive ? 'is-active' : '' ?>">
                  <td><strong><?= View::escape((string) $usage['context_label']) ?></strong></td>
                  <td><?= View::escape($formatUsageDate((string) ($usage['used_from'] ?? ''))) ?></td>
                  <td><?= View::escape($formatUsageDate($isActive ? null : (string) ($usage['used_until'] ?? ''))) ?></td>
                  <td>
                    <?php if ($isActive) : ?>
                      <span class="dg-badge dg-badge--ok">aktiv</span>
                    <?php else : ?>
                      <span class="dg-badge">beendet</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>

<?php if (!$mediaIsNew && !$isSvg) : ?>
<div class="dg-modal" id="dg-media-crop-modal" hidden aria-hidden="true">
  <div class="dg-modal__backdrop" data-crop-close></div>
  <div class="dg-modal__dialog dg-media-crop-dialog" role="dialog" aria-labelledby="dg-media-crop-title">
    <header class="dg-modal__head">
      <h2 id="dg-media-crop-title">Bild zuschneiden</h2>
      <button type="button" class="dg-modal__close" data-crop-close aria-label="Schließen">×</button>
    </header>
    <div class="dg-media-crop-body">
      <img id="dg-media-crop-image" src="" alt="">
    </div>
    <footer class="dg-modal__foot">
      <button type="button" class="dg-button" data-crop-close>Abbrechen</button>
      <button type="button" class="dg-button dg-button--primary" id="dg-media-crop-apply">Zuschnitt übernehmen</button>
    </footer>
  </div>
</div>
<?php endif; ?>
