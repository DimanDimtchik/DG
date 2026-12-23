<?php

/** @var array<string, mixed> $mailConfig */

/** @var bool $mailReady */

/** @var list<array<string, mixed>> $mailRecent */

$storedUser = trim((string) ($mailConfig['smtp_username'] ?? ''));

$hasStoredPass = ($mailConfig['smtp_password'] ?? '') !== '';

?>

<form class="dg-form dg-smtp-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('email')) ?>">

  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">



  <p class="dg-lead">

    <?= SettingsUiText::e('Versand über') ?> <strong><?= SettingsUiText::e('SMTP mit TLS/SSL') ?></strong> <?= SettingsUiText::e('— nicht über') ?> <code><?= SettingsUiText::e('mail()') ?></code><?= SettingsUiText::e('.

    SMTP-Zugangsdaten werden in der') ?> <strong><?= SettingsUiText::e('Datenbank') ?></strong> <?= SettingsUiText::e('dieser CRM-Instanz gespeichert (hosting-unabhängig).

    Kopien ausgehehender Mails: Metadaten in der DB, Volltext als') ?> <strong>.eml</strong> unter <code>storage/mail/sent/</code>.

  </p>



  <?php if ($mailReady) : ?>

    <p class="dg-status-line dg-status-line--ok"><?= SettingsUiText::e('Versand aktiv — Host und Benutzer sind hinterlegt.') ?></p>

  <?php else : ?>

    <p class="dg-status-line dg-status-line--warn"><?= SettingsUiText::e('SMTP noch nicht vollständig eingerichtet.') ?></p>

  <?php endif; ?>



  <?php if (empty($mailConfig['company_configured'])) : ?>

    <div class="dg-flash dg-flash--warning">

      <?= SettingsUiText::e('Absender fehlt — bitte') ?>

      <a href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>"><?= SettingsUiText::e('Firmendaten') ?></a>

      <?= SettingsUiText::e('(Firmenname und E-Mail) eintragen.') ?>

    </div>

  <?php else : ?>

    <div class="dg-sender-preview">

      <p><strong><?= SettingsUiText::e('Absender:') ?></strong> <?= View::escape((string) $mailConfig['sender_name']) ?> &lt;<?= View::escape((string) $mailConfig['sender_email']) ?>&gt;</p>

      <p class="dg-lead"><?= SettingsUiText::e('Name und Adresse kommen aus') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>"><?= SettingsUiText::e('Firmendaten') ?></a>.</p>

    </div>

  <?php endif; ?>



  <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">

    <span><input type="checkbox" name="enabled" value="1"<?= !empty($mailConfig['enabled']) ? ' checked' : '' ?>> <?= SettingsUiText::e('E-Mail-Versand aktiviert') ?></span>

    </label>
    <?php
    $helpFieldPage = 'einstellungen';
    $helpFieldTab = 'email';
    $helpFieldName = 'enabled';
    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
    require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>



  <?php if ($storedUser !== '' || $hasStoredPass) : ?>

    <div class="dg-stored-mail" aria-live="polite">

      <p><strong><?= SettingsUiText::e('Gespeichert in der Datenbank') ?></strong></p>

      <?php if ($storedUser !== '') : ?>

        <p><?= SettingsUiText::e('SMTP-Login:') ?> <code><?= View::escape($storedUser) ?></code></p>

      <?php endif; ?>

      <?php if ($hasStoredPass) : ?>

        <p><?= SettingsUiText::e('Passwort:') ?> <code>••••••••</code> <?= SettingsUiText::e('(gespeichert)') ?></p>

      <?php endif; ?>

    </div>

  <?php endif; ?>



  <div class="dg-form-grid">

    <div class="dg-form-section">
      <label class="dg-field">

      <span><?= SettingsUiText::e('SMTP-Host *') ?></span>

      <input type="text" name="smtp_host" value="<?= View::escape((string) $mailConfig['smtp_host']) ?>" placeholder="z. B. w0217246.kasserver.com" required autocomplete="off" autocapitalize="off">

      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'email';
      $helpFieldName = 'smtp_host';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">

      <span><?= SettingsUiText::e('Port') ?></span>

      <input type="number" name="smtp_port" value="<?= (int) $mailConfig['smtp_port'] ?>" min="1" max="65535" autocomplete="off">

      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'email';
      $helpFieldName = 'smtp_port';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">

      <span><?= SettingsUiText::e('Verschlüsselung') ?></span>

      <select name="smtp_encryption" autocomplete="off">

        <?php foreach (['tls' => 'STARTTLS (587)', 'ssl' => 'SSL (465)', '' => 'Keine (nur intern)'] as $val => $label) : ?>

          <option value="<?= View::escape($val) ?>"<?= ($mailConfig['smtp_encryption'] ?? '') === $val ? ' selected' : '' ?>><?= View::escape($label) ?></option>

        <?php endforeach; ?>

      </select>

      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'email';
      $helpFieldName = 'smtp_encryption';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field">

      <span><?= SettingsUiText::e('SMTP-Benutzer (Mailbox) *') ?></span>

      <input

        type="email"

        id="smtp_username"

        name="smtp_username"

        value="<?= View::escape($storedUser) ?>"

        autocomplete="username"

        placeholder="<?= SettingsUiText::e('z. B. dg_user@ganz-soft.de') ?><?= SettingsUiText::e('"

        required

      >') ?>

      <small class="dg-field-hint"><?= SettingsUiText::e('Chrome, Kaspersky und andere Passwortmanager können Login und Passwort hier vorschlagen.') ?></small>

      </label>

    <label class="dg-field dg-field--wide">

      <span><?= SettingsUiText::e('SMTP-Passwort') ?></span>

      <input

        type="password"

        id="smtp_password"

        name="smtp_password"

        value=""

        autocomplete="current-password"

        placeholder="<?= $hasStoredPass ? 'Leer lassen = gespeichertes Passwort' : 'Passwort der Mailbox' ?>"

      >

      <small class="dg-field-hint"><?= SettingsUiText::e('Beim Speichern leer lassen, wenn das gespeicherte Passwort unverändert bleiben soll.') ?></small>

    </label>

  </div>



  <div class="dg-form-actions">

    <button type="submit" name="mail_action" value="test" class="dg-button"><?= SettingsUiText::e('SMTP testen') ?></button>

    <button type="submit" name="mail_action" value="save" class="dg-button dg-button--primary"><?= SettingsUiText::e('Speichern') ?></button>

  </div>

  <p class="dg-lead dg-form-hint">Nach dem Speichern steht der Wert aus der Datenbank in den Feldern. Falsche Vorschläge (z.&nbsp;B. <code>info@ganz-om.de</code> von der Hauptseite) bitte in Kaspersky/Chrome für <strong>dg.ganz-om.de</strong> korrigieren oder löschen.</p>

</form>



<?php View::render('partials/smtp-test-report', compact('smtpTestReport')); ?>



<form class="dg-form dg-panel dg-mail-test-form dg-mt-5" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('email')) ?>" autocomplete="off">

  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <h3><?= SettingsUiText::e('Test-E-Mail senden') ?></h3>

  <p class="dg-lead"><?= SettingsUiText::e('Verwendet die') ?> <strong><?= SettingsUiText::e('gespeicherten') ?></strong> <?= SettingsUiText::e('SMTP-Daten aus der Datenbank.') ?></p>

  <div class="dg-mail-test-decoy" aria-hidden="true">

    <input type="email" name="email" tabindex="-1" autocomplete="email">

  </div>

  <div class="dg-form-grid">

    <label class="dg-field dg-field--wide">

      <span><?= SettingsUiText::e('Empfänger') ?></span>

      <input

        type="text"

        name="mail_test_to"

        id="mail_test_to"

        value=""

        inputmode="email"

        autocomplete="off"

        autocorrect="off"

        autocapitalize="off"

        spellcheck="false"

        placeholder="<?= SettingsUiText::e('ihre@adresse.de') ?><?= SettingsUiText::e('"

        required

        readonly

        onfocus="this.removeAttribute(\'readonly\')"

      >') ?>

      <small class="dg-field-hint">Bitte bewusst eintragen — Passwortmanager füllen hier oft eine andere Adresse (z.&nbsp;B. info@ganz-om.de) vor.</small>

    </label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'email';
  $helpFieldName = 'mail_test_to';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

  </div>

  <div class="dg-form-actions">

    <button type="submit" name="mail_action" value="send_test" class="dg-button"<?= !$mailReady ? ' disabled' : '' ?>><?= SettingsUiText::e('Test senden') ?></button>

  </div>

