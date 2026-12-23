<?php
/**
 * Prüfliste Belegnummer-Konflikt (DB oder doppelt in Datei) — Tabellenimport.
 *
 * @var list<array{
 *   line: int,
 *   kind: 'db'|'file'|'both',
 *   invoice_number: string,
 *   voucher_type: string,
 *   duplicate_voucher_id: int|null,
 *   duplicate_file_lines: list<int>,
 *   contact_name: string|null,
 *   voucher_date: string|null,
 *   gross_amount: float|null
 * }> $voucherTableImportConflicts
 * @var bool $canEdit
 */
$conflictRows = is_array($voucherTableImportConflicts ?? null) ? $voucherTableImportConflicts : [];
$canEdit = (bool) ($canEdit ?? false);
if ($conflictRows === [] || !$canEdit) {
    return;
}

$kindLabels = [
    'db' => 'Bereits im CRM',
    'file' => 'Doppelt in Datei',
    'both' => 'CRM und Datei',
];
?>
<section class="dg-panel dg-panel--warning dg-mb-4 dg-stack" id="dg-belege-table-import-conflicts">
  <h2 class="dg-subsection-title"><?= AccountingUiText::e('Belegnummer prüfen') ?></h2>
  <p class="dg-muted">
    Diese Nummern gibt es schon im CRM oder mehrfach in der Datei.
    Nummer ändern, Zeile überspringen oder bewusst trotzdem einen neuen Entwurf vorsehen — kein stilles zweites Anlegen.
  </p>
  <form class="dg-form" method="post" action="/app?page=buchhaltung-belege">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_voucher_table_import_conflicts" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= AccountingUiText::e('Zeile') ?></th>
            <th><?= AccountingUiText::e('Konflikt') ?></th>
            <th><?= AccountingUiText::e('Belegart') ?></th>
            <th><?= AccountingUiText::e('Belegnummer') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'conflict_row[][invoice_number]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
            <th><?= AccountingUiText::e('Hinweis') ?></th>
            <th><?= AccountingUiText::e('Kontakt') ?></th>
            <th><?= AccountingUiText::e('Aktion') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'conflict_row[][action]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($conflictRows as $cr) : ?>
            <?php
              $line = (int) ($cr['line'] ?? 0);
              $kind = (string) ($cr['kind'] ?? 'file');
              $kindLabel = $kindLabels[$kind] ?? 'Konflikt';
              $invoiceVal = (string) ($cr['invoice_number'] ?? '');
              $typeVal = (string) ($cr['voucher_type'] ?? '');
              $typeLabel = $typeVal === 'income'
                  ? 'Ausgangsrechnung'
                  : ($typeVal === 'expense' ? 'Eingangsrechnung' : '—');
              $dupId = (int) ($cr['duplicate_voucher_id'] ?? 0);
              $fileLines = is_array($cr['duplicate_file_lines'] ?? null) ? $cr['duplicate_file_lines'] : [];
              $hintParts = [];
              if ($dupId > 0) {
                  $hintParts[] = 'vorhandener Beleg #' . $dupId;
              }
              if ($fileLines !== []) {
                  $hintParts[] = 'Dateizeilen ' . implode(', ', array_map('strval', $fileLines));
              }
              $hint = $hintParts !== [] ? implode(' · ', $hintParts) : '—';
            ?>
            <tr>
              <td><?= $line ?></td>
              <td><?= View::escape($kindLabel) ?></td>
              <td><?= View::escape($typeLabel) ?></td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Belegnummer Zeile <?= $line ?></span>
                  <input
                    type="text"
                    name="conflict_row[<?= $line ?>][invoice_number]"
                    value="<?= View::escape($invoiceVal) ?>"
                    class="dg-input dg-input--mid"
                    autocomplete="off"
                  >
                </label>
              </td>
              <td><?= View::escape($hint) ?></td>
              <td><?= View::escape((string) ($cr['contact_name'] ?? '—')) ?></td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Aktion Zeile <?= $line ?></span>
                  <select name="conflict_row[<?= $line ?>][action]">
                    <option value=""><?= AccountingUiText::e('— bitte wählen —') ?></option>
                    <option value="remap"><?= AccountingUiText::e('Nummer ändern') ?></option>
                    <option value="force"><?= AccountingUiText::e('Trotzdem neuen Entwurf') ?></option>
                    <option value="skip"><?= AccountingUiText::e('Zeile überspringen') ?></option>
                  </select>
                </label>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Nummernentscheidungen übernehmen') ?></button>
    </div>
  </form>
</section>
