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
      <strong>Anmeldung:</strong> Produktziel ist nur lokale CRM-Benutzer
      (<code>dg_users</code> / Passwort). Beim Login wird kein LDAP-Passwort geprüft.
    </p>
    <p>
      <strong>LDAP-Telefonbuch:</strong> getrennt davon — CRM-Kontakte mit Rufnummer
      für Telefone und PC. Läuft über Server-Datei
      <code>ldap-phonebook.local.php</code>, nicht über diese Anmelde-Einstellungen.
    </p>
    <p>
      Hybrid / „Nur LDAP“ unten sind historisch vorbereitet und
      <strong>kein</strong> Produktziel. Anleitung: <code>docs/LDAP-INTEGRATION.md</code>
      · CLI: <code>php bin/ldap-readiness.php</code>
    </p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">Datenbank nicht verbunden.</div>
  <?php endif; ?>

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend>Betriebsmodus (CRM-Anmeldung)</legend>
    <label class="dg-field dg-field--wide">
      <span>Anmeldemodus</span>
      <select name="ldap_mode">
        <option value="local"<?= $mode === LdapSettings::MODE_LOCAL ? ' selected' : '' ?>>
          Lokal — nur CRM-Passwörter (Produkt)
        </option>
        <option value="hybrid"<?= $mode === LdapSettings::MODE_HYBRID ? ' selected' : '' ?> <?= !$supportsLdap ? ' disabled' : '' ?>>
          Hybrid — LDAP zuerst, sonst lokal (nicht Produktziel)
        </option>
        <option value="ldap_only"<?= $mode === LdapSettings::MODE_LDAP_ONLY ? ' selected' : '' ?> <?= !$supportsLdap ? ' disabled' : '' ?>>
          Nur LDAP — lokale Passwörter aus (nicht Produktziel)
        </option>
      </select>
      <small class="dg-field-hint">
        Bitte auf „Lokal“ belassen. LDAP-Telefonbuch braucht keinen Anmelde-Moduswechsel.
        <?php if (!$supportsLdap) : ?>
          Extension <code>ldap</code> und Auth-<code>ldap.local.php</code> fehlen hier ohnehin —
          das betrifft nur historische Login-Optionen, nicht das Telefonbuch.
        <?php endif; ?>
      </small>
    </label>

    <label class="dg-field">
      <span>Neue LDAP-Benutzer anlegen (JIT)</span>
      <select name="ldap_jit_provision">
        <option value="1"<?= !empty($cfg['jit_provision']) ? ' selected' : '' ?>>Ja — bei erstem Login</option>
        <option value="0"<?= empty($cfg['jit_provision']) ? ' selected' : '' ?>>Nein — nur bestehende CRM-Konten</option>
      </select>
      <small class="dg-field-hint">Nur relevant, wenn Anmelde-LDAP aktiv wäre — Produkt: aus.</small>
    </label>

    <label class="dg-field">
      <span>Standard-Rolle (JIT / ohne Gruppen-Mapping)</span>
      <select name="ldap_default_role">
        <?php foreach ($roleOptions as $slug => $label) : ?>
          <option value="<?= View::escape($slug) ?>"<?= ($cfg['default_role'] ?? '') === $slug ? ' selected' : '' ?>>
            <?= View::escape($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
  </fieldset>

  <section class="dg-panel">
    <h3 class="dg-subsection-title">Auth-Server-Datei (nur lesen, Login-Probe)</h3>
    <dl class="dg-dl">
      <div><dt>ldap.local.php</dt><dd><?= !empty($cfg['local_configured']) ? 'vorhanden' : 'fehlt (Beispiel: config/ldap.local.php.example)' ?></dd></div>
      <div><dt>LDAP aktiviert</dt><dd><?= !empty($cfg['local_enabled']) ? 'ja' : 'nein' ?></dd></div>
      <div><dt>Host</dt><dd><?= View::escape((string) ($cfg['host'] ?? '—')) ?></dd></div>
    </dl>
    <p class="dg-muted">
      Das ist die historische Login-Config — nicht das Telefonbuch
      (<code>ldap-phonebook.local.php</code>). Bind-Passwort nur in der Server-Datei, nie in der Datenbank.
    </p>
  </section>

  <section class="dg-panel">
    <h3 class="dg-subsection-title">Readiness-Check (Login-Client)</h3>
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
    <p class="dg-muted">CLI: <code>php bin/ldap-readiness.php</code> — betrifft Auth-Probe, nicht Telefonbuch-Sync.</p>
  </section>

  <p class="dg-form-actions">
    <button type="submit" name="ldap_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>Anmeldung speichern</button>
  </p>
</form>

<section class="dg-panel">
  <h3 class="dg-subsection-title">Betriebshinweis</h3>
  <dl class="dg-dl">
    <div><dt>CRM-Login</dt><dd>Immer lokal — Produkt</dd></div>
    <div><dt>LDAP-Telefonbuch</dt><dd>Separat: Kontakte → Verzeichnis → Telefon/PC · Server-Config <code>ldap-phonebook.local.php</code></dd></div>
    <div><dt>Root-Server</dt><dd>php-ldap · OpenLDAP · CRM schreibt Telefonbuch als Client</dd></div>
    <div><dt>Shared Hosting</dt><dd>Anmeldemodus lokal lassen</dd></div>
  </dl>
</section>
