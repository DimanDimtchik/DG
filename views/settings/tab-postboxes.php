<?php

/** @var list<array<string, mixed>> $postboxes */

/** @var list<array{user_id: int, label: string}> $postboxMemberOptions */

/** @var bool $kasConfigured */

$postboxes = $postboxes ?? [];

$postboxMemberOptions = $postboxMemberOptions ?? MailboxMemberResolver::staffOptions();

$kasConfigured = $kasConfigured ?? KasSettings::isConfigured();

$editId = (int) ($_GET['edit'] ?? 0);

$editBox = $editId > 0 ? MailboxRepository::findById($editId) : null;

$editMemberPerms = [];
if ($editBox) {
    foreach (MailboxRepository::membersWithPermissions($editId) as $m) {
        $editMemberPerms[(int) $m['user_id']] = $m;
    }
}

$presetLabels = MailboxProviderPresets::labels();

$presetGroups = MailboxProviderPresets::groupedLabels();

$presetGroupLabels = MailboxProviderPresets::groupLabels();

$currentPreset = (string) ($editBox['provider_preset'] ?? 'manual');

$presetHints = MailboxProviderPresets::connectionDefaults($currentPreset, (string) ($editBox['email_address'] ?? ''));

$presetNote = MailboxProviderPresets::presetNote($currentPreset);

$postboxCount = count($postboxes);
$postUiConfig = $postUiConfig ?? PostUiSettings::config();

?>

