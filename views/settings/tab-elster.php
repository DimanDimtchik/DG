<?php
/**
 * @var array<string, mixed> $elsterConfig
 * @var bool $dbConnected
 */
$cfg = $elsterConfig ?? ElsterSettings::forForm();
$readiness = is_array($cfg['readiness'] ?? null) ? $cfg['readiness'] : ElsterEricClient::readiness();
$supportsEric = (bool) ($cfg['server_supports_eric'] ?? false);
$mode = (string) ($cfg['mode'] ?? ElsterSettings::MODE_CSV);
$expiresAt = (string) ($cfg['certificate_expires_at'] ?? '');
$expiryStatus = (string) ($cfg['expiry_status'] ?? 'unknown');
$daysLeft = $cfg['days_until_expiry'] ?? null;
$loginUrl = (string) ($cfg['login_url'] ?? ElsterCertificateStorage::LOGIN_URL);
$buchhaltungMails = is_array($cfg['buchhaltung_emails'] ?? null) ? $cfg['buchhaltung_emails'] : [];
$gfMails = is_array($cfg['gf_emails'] ?? null) ? $cfg['gf_emails'] : [];
$previewRecipients = is_array($cfg['reminder_recipients_preview'] ?? null) ? $cfg['reminder_recipients_preview'] : [];
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('elster')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <div class="dg-panel dg-panel--notice">
    <p>
      <strong><?= SettingsUiText::e('Aktuell:') ?></strong> <?= SettingsUiText::e('UStVA und EÜR als') ?> <strong><?= SettingsUiText::e('CSV') ?></strong> <?= SettingsUiText::e('für manuelle ELSTER-Eingabe
      (Buchhaltung → UStVA). Direkte Übermittlung via') ?> <strong><?= SettingsUiText::e('ERiC') ?></strong> <?= SettingsUiText::e('ist vorbereitet,
      aber erst nach dem Umzug auf einen Root-Server (Favorit:') ?> <strong><?= SettingsUiText::e('Hetzner SX65-2') ?></strong>).
    </p>
    <p>
      <?= SettingsUiText::e('Zertifikat und Passwort können jetzt schon hinterlegt werden (Frist + Erinnerung).
      Ein automatischer Login bei Mein ELSTER per Link ist technisch nicht möglich —
      der Link öffnet nur die Anmeldeseite.') ?>
    </p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend><?= SettingsUiText::e('Betriebsmodus') ?></legend>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('ELSTER-Modus') ?></span>
      <select name="elster_mode">
        <option value="csv"<?= $mode === ElsterSettings::MODE_CSV ? ' selected' : '' ?>>
          <?= SettingsUiText::e('CSV — Kennziffern exportieren, manuell in ELSTER eintragen (Standard)') ?>
        </option>
        <option value="eric"<?= $mode === ElsterSettings::MODE_ERIC ? ' selected' : '' ?> <?= !$supportsEric ? ' disabled' : '' ?>>
          <?= SettingsUiText::e('ERiC — direkte Übermittlung ans Finanzamt (nur nach Server-Umzug)') ?>
        </option>
      </select>
      <?php if (!$supportsEric) : ?>
        <small class="dg-field-hint">
          <?= SettingsUiText::e('ERiC ist auf dem derzeitigen Kasserver nicht verfügbar. Nach Umzug') ?>
          <code>config/elster.local.php</code> <?= SettingsUiText::e('anlegen und') ?> <code><?= SettingsUiText::e('server_ready = true') ?></code> setzen.
        </small>
      <?php endif; ?>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_mode';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Hersteller-Kennung (Software)') ?></span>
      <input type="text" name="elster_manufacturer_id" value="<?= View::escape((string) ($cfg['manufacturer_id'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. 34573') ?>">
      <small class="dg-field-hint">
        <?= SettingsUiText::e('Kennung für ERiC — nur für die Software-Anbindung, nicht für Endnutzer im CRM.') ?>
      </small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_manufacturer_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('ERiC-Worker-URL (Vorbereitung)') ?></span>
      <input type="url" name="elster_eric_worker_url" value="<?= View::escape((string) ($cfg['eric_worker_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('http://127.0.0.1:9109') ?>">
      <small class="dg-field-hint"><?= SettingsUiText::e('Interner Worker nach ERiC-Installation — nicht öffentlich ohne Absicherung.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_eric_worker_url';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Testmodus (für spätere ERiC-Tests)') ?></span>
      <select name="elster_eric_test_mode">
        <option value="1"<?= !empty($cfg['eric_test_mode']) ? ' selected' : '' ?>><?= SettingsUiText::e('Ja — Testmerker + Test-Zertifikat') ?></option>
        <option value="0"<?= empty($cfg['eric_test_mode']) ? ' selected' : '' ?>><?= SettingsUiText::e('Nein — Produktions-Abgaben') ?></option>
      </select>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_eric_test_mode';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </fieldset>

  <p class="dg-form-actions">
    <button type="submit" name="elster_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Betriebsmodus speichern') ?></button>
  </p>
</form>

<div class="dg-stack">
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('elster')) ?>" enctype="multipart/form-data">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <fieldset class="dg-fieldset dg-form-grid"<?= !$dbConnected ? ' disabled' : '' ?>>
    <legend><?= SettingsUiText::e('Softwarezertifikat (Mein ELSTER)') ?></legend>

    <div class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Anmeldung bei ELSTER') ?></span>
      <p class="dg-muted">
        <?= SettingsUiText::e('Öffnet die offizielle Anmeldeseite. Zertifikat und Passwort müssen Sie dort selbst wählen —
        das CRM kann diese nicht vorausfüllen.') ?>
      </p>
      <p>
        <a class="dg-button dg-button--secondary" href="<?= View::escape($loginUrl) ?>" target="_blank" rel="noopener noreferrer">
          <?= SettingsUiText::e('Zur ELSTER-Anmeldeseite') ?>
        </a>
      </p>
    </div>

    <div class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Status') ?></span>
      <?php if (!empty($cfg['certificate_uploaded'])) : ?>
        <p>
          <?= SettingsUiText::e('Datei:') ?> <strong><?= View::escape((string) ($cfg['certificate_label'] ?? 'hinterlegt')) ?></strong>
          <?php if (trim((string) ($cfg['certificate_subject'] ?? '')) !== '') : ?>
            <span class="dg-muted"> (<?= View::escape((string) $cfg['certificate_subject']) ?>)</span>
          <?php endif; ?>
        </p>
        <p>
          Ablauf:
          <?php if ($expiresAt !== '') : ?>
            <strong><?= View::escape(View::formatDateDeLabel($expiresAt)) ?></strong>
            <?php if ($daysLeft !== null) : ?>
              <span class="dg-badge <?= $expiryStatus === 'ok' || $expiryStatus === 'soon' ? 'dg-badge--ok' : 'dg-badge--pending' ?>">
                <?php if ((int) $daysLeft < 0) : ?>
                  abgelaufen
                <?php elseif ((int) $daysLeft === 0) : ?>
                  läuft heute ab
                <?php else : ?>
                  noch <?= (int) $daysLeft ?> Tag(e)
                <?php endif; ?>
              </span>
            <?php endif; ?>
          <?php else : ?>
            <span class="dg-muted"><?= SettingsUiText::e('nicht gesetzt') ?></span>
          <?php endif; ?>
        </p>
        <p>Passwort: <?= !empty($cfg['certificate_password_set']) ? 'gespeichert (verschlüsselt)' : 'fehlt' ?></p>
      <?php else : ?>
        <p class="dg-muted"><?= SettingsUiText::e('Noch kein Zertifikat hinterlegt.') ?></p>
      <?php endif; ?>
    </div>

    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Zertifikatsdatei (.pfx / .p12)') ?></span>
      <input type="file" name="elster_certificate" accept=".pfx,.p12,application/x-pkcs12">
      <small class="dg-field-hint"><?= SettingsUiText::e('Beim Upload Passwort angeben — das CRM prüft die Datei und liest das Ablaufdatum.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_certificate';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <label class="dg-field">
      <span><?= SettingsUiText::e('Ablaufdatum') ?></span>
      <?= View::dateInputDe('elster_certificate_expires_at', $expiresAt) ?>
      <small class="dg-field-hint"><?= SettingsUiText::e('Wird beim Upload aus dem Zertifikat übernommen; bei Bedarf manuell korrigieren.') ?></small>
    </label>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Erinnerungen') ?></span>
      <select name="elster_certificate_reminder_enabled">
        <option value="1"<?= !empty($cfg['reminder_enabled']) ? ' selected' : '' ?>><?= SettingsUiText::e('Ja — 90 / 40 / 30 / 2 Tage vorher') ?></option>
        <option value="0"<?= empty($cfg['reminder_enabled']) ? ' selected' : '' ?>><?= SettingsUiText::e('Nein') ?></option>
      </select>
      <small class="dg-field-hint">
        <?= SettingsUiText::e('E-Mail an Buchhaltung. An die Geschäftsführung nur, wenn im CRM keine Buchhaltungs-Mitarbeiter hinterlegt sind.') ?>
      </small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_certificate_reminder_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Passwort (Zertifikatsdatei)') ?></span>
      <input type="password" name="elster_certificate_password" autocomplete="new-password" minlength="10" maxlength="128" placeholder="<?= !empty($cfg['certificate_password_set']) ? '•••••••• (unverändert lassen)' : '' ?>">
      <small class="dg-field-hint">
        <?= SettingsUiText::e('10–128 Zeichen, Buchstaben und Ziffern, erlaubte ELSTER-Sonderzeichen.
        Wird verschlüsselt gespeichert (für spätere ERiC-Abgaben) — nicht im Klartext angezeigt.') ?>
      </small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_certificate_password';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Passwort wiederholen') ?></span>
      <input type="password" name="elster_certificate_password_confirm" autocomplete="new-password" minlength="10" maxlength="128">
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_certificate_password_confirm';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span class="dg-checkbox">
        <input type="checkbox" name="elster_certificate_clear_password" value="1">
        <?= SettingsUiText::e('Gespeichertes Passwort löschen') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'elster';
      $helpFieldName = 'elster_certificate_clear_password';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <?php if (!empty($cfg['certificate_uploaded'])) : ?>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span class="dg-checkbox">
          <input type="checkbox" name="elster_certificate_remove" value="1">
          <?= SettingsUiText::e('Zertifikatsdatei aus dem CRM entfernen') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'elster';
        $helpFieldName = 'elster_certificate_remove';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    <?php endif; ?>

    <div class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Erinnerungsempfänger (Vorschau)') ?></span>
      <?php if ($buchhaltungMails !== []) : ?>
        <p>Buchhaltung: <?= View::escape(implode(', ', $buchhaltungMails)) ?></p>
        <p class="dg-muted"><?= SettingsUiText::e('GF wird nicht angeschrieben (Buchhalter vorhanden).') ?></p>
      <?php else : ?>
        <p class="dg-muted"><?= SettingsUiText::e('Keine Buchhaltung-Mitglieder mit E-Mail — Fallback Geschäftsführung / Firma:') ?></p>
        <p><?= $previewRecipients !== [] ? View::escape(implode(', ', $previewRecipients)) : '— bitte E-Mails in Abteilungen oder Firmendaten hinterlegen' ?></p>
        <?php if ($gfMails !== []) : ?>
          <p class="dg-muted">GF-Kandidaten: <?= View::escape(implode(', ', $gfMails)) ?></p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </fieldset>

  <p class="dg-form-actions">
    <button type="submit" name="elster_certificate_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Zertifikat speichern') ?></button>
  </p>
</form>

  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Readiness-Check') ?></h3>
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
    <p class="dg-muted"><?= SettingsUiText::e('CLI:') ?> <code><?= SettingsUiText::e('php bin/elster-readiness.php') ?></code></p>
  </section>

  <section class="dg-panel">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Server-Favorit & Mindestanforderungen') ?></h3>
    <dl class="dg-dl">
      <div><dt><?= SettingsUiText::e('Favorit') ?></dt><dd><?= SettingsUiText::e('Hetzner SX65-2 (Dedicated Storage, Ryzen 7 3700X, 64 GB RAM, NVMe + HDD)') ?></dd></div>
      <div><dt><?= SettingsUiText::e('Minimum ERiC') ?></dt><dd><?= SettingsUiText::e('2 vCPU, 2 GB RAM, 20 GB SSD, Linux x64') ?></dd></div>
      <div><dt><?= SettingsUiText::e('Empfohlen DG+ERiC') ?></dt><dd><?= SettingsUiText::e('4+ Kerne, 8–16 GB RAM, 40 GB NVMe (+ Backup-Disk)') ?></dd></div>
      <div><dt><?= SettingsUiText::e('Derzeit') ?></dt><dd><?= SettingsUiText::e('Kasserver Shared Hosting — kein Docker, kein ERiC') ?></dd></div>
    </dl>
  </section>
</div>
