<?php
/**
 * @var array<string, mixed> $documentPresentationSettings
 * @var bool $dbConnected
 */
$settings = $documentPresentationSettings ?? DocumentPresentationSettings::forForm();
$texts = is_array($settings['texts'] ?? null) ? $settings['texts'] : [];
$deposit = is_array($settings['deposit'] ?? null) ? $settings['deposit'] : DocumentPresentationSettings::defaults()['deposit'];
$kindLabels = [
    VoucherDocumentKind::OFFER => 'Angebot',
    VoucherDocumentKind::ORDER_CONFIRMATION => 'Auftragsbestätigung',
    VoucherDocumentKind::DELIVERY_NOTE => 'Lieferschein',
    VoucherDocumentKind::PARTIAL_INVOICE => 'Abschlagsrechnung',
    VoucherDocumentKind::INVOICE => 'Rechnung',
    VoucherDocumentKind::FINAL_INVOICE => 'Schlussrechnung',
];
$documentLocale = DocumentLocale::instance();
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('belegdarstellung')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="document_locale_save" value="1">
  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Dokumentsprache') ?></h3>
    <p class="dg-field-hint"><?= SettingsUiText::e('Standard für neue Kundenbelege. Unabhängig von der Oberflächensprache. Bereits ausgegebene Belege behalten ihre Sprache.') ?></p>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Dokumentsprache') ?></span>
      <select name="document_locale"<?= !$dbConnected ? ' disabled' : '' ?>>
        <?php foreach (DocumentLocale::choices() as $localeCode => $localeLabel) : ?>
          <option value="<?= View::escape($localeCode) ?>"<?= $documentLocale === $localeCode ? ' selected' : '' ?>><?= View::escape($localeLabel) ?></option>
        <?php endforeach; ?>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'belegdarstellung';
      $helpFieldName = 'document_locale';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>
  <div class="dg-form-actions">
    <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Dokumentsprache speichern') ?></button>
  </div>
</form>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('belegdarstellung')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <p class="dg-field-hint">
    <?= SettingsUiText::e('Kundendarstellung der Belegkette (Angebot → … → Rechnung). Nummern bleiben unter') ?>
    <a href="<?= View::escape(SettingsRegistry::tabUrl('nummernkreise')) ?>"><?= SettingsUiText::e('Nummernkreise') ?></a><?= SettingsUiText::e('.
    Kleinunternehmer § 19 und andere 0 %-MwSt-Fälle unter') ?>
    <a href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>"><?= SettingsUiText::e('Firmendaten → Steuerliche Sonderfälle') ?></a><?= SettingsUiText::e('.
    Pro Beleg bleiben Intro/Footer weiterhin editierbar; hier liegen die Vorlagen.') ?>
  </p>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Angebot — Gültigkeit') ?></h3>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Standard „gültig bis“ (Tage ab Angebotsdatum)') ?></span>
      <input type="number" name="offer_valid_days" min="1" max="365" step="1"
        value="<?= (int) ($settings['offer_valid_days'] ?? 14) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
      <small class="dg-field-hint"><?= SettingsUiText::e('Wenn am Beleg kein Datum gesetzt ist, gilt dieser Zeitraum. Platzhalter') ?> <code>{valid_until}</code> <?= SettingsUiText::e('im Footer.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'belegdarstellung';
      $helpFieldName = 'offer_valid_days';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Textvorlagen vor / nach Positionen') ?></h3>
    <?php foreach ($kindLabels as $kind => $label) : ?>
      <?php $pair = is_array($texts[$kind] ?? null) ? $texts[$kind] : ['intro' => '', 'footer' => '']; ?>
      <fieldset class="dg-fieldset dg-mb-4">
        <legend><?= View::escape($label) ?></legend>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Text vor den Positionen') ?></span>
          <textarea name="texts[<?= View::escape($kind) ?>][intro]" rows="3"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($pair['intro'] ?? '')) ?></textarea>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'belegdarstellung';
          $helpFieldName = 'texts[][intro]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Text nach den Positionen') ?></span>
          <textarea name="texts[<?= View::escape($kind) ?>][footer]" rows="3"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($pair['footer'] ?? '')) ?></textarea>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'belegdarstellung';
          $helpFieldName = 'texts[][footer]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Anzahlung / Abschlag') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Regelung für die Kette (Anzeige auf Angebot/AB). Materialbasiert nutzt später die Einkaufskosten aus Lagerpositionen.') ?>
    </p>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Modus') ?></span>
      <select name="deposit_mode"<?= !$dbConnected ? ' disabled' : '' ?>>
        <option value="none"<?= ($deposit['mode'] ?? '') === 'none' ? ' selected' : '' ?>><?= SettingsUiText::e('Keine Anzahlung') ?></option>
        <option value="percent"<?= ($deposit['mode'] ?? '') === 'percent' ? ' selected' : '' ?>><?= SettingsUiText::e('Prozentual vom Belegbetrag') ?></option>
        <option value="fixed"<?= ($deposit['mode'] ?? '') === 'fixed' ? ' selected' : '' ?>><?= SettingsUiText::e('Fester Betrag (manuell)') ?></option>
        <option value="material"<?= ($deposit['mode'] ?? '') === 'material' ? ' selected' : '' ?>><?= SettingsUiText::e('Materialbasiert (Einkauf)') ?></option>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'belegdarstellung';
      $helpFieldName = 'deposit_mode';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Prozent') ?></span>
        <input type="number" name="deposit_percent" min="0" max="100" step="0.01"
          value="<?= View::escape((string) ($deposit['percent'] ?? '30')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'belegdarstellung';
        $helpFieldName = 'deposit_percent';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Fester Betrag (€)') ?></span>
        <input type="number" name="deposit_fixed_amount" min="0" step="0.01"
          value="<?= View::escape((string) ($deposit['fixed_amount'] ?? '0')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'belegdarstellung';
        $helpFieldName = 'deposit_fixed_amount';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Bezeichnung') ?></span>
      <input type="text" name="deposit_label" maxlength="120"
        value="<?= View::escape((string) ($deposit['label'] ?? '')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'belegdarstellung';
      $helpFieldName = 'deposit_label';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Erläuterungstext (Kundenansicht)') ?></span>
      <textarea name="deposit_text" rows="3"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($deposit['text'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'belegdarstellung';
      $helpFieldName = 'deposit_text';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <button type="submit" name="document_presentation_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>
    <?= SettingsUiText::e('Belegdarstellung speichern') ?>
  </button>
</form>
