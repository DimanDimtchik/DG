<?php
/**
 * Einstellungen → TSE (Übergang K6d: bleibt; Registerkasse hat eigene Zuordnung).
 *
 * @var array<string, mixed> $tseConfig
 * @var bool $dbConnected
 */
$cfg = $tseConfig ?? TseSettings::forForm();
$fromEnv = is_array($cfg['from_env'] ?? null) ? $cfg['from_env'] : [];
$enabled = !empty($cfg['enabled']);
$env = (string) ($cfg['environment'] ?? TseSettings::ENV_TEST);
$cashTseUrl = '/app?page=registerkasse-tse';
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('tse')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <div class="dg-panel dg-panel--notice">
    <p>
      <?= CashRegisterUiText::e('Hier: Zugangsdaten und TSE für') ?> <strong><?= CashRegisterUiText::e('Barzahlungen auf Ausgangsrechnungen') ?></strong>
      <?= CashRegisterUiText::e('(Prüf-QR auf dem Belegdruck). Ohne Einschalten bleibt die Beleg-Kasse unverändert.') ?>
    </p>
    <p>
      <?= CashRegisterUiText::e('Für die') ?> <strong><?= CashRegisterUiText::e('Registerkasse') ?></strong> (Filiale / Kasse / Bon) liegen Provider, TSE-ID und Client
      unter Registerkasse → TSE-Zuordnung — dieser Tab bleibt als Übergang bestehen.
    </p>
    <p class="dg-btn-row">
      <a class="dg-button" href="<?= View::escape($cashTseUrl) ?>"><?= CashRegisterUiText::e('Zur TSE-Zuordnung (Registerkasse)') ?></a>
    </p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= CashRegisterUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <?php if (!empty($cfg['ready'])) : ?>
    <div class="dg-flash dg-flash--success"><?= CashRegisterUiText::e('Zugangsdaten vollständig — Verbindung kann geprüft werden.') ?></div>
  <?php elseif ($enabled) : ?>
    <div class="dg-flash dg-flash--warning"><?= CashRegisterUiText::e('TSE ist eingeschaltet, aber Zugangsdaten fehlen.') ?></div>
  <?php endif; ?>

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend><?= CashRegisterUiText::e('Betrieb') ?></legend>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= CashRegisterUiText::e('TSE für Barzahlungen') ?></span>
      <select name="tse_enabled">
        <option value="0"<?= !$enabled ? ' selected' : '' ?>><?= CashRegisterUiText::e('Aus — keine Signatur') ?></option>
        <option value="1"<?= $enabled ? ' selected' : '' ?>><?= CashRegisterUiText::e('An — Barzahlung nur mit Signatur') ?></option>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'tse';
      $helpFieldName = 'tse_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= CashRegisterUiText::e('Umgebung') ?></span>
      <select name="tse_environment">
        <option value="test"<?= $env === TseSettings::ENV_TEST ? ' selected' : '' ?>><?= CashRegisterUiText::e('Test') ?></option>
        <option value="live"<?= $env === TseSettings::ENV_LIVE ? ' selected' : '' ?>><?= CashRegisterUiText::e('Live') ?></option>
      </select>
      <small class="dg-field-hint"><?= CashRegisterUiText::e('Live nur nach abgeschlossener TSE-Einrichtung und Freigabe.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'tse';
      $helpFieldName = 'tse_environment';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </fieldset>

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend><?= CashRegisterUiText::e('Zugang') ?></legend>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= CashRegisterUiText::e('API-Schlüssel') ?></span>
      <input type="password" name="tse_api_key" value="" autocomplete="new-password" spellcheck="false" placeholder="<?= !empty($cfg['api_key_set']) ? CashRegisterUiText::shown('•••••••• (unverändert lassen)') : CashRegisterUiText::shown('') ?>">
      <?php if (!empty($fromEnv['api_key'])) : ?>
        <small class="dg-field-hint"><?= CashRegisterUiText::e('Aktuell aus der Server-Umgebung übernommen.') ?></small>
      <?php endif; ?>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'tse';
      $helpFieldName = 'tse_api_key';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= CashRegisterUiText::e('API-Geheimnis') ?></span>
      <input type="password" name="tse_api_secret" value="" autocomplete="new-password" placeholder="<?= !empty($cfg['api_secret_set']) ? CashRegisterUiText::shown('•••••••• (unverändert lassen)') : CashRegisterUiText::shown('') ?>">
      <?php if (!empty($fromEnv['api_secret'])) : ?>
        <small class="dg-field-hint"><?= CashRegisterUiText::e('Aktuell aus der Server-Umgebung übernommen.') ?></small>
      <?php endif; ?>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'tse';
      $helpFieldName = 'tse_api_secret';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= CashRegisterUiText::e('TSE-ID') ?></span>
      <input type="text" name="tse_tss_id" value="<?= View::escape((string) ($cfg['tss_id'] ?? '')) ?>" spellcheck="false" placeholder="UUID">
      <?php if (!empty($fromEnv['tss_id'])) : ?>
        <small class="dg-field-hint"><?= CashRegisterUiText::e('Aktuell aus der Server-Umgebung übernommen.') ?></small>
      <?php endif; ?>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'tse';
      $helpFieldName = 'tse_tss_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= CashRegisterUiText::e('Kassen-ID') ?></span>
      <input type="text" name="tse_client_id" value="<?= View::escape((string) ($cfg['client_id'] ?? '')) ?>" spellcheck="false" placeholder="UUID">
      <?php if (!empty($fromEnv['client_id'])) : ?>
        <small class="dg-field-hint"><?= CashRegisterUiText::e('Aktuell aus der Server-Umgebung übernommen.') ?></small>
      <?php endif; ?>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'tse';
      $helpFieldName = 'tse_client_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </fieldset>

  <p class="dg-form-actions">
    <button type="submit" name="tse_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= CashRegisterUiText::e('Speichern') ?></button>
    <button type="submit" name="tse_ping" value="1" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= CashRegisterUiText::e('Verbindung prüfen') ?></button>
  </p>
</form>
