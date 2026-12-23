<?php
/** @var array<string, string> $appearanceConfig */
$fontOptions = AppearanceSettings::fontOptions();
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('schriften')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <p class="dg-lead">
    <?= SettingsUiText::e('Schriftarten für die') ?> <strong><?= SettingsUiText::e('CRM-Oberfläche') ?></strong> <?= SettingsUiText::e('und für') ?> <strong><?= SettingsUiText::e('HTML-E-Mails') ?></strong><?= SettingsUiText::e('.
    Google Fonts werden nur geladen, wenn Sie eine Web-Schrift wählen.') ?>
  </p>

  <h3 class="dg-subsection-title"><?= SettingsUiText::e('CRM-Oberfläche') ?></h3>
  <div class="dg-form-grid">
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Schriftart') ?></span>
      <select name="ui_font" data-font-select="ui">
        <?php foreach ($fontOptions as $value => $label) : ?>
          <option value="<?= View::escape($value) ?>"<?= ($appearanceConfig['ui_font'] ?? '') === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
        <?php endforeach; ?>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'schriften';
      $helpFieldName = 'ui_font';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide" data-font-custom="ui"<?= ($appearanceConfig['ui_font'] ?? '') === 'custom' ? '' : ' hidden' ?>>
<label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Eigene Schrift (CSS font-family)') ?></span>
      <input type="text" name="custom_ui_font" value="<?= View::escape($appearanceConfig['custom_ui_font'] ?? '') ?>" placeholder='<?= SettingsUiText::e('"IBM Plex Sans", system-ui, sans-serif') ?>'>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'schriften';
      $helpFieldName = 'custom_ui_font';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>

  <div class="dg-font-preview dg-font-preview--ui">
    <p class="dg-font-preview__label"><?= SettingsUiText::e('Vorschau CRM') ?></p>
    <p class="dg-font-preview__sample" data-font-preview="ui"><?= SettingsUiText::e('Ganz OM — Kontakte, Termine und Einstellungen') ?></p>
  </div>

  <h3 class="dg-subsection-title"><?= SettingsUiText::e('E-Mails (HTML)') ?></h3>
  <div class="dg-form-grid">
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Schriftart') ?></span>
      <select name="email_font" data-font-select="email">
        <?php foreach ($fontOptions as $value => $label) : ?>
          <option value="<?= View::escape($value) ?>"<?= ($appearanceConfig['email_font'] ?? '') === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
        <?php endforeach; ?>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'schriften';
      $helpFieldName = 'email_font';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section" data-font-custom="email"<?= ($appearanceConfig['email_font'] ?? '') === 'custom' ? '' : ' hidden' ?>>
<label class="dg-field">
      <span><?= SettingsUiText::e('Eigene Schrift (CSS font-family)') ?></span>
      <input type="text" name="custom_email_font" value="<?= View::escape($appearanceConfig['custom_email_font'] ?? '') ?>">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'schriften';
      $helpFieldName = 'custom_email_font';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Schriftgröße (px)') ?></span>
      <input type="number" name="email_font_size" value="<?= (int) ($appearanceConfig['email_font_size'] ?? 16) ?>" min="12" max="24">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'schriften';
      $helpFieldName = 'email_font_size';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>

  <div class="dg-font-preview dg-font-preview--email">
    <p class="dg-font-preview__label"><?= SettingsUiText::e('Vorschau E-Mail') ?></p>
    <div class="dg-font-preview__sample" data-font-preview="email">
      <p><strong><?= SettingsUiText::e('Terminbestätigung') ?></strong></p>
      <p><?= SettingsUiText::e('Ihr Termin am Freitag, 10:00 Uhr ist eingetragen.') ?></p>
    </div>
  </div>

  <div class="dg-form-actions">
    <button type="submit" name="appearance_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