<div class="dg-notify-accordion" id="dg-postboxes-accordion">

  <details class="dg-notify-section" open>
    <summary class="dg-notify-section__summary">
      <strong><?= SettingsUiText::e('Darstellung Post') ?></strong>
      <span class="dg-muted"><?= SettingsUiText::e('Wie viele Mails pro Seite in der Postfach-Liste') ?></span>
    </summary>
    <div class="dg-notify-section__body">
      <form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('postfaecher')) ?>">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <div class="dg-form-grid">
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Nachrichten pro Seite') ?></span>
            <input
              type="number"
              name="messages_per_page"
              min="<?= (int) PostUiSettings::MIN_PER_PAGE ?>"
              max="<?= (int) PostUiSettings::MAX_PER_PAGE ?>"
              step="1"
              value="<?= (int) ($postUiConfig['messages_per_page'] ?? PostUiSettings::DEFAULT_PER_PAGE) ?>"
              required
            >
            <span class="dg-field-hint">Standard <?= (int) PostUiSettings::DEFAULT_PER_PAGE ?> · erlaubt <?= (int) PostUiSettings::MIN_PER_PAGE ?>–<?= (int) PostUiSettings::MAX_PER_PAGE ?></span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'messages_per_page';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </div>
        <div class="dg-form-actions">
          <button type="submit" name="post_ui_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Darstellung speichern') ?></button>
        </div>
      </form>
    </div>
  </details>


  <details class="dg-notify-section" id="dg-postbox-edit"<?= $editBox ? ' open' : '' ?>>

    <summary class="dg-notify-section__summary">

      <strong><?= $editBox ? 'Postfach bearbeiten' : 'Postfach anlegen' ?></strong>

      <span class="dg-muted"><?= SettingsUiText::e('Bezeichnung, Anbieter, IMAP- und SMTP-Zugangsdaten') ?></span>

    </summary>

    <div class="dg-notify-section__body">

      <?php if (!$kasConfigured) : ?>

        <div class="dg-flash dg-flash--warning">

          <strong><?= SettingsUiText::e('KAS-API nicht konfiguriert.') ?></strong> <?= SettingsUiText::e('Automatische Postfächer bei All-Inkl werden nicht angelegt, solange') ?> <code>config/kas.local.php</code> <?= SettingsUiText::e('fehlt.

          Vorlage:') ?> <code>config/kas.local.php.example</code>

        </div>

      <?php endif; ?>

      <p class="dg-lead">

        <strong><?= SettingsUiText::e('Empfang:') ?></strong> <?= SettingsUiText::e('IMAP-Daten in den IMAP→Webhook-Dienst eintragen + Webhook-URL in der Übersicht.') ?><br>

        <strong><?= SettingsUiText::e('Versand:') ?></strong> <?= SettingsUiText::e('SMTP-Daten hier hinterlegen (Vorlage z. B. DG CRM Mailserver, Google, Outlook, Kasserver).') ?><br>

        <strong><?= SettingsUiText::e('Prüfung:') ?></strong> <?= SettingsUiText::e('Beim Speichern wird die Anmeldung am Mailserver (IMAP und SMTP) getestet. Falsche Benutzer/Passwörter werden nicht übernommen.') ?>

      </p>



      <form class="dg-form" id="dg-postbox-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('postfaecher')) ?>">

        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

        <?php if ($editBox) : ?>

          <input type="hidden" name="mailbox_id" value="<?= (int) $editBox['id'] ?>">

        <?php endif; ?>



        <div class="dg-form-grid">

          <div class="dg-form-section">
      <label class="dg-field">

            <span><?= SettingsUiText::e('Bezeichnung') ?></span>

            <input name="mailbox_name" value="<?= View::escape((string) ($editBox['name'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. Google / Legacy Info') ?>">

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'mailbox_name';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

          <div class="dg-form-section">
      <label class="dg-field">

            <span><?= SettingsUiText::e('E-Mail-Adresse *') ?></span>

            <input type="email" name="mailbox_email" required value="<?= View::escape((string) ($editBox['email_address'] ?? '')) ?>"<?= $editBox ? ' readonly' : '' ?>>

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'mailbox_email';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

          <div class="dg-form-section">
      <label class="dg-field">

            <span><?= SettingsUiText::e('Absendername (optional)') ?></span>

            <input name="from_name" value="<?= View::escape((string) ($editBox['from_name'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('Anzeige beim Versand') ?>">

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'from_name';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

          <div class="dg-form-section">
      <label class="dg-field">

            <span><?= SettingsUiText::e('Mail-Anbieter') ?></span>

            <select name="provider_preset" id="dg-provider-preset">

              <?php foreach ($presetGroupLabels as $groupId => $groupLabel) : ?>

                <?php if (!empty($presetGroups[$groupId])) : ?>

                  <optgroup label="<?= View::escape($groupLabel) ?>">

                    <?php foreach ($presetGroups[$groupId] as $presetId => $presetLabel) : ?>

                      <option value="<?= View::escape($presetId) ?>"<?= $currentPreset === $presetId ? ' selected' : '' ?>><?= View::escape($presetLabel) ?></option>

                    <?php endforeach; ?>

                  </optgroup>

                <?php endif; ?>

              <?php endforeach; ?>

            </select>

            <small class="dg-field-hint" id="dg-provider-preset-note"<?= $presetNote === '' ? ' hidden' : '' ?>><?= View::escape($presetNote) ?></small>

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'provider_preset';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

          <?php if (!$editBox && $kasConfigured) : ?>

            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">

              <span><input type="checkbox" name="provision_kas" value="1"> <?= SettingsUiText::e('Stattdessen bei Kasserver per KAS-API anlegen') ?></span>

              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'postfaecher';
              $helpFieldName = 'provision_kas';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>

          <?php endif; ?>

        </div>



        <h4><?= SettingsUiText::e('IMAP (Empfang → Webhook-Dienst)') ?></h4>

        <div class="dg-form-grid">

          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Host') ?></span><input name="imap_host" value="<?= View::escape((string) ($editBox['imap_host'] ?? $presetHints['imap_host'])) ?>" placeholder="<?= View::escape($presetHints['imap_host']) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'imap_host';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Port') ?></span><input type="number" name="imap_port" value="<?= (int) ($editBox['imap_port'] ?? $presetHints['imap_port']) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'imap_port';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

          <div class="dg-form-section">
      <label class="dg-field">

            <span><?= SettingsUiText::e('Verschlüsselung') ?></span>

            <select name="imap_encryption">

              <?php foreach (['ssl' => 'SSL', 'tls' => 'TLS', '' => 'Keine'] as $val => $lbl) : ?>

                <option value="<?= View::escape($val) ?>"<?= ((string) ($editBox['imap_encryption'] ?? $presetHints['imap_encryption']) === $val) ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>

              <?php endforeach; ?>

            </select>

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'imap_encryption';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Benutzer') ?></span><input name="imap_username" value="<?= View::escape((string) ($editBox['imap_username'] ?? '')) ?>" placeholder="<?= View::escape($presetHints['imap_username_hint']) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'imap_username';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">

            <span><?= SettingsUiText::e('Passwort') ?></span>

            <input type="password" name="imap_password" value="" placeholder="<?= ($editBox && ($editBox['imap_password'] ?? '') !== '') ? 'Leer = gespeichertes Passwort' : 'App-Passwort / Postfach-Passwort' ?>">

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'imap_password';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

        </div>



        <h4><?= SettingsUiText::e('SMTP (Versand aus Post)') ?></h4>

        <div class="dg-form-grid">

          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Host') ?></span><input name="smtp_host" value="<?= View::escape((string) ($editBox['smtp_host'] ?? $presetHints['smtp_host'])) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'smtp_host';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Port') ?></span><input type="number" name="smtp_port" value="<?= (int) ($editBox['smtp_port'] ?? $presetHints['smtp_port']) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'smtp_port';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

          <div class="dg-form-section">
      <label class="dg-field">

            <span><?= SettingsUiText::e('Verschlüsselung') ?></span>

            <select name="smtp_encryption">

              <?php foreach (['tls' => 'TLS', 'ssl' => 'SSL', '' => 'Keine'] as $val => $lbl) : ?>

                <option value="<?= View::escape($val) ?>"<?= ((string) ($editBox['smtp_encryption'] ?? $presetHints['smtp_encryption']) === $val) ? ' selected' : '' ?>><?= View::escape($lbl) ?></option>

              <?php endforeach; ?>

            </select>

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'smtp_encryption';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Benutzer') ?></span><input name="smtp_username" value="<?= View::escape((string) ($editBox['smtp_username'] ?? '')) ?>" placeholder="<?= View::escape($presetHints['smtp_username_hint']) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'smtp_username';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>

          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">

            <span><?= SettingsUiText::e('Passwort') ?></span>

            <input type="password" name="smtp_password" value="" placeholder="<?= ($editBox && ($editBox['smtp_password'] ?? '') !== '') ? 'Leer = gespeichertes Passwort' : '' ?>">

            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'postfaecher';
            $helpFieldName = 'smtp_password';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>

        </div>



        <?php if (($editBox['type'] ?? 'shared') === 'shared' || !$editBox) : ?>

          <div class="dg-field dg-field--wide">

            <span><?= SettingsUiText::e('Berechtigte Mitarbeiter (Shared / Vertretung)') ?></span>

            <p class="dg-field-hint"><?= SettingsUiText::e('Lesen = Ordner und Nachrichten; Senden = Versand über dieses Postfach (setzt Lesen voraus). Privat-Postfächer bleiben beim Inhaber.') ?></p>

            <?php if ($postboxMemberOptions === []) : ?>

              <p class="dg-field-hint"><?= SettingsUiText::e('Keine aktiven CRM-Mitarbeiter mit Benutzerkonto.') ?></p>

            <?php else : ?>

              <div class="dg-table-wrap">

                <table class="dg-table dg-table--compact">

                  <thead>

                    <tr>

                      <th><?= SettingsUiText::e('Mitarbeiter') ?></th>

                      <th><?= SettingsUiText::e('Lesen') ?></th>

                      <th><?= SettingsUiText::e('Senden') ?></th>

                    </tr>

                  </thead>

                  <tbody>

                    <?php foreach ($postboxMemberOptions as $opt) : ?>

                      <?php

                        $uid = (int) $opt['user_id'];

                        $perm = $editMemberPerms[$uid] ?? null;

                        $canRead = $perm !== null && !empty($perm['can_read']);

                        $canSend = $perm !== null && !empty($perm['can_send']);

                      ?>

                      <tr>

                        <td><?= View::escape((string) $opt['label']) ?></td>

                        <td>

                          <label class="dg-checkbox">

                            <input type="checkbox" name="mailbox_member_read[]" value="<?= $uid ?>"<?= $canRead ? ' checked' : '' ?>>

                            <?= SettingsUiText::e('Lesen') ?>

                          </label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'mailbox_member_read[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>

                        </td>

                        <td>

                          <label class="dg-checkbox">

                            <input type="checkbox" name="mailbox_member_send[]" value="<?= $uid ?>"<?= $canSend ? ' checked' : '' ?>>

                            <?= SettingsUiText::e('Senden') ?>

                          </label>

                        </td>

                      </tr>

                    <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'mailbox_member_send[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>

                  </tbody>

                </table>

              </div>

            <?php endif; ?>

          </div>

        <?php endif; ?>



        <div class="dg-form-actions">

          <button type="submit" name="postbox_save" value="1" class="dg-button dg-button--primary"><?= $editBox ? 'Speichern' : 'Postfach anlegen' ?></button>

          <?php if ($editBox) : ?>

            <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('postfaecher')) ?>"><?= SettingsUiText::e('Abbrechen') ?></a>

          <?php endif; ?>

        </div>

      </form>

      <?php if ($editBox) : ?>

        <form

          method="post"

          action="<?= View::escape(SettingsRegistry::tabUrl('postfaecher')) ?>"

          class="dg-form dg-mt-4" style="padding-top:16px;border-top:1px solid var(--dg-border, #d0d5dd)"

          onsubmit="return confirm('Postfach „<?= View::escape((string) ($editBox['email_address'] ?? '')) ?>“ wirklich aus dem CRM löschen?\n\nMail-Verlauf bleibt erhalten (ohne Postfach-Zuordnung). Ein All-Inkl-Postfach beim Provider wird nicht gelöscht.');"

        >

          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

          <input type="hidden" name="mailbox_id" value="<?= (int) $editBox['id'] ?>">

          <button type="submit" name="postbox_delete" value="1" class="dg-button dg-button--danger"><?= SettingsUiText::e('Postfach löschen') ?></button>

          <p class="dg-field-hint dg-mt-2"><?= SettingsUiText::e('Nur CRM-Eintrag. Provider-Postfach (All-Inkl o. Ä.) bleibt bestehen, bis Sie es dort manuell entfernen.') ?></p>

        </form>

      <?php endif; ?>

    </div>

  </details>



  <details class="dg-notify-section">

    <summary class="dg-notify-section__summary">

      <strong>Postfächer<?= $postboxCount > 0 ? ' (' . $postboxCount . ')' : '' ?></strong>

      <span class="dg-muted"><?= SettingsUiText::e('Übersicht, All-Inkl-Status, Webhook-URLs und Bearbeiten') ?></span>

    </summary>

    <div class="dg-notify-section__body">

      <?php if ($postboxes === []) : ?>

        <p class="dg-lead"><?= SettingsUiText::e('Noch keine Postfächer.') ?></p>

      <?php else : ?>

        <div class="dg-table-wrap">

          <table class="dg-table">

            <thead>

              <tr>

                <th><?= SettingsUiText::e('Typ') ?></th>

                <th><?= SettingsUiText::e('Name') ?></th>

                <th><?= SettingsUiText::e('Adresse') ?></th>

                <th><?= SettingsUiText::e('Anbieter') ?></th>

                <th><?= SettingsUiText::e('All-Inkl') ?></th>

                <th><?= SettingsUiText::e('SMTP') ?></th>

                <th><?= SettingsUiText::e('Webhook') ?></th>

                <th></th>

              </tr>

            </thead>

            <tbody>

              <?php foreach ($postboxes as $box) : ?>

                <tr>

                  <td><?= ($box['type'] ?? '') === 'private' ? 'Privat' : 'Allgemein' ?></td>

                  <td><?= View::escape((string) ($box['name'] ?? '')) ?></td>

                  <td><code><?= View::escape((string) ($box['email_address'] ?? '')) ?></code></td>

                  <td><?= View::escape((string) (MailboxProviderPresets::labels()[$box['provider_preset'] ?? 'manual'] ?? 'Manuell')) ?></td>

                  <td>

                    <?php if (!empty($box['kas_provisioned'])) : ?>

                      ✓ angelegt

                      <form method="post" action="<?= View::escape(SettingsRegistry::tabUrl('postfaecher')) ?>" class="dg-inline-form dg-mt-2">

                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

                        <input type="hidden" name="mailbox_id" value="<?= (int) $box['id'] ?>">

                        <button type="submit" name="postbox_repair_imap" value="1" class="dg-button dg-button--small" title="<?= SettingsUiText::e('Setzt das Passwort bei All-Inkl zurück und speichert es im CRM') ?>">IMAP-Passwort zurücksetzen</button>

                      </form>

                    <?php elseif ($kasConfigured) : ?>

                      <form method="post" action="<?= View::escape(SettingsRegistry::tabUrl('postfaecher')) ?>" class="dg-inline-form">

                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

                        <input type="hidden" name="mailbox_id" value="<?= (int) $box['id'] ?>">

                        <button type="submit" name="postbox_provision_kas" value="1" class="dg-button dg-button--small"><?= SettingsUiText::e('Bei All-Inkl anlegen') ?></button>

                      </form>

                    <?php else : ?>

                      <span class="dg-badge"><?= SettingsUiText::e('nur CRM') ?></span>

                    <?php endif; ?>

                  </td>

                  <td><?= MailboxRepository::smtpIsConfigured($box) ? '✓' : '—' ?></td>

                  <td>

                    <input type="text" class="dg-input-copy" readonly value="<?= View::escape(MailboxRepository::inboundWebhookUrl($box)) ?>" onclick="this.select()">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'postfaecher';
  $helpFieldName = 'dg-input-copy';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>

                  </td>

                  <td class="dg-table__actions">

                    <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('postfaecher') . '&edit=' . (int) $box['id'] . '#dg-postbox-edit') ?>"><?= SettingsUiText::e('Bearbeiten') ?></a>

                  </td>

                </tr>

              <?php endforeach; ?>

            </tbody>

          </table>

        </div>

      <?php endif; ?>

    </div>

  </details>

</div>

<script>
  window.dgMailboxProviderPresets = <?= json_encode(
      MailboxProviderPresets::clientTemplates(),
      JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
  ) ?>;
</script>
<script src="<?= View::escape(Asset::url('/assets/js/settings-postbox-presets.js')) ?>" defer></script>

