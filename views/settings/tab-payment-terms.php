<?php
/**
 * @var array{payment_term_tiers: list<array{days: int, adjustment_percent: float, label: string}>, dunning: array<string, mixed>} $accountingPaymentSettings
 * @var bool $dbConnected
 */
$settings = $accountingPaymentSettings ?? AccountingPaymentSettings::forForm();
$tiers = is_array($settings['payment_term_tiers'] ?? null) ? $settings['payment_term_tiers'] : [];
$dunning = is_array($settings['dunning'] ?? null) ? $settings['dunning'] : AccountingPaymentSettings::defaults()['dunning'];
$dunningLevels = is_array($dunning['levels'] ?? null) ? $dunning['levels'] : [];
$fmt = static fn (float $v): string => number_format($v, 2, '.', '');
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('payment-terms')) ?>" id="dg-payment-terms-settings-form">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Skonto-Stufen mit Zeitvorgaben') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Negative Prozentwerte = Skonto (Rabatt). Positive Werte = Verzugszinsen/Zuschlag bei späterer Zahlung.
      Standard: 7 Tage 3 % Skonto, 30 Tage netto, 90 Tage 1,5 % Verzug.') ?>
    </p>

    <div class="dg-table-wrap">
      <table class="dg-table" id="dg-payment-term-tiers-table">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Tage ab Rechnungsdatum') ?></th>
            <th><?= SettingsUiText::e('Änderung %') ?></th>
            <th><?= SettingsUiText::e('Bezeichnung') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody id="dg-payment-term-tiers-body">
          <?php foreach ($tiers as $index => $tier) : ?>
            <tr class="dg-payment-term-tier-row">
              <td>
                <input type="number" name="payment_term_tiers[<?= (int) $index ?>][days]" min="1" max="365" step="1"
                       value="<?= (int) ($tier['days'] ?? 1) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'payment_term_tiers[][days]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <input type="text" name="payment_term_tiers[<?= (int) $index ?>][adjustment_percent]" inputmode="decimal"
                       value="<?= View::escape($fmt((float) ($tier['adjustment_percent'] ?? 0))) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'payment_term_tiers[][adjustment_percent]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <input type="text" name="payment_term_tiers[<?= (int) $index ?>][label]" maxlength="80"
                       value="<?= View::escape((string) ($tier['label'] ?? '')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'payment_term_tiers[][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <button type="button" class="dg-button dg-button--ghost dg-payment-term-tier-remove" aria-label="<?= SettingsUiText::e('Stufe entfernen') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>×</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="dg-form-actions">
      <button type="button" class="dg-button dg-button--small" id="dg-payment-term-tier-add"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Stufe hinzufügen') ?></button>
    </p>
  </section>

  <hr class="dg-form-divider">

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Automatischer Mahnversand') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Wenn aktiviert: Mahnungen werden') ?> <strong><?= SettingsUiText::e('automatisch einmal täglich') ?></strong> <?= SettingsUiText::e('beim ersten Seitenaufruf versendet
      (CRM oder öffentliche Website — gleiches Prinzip wie Tages-Backup, kein KAS-Cron nötig).
      Optional zusätzlich per KAS-Cron:') ?> <code><?= SettingsUiText::e('cron.php?job=dunning-auto&token=…') ?></code><?= SettingsUiText::e('.
      Log:') ?> <code>storage/logs/dunning-auto.log</code><?= SettingsUiText::e('.
      Platzhalter:') ?> <code>{RECHNUNGSNR}</code>, <code>{BELEGDATUM}</code>, <code>{FAELLIG}</code>, <code>{OFFEN}</code>, <code>{MAHNGEBUEHR}</code>, <code>{FIRMA}</code>.
    </p>

    <div class="dg-form-section">
      <label class="dg-checkbox">
      <input type="checkbox" name="dunning_auto_send" value="1"<?= !empty($dunning['auto_send']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
      <span><?= SettingsUiText::e('Automatischen Mahnversand aktivieren') ?></span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'payment-terms';
      $helpFieldName = 'dunning_auto_send';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-section">
      <label class="dg-field dg-mt-3">
      <span><?= SettingsUiText::e('Mahngebühren-Konto (SKR)') ?></span>
      <input type="text" name="dunning_fee_account" maxlength="8" pattern="\d*"
             value="<?= View::escape((string) ($dunning['fee_account'] ?? '4970')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
      <small class="dg-field-hint"><?= SettingsUiText::e('z. B. 4970 Mahngebühren (SKR03)') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'payment-terms';
      $helpFieldName = 'dunning_fee_account';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-table-wrap dg-mt-4">
      <table class="dg-table" id="dg-dunning-levels-table">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Tage nach Fälligkeit') ?></th>
            <th><?= SettingsUiText::e('Stufe') ?></th>
            <th><?= SettingsUiText::e('Mahngebühr €') ?></th>
            <th><?= SettingsUiText::e('E-Mail Betreff') ?></th>
          </tr>
        </thead>
        <tbody id="dg-dunning-levels-body">
          <?php foreach ($dunningLevels as $index => $level) : ?>
            <tr class="dg-dunning-level-row">
              <td>
                <input type="number" name="dunning_levels[<?= (int) $index ?>][days_after_due]" min="0" max="365" step="1"
                       value="<?= (int) ($level['days_after_due'] ?? 0) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][days_after_due]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <input type="text" name="dunning_levels[<?= (int) $index ?>][label]" maxlength="120"
                       value="<?= View::escape((string) ($level['label'] ?? '')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <input type="text" name="dunning_levels[<?= (int) $index ?>][fee_amount]" inputmode="decimal"
                       value="<?= View::escape($fmt((float) ($level['fee_amount'] ?? 0))) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][fee_amount]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <input type="text" name="dunning_levels[<?= (int) $index ?>][subject]" maxlength="255"
                       value="<?= View::escape((string) ($level['subject'] ?? '')) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][subject]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
            </tr>
            <tr class="dg-dunning-level-intro-row">
              <td colspan="4">
                <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
                  <span><?= SettingsUiText::e('E-Mail-Text') ?></span>
                  <textarea name="dunning_levels[<?= (int) $index ?>][intro]" rows="4"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($level['intro'] ?? '')) ?></textarea>
                  </label>
                  <?php
                  $helpFieldPage = 'einstellungen';
                  $helpFieldTab = 'payment-terms';
                  $helpFieldName = 'dunning_levels[][intro]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="dg-form-actions">
      <button type="button" class="dg-button dg-button--small" id="dg-dunning-level-add"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Mahnstufe hinzufügen') ?></button>
    </p>
  </section>

  <p class="dg-form-actions">
    <button type="submit" name="accounting_payment_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>
      <?= SettingsUiText::e('Zahlungsbedingungen speichern') ?>
    </button>
  </p>
</form>

<template id="dg-payment-term-tier-template">
  <tr class="dg-payment-term-tier-row">
    <td><input type="number" name="payment_term_tiers[__INDEX__][days]" min="1" max="365" step="1" value="30">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'payment_term_tiers[][days]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
    <td><input type="text" name="payment_term_tiers[__INDEX__][adjustment_percent]" inputmode="decimal" value="0">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'payment_term_tiers[][adjustment_percent]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
    <td><input type="text" name="payment_term_tiers[__INDEX__][label]" maxlength="80" value="Netto">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'payment_term_tiers[][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
    <td><button type="button" class="dg-button dg-button--ghost dg-payment-term-tier-remove" aria-label="<?= SettingsUiText::e('Stufe entfernen') ?>">×</button></td>
  </tr>
</template>

<template id="dg-dunning-level-template">
  <tr class="dg-dunning-level-row">
    <td><input type="number" name="dunning_levels[__INDEX__][days_after_due]" min="0" max="365" step="1" value="14">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][days_after_due]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
    <td><input type="text" name="dunning_levels[__INDEX__][label]" maxlength="120" value="Mahnung">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
    <td><input type="text" name="dunning_levels[__INDEX__][fee_amount]" inputmode="decimal" value="0.00">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][fee_amount]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
    <td><input type="text" name="dunning_levels[__INDEX__][subject]" maxlength="255" value="">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'payment-terms';
  $helpFieldName = 'dunning_levels[][subject]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?></td>
  </tr>
  <tr class="dg-dunning-level-intro-row">
    <td colspan="4">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('E-Mail-Text') ?></span>
        <textarea name="dunning_levels[__INDEX__][intro]" rows="4"></textarea>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'payment-terms';
        $helpFieldName = 'dunning_levels[][intro]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </td>
  </tr>
