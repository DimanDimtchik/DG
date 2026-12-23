<?php
/**
 * @var array<string, mixed> $xingRecruitingForm
 * @var bool $dbConnected
 */
$form = is_array($xingRecruitingForm ?? null) ? $xingRecruitingForm : XingRecruitingSettings::forForm();
$dbConnected = (bool) ($dbConnected ?? Database::isConfigured());
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('xing-recruiting')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="xing_recruiting_save" value="1">

  <div class="dg-panel dg-panel--notice">
    <p>
      <?= SettingsUiText::e('Xing E-Recruiting veröffentlicht Stellenanzeigen auf Xing Jobs.') ?>
      <strong><?= SettingsUiText::e('Voraussetzung:') ?></strong> <?= SettingsUiText::e('gültiger Kunden-Jobvertrag (organization_id und order_id von Xing)
      sowie eine freigegebene Developer-App mit Recht') ?> <code>vendor_jobs</code>.
    </p>
    <p class="dg-muted">
      <?= SettingsUiText::e('Kontakt Xing: e-recruiting-api@xing.com · Doku:') ?>
      <a href="https://dev.xing.com/partners/job_integration/api_docs" target="_blank" rel="noopener">dev.xing.com</a>
    </p>
    <p><strong><?= SettingsUiText::e('Status:') ?></strong> <?= View::escape((string) ($form['status_label'] ?? '')) ?></p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden — Einstellungen können trotzdem gespeichert werden.') ?></div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Schalter') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span class="dg-checkbox">
          <input type="checkbox" name="xing_enabled" value="1"<?= !empty($form['enabled']) ? ' checked' : '' ?>>
          <span><?= SettingsUiText::e('Xing-Export aktivieren') ?></span>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_enabled';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span class="dg-checkbox">
          <input type="checkbox" name="xing_use_test_contract" value="1"<?= !empty($form['use_test_contract']) ? ' checked' : '' ?>>
          <span><?= SettingsUiText::e('Xing-Test-IDs nutzen (nur Entwicklung, Postings max. 1 Tag)') ?></span>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_use_test_contract';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span class="dg-checkbox">
          <input type="checkbox" name="xing_auto_activate" value="1"<?= !empty($form['auto_activate']) ? ' checked' : '' ?>>
          <span><?= SettingsUiText::e('Nach Anlegen sofort auf Xing aktivieren') ?></span>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_auto_activate';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span class="dg-checkbox">
          <input type="checkbox" name="xing_auto_publish_queued" value="1"<?= !empty($form['auto_publish_queued']) ? ' checked' : '' ?>>
          <span><?= SettingsUiText::e('Vorgemerkte Stellen beim Speichern automatisch an Xing senden') ?></span>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_auto_publish_queued';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Jobvertrag') ?></h2>
    <p class="dg-muted"><?= SettingsUiText::e('Ohne Vertrag blockiert das CRM den API-Publish. Test-IDs nur mit gesetztem Haken oben.') ?></p>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span>organization_id</span>
        <input type="text" name="xing_organization_id" value="<?= View::escape((string) ($form['organization_id'] ?? '')) ?>" maxlength="32" inputmode="numeric"<?= !empty($form['use_test_contract']) ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_organization_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span>order_id</span>
        <input type="text" name="xing_order_id" value="<?= View::escape((string) ($form['order_id'] ?? '')) ?>" maxlength="32" inputmode="numeric"<?= !empty($form['use_test_contract']) ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_order_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Wirksam') ?></span>
        <p class="dg-muted">
          Org <?= View::escape((string) ($form['effective_organization_id'] ?? '—')) ?>
          · Order <?= View::escape((string) ($form['effective_order_id'] ?? '—')) ?>
        </p>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('OAuth (App + Benutzer)') ?></h2>
    <p class="dg-muted"><?= SettingsUiText::e('Consumer Key/Secret aus dem Xing Developer Portal; Access Token nach Benutzer-Freigabe (OAuth 1.0a).') ?></p>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Consumer Key') ?></span>
        <input type="text" name="xing_consumer_key" value="<?= View::escape((string) ($form['consumer_key'] ?? '')) ?>" maxlength="255" autocomplete="off">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_consumer_key';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span>Consumer Secret<?= !empty($form['consumer_secret_set']) ? ' (gesetzt — leer lassen zum Behalten)' : '' ?></span>
        <input type="password" name="xing_consumer_secret" value="" maxlength="255" autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_consumer_secret';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span>Access Token<?= !empty($form['access_token_set']) ? ' (gesetzt — leer lassen zum Behalten)' : '' ?></span>
        <input type="password" name="xing_access_token" value="" maxlength="255" autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_access_token';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span>Access Token Secret<?= !empty($form['access_token_secret_set']) ? ' (gesetzt — leer lassen zum Behalten)' : '' ?></span>
        <input type="password" name="xing_access_token_secret" value="" maxlength="255" autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_access_token_secret';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Anzeige auf Xing') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Firmenname (optional)') ?></span>
        <input type="text" name="xing_company_name" value="<?= View::escape((string) ($form['company_name'] ?? '')) ?>" maxlength="255" placeholder="<?= SettingsUiText::e('sonst Firmendaten aus Einstellungen') ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_company_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Xing-Unternehmensprofil-URL (optional)') ?></span>
        <input type="url" name="xing_company_profile_url" value="<?= View::escape((string) ($form['company_profile_url'] ?? '')) ?>" maxlength="500" placeholder="<?= SettingsUiText::e('https://www.xing.com/pages/…') ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'xing-recruiting';
        $helpFieldName = 'xing_company_profile_url';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <div class="dg-form-actions">
    <button type="submit" class="dg-button dg-button--primary"><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
