<?php
/**
 * Briefpapier / Schreibendesign (Dokumentenverfasser B2/B3).
 *
 * @var array<string, mixed> $letterheadSettings
 * @var array<string, mixed> $letterheadCompany
 * @var list<array{key: string, label: string}> $letterheadMissingMandatory
 * @var array<string, mixed> $letterheadCompliance
 * @var bool $dbConnected
 */
$cfg = $letterheadSettings ?? LetterheadSettings::forForm();
$party = $letterheadCompany ?? LetterheadSettings::resolvedCompany($cfg);
$compliance = $letterheadCompliance ?? LetterheadSettings::complianceReport($cfg);
$missing = $compliance['mandatory_missing'] ?? ($letterheadMissingMandatory ?? []);
$recommendedGaps = $compliance['recommended_gaps'] ?? [];
$dinOff = $compliance['din']['off'] ?? [];
$dinCriticalOff = $compliance['din']['critical_off'] ?? [];
$page = is_array($cfg['page'] ?? null) ? $cfg['page'] : [];
$header = is_array($cfg['header'] ?? null) ? $cfg['header'] : [];
$sender = is_array($cfg['sender_line'] ?? null) ? $cfg['sender_line'] : [];
$window = is_array($cfg['address_window'] ?? null) ? $cfg['address_window'] : [];
$info = is_array($cfg['info_block'] ?? null) ? $cfg['info_block'] : [];
$subject = is_array($cfg['subject'] ?? null) ? $cfg['subject'] : [];
$footer = is_array($cfg['footer'] ?? null) ? $cfg['footer'] : [];
$links = is_array($cfg['links'] ?? null) ? $cfg['links'] : [];
$bg = is_array($cfg['background'] ?? null) ? $cfg['background'] : [];
$export = is_array($cfg['export_formats'] ?? null) ? $cfg['export_formats'] : [];
$legal = is_array($cfg['legal_overrides'] ?? null) ? $cfg['legal_overrides'] : [];
$infoFields = LetterheadSettings::infoFieldsSorted($cfg, false);
$logoUrl = LetterheadSettings::logoUrl($cfg);
$logoMediaId = trim((string) ($header['logo_media_id'] ?? ''));
$crmLogoUrl = class_exists('AppearanceSettings')
    ? AppearanceSettings::logoUrl()
    : Asset::url(is_file(DG_ROOT . '/assets/img/logo.png') ? '/assets/img/logo.png' : '/assets/img/logo.svg');
$wm = is_array($cfg['watermark'] ?? null) ? $cfg['watermark'] : [];
$bgMediaId = trim((string) ($bg['media_id'] ?? ''));
$wmMediaId = trim((string) ($wm['media_id'] ?? ''));
$resolveMediaUrl = static function (string $mediaId): string {
    if ($mediaId === '' || !class_exists('MediaRepository')) {
        return '';
    }
    MediaRepository::ensureTables();
    $item = MediaRepository::find($mediaId);
    if (is_array($item) && !empty($item['url'])) {
        return (string) $item['url'];
    }
    if (class_exists('MediaStorage') && MediaId::isValid($mediaId)) {
        return MediaStorage::publicUrl($mediaId);
    }

    return '';
};
$bgMediaUrl = $resolveMediaUrl($bgMediaId);
$wmMediaUrl = $resolveMediaUrl($wmMediaId);
$disabled = !$dbConnected ? ' disabled' : '';
$mandatoryDefs = LetterheadSettings::mandatoryFieldsForType((string) ($party['company_type'] ?? ''));
?>
<form
  class="dg-form"
  method="post"
  action="<?= View::escape(SettingsRegistry::tabUrl('briefpapier')) ?>"
  id="dg-letterhead-settings"
  data-media-list-url="/api/media?action=list"
