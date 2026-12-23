<?php
/**
 * Lohn L3b — Lohnarten-Stamm.
 *
 * @var list<array<string, mixed>> $payrollWageTypes
 * @var array<string, mixed>|null $payrollWageTypeEdit
 * @var bool $payrollWageCanEdit
 * @var array{type: string, message: string}|null $flash
 */
$rows = is_array($payrollWageTypes ?? null) ? $payrollWageTypes : [];
$edit = is_array($payrollWageTypeEdit ?? null) ? $payrollWageTypeEdit : null;
$editId = (int) ($edit['id'] ?? 0);
$canEditWage = !empty($payrollWageCanEdit);
$categories = PayrollWageTypeRepository::categoryLabels();
$units = PayrollWageTypeRepository::unitLabels();
$isSystem = $edit !== null && (int) ($edit['is_system'] ?? 0) === 1;
?>
<div class="dg-wrap dg-lohn-lohnarten">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Lohnarten') ?></h1>
      <p class="dg-lead"><?= HrUiText::e('Standardkatalog (ohne Bau/Gastro). Kontenvorschläge sind Hinweise — keine automatische Buchung.') ?></p>
    </div>
    <div class="dg-toolbar">
      <?php if (RoleResolver::isAdmin($user ?? AuthService::user())) : ?>
        <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('lohn')) ?>"><?= HrUiText::e('AG-Stammdaten') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($canEditWage) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= $editId > 0 ? HrUiText::e('Lohnart bearbeiten') : HrUiText::e('Neue Lohnart') ?></h2>
      <form method="post" action="/app?page=lohn-lohnarten" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="wage_type_action" value="save">
        <?php if ($editId > 0) : ?>
          <input type="hidden" name="id" value="<?= $editId ?>">
        <?php endif; ?>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= HrUiText::e('Code') ?></span>
            <input type="text" name="code" maxlength="32" required
                   value="<?= View::escape((string) ($edit['code'] ?? '')) ?>"
                   placeholder="<?= HrUiText::e('z. B. CUSTOM_ALLOWANCE') ?>"
                   <?= $isSystem ? ' readonly' : '' ?>>
            <?php if ($isSystem) : ?>
              <small class="dg-field-hint"><?= HrUiText::e('System-Code nicht änderbar.') ?></small>
            <?php endif; ?>
          </label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'code';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= HrUiText::e('Bezeichnung') ?></span>
            <input type="text" name="label" maxlength="120" required
                   value="<?= View::escape((string) ($edit['label'] ?? '')) ?>">
          </label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'label';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= HrUiText::e('Kategorie') ?></span>
            <select name="category">
              <?php foreach ($categories as $ck => $cl) : ?>
                <option value="<?= View::escape($ck) ?>"<?= (($edit['category'] ?? '') === $ck) ? ' selected' : '' ?>><?= View::escape($cl) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'category';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= HrUiText::e('Einheit') ?></span>
            <select name="unit">
              <?php foreach ($units as $uk => $ul) : ?>
                <option value="<?= View::escape($uk) ?>"<?= (($edit['unit'] ?? 'amount') === $uk) ? ' selected' : '' ?>><?= View::escape($ul) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'unit';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= HrUiText::e('Richtung') ?></span>
            <select name="direction">
              <option value="earning"<?= (($edit['direction'] ?? 'earning') === 'earning') ? ' selected' : '' ?>><?= HrUiText::e('Bezug (earning)') ?></option>
              <option value="deduction"<?= (($edit['direction'] ?? '') === 'deduction') ? ' selected' : '' ?>><?= HrUiText::e('Abzug') ?></option>
            </select>
          </label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'direction';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= HrUiText::e('Sortierung') ?></span>
            <input type="number" name="sort_order" value="<?= (int) ($edit['sort_order'] ?? 100) ?>">
          </label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'sort_order';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <label class="dg-field dg-field--checkbox"><span><input type="checkbox" name="taxable" value="1"<?= ($edit === null || !empty($edit['taxable'])) ? ' checked' : '' ?>> <?= HrUiText::e('Steuerpflichtig (LSt)') ?></span></label>
        <?php
        $helpFieldPage = 'lohn-lohnarten';
        $helpFieldTab = '';
        $helpFieldName = 'taxable';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox"><span><input type="checkbox" name="subject_to_sv" value="1"<?= ($edit === null || !empty($edit['subject_to_sv'])) ? ' checked' : '' ?>> <?= HrUiText::e('SV-pflichtig') ?></span></label>
        <?php
        $helpFieldPage = 'lohn-lohnarten';
        $helpFieldTab = '';
        $helpFieldName = 'subject_to_sv';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox"><span><input type="checkbox" name="flat_tax_possible" value="1"<?= !empty($edit['flat_tax_possible']) ? ' checked' : '' ?>> <?= HrUiText::e('Pauschalversteuerung möglich') ?></span></label>
        <?php
        $helpFieldPage = 'lohn-lohnarten';
        $helpFieldTab = '';
        $helpFieldName = 'flat_tax_possible';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox"><span><input type="checkbox" name="increases_net" value="1"<?= ($edit === null || !isset($edit['increases_net']) || !empty($edit['increases_net'])) ? ' checked' : '' ?>> <?= HrUiText::e('Erhöht Netto') ?></span></label>
        <?php
        $helpFieldPage = 'lohn-lohnarten';
        $helpFieldTab = '';
        $helpFieldName = 'increases_net';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox"><span><input type="checkbox" name="is_active" value="1"<?= ($edit === null || !empty($edit['is_active'])) ? ' checked' : '' ?>> <?= HrUiText::e('Aktiv') ?></span></label>
        <?php
        $helpFieldPage = 'lohn-lohnarten';
        $helpFieldTab = '';
        $helpFieldName = 'is_active';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-form-grid">
          <label class="dg-field"><span><?= HrUiText::e('SKR03 Aufwand (Hint)') ?></span><input type="text" name="skr03_expense_hint" maxlength="16" value="<?= View::escape((string) ($edit['skr03_expense_hint'] ?? '')) ?>"></label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'skr03_expense_hint';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field"><span><?= HrUiText::e('SKR04 Aufwand (Hint)') ?></span><input type="text" name="skr04_expense_hint" maxlength="16" value="<?= View::escape((string) ($edit['skr04_expense_hint'] ?? '')) ?>"></label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'skr04_expense_hint';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field"><span><?= HrUiText::e('SKR03 Verbindlichkeit') ?></span><input type="text" name="skr03_liability_hint" maxlength="16" value="<?= View::escape((string) ($edit['skr03_liability_hint'] ?? '')) ?>"></label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'skr03_liability_hint';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field"><span><?= HrUiText::e('SKR04 Verbindlichkeit') ?></span><input type="text" name="skr04_liability_hint" maxlength="16" value="<?= View::escape((string) ($edit['skr04_liability_hint'] ?? '')) ?>"></label>
          <?php
          $helpFieldPage = 'lohn-lohnarten';
          $helpFieldTab = '';
          $helpFieldName = 'skr04_liability_hint';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <label class="dg-field dg-field--wide">
          <span><?= HrUiText::e('Notiz') ?></span>
          <textarea name="notes" rows="2"><?= View::escape((string) ($edit['notes'] ?? '')) ?></textarea>
        </label>
        <?php
        $helpFieldPage = 'lohn-lohnarten';
        $helpFieldTab = '';
        $helpFieldName = 'notes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= $editId > 0 ? HrUiText::e('Speichern') : HrUiText::e('Anlegen') ?></button>
          <?php if ($editId > 0) : ?>
            <a class="dg-button" href="/app?page=lohn-lohnarten"><?= HrUiText::e('Abbrechen') ?></a>
          <?php endif; ?>
        </div>
      </form>
    </section>
  <?php else : ?>
    <p class="dg-field-hint">Nur Lesen — zum Bearbeiten Modul „Lohn &amp; Gehalt“ (partial/full) oder Admin.</p>
  <?php endif; ?>

  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= HrUiText::e('Katalog') ?></h2>
    <?php if ($rows === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Lohnarten — Migration 125 / Seed prüfen.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Code') ?></th>
              <th><?= HrUiText::e('Bezeichnung') ?></th>
              <th><?= HrUiText::e('Kategorie') ?></th>
              <th><?= HrUiText::e('LSt') ?></th>
              <th><?= HrUiText::e('SV') ?></th>
              <th><?= HrUiText::e('Status') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row) : ?>
              <tr>
                <td><code><?= View::escape((string) ($row['code'] ?? '')) ?></code><?= !empty($row['is_system']) ? ' · System' : '' ?></td>
                <td><?= View::escape((string) ($row['label'] ?? '')) ?></td>
                <td><?= View::escape($categories[(string) ($row['category'] ?? '')] ?? (string) ($row['category'] ?? '')) ?></td>
                <td><?= !empty($row['taxable']) ? 'ja' : 'nein' ?></td>
                <td><?= !empty($row['subject_to_sv']) ? 'ja' : 'nein' ?></td>
                <td><?= !empty($row['is_active']) ? 'aktiv' : 'inaktiv' ?></td>
                <td class="dg-table__actions">
                  <?php if ($canEditWage) : ?>
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="/app?page=lohn-lohnarten&amp;edit=<?= (int) ($row['id'] ?? 0) ?>"><?= HrUiText::e('Bearbeiten') ?></a>
                      <?php if (!empty($row['is_active'])) : ?>
                        <form method="post" action="/app?page=lohn-lohnarten" onsubmit="return confirm('Deaktivieren bzw. löschen?');">
                          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                          <input type="hidden" name="wage_type_action" value="deactivate">
                          <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
                          <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Deaktivieren') ?></button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
