<?php
/**
 * @var array<string, mixed> $recruitingPrivacyForm
 * @var bool $dbConnected
 */
$form = is_array($recruitingPrivacyForm ?? null) ? $recruitingPrivacyForm : RecruitingPrivacySettings::forForm();
$dbConnected = (bool) ($dbConnected ?? Database::isConfigured());
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('recruiting-privacy')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="recruiting_privacy_save" value="1">

  <div class="dg-panel dg-panel--notice">
    <p>
      <?= SettingsUiText::e('Speicherdauer nach Absage und Texte auf der öffentlichen Bewerbungsseite.
      Checkliste für DSB/Anwalt: Dokumentation im Projektordner unter Recruiting-DSGVO.') ?>
    </p>
    <p><strong><?= SettingsUiText::e('Status:') ?></strong> <?= View::escape((string) ($form['status_label'] ?? '')) ?>
      <?php if (!empty($form['dsb_signed_off_at'])) : ?>
        (<?= View::escape(View::formatDateTimeLabel((string) $form['dsb_signed_off_at'])) ?>)
      <?php endif; ?>
    </p>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden — Einstellungen können trotzdem gespeichert werden.') ?></div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Löschfrist nach Absage') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Monate bis zur automatischen Löschung') ?></span>
        <input type="number" name="recruiting_retention_months" min="1" max="24" required
               value="<?= (int) ($form['retention_months'] ?? 6) ?>">
        <span class="dg-field-hint"><?= SettingsUiText::e('Standard 6 · erlaubt 1–24. Gilt für neue Absagen/Zurückziehungen, wenn kein eigenes Datum gesetzt ist.') ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-privacy';
        $helpFieldName = 'recruiting_retention_months';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Öffentliche Bewerbungsseite') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Hinweis Speicherdauer (leer = Standardtext)') ?></span>
        <textarea name="recruiting_public_retention_hint" rows="4" maxlength="2000"><?= View::escape((string) ($form['public_retention_hint'] ?? '')) ?></textarea>
        <span class="dg-field-hint">Standard: <?= View::escape((string) ($form['default_retention_hint'] ?? '')) ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-privacy';
        $helpFieldName = 'recruiting_public_retention_hint';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Text der Pflicht-Checkbox (leer = Standard)') ?></span>
        <textarea name="recruiting_public_consent_label" rows="3" maxlength="500"><?= View::escape((string) ($form['public_consent_label'] ?? '')) ?></textarea>
        <span class="dg-field-hint">Standard: <?= View::escape((string) ($form['default_consent_label'] ?? '')) ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-privacy';
        $helpFieldName = 'recruiting_public_consent_label';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
  </section>

  <section class="dg-form-section">
    <h2 class="dg-subsection-title"><?= SettingsUiText::e('Freigabe DSB / Anwalt') ?></h2>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--checkbox dg-field--wide">
        <span>
          <input type="checkbox" name="recruiting_dsb_signed_off" value="1"<?= !empty($form['dsb_signed_off']) ? ' checked' : '' ?>>
          <?= SettingsUiText::e('Fristen und Texte wurden mit DSB bzw. Anwalt abgestimmt') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-privacy';
        $helpFieldName = 'recruiting_dsb_signed_off';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Interne Notiz (optional)') ?></span>
        <textarea name="recruiting_dsb_note" rows="3" maxlength="2000"><?= View::escape((string) ($form['dsb_note'] ?? '')) ?></textarea>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'recruiting-privacy';
        $helpFieldName = 'recruiting_dsb_note';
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
