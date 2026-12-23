<?php
/** @var array<string, mixed> $dbConfig */
/** @var bool $dbConnected */
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <p class="dg-lead"><?= SettingsUiText::e('MariaDB/MySQL-Zugangsdaten aus dem All-Inkl KAS. Passwort leer lassen = unverändert lassen.') ?></p>

  <?php if ($dbConnected) : ?>
    <div class="dg-flash dg-flash--success"><?= SettingsUiText::e('Datenbank ist verbunden.') ?></div>
  <?php else : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Noch keine aktive Verbindung – Zugangsdaten eintragen und testen.') ?></div>
  <?php endif; ?>

  <div class="dg-form-grid">
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Host') ?></span>
      <input type="text" name="host" value="<?= View::escape((string) $dbConfig['host']) ?>" required>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = '';
      $helpFieldName = 'host';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Port') ?></span>
      <input type="number" name="port" value="<?= (int) $dbConfig['port'] ?>" min="1" max="65535">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = '';
      $helpFieldName = 'port';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Datenbank') ?></span>
      <input type="text" name="database" value="<?= View::escape((string) $dbConfig['database']) ?>" required>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = '';
      $helpFieldName = 'database';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Benutzer') ?></span>
      <input type="text" name="username" value="<?= View::escape((string) $dbConfig['username']) ?>" required>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = '';
      $helpFieldName = 'username';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Passwort') ?></span>
      <input type="password" name="password" value="" autocomplete="new-password" placeholder="<?= $dbConfig['password'] !== '' ? '•••••••• (gespeichert)' : '' ?>">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = '';
      $helpFieldName = 'password';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Zeichensatz') ?></span>
      <input type="text" name="charset" value="<?= View::escape((string) $dbConfig['charset']) ?>">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = '';
      $helpFieldName = 'charset';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>

  <div class="dg-form-actions">
    <button type="submit" name="db_action" value="test" class="dg-button"><?= SettingsUiText::e('Verbindung testen') ?></button>
    <button type="submit" name="db_action" value="save" class="dg-button dg-button--primary"><?= SettingsUiText::e('Speichern') ?></button>
    <button type="submit" name="db_action" value="migrate" class="dg-button"><?= SettingsUiText::e('Speichern & Tabellen anlegen') ?></button>
  </div>
</form>