</form>



<?php if ($mailRecent !== []) : ?>

  <section class="dg-panel dg-mt-5">

    <h3><?= SettingsUiText::e('Letzte ausgehende E-Mails') ?></h3>

    <div class="dg-table-wrap">

    <table class="dg-table dg-table--compact">

      <thead>

        <tr>

          <th><?= SettingsUiText::e('Datum') ?></th>

          <th><?= SettingsUiText::e('An') ?></th>

          <th><?= SettingsUiText::e('Betreff') ?></th>

          <th><?= SettingsUiText::e('Status') ?></th>

          <th><?= SettingsUiText::e('Größe') ?></th>

          <th></th>

        </tr>

      </thead>

      <tbody>

        <?php foreach ($mailRecent as $row) : ?>

          <?php

            $toList = json_decode((string) ($row['to_addresses'] ?? '[]'), true);

            $toLabel = is_array($toList) ? implode(', ', $toList) : '';

            $when = $row['sent_at'] ?? $row['created_at'] ?? '';

            $status = (string) ($row['status'] ?? '');

            $size = (int) ($row['size_bytes'] ?? 0);

          ?>

          <tr>

            <td><?= View::escape(View::formatDateTimeLabel((string) $when)) ?></td>

            <td><?= View::escape($toLabel) ?></td>

            <td><?= View::escape((string) ($row['subject'] ?? '')) ?></td>

            <td>

              <?php if ($status === 'sent') : ?>

                <span class="dg-badge dg-badge--ok"><?= SettingsUiText::e('Gesendet') ?></span>

              <?php elseif ($status === 'failed') : ?>

                <span class="dg-badge dg-badge--error" title="<?= View::escape((string) ($row['error_message'] ?? '')) ?>"><?= SettingsUiText::e('Fehler') ?></span>

              <?php else : ?>

                <?= View::escape($status) ?>

              <?php endif; ?>

            </td>

            <td><?= $size > 0 ? View::escape(number_format($size / 1024, 1, ',', '.') . ' KB') : '—' ?></td>

            <td>

              <?php if ($status === 'sent') : ?>

                <a href="/app?page=einstellungen&amp;tab=email&amp;mail_archive=<?= (int) $row['id'] ?>">.eml</a>

              <?php endif; ?>

            </td>

          </tr>

        <?php endforeach; ?>

      </tbody>

    </table>

    </div>

  </section>