</template>

<script>
<?= SettingsUiText::e('(function () {
  \'use strict\';
  var tierBody = document.getElementById(\'dg-payment-term-tiers-body\');
  var tierTemplate = document.getElementById(\'dg-payment-term-tier-template\');
  var tierAdd = document.getElementById(\'dg-payment-term-tier-add\');
  var dunningBody = document.getElementById(\'dg-dunning-levels-body\');
  var dunningTemplate = document.getElementById(\'dg-dunning-level-template\');
  var dunningAdd = document.getElementById(\'dg-dunning-level-add\');

  function reindexRows(body, rowClass) {
    if (!body) return;
    var index = 0;
    body.querySelectorAll(\'.\' + rowClass).forEach(function (row) {
      row.querySelectorAll(\'[name]\').forEach(function (field) {
        field.name = field.name.replace(/\\[\\d+\\]/, \'[\' + index + \']\');
      });
      if (rowClass === \'dg-dunning-level-row\') {
        var intro = row.nextElementSibling;
        if (intro && intro.classList.contains(\'dg-dunning-level-intro-row\')) {
          intro.querySelectorAll(\'[name]\').forEach(function (field) {
            field.name = field.name.replace(/\\[\\d+\\]/, \'[\' + index + \']\');
          });
        }
      }
      index++;
    });
  }

  if (tierAdd && tierBody && tierTemplate) {
    tierAdd.addEventListener(\'click\', function () {
      var index = tierBody.querySelectorAll(\'.dg-payment-term-tier-row\').length;
      var html = tierTemplate.innerHTML.replace(/__INDEX__/g, String(index));
      tierBody.insertAdjacentHTML(\'beforeend\', html);
    });
    tierBody.addEventListener(\'click\', function (event) {
      var btn = event.target.closest(\'.dg-payment-term-tier-remove\');
      if (!btn) return;
      var row = btn.closest(\'.dg-payment-term-tier-row\');
      if (row) row.remove();
      reindexRows(tierBody, \'dg-payment-term-tier-row\');
    });
  }

  if (dunningAdd && dunningBody && dunningTemplate) {
    dunningAdd.addEventListener(\'click\', function () {
      var index = dunningBody.querySelectorAll(\'.dg-dunning-level-row\').length;
      var html = dunningTemplate.innerHTML.replace(/__INDEX__/g, String(index));
      dunningBody.insertAdjacentHTML(\'beforeend\', html);
    });
  }
})();') ?>
</script>
