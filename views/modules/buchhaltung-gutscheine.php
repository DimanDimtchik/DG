<?php
/**
 * Geschenkgutscheine — Stamm / Restwerte.
 *
 * @var list<array<string, mixed>> $giftVouchers
 * @var string|null $formError
 * @var array{code?: string, title?: string, face_value_gross?: string, valid_until?: string, notes?: string, contact_id?: string}|null $giftForm
 */
$giftVouchers = is_array($giftVouchers ?? null) ? $giftVouchers : [];
$giftForm = is_array($giftForm ?? null) ? $giftForm : [];
$formError = isset($formError) ? (string) $formError : '';
?>
<div class="dg-page">
  <header class="dg-page-header">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Gutscheine') ?></h1>
      <p class="dg-lead"><?= AccountingUiText::e('Geschenkgutscheine mit Code und Restwert. Auf Rechnungen (Einnahmen) unter den Positionen einlösen.') ?></p>
    </div>
    <p class="dg-form-actions">
      <a class="dg-button" href="/app?page=buchhaltung-belege"><?= AccountingUiText::e('Zu den Belegen') ?></a>
    </p>
  </header>

  <?php if ($formError !== '') : ?>
    <p class="dg-flash dg-flash--error" role="alert"><?= View::escape($formError) ?></p>
  <?php endif; ?>

  <section class="dg-form-section">
    <div class="dg-form-section__head">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Neuer Gutschein') ?></h2>
    </div>
    <form method="post" action="/app?page=buchhaltung-gutscheine" class="dg-form">
      <?= Csrf::field() ?>
      <input type="hidden" name="gift_voucher_create" value="1">
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= AccountingUiText::e('Code') ?></span>
          <input name="code" maxlength="64" value="<?= View::escape((string) ($giftForm['code'] ?? '')) ?>" placeholder="leer = automatisch (GS-…)">
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-gutscheine';
          $helpFieldTab = '';
          $helpFieldName = 'code';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Bezeichnung') ?></span>
          <input name="title" maxlength="191" value="<?= View::escape((string) ($giftForm['title'] ?? 'Geschenkgutschein')) ?>" required>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-gutscheine';
          $helpFieldTab = '';
          $helpFieldName = 'title';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Nennwert brutto €') ?></span>
          <input name="face_value_gross" inputmode="decimal" value="<?= View::escape((string) ($giftForm['face_value_gross'] ?? '')) ?>" placeholder="50,00" required>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-gutscheine';
          $helpFieldTab = '';
          $helpFieldName = 'face_value_gross';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Gültig bis') ?></span>
          <?= View::dateInputDe('valid_until', (string) ($giftForm['valid_until'] ?? '')) ?>
        </label>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Notiz') ?></span>
          <input name="notes" maxlength="500" value="<?= View::escape((string) ($giftForm['notes'] ?? '')) ?>">
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-gutscheine';
          $helpFieldTab = '';
          $helpFieldName = 'notes';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      </div>
      <p class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Gutschein anlegen') ?></button>
      </p>
    </form>
  </section>

  <section class="dg-form-section">
    <div class="dg-form-section__head">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Bestand') ?></h2>
    </div>
    <?php if ($giftVouchers === []) : ?>
      <p class="dg-muted"><?= AccountingUiText::e('Noch keine Gutscheine angelegt.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Code') ?></th>
              <th><?= AccountingUiText::e('Bezeichnung') ?></th>
              <th><?= AccountingUiText::e('Nennwert') ?></th>
              <th><?= AccountingUiText::e('Restwert') ?></th>
              <th><?= AccountingUiText::e('Status') ?></th>
              <th><?= AccountingUiText::e('Gültig bis') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($giftVouchers as $gv) : ?>
              <tr>
                <td><?= View::escape((string) ($gv['code'] ?? '')) ?></td>
                <td><?= View::escape((string) ($gv['title'] ?? '')) ?></td>
                <td><?= View::escape(number_format((float) ($gv['face_value_gross'] ?? 0), 2, ',', '.')) ?> €</td>
                <td><?= View::escape(number_format((float) ($gv['remaining_gross'] ?? 0), 2, ',', '.')) ?> €</td>
                <td><?= View::escape((string) ($gv['status'] ?? '')) ?></td>
                <td><?= View::escape(View::formatDateDeLabel((string) ($gv['valid_until'] ?? ''))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