<?php endif; ?>

<?php
/** @var array<string, mixed> $mailAddressConfig */
$mailAddressConfig = $mailAddressConfig ?? MailAddressSettings::forForm();
$kasConfigured = KasSettings::isConfigured();
?>
<section class="dg-panel dg-mt-5" id="dg-mail-address-settings">
  <h3><?= SettingsUiText::e('Mitarbeiter-E-Mail-Adressen (Formel)') ?></h3>
  <p class="dg-lead">
    <?= SettingsUiText::e('Beim Anlegen von Mitarbeitern/Administratoren kann automatisch ein Postfach erzeugt werden.
    Standard:') ?> <code><?= SettingsUiText::e('{V1}.{NN}@domain') ?></code> <?= SettingsUiText::e('(z. B.') ?> <strong><?= SettingsUiText::e('m.mustermann@…') ?></strong>).
  </p>

  <form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('email')) ?>" id="dg-mail-address-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
      <span><input type="checkbox" name="mail_address_enabled" value="1"<?= !empty($mailAddressConfig['enabled']) ? ' checked' : '' ?>> <?= SettingsUiText::e('Automatische Postfach-Anlage aktiviert') ?></span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'email';
      $helpFieldName = 'mail_address_enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
      <span><input type="checkbox" name="auto_on_contact_create" value="1"<?= !empty($mailAddressConfig['auto_on_contact_create']) ? ' checked' : '' ?>> <?= SettingsUiText::e('Standard-Checkbox im Kontaktformular (Mitarbeiter/Admin)') ?></span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'email';
      $helpFieldName = 'auto_on_contact_create';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Domain') ?></span>
        <input type="text" name="mail_domain" value="<?= View::escape((string) ($mailAddressConfig['domain'] ?? '')) ?>" placeholder="<?= View::escape((string) ($mailAddressConfig['effective_domain'] ?? 'firma.de')) ?>">
        <small class="dg-field-hint"><?= SettingsUiText::e('Leer = Domain aus Firmen-E-Mail') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'email';
        $helpFieldName = 'mail_domain';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Formel-Vorlage') ?></span>
        <select name="mail_preset" id="dg-mail-preset" data-mail-preset>
          <?php foreach (($mailAddressConfig['presets'] ?? []) as $presetId => $presetLabel) : ?>
            <option value="<?= View::escape($presetId) ?>"<?= ($mailAddressConfig['preset'] ?? '') === $presetId ? ' selected' : '' ?>><?= View::escape($presetLabel) ?></option>
          <?php endforeach; ?>
          <option value="custom"<?= ($mailAddressConfig['preset'] ?? '') === 'custom' ? ' selected' : '' ?>><?= SettingsUiText::e('Eigene Formel') ?></option>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'email';
        $helpFieldName = 'mail_preset';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Trennzeichen {TRENNER}') ?></span>
        <input type="text" name="mail_separator" id="dg-mail-separator" maxlength="3" value="<?= View::escape((string) ($mailAddressConfig['separator'] ?? '.')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'email';
        $helpFieldName = 'mail_separator';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Lokaler Teil (Platzhalter)') ?></span>
        <input type="text" name="local_pattern" id="dg-mail-local-pattern" value="<?= View::escape((string) ($mailAddressConfig['local_pattern'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'email';
        $helpFieldName = 'local_pattern';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-mail-address-tokens">
      <?php foreach (($mailAddressConfig['token_groups'] ?? []) as $group) : ?>
        <p><strong><?= View::escape((string) ($group['title'] ?? '')) ?>:</strong>
          <?php foreach ($group['items'] as $item) : ?>
            <?php foreach ($item['codes'] as $code) : ?>
              <button type="button" class="dg-token-chip" data-mail-token="<?= View::escape($code) ?>"><?= View::escape($code) ?></button>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </p>
      <?php endforeach; ?>
    </div>

    <p class="dg-status-line" id="dg-mail-address-preview"><?= SettingsUiText::e('Vorschau: —') ?></p>

    <?php
      $signatureExamples = MailSignatureResolver::settingsExamples();
      $notificationsUrl = SettingsRegistry::tabUrl('benachrichtigungen');
    ?>
    <div class="dg-mail-signature-rules" aria-label="<?= SettingsUiText::e('Signatur beim Post-Versand') ?>">
      <h4 class="dg-subsection-title"><?= SettingsUiText::e('Signatur beim Post-Versand') ?></h4>
      <p class="dg-field-hint"><?= SettingsUiText::e('Die letzte Zeile unter Grußformel und Danke-Zeile hängt vom Postfach ab —') ?> <strong>entweder</strong> <?= SettingsUiText::e('personalisiert') ?> <strong>oder</strong> <?= SettingsUiText::e('Team-Signatur:') ?></p>
      <div class="dg-mail-signature-rules__grid">
        <div class="dg-mail-signature-rules__card">
          <strong class="dg-mail-signature-rules__title"><?= SettingsUiText::e('Postfach nach Formel') ?></strong>
          <p class="dg-mail-signature-rules__desc">
            Adresse entspricht der Formel oben<?= $signatureExamples['formula_email'] !== '' ? ' (z.&nbsp;B. <code>' . View::escape($signatureExamples['formula_email']) . '</code>)' : '' ?>.
          </p>
          <div class="dg-mail-signature-rules__sample">
            <?php if ($signatureExamples['thanks_line'] !== '') : ?>
              <span><?= View::escape($signatureExamples['thanks_line']) ?></span><br>
            <?php endif; ?>
            <?php if ($signatureExamples['salutation'] !== '') : ?>
              <span><?= View::escape($signatureExamples['salutation']) ?></span><br>
            <?php endif; ?>
            <em><?= View::escape($signatureExamples['formula_signature_example']) ?></em>
            <small class="dg-muted"><?= SettingsUiText::e('(Anzeigename des Kontakts)') ?></small>
          </div>
        </div>
        <div class="dg-mail-signature-rules__card">
          <strong class="dg-mail-signature-rules__title"><?= SettingsUiText::e('Allgemeines / manuelles Postfach') ?></strong>
          <p class="dg-mail-signature-rules__desc"><?= SettingsUiText::e('Keine Übereinstimmung mit der Formel — z. B.') ?> <code><?= SettingsUiText::e('info@…') ?></code><?= SettingsUiText::e(', Legacy-Adressen.') ?></p>
          <div class="dg-mail-signature-rules__sample">
            <?php if ($signatureExamples['thanks_line'] !== '') : ?>
              <span><?= View::escape($signatureExamples['thanks_line']) ?></span><br>
            <?php endif; ?>
            <?php if ($signatureExamples['salutation'] !== '') : ?>
              <span><?= View::escape($signatureExamples['salutation']) ?></span><br>
            <?php endif; ?>
            <em><?= View::escape($signatureExamples['generic_signature']) ?></em>
            <small class="dg-muted"><?= SettingsUiText::e('(unter') ?> <a href="<?= View::escape($notificationsUrl) ?>"><?= SettingsUiText::e('Benachrichtigungen → Fußzeile → Signatur') ?></a>)</small>
          </div>
        </div>
      </div>
      <p class="dg-field-hint"><?= SettingsUiText::e('Grußformel und Danke-Zeile gelten für beide Fälle und werden unter') ?> <a href="<?= View::escape($notificationsUrl) ?>"><?= SettingsUiText::e('Benachrichtigungen → Fußzeile') ?></a> gepflegt.</p>
    </div>

    <div class="dg-form-actions">
      <button type="submit" name="mail_address_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Formel speichern') ?></button>
    </div>
  </form>

  <p class="dg-lead dg-mt-3">
    KAS-API: <?= $kasConfigured ? '<span class="dg-badge dg-badge--ok">konfiguriert</span>' : '<span class="dg-badge">nicht konfiguriert</span> (<code>config/kas.local.php</code>)' ?>
  </p>
</section>
<script src="<?= View::escape(Asset::url('/assets/js/settings-mail-address.js')) ?>" defer></script>