>
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="_letterhead_form" value="1">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <p class="dg-lead">
    <?= SettingsUiText::e('Briefpapier nach DIN 5008 (Zonen) mit gesetzlichen Pflichtangaben und empfohlenen Fußdaten.
    Firmendaten kommen aus') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>"><?= SettingsUiText::e('Firmendaten') ?></a> <?= SettingsUiText::e('— hier nur Layout und Sichtbarkeit.
    Fehlende Pflichtangaben blockieren das Speichern') ?> <strong>nicht</strong> <?= SettingsUiText::e('(Soft-Check).') ?>
  </p>

  <section class="dg-panel dg-mb-4">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Prüfstatus') ?></h2>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Rechtsform:') ?> <strong><?= View::escape((string) ($compliance['legal_form_label'] ?? '—')) ?></strong>
      · <?= View::escape((string) ($compliance['summary'] ?? '')) ?>
    </p>
    <?php if (!empty($compliance['ok'])) : ?>
      <div class="dg-flash dg-flash--success dg-mt-0 dg-mb-0"><?= SettingsUiText::e('Pflichtangaben und kritische DIN-Zonen sind in Ordnung.') ?></div>
    <?php else : ?>
      <div class="dg-flash dg-flash--warning dg-mb-3">
        <?= SettingsUiText::e('Soft-Check: Speichern weiterhin möglich — bitte Lücken schließen, bevor Briefe produktiv gehen.') ?>
      </div>
    <?php endif; ?>

    <div class="dg-form-grid dg-mt-3">
      <div class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Gesetzliche Pflichtangaben') ?></span>
        <ul class="dg-field-hint dg-mt-2" style="padding-left:1.2em">
          <?php foreach ($mandatoryDefs as $def) : ?>
            <?php
              $isMissing = false;
              foreach ($missing as $m) {
                  if (($m['key'] ?? '') === ($def['key'] ?? '')) {
                      $isMissing = true;
                      break;
                  }
              }
            ?>
            <li>
              <?= $isMissing ? '⚠' : '✓' ?>
              <?= View::escape((string) $def['label']) ?>
              <?php if (!empty($def['basis'])) : ?>
                <span class="dg-muted">(<?= View::escape((string) $def['basis']) ?>)</span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
          <?php foreach ($missing as $m) : ?>
            <?php
              $already = false;
              foreach ($mandatoryDefs as $def) {
                  if (($def['key'] ?? '') === ($m['key'] ?? '')) {
                      $already = true;
                      break;
                  }
              }
              if ($already) {
                  continue;
              }
            ?>
            <li>⚠ <?= View::escape((string) ($m['label'] ?? '')) ?>
              <?php if (!empty($m['basis'])) : ?>
                <span class="dg-muted">(<?= View::escape((string) $m['basis']) ?>)</span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('DIN-Zonen (Standardlayout)') ?></span>
        <ul class="dg-field-hint dg-mt-2" style="padding-left:1.2em">
          <?php foreach (LetterheadSettings::dinZoneDefinitions() as $zone) : ?>
            <?php $zoneOff = false; foreach ($dinOff as $z) { if (($z['path'] ?? '') === $zone['path']) { $zoneOff = true; break; } } ?>
            <li>
              <?= $zoneOff ? '○ aus' : '● an' ?>
              <?= View::escape((string) $zone['label']) ?>
              <?php if (!empty($zone['critical'])) : ?><span class="dg-muted"><?= SettingsUiText::e('(kritisch)') ?></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($dinCriticalOff !== []) : ?>
          <p class="dg-field-hint dg-mt-2">Kritisch aus: <?= View::escape(implode(', ', array_map(static fn(array $z): string => (string) $z['label'], $dinCriticalOff))) ?></p>
        <?php endif; ?>
      </div>
      <?php if ($recommendedGaps !== []) : ?>
        <div class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Empfohlen aktiv, aber ohne Daten') ?></span>
          <p class="dg-field-hint"><?= View::escape(implode(', ', array_map(static fn(array $g): string => (string) $g['label'], $recommendedGaps))) ?>
            — unter Firmendaten pflegen oder Schalter aus.</p>
        </div>
      <?php endif; ?>
    </div>
    <p class="dg-form-actions dg-mt-3">
      <button type="submit" name="letterhead_reset_din" value="1" class="dg-button"<?= $disabled ?>
        onclick="return confirm('DIN-Standardlayout und empfohlene Fuß-Schalter zurücksetzen? Logo/Links/Overrides bleiben.');">
        <?= SettingsUiText::e('DIN-Standardlayout wiederherstellen') ?>
      </button>
    </p>
  </section>

  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Briefkopf & Logo') ?></summary>
    <div class="dg-collapsible-form__body">
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="header[show]" value="1"<?= !empty($header['show']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Briefkopf anzeigen') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[show]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="header[show_company_name]" value="1"<?= !empty($header['show_company_name']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Firmenname im Kopf') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[show_company_name]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="header[show_logo]" value="1"<?= !empty($header['show_logo']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Logo anzeigen') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[show_logo]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Logo-Position') ?></span>
          <select name="header[logo_position]"<?= $disabled ?>>
            <?php foreach (['left' => 'Links', 'center' => 'Mitte', 'right' => 'Rechts'] as $val => $lbl) : ?>
              <option value="<?= View::escape($val) ?>"<?= ((string) ($header['logo_position'] ?? 'left') === $val) ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="dg-field-hint"><?= SettingsUiText::e('Nur das Logo — unabhängig vom Firmennamen') ?></span>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[logo_position]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Firmenname-Position') ?></span>
          <select name="header[company_name_position]"<?= $disabled ?>>
            <?php
              $namePos = (string) ($header['company_name_position'] ?? $header['logo_position'] ?? 'left');
              foreach (['left' => 'Links', 'center' => 'Mitte', 'right' => 'Rechts'] as $val => $lbl) :
            ?>
              <option value="<?= View::escape($val) ?>"<?= $namePos === $val ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="dg-field-hint"><?= SettingsUiText::e('Nur der Firmenname — unabhängig vom Logo') ?></span>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[company_name_position]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Logo-Höhe (mm)') ?></span>
          <input type="number" name="header[logo_max_height_mm]" min="5" max="45" step="0.5"
            value="<?= View::escape((string) ($header['logo_max_height_mm'] ?? '18')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[logo_max_height_mm]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Briefkopf-Form (DIN)') ?></span>
          <select name="header[height_form]"<?= $disabled ?>>
            <option value="A"<?= ((string) ($header['height_form'] ?? 'B') === 'A') ? ' selected' : '' ?>><?= SettingsUiText::e('Form A (~27 mm)') ?></option>
            <option value="B"<?= ((string) ($header['height_form'] ?? 'B') === 'B') ? ' selected' : '' ?>><?= SettingsUiText::e('Form B (~45 mm)') ?></option>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'header[height_form]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Logo aus Mediathek') ?></span>
          <input type="hidden" name="header[logo_media_id]" id="dg-letterhead-logo-media-id" value="<?= View::escape($logoMediaId) ?>">
          <p class="dg-form-actions dg-mb-2">
            <button type="button" class="dg-button" data-dg-media-pick-open
              data-input="dg-letterhead-logo-media-id"
              data-preview="dg-letterhead-logo-preview"
              data-title="<?= SettingsUiText::e('Logo wählen') ?>"<?= $disabled ?>><?= SettingsUiText::e('Bild wählen') ?></button>
            <button type="button" class="dg-button" data-dg-media-pick-clear
              data-input="dg-letterhead-logo-media-id"
              data-preview="dg-letterhead-logo-preview"<?= $disabled ?>><?= SettingsUiText::e('CRM-Logo verwenden') ?></button>
          </p>
          <div
            id="dg-letterhead-logo-preview"
            class="dg-letterhead-media-preview"
            data-fallback-url="<?= View::escape($crmLogoUrl) ?>"
          >
            <img src="<?= View::escape($logoUrl) ?>" alt="">
            <?php if ($logoMediaId === '') : ?>
              <span class="dg-field-hint"><?= SettingsUiText::e('CRM-Logo') ?></span>
            <?php else : ?>
              <span class="dg-field-hint"><?= SettingsUiText::e('Mediathek') ?></span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </details>

  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('DIN-Zonen (Fenster, Futter, Ränder)') ?></summary>
    <div class="dg-collapsible-form__body">
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="sender_line[show]" value="1"<?= !empty($sender['show']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Absenderzeile (Futter über Anschrift)') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'sender_line[show]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Futter Schriftgröße (pt)') ?></span>
          <input type="number" name="sender_line[font_size_pt]" min="6" max="12" step="0.5"
            value="<?= View::escape((string) ($sender['font_size_pt'] ?? '8')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'sender_line[font_size_pt]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="address_window[show]" value="1"<?= !empty($window['show']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Anschriftenfenster') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'address_window[show]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="page[show_din_guides]" value="1"<?= !empty($page['show_din_guides']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('DIN-Hilfslinien in der Vorschau') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'page[show_din_guides]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="page[show_fold_marks]" value="1"<?= !empty($page['show_fold_marks'] ?? true) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Falzmarken / Knicklinien (links, Druck)') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'page[show_fold_marks]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="page[show_punch_mark]" value="1"<?= !empty($page['show_punch_mark']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Lochmarke (Mitte links)') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'page[show_punch_mark]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <p class="dg-field-hint"><?= SettingsUiText::e('Falzmarken bei 105 mm und 210 mm vom oberen Rand (DIN 5008) — bleiben beim Druck sichtbar. Hilfslinien/Fenster nur in der Vorschau.') ?></p>
      <?php
        $pageNumbers = is_array($page['page_numbers'] ?? null) ? $page['page_numbers'] : [];
        $pnShow = !empty($pageNumbers['show']);
        $pnFormat = (string) ($pageNumbers['format'] ?? 'seite_n_von_N');
        $pnPos = (string) ($pageNumbers['position'] ?? 'center');
      ?>
      <h4 class="dg-subsection-title dg-mt-3"><?= SettingsUiText::e('Seitenzahlen') ?></h4>
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="page[page_numbers][show]" value="1"<?= $pnShow ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Seitenzahl anzeigen') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'page[page_numbers][show]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Format') ?></span>
          <select name="page[page_numbers][format]"<?= $disabled ?>>
            <?php foreach (LetterheadSettings::pageNumberFormatOptions() as $val => $lbl) : ?>
              <option value="<?= View::escape($val) ?>"<?= $pnFormat === $val ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'page[page_numbers][format]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Position') ?></span>
          <select name="page[page_numbers][position]"<?= $disabled ?>>
            <?php foreach (LetterheadSettings::pageNumberPositionOptions() as $val => $lbl) : ?>
              <option value="<?= View::escape($val) ?>"<?= $pnPos === $val ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'page[page_numbers][position]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <p class="dg-field-hint"><?= SettingsUiText::e('In der Vorschau Beispiel „Seite 1 von 1“. Beim Druck zählt der Browser (Seite X von Y).') ?></p>
      <p class="dg-field-hint">Fenster-Standard: <?= (int) LetterheadSettings::ADDRESS_WINDOW_WIDTH_MM ?>×<?= (int) LetterheadSettings::ADDRESS_WINDOW_HEIGHT_MM ?> mm, <?= (int) LetterheadSettings::ADDRESS_WINDOW_LEFT_MM ?> mm vom linken Rand.</p>
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Fenster links (mm)') ?></span>
          <input type="number" name="address_window[left_mm]" min="10" max="40" step="0.1" value="<?= View::escape((string) ($window['left_mm'] ?? '20')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'address_window[left_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Fenster oben (mm)') ?></span>
          <input type="number" name="address_window[top_mm]" min="30" max="80" step="0.1" value="<?= View::escape((string) ($window['top_mm'] ?? '50')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'address_window[top_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Fenster Breite (mm)') ?></span>
          <input type="number" name="address_window[width_mm]" min="70" max="100" step="0.1" value="<?= View::escape((string) ($window['width_mm'] ?? '85')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'address_window[width_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Fenster Höhe (mm)') ?></span>
          <input type="number" name="address_window[height_mm]" min="35" max="55" step="0.1" value="<?= View::escape((string) ($window['height_mm'] ?? '45')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'address_window[height_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Rand oben (mm)') ?></span>
          <input type="number" name="page[margin_top_mm]" min="5" max="40" step="0.1" value="<?= View::escape((string) ($page['margin_top_mm'] ?? '17')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'page[margin_top_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Rand rechts (mm)') ?></span>
          <input type="number" name="page[margin_right_mm]" min="5" max="40" step="0.1" value="<?= View::escape((string) ($page['margin_right_mm'] ?? '20')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'page[margin_right_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Rand unten (mm)') ?></span>
          <input type="number" name="page[margin_bottom_mm]" min="5" max="40" step="0.1" value="<?= View::escape((string) ($page['margin_bottom_mm'] ?? '16.7')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'page[margin_bottom_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Rand links (mm)') ?></span>
          <input type="number" name="page[margin_left_mm]" min="5" max="40" step="0.1" value="<?= View::escape((string) ($page['margin_left_mm'] ?? '24.1')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'page[margin_left_mm]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      </div>
      <p class="dg-field-hint">Futter-Vorschau: <?= View::escape(LetterheadSettings::senderLineText($cfg) !== '' ? LetterheadSettings::senderLineText($cfg) : '— noch keine Firmendaten —') ?></p>
    </div>
  </details>

  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Infoblock (Ihre / Unsere Seite)') ?></summary>
    <div class="dg-collapsible-form__body">
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox dg-mb-3">
        <input type="checkbox" name="info_block[show]" value="1"<?= !empty($info['show']) ? ' checked' : '' ?><?= $disabled ?>>
        <?= SettingsUiText::e('Infoblock rechts anzeigen') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'info_block[show]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= SettingsUiText::e('Anzeigen') ?></th>
              <th><?= SettingsUiText::e('Feld') ?></th>
              <th><?= SettingsUiText::e('Beschriftung') ?></th>
              <th><?= SettingsUiText::e('Reihenfolge') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($infoFields as $row) : ?>
              <?php $key = $row['key']; ?>
              <tr>
                <td>
                  <div class="dg-form-section">
      <label class="dg-checkbox">
                    <input type="checkbox" name="info_block[fields][<?= View::escape($key) ?>][show]" value="1"<?= !empty($row['show']) ? ' checked' : '' ?><?= $disabled ?>>
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'briefpapier';
                    $helpFieldName = 'info_block[fields][][show]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                </td>
                <td><code><?= View::escape($key) ?></code></td>
                <td>
                  <input type="text" name="info_block[fields][<?= View::escape($key) ?>][label]"
                    value="<?= View::escape($row['label']) ?>"<?= $disabled ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'info_block[fields][][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
                </td>
                <td style="width:6rem">
                  <input type="number" name="info_block[fields][<?= View::escape($key) ?>][order]" min="0" max="9999"
                    value="<?= (int) $row['order'] ?>"<?= $disabled ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'info_block[fields][][order]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="dg-form-grid dg-mt-3">
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="subject[bold]" value="1"<?= !empty($subject['bold']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Betreff fett') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'subject[bold]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="subject[show_label]" value="1"<?= !empty($subject['show_label']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Wort „Betreff:“ anzeigen (DIN: eher ohne)') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'subject[show_label]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
    </div>
  </details>

  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Fußzeile — Pflicht & empfohlen') ?></summary>
    <div class="dg-collapsible-form__body">
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="footer[show]" value="1"<?= !empty($footer['show']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Fußzeile anzeigen') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'footer[show]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="footer[show_rule]" value="1"<?= !empty($footer['show_rule']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Trennlinie über Fuß') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'footer[show_rule]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="footer[show_legal_mandatory]" value="1"<?= !empty($footer['show_legal_mandatory']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Gesetzliche Pflichtangaben') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'footer[show_legal_mandatory]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Schriftgröße Fuß (pt)') ?></span>
          <input type="number" name="footer[font_size_pt]" min="5" max="11" step="0.5"
            value="<?= View::escape((string) ($footer['font_size_pt'] ?? '7')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'footer[font_size_pt]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Spalten') ?></span>
          <input type="number" name="footer[columns]" min="1" max="4" value="<?= (int) ($footer['columns'] ?? 3) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'footer[columns]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <h4 class="dg-subsection-title dg-mt-3"><?= SettingsUiText::e('Empfohlene Angaben') ?></h4>
      <div class="dg-form-grid">
        <?php foreach (LetterheadSettings::recommendedFooterFields() as $rec) : ?>
          <label class="dg-field dg-field--checkbox">
            <input type="checkbox" name="footer[<?= View::escape($rec['key']) ?>]" value="1"<?= !empty($footer[$rec['key']]) ? ' checked' : '' ?><?= $disabled ?>>
            <?= View::escape($rec['label']) ?>
          </label>
        <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'footer[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
      </div>
      <p class="dg-field-hint dg-mt-2">
        Aktuell aus Firma:
        <?= View::escape($party['legal_name'] !== '' ? $party['legal_name'] : '—') ?>
        <?php if ($party['company_type_label'] !== '') : ?> · <?= View::escape($party['company_type_label']) ?><?php endif; ?>
        <?php if ($party['register_number'] !== '') : ?> · <?= View::escape(trim($party['register_court'] . ' ' . $party['register_number'])) ?><?php endif; ?>
      </p>
    </div>
  </details>

  <details class="dg-collapsible-form">
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Links & rechtliche Ergänzungen') ?></summary>
    <div class="dg-collapsible-form__body">
      <?php
        $resolvedLinks = is_array($party['links'] ?? null) ? $party['links'] : [];
        $linkSources = [
            'impressum' => 'Impressum',
            'datenschutz' => 'Datenschutz',
            'agb' => 'AGB',
            'widerruf' => 'Widerruf',
        ];
      ?>
      <p class="dg-field-hint"><?= SettingsUiText::e('Leer = automatisch aus E-Mail-Layout, sonst aus veröffentlichten Website-Seiten (Impressum, Datenschutz, AGB, Widerruf).') ?></p>
      <div class="dg-form-grid">
        <?php foreach ($linkSources as $linkKey => $linkLabel) :
            $storedLink = trim((string) ($links[$linkKey] ?? ''));
            $autoLink = trim((string) ($resolvedLinks[$linkKey] ?? ''));
            $displayLink = $storedLink !== '' ? $storedLink : $autoLink;
            $autoHint = '';
            if ($storedLink === '' && $autoLink !== '') {
                $fromSite = LetterheadSettings::publishedLegalPageUrl($linkKey) === $autoLink;
                $autoHint = $fromSite
                    ? 'Übernommen aus aktiver Website-Seite'
                    : 'Übernommen aus E-Mail-Layout';
            }
            ?>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= View::escape($linkLabel) ?>-URL</span>
          <input type="url" name="links[<?= View::escape($linkKey) ?>]" value="<?= View::escape($displayLink) ?>"
            placeholder="<?= SettingsUiText::e('https://…') ?>"<?= $disabled ?>>
          <?php if ($autoHint !== '') : ?>
            <span class="dg-field-hint"><?= View::escape($autoHint) ?>. Ändern nur bei abweichender URL.</span>
          <?php endif; ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'links[]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <?php endforeach; ?>
      </div>
      <h4 class="dg-subsection-title dg-mt-3"><?= SettingsUiText::e('Overrides (nur wenn Firmendaten fehlen)') ?></h4>
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Sitz') ?></span>
          <input type="text" name="legal_overrides[seat]" value="<?= View::escape((string) ($legal['seat'] ?? '')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'legal_overrides[seat]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Geschäftsführer / Gesellschafter') ?></span>
          <input type="text" name="legal_overrides[managing_directors]" value="<?= View::escape((string) ($legal['managing_directors'] ?? '')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'legal_overrides[managing_directors]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Aufsichtsratsvorsitz') ?></span>
          <input type="text" name="legal_overrides[supervisory_chair]" value="<?= View::escape((string) ($legal['supervisory_chair'] ?? '')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'legal_overrides[supervisory_chair]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Stammkapital') ?></span>
          <input type="text" name="legal_overrides[share_capital]" value="<?= View::escape((string) ($legal['share_capital'] ?? '')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'legal_overrides[share_capital]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ausstehende Einlagen') ?></span>
          <input type="text" name="legal_overrides[outstanding_contributions]" value="<?= View::escape((string) ($legal['outstanding_contributions'] ?? '')) ?>"<?= $disabled ?>></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'legal_overrides[outstanding_contributions]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      </div>
    </div>
  </details>

  <details class="dg-collapsible-form">
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Hintergrund') ?></summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-field-hint"><?= SettingsUiText::e('Seitenfarbe oder -bild. Wasserzeichen separat darunter — beides gleichzeitig möglich.') ?></p>
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Modus') ?></span>
          <select name="background[mode]"<?= $disabled ?>>
            <?php foreach (['none' => 'Keiner', 'color' => 'Farbe', 'image' => 'Bild'] as $val => $lbl) : ?>
              <option value="<?= View::escape($val) ?>"<?= ((string) ($bg['mode'] ?? 'none') === $val) ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'background[mode]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Farbe') ?></span>
          <input type="text" name="background[color]" value="<?= View::escape((string) ($bg['color'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('#f5f5f5') ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'background[color]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Hintergrundbild aus Mediathek') ?></span>
          <input type="hidden" name="background[media_id]" id="dg-letterhead-bg-media-id" value="<?= View::escape($bgMediaId) ?>">
          <p class="dg-form-actions dg-mb-2">
            <button type="button" class="dg-button" data-dg-media-pick-open
              data-input="dg-letterhead-bg-media-id"
              data-preview="dg-letterhead-bg-preview"
              data-title="<?= SettingsUiText::e('Hintergrundbild wählen') ?>"<?= $disabled ?>><?= SettingsUiText::e('Bild wählen') ?></button>
            <button type="button" class="dg-button" data-dg-media-pick-clear
              data-input="dg-letterhead-bg-media-id"
              data-preview="dg-letterhead-bg-preview"<?= $disabled ?>><?= SettingsUiText::e('Entfernen') ?></button>
          </p>
          <div id="dg-letterhead-bg-preview" class="dg-letterhead-media-preview">
            <?php if ($bgMediaUrl !== '') : ?>
              <img src="<?= View::escape($bgMediaUrl) ?>" alt="">
            <?php else : ?>
              <span class="dg-field-hint"><?= SettingsUiText::e('Kein Bild gewählt') ?></span>
            <?php endif; ?>
          </div>
          <p class="dg-field-hint"><?= SettingsUiText::e('Wirksam bei Modus „Bild“.') ?></p>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Deckkraft (0,02–0,5)') ?></span>
          <input type="number" name="background[opacity]" min="0.02" max="0.5" step="0.01"
            value="<?= View::escape((string) ($bg['opacity'] ?? '0.08')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'background[opacity]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Einpassung') ?></span>
          <select name="background[fit]"<?= $disabled ?>>
            <?php foreach (['contain' => 'Einpassen', 'cover' => 'Füllen', 'tile' => 'Kacheln'] as $val => $lbl) : ?>
              <option value="<?= View::escape($val) ?>"<?= ((string) ($bg['fit'] ?? 'contain') === $val) ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'background[fit]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="background[all_pages]" value="1"<?= !empty($bg['all_pages']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Auf allen Seiten') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'background[all_pages]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
    </div>
  </details>

  <details class="dg-collapsible-form">
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Wasserzeichen') ?></summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-field-hint"><?= SettingsUiText::e('Zusätzlich zum Hintergrund — z. B. Logo oder Schriftzug als halbtransparentes Overlay.') ?></p>
      <div class="dg-form-grid">
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
          <input type="checkbox" name="watermark[enabled]" value="1"<?= !empty($wm['enabled']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Wasserzeichen anzeigen') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'watermark[enabled]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Bild aus Mediathek') ?></span>
          <input type="hidden" name="watermark[media_id]" id="dg-letterhead-wm-media-id" value="<?= View::escape($wmMediaId) ?>">
          <p class="dg-form-actions dg-mb-2">
            <button type="button" class="dg-button" data-dg-media-pick-open
              data-input="dg-letterhead-wm-media-id"
              data-preview="dg-letterhead-wm-preview"
              data-title="<?= SettingsUiText::e('Wasserzeichen wählen') ?>"<?= $disabled ?>><?= SettingsUiText::e('Bild wählen') ?></button>
            <button type="button" class="dg-button" data-dg-media-pick-clear
              data-input="dg-letterhead-wm-media-id"
              data-preview="dg-letterhead-wm-preview"<?= $disabled ?>><?= SettingsUiText::e('Entfernen') ?></button>
          </p>
          <div id="dg-letterhead-wm-preview" class="dg-letterhead-media-preview">
            <?php if ($wmMediaUrl !== '') : ?>
              <img src="<?= View::escape($wmMediaUrl) ?>" alt="">
            <?php else : ?>
              <span class="dg-field-hint"><?= SettingsUiText::e('Kein Bild gewählt') ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Deckkraft (0,02–0,5)') ?></span>
          <input type="number" name="watermark[opacity]" min="0.02" max="0.5" step="0.01"
            value="<?= View::escape((string) ($wm['opacity'] ?? '0.12')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'watermark[opacity]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Einpassung') ?></span>
          <select name="watermark[fit]"<?= $disabled ?>>
            <?php foreach (['contain' => 'Einpassen', 'cover' => 'Füllen', 'tile' => 'Kacheln'] as $val => $lbl) : ?>
              <option value="<?= View::escape($val) ?>"<?= ((string) ($wm['fit'] ?? 'contain') === $val) ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'watermark[fit]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="watermark[all_pages]" value="1"<?= !empty($wm['all_pages']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Auf allen Seiten') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'watermark[all_pages]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
    </div>
  </details>

  <?php $phrases = is_array($cfg['phrases'] ?? null) ? $cfg['phrases'] : []; ?>
  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Anrede & Grußformel') ?></summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-field-hint"><?= SettingsUiText::e('Standard für neue Schreiben. Platzhalter') ?> <code>{Firma}</code> <?= SettingsUiText::e('(Markenname) und') ?> <code>{Name}</code> <?= SettingsUiText::e('(Inhaber/Ansprechpartner) — je eigene Zeile.') ?></p>
      <div class="dg-form-grid">
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Anrede (Standard)') ?></span>
          <input type="text" name="phrases[greeting]" maxlength="255"
            value="<?= View::escape((string) ($phrases['greeting'] ?? 'Sehr geehrte/r ')) ?>"
            placeholder="<?= SettingsUiText::e('Sehr geehrte/r ') ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'phrases[greeting]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Grußformel (Standard)') ?></span>
          <textarea name="phrases[closing]" rows="3" maxlength="255"<?= $disabled ?>><?= View::escape((string) ($phrases['closing'] ?? "Mit freundlichen Grüßen,\nIhr {Firma}\n{Name} Team")) ?></textarea>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'phrases[closing]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <?php
        $previewPhrases = LetterheadSettings::resolvedPhrases($cfg);
      ?>
      <p class="dg-field-hint dg-mt-2">
        <?= SettingsUiText::e('Vorschau:') ?><br>
        <?= nl2br(View::escape($previewPhrases['greeting'] . "…\n" . $previewPhrases['closing']), false) ?>
      </p>
    </div>
  </details>

  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Export-Formate (Dokumentenverfasser)') ?></summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-field-hint"><?= SettingsUiText::e('Welche Download-Buttons später auf der Schreibseite sichtbar sind. Mindestens PDF bleibt aktiv.') ?></p>
      <div class="dg-form-grid">
        <?php foreach (['pdf' => 'PDF', 'txt' => 'Textdatei (.txt)', 'md' => 'Markdown (.md)', 'docx' => 'Word (.docx)'] as $key => $lbl) : ?>
          <label class="dg-field dg-field--checkbox">
            <input type="checkbox" name="export_formats[<?= View::escape($key) ?>]" value="1"<?= !empty($export[$key]) ? ' checked' : '' ?><?= $disabled ?>>
            <?= View::escape($lbl) ?>
          </label>
        <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'briefpapier';
  $helpFieldName = 'export_formats[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
      </div>
    </div>
  </details>

  <div class="dg-form-actions">
    <button type="submit" name="letterhead_save" value="1" class="dg-button dg-button--primary"<?= $disabled ?>><?= SettingsUiText::e('Briefpapier speichern') ?></button>
    <a class="dg-button" href="/app?page=dokumentenverfasser"><?= SettingsUiText::e('Zum Dokumentenverfasser') ?></a>
  </div>
</form>

<?php
  $assist = WriterAssistSettings::config();
?>
<form method="post" action="<?= View::escape(SettingsRegistry::tabUrl('briefpapier')) ?>" class="dg-form dg-mt-5">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <details class="dg-collapsible-form" open>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= SettingsUiText::e('Text-Assist') ?></summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-field-hint">
        <?= SettingsUiText::e('Browser-Rechtschreibung ist Standard. Klartext-Hinweise laufen lokal im CRM.
        LanguageTool nur optional (Self-Host empfohlen) — öffentliche Cloud nur mit bewusster Freigabe.') ?>
      </p>
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="klartext_enabled" value="1"<?= !empty($assist['klartext_enabled']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Klartext-Empfehlungen anbieten') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'klartext_enabled';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="languagetool_enabled" value="1"<?= !empty($assist['languagetool_enabled']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('LanguageTool aktiv') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'languagetool_enabled';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('LanguageTool-URL') ?></span>
          <input type="url" name="languagetool_url" maxlength="500" placeholder="<?= SettingsUiText::e('https://lt.meine-firma.de/v2/check') ?>" value="<?= View::escape((string) ($assist['languagetool_url'] ?? '')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'languagetool_url';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Sprache') ?></span>
          <input name="languagetool_language" maxlength="10" value="<?= View::escape((string) ($assist['languagetool_language'] ?? 'de-DE')) ?>"<?= $disabled ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'languagetool_language';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
          <input type="checkbox" name="languagetool_allow_public_cloud" value="1"<?= !empty($assist['languagetool_allow_public_cloud']) ? ' checked' : '' ?><?= $disabled ?>>
          <?= SettingsUiText::e('Öffentliche LanguageTool-Cloud erlauben (api.languagetool.org) — Datenabfluss, nicht Standard') ?>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'briefpapier';
          $helpFieldName = 'languagetool_allow_public_cloud';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <div class="dg-form-actions">
        <button type="submit" name="writer_assist_save" value="1" class="dg-button dg-button--primary"<?= $disabled ?>><?= SettingsUiText::e('Assist speichern') ?></button>
      </div>
    </div>
  </details>
</form>

<?php
  $previewGuides = !empty($page['show_din_guides']) ? '1' : '0';
  $previewUrl = SettingsRegistry::tabUrl('briefpapier') . '&letterhead_preview=1&guides=' . $previewGuides;
  $previewUrlGuidesOn = SettingsRegistry::tabUrl('briefpapier') . '&letterhead_preview=1&guides=1';
  $previewUrlGuidesOff = SettingsRegistry::tabUrl('briefpapier') . '&letterhead_preview=1&guides=0';
?>
<section class="dg-panel dg-letterhead-preview dg-mt-5">
  <h2 class="dg-subsection-title"><?= SettingsUiText::e('A4-Vorschau') ?></h2>
  <p class="dg-field-hint">
    <?= SettingsUiText::e('Maße in Millimetern (DIN A4). Nach dem Speichern neu laden. Hilfslinien folgen der Checkbox „DIN-Hilfslinien“ oben — oder hier umschalten.') ?>
  </p>
  <p class="dg-form-actions dg-mb-3">
    <a class="dg-button" href="<?= View::escape($previewUrl) ?>" target="_blank" rel="noopener"><?= SettingsUiText::e('Vorschau in neuem Tab') ?></a>
    <a class="dg-button" href="<?= View::escape($previewUrlGuidesOn) ?>" target="dg-letterhead-preview-frame"><?= SettingsUiText::e('Hilfslinien an') ?></a>
    <a class="dg-button" href="<?= View::escape($previewUrlGuidesOff) ?>" target="dg-letterhead-preview-frame"><?= SettingsUiText::e('Hilfslinien aus') ?></a>
  </p>
  <div class="dg-letterhead-preview__frame-wrap">
    <iframe
      class="dg-letterhead-preview__frame"
      name="dg-letterhead-preview-frame"
      title="<?= SettingsUiText::e('Briefpapier A4-Vorschau') ?>"
      src="<?= View::escape($previewUrl) ?>"
    ></iframe>
  </div>
</section>
