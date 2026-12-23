<?php
/**
 * @var array<string, mixed> $ldapConfig
 * @var bool $dbConnected
 */
$cfg = $ldapConfig ?? LdapSettings::forForm();
$readiness = is_array($cfg['readiness'] ?? null) ? $cfg['readiness'] : LdapAuthenticator::readiness();
$supportsLdap = (bool) ($cfg['server_supports_ldap'] ?? false);
$mode = (string) ($cfg['mode'] ?? LdapSettings::MODE_LOCAL);
$roleOptions = CrmRole::options();
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('ldap')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <div class="dg-panel dg-panel--notice">
    <p>
      <strong><?= SettingsUiText::e('Anmeldung:') ?></strong> <?= SettingsUiText::e('Produktziel ist nur lokale CRM-Benutzer
      (') ?><code>dg_users</code> <?= SettingsUiText::e('/ Passwort). Beim Login wird kein LDAP-Passwort geprüft.') ?>
    </p>
    <p>
      <strong><?= SettingsUiText::e('LDAP-Telefonbuch:') ?></strong> <?= SettingsUiText::e('getrennt davon — CRM-Kontakte mit Rufnummer
      für Telefone und PC. Läuft über Server-Datei') ?>
      <code>ldap-phonebook.local.php</code><?= SettingsUiText::e(', nicht über diese Anmelde-Einstellungen.') ?>
    </p>
    <p>
      <?= SettingsUiText::e('Hybrid / „Nur LDAP“ unten sind historisch vorbereitet und') ?>
      <strong>kein</strong> <?= SettingsUiText::e('Produktziel. Anleitung:') ?> <code>docs/LDAP-INTEGRATION.md</code>
      <?= SettingsUiText::e('· CLI:') ?> <code><?= SettingsUiText::e('php bin/ldap-readiness.php') ?></code>
    </p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend><?= SettingsUiText::e('Betriebsmodus (CRM-Anmeldung)') ?></legend>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Anmeldemodus') ?></span>
      <select name="ldap_mode">
        <option value="local"<?= $mode === LdapSettings::MODE_LOCAL ? ' selected' : '' ?>>
          <?= SettingsUiText::e('Lokal — nur CRM-Passwörter (Produkt)') ?>
        </option>
        <option value="hybrid"<?= $mode === LdapSettings::MODE_HYBRID ? ' selected' : '' ?> <?= !$supportsLdap ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('Hybrid — LDAP zuerst, sonst lokal (nicht Produktziel)') ?>
        </option>
        <option value="ldap_only"<?= $mode === LdapSettings::MODE_LDAP_ONLY ? ' selected' : '' ?> <?= !$supportsLdap ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('Nur LDAP — lokale Passwörter aus (nicht Produktziel)') ?>
        </option>
      </select>
      <small class="dg-field-hint">
        Bitte auf „Lokal“ belassen. LDAP-Telefonbuch braucht keinen Anmelde-Moduswechsel.
        <?php if (!$supportsLdap) : ?>
          Extension <code>ldap</code> <?= SettingsUiText::e('und Auth-') ?><code>ldap.local.php</code> fehlen hier ohnehin —
          das betrifft nur historische Login-Optionen, nicht das Telefonbuch.
        <?php endif; ?>
      </small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'ldap';
      $helpFieldName = 'ldap_mode';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Neue LDAP-Benutzer anlegen (JIT)') ?></span>
      <select name="ldap_jit_provision">
        <option value="1"<?= !empty($cfg['jit_provision']) ? ' selected' : '' ?>><?= SettingsUiText::e('Ja — bei erstem Login') ?></option>
        <option value="0"<?= empty($cfg['jit_provision']) ? ' selected' : '' ?>><?= SettingsUiText::e('Nein — nur bestehende CRM-Konten') ?></option>
      </select>
      <small class="dg-field-hint"><?= SettingsUiText::e('Nur relevant, wenn Anmelde-LDAP aktiv wäre — Produkt: aus.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'ldap';
      $helpFieldName = 'ldap_jit_provision';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Standard-Rolle (JIT / ohne Gruppen-Mapping)') ?></span>
      <select name="ldap_default_role">
        <?php foreach ($roleOptions as $slug => $label) : ?>
          <option value="<?= View::escape($slug) ?>"<?= ($cfg['default_role'] ?? '') === $slug ? ' selected' : '' ?>>
            <?= View::escape($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'ldap';
      $helpFieldName = 'ldap_default_role';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </fieldset>

  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Auth-Server-Datei (nur lesen, Login-Probe)') ?></h3>
    <dl class="dg-dl">
      <div><dt>ldap.local.php</dt><dd><?= !empty($cfg['local_configured']) ? 'vorhanden' : 'fehlt (Beispiel: config/ldap.local.php.example)' ?></dd></div>
      <div><dt><?= SettingsUiText::e('LDAP aktiviert') ?></dt><dd><?= !empty($cfg['local_enabled']) ? 'ja' : 'nein' ?></dd></div>
      <div><dt><?= SettingsUiText::e('Host') ?></dt><dd><?= View::escape((string) ($cfg['host'] ?? '—')) ?></dd></div>
    </dl>
    <p class="dg-muted">
      <?= SettingsUiText::e('Das ist die historische Login-Config — nicht das Telefonbuch
      (') ?><code>ldap-phonebook.local.php</code><?= SettingsUiText::e('). Bind-Passwort nur in der Server-Datei, nie in der Datenbank.') ?>
    </p>
  </section>

  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Readiness-Check (Login-Client)') ?></h3>
    <ul>
      <?php foreach ($readiness['items'] as $item) : ?>
        <li>
          <span class="dg-badge <?= !empty($item['ok']) ? 'dg-badge--ok' : 'dg-badge--pending' ?>">
            <?= !empty($item['ok']) ? 'OK' : 'Offen' ?>
          </span>
          <?= View::escape((string) ($item['label'] ?? '')) ?>
          — <?= View::escape((string) ($item['detail'] ?? '')) ?>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="dg-muted"><?= SettingsUiText::e('CLI:') ?> <code><?= SettingsUiText::e('php bin/ldap-readiness.php') ?></code> <?= SettingsUiText::e('— betrifft Auth-Probe, nicht Telefonbuch-Sync.') ?></p>
  </section>

  <p class="dg-form-actions">
    <button type="submit" name="ldap_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Anmeldung speichern') ?></button>
  </p>
</form>

<section class="dg-panel">
  <h3 class="dg-subsection-title"><?= SettingsUiText::e('Betriebshinweis') ?></h3>
  <dl class="dg-dl">
    <div><dt><?= SettingsUiText::e('CRM-Login') ?></dt><dd><?= SettingsUiText::e('Immer lokal — Produkt') ?></dd></div>
    <div><dt><?= SettingsUiText::e('LDAP-Telefonbuch') ?></dt><dd><?= SettingsUiText::e('Separat: Kontakte → Verzeichnis → Telefon/PC · Server-Config') ?> <code>ldap-phonebook.local.php</code></dd></div>
    <div><dt><?= SettingsUiText::e('Root-Server') ?></dt><dd><?= SettingsUiText::e('php-ldap · OpenLDAP · CRM schreibt Telefonbuch als Client') ?></dd></div>
    <div><dt><?= SettingsUiText::e('Shared Hosting') ?></dt><dd><?= SettingsUiText::e('Anmeldemodus lokal lassen') ?></dd></div>
  </dl>
</section>
