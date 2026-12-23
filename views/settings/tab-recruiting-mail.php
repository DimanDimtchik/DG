<?php
/**
 * @var array<string, mixed> $recruitingMailForm
 * @var bool $dbConnected
 */
$form = is_array($recruitingMailForm ?? null) ? $recruitingMailForm : RecruitingMailSettings::forForm();
$dbConnected = (bool) ($dbConnected ?? Database::isConfigured());
$effective = trim((string) ($form['effective_hr_email'] ?? ''));
$mailReady = !empty($form['mail_ready']);
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('recruiting-mail')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="recruiting_mail_save" value="1">

  <div class="dg-panel dg-panel--notice">
    <p>
      <?= SettingsUiText::e('Bei einer Bewerbung über die öffentliche Seite') ?> <code>/rekrut</code> <?= SettingsUiText::e('kann das CRM die Personalstelle
      und den Bewerber per E-Mail informieren. Statuswechsel (Gespräch, Angebot, Zusage, Absage) können
      dem Bewerber ebenfalls mitgeteilt werden.') ?>
    </p>
    <?php if (!$mailReady) : ?>
      <p class="dg-muted">
        <?= SettingsUiText::e('Versand ist erst möglich, wenn unter Kommunikation → E-Mail ein SMTP-Postfach eingerichtet ist.') ?>
      </p>
    <?php endif; ?>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden — Einstellungen können trotzdem gespeichert werden.') ?></div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('HR / Personalstelle') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
        <span>
          <input type="checkbox" name="recruiting_send_hr_on_apply" value="1"<?= !empty($form['send_hr_on_apply']) ? ' checked' : '' ?>>
          <?= SettingsUiText::e('Bei neuer Bewerbung über die Website die Personalstelle benachrichtigen') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-mail';
        $helpFieldName = 'recruiting_send_hr_on_apply';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Empfänger (leer = Firmen-E-Mail)') ?></span>
        <input type="email" name="recruiting_notify_hr_email" value="<?= View::escape((string) ($form['notify_hr_email'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('personal@beispiel.de') ?>" autocomplete="off">
        <?php if ($effective !== '') : ?>
          <span class="dg-field-hint">Aktuell genutzt: <?= View::escape($effective) ?></span>
        <?php else : ?>
          <span class="dg-field-hint"><?= SettingsUiText::e('Noch keine Firmen-E-Mail unter Grundlagen → Firmendaten hinterlegt.') ?></span>
        <?php endif; ?>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-mail';
        $helpFieldName = 'recruiting_notify_hr_email';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Bewerber') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
        <span>
          <input type="checkbox" name="recruiting_send_applicant_confirmation" value="1"<?= !empty($form['send_applicant_confirmation']) ? ' checked' : '' ?>>
          <?= SettingsUiText::e('Eingangsbestätigung nach Bewerbung über die Website') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-mail';
        $helpFieldName = 'recruiting_send_applicant_confirmation';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
        <span>
          <input type="checkbox" name="recruiting_send_applicant_status" value="1"<?= !empty($form['send_applicant_status']) ? ' checked' : '' ?>>
          <?= SettingsUiText::e('Bei Statuswechsel Gespräch, Angebot, Zusage oder Absage informieren') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-mail';
        $helpFieldName = 'recruiting_send_applicant_status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <p class="dg-muted">
      <?= SettingsUiText::e('Interne Schritte wie „In Prüfung“ und „Zurückgezogen“ lösen keine Bewerber-Mail aus.
      Der Versand erscheint im Ereignisprotokoll der Bewerbung.') ?>
    </p>
  </section>

  <div class="dg-form-actions">
    <button type="submit" class="dg-button dg-button--primary"><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
