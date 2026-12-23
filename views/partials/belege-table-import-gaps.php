<?php
/**
 * Prüfliste Pflichtlücken (Belegnummer / Datum / Betrag / Belegart) — Tabellenimport.
 *
 * @var list<array{
 *   line: int,
 *   gaps: list<string>,
 *   invoice_number: string|null,
 *   voucher_date: string|null,
 *   gross_amount: float|null,
 *   voucher_type: string|null,
 *   contact_name: string|null,
 *   import_candidate: bool
 * }> $voucherTableImportGaps
 * @var bool $canEdit
 */
$gapRows = is_array($voucherTableImportGaps ?? null) ? $voucherTableImportGaps : [];
$canEdit = (bool) ($canEdit ?? false);
if ($gapRows === [] || !$canEdit) {
    return;
}

$gapLabels = [
    'invoice_number' => 'Belegnummer',
    'voucher_date' => 'Datum',
    'gross_amount' => 'Betrag',
    'document_type' => 'Belegart',
];
?>
<section class="dg-panel dg-panel--warning dg-mb-4 dg-stack" id="dg-belege-table-import-gaps">
  <h2 class="dg-subsection-title"><?= AccountingUiText::e('Pflichtfelder nachtragen') ?></h2>
  <p class="dg-muted">
    In diesen Zeilen fehlen Belegnummer, Datum, Betrag oder Belegart.
    Werte nachtragen und speichern — oder die Zeile überspringen. Noch keine Entwürfe.
  </p>
  <form class="dg-form" method="post" action="/app?page=buchhaltung-belege">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_voucher_table_import_gaps" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= AccountingUiText::e('Zeile') ?></th>
            <th><?= AccountingUiText::e('Fehlt') ?></th>
            <th><?= AccountingUiText::e('Belegnummer') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'gap_row[][invoice_number]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
            <th><?= AccountingUiText::e('Datum') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'gap_row[][voucher_date]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
            <th><?= AccountingUiText::e('Betrag') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'gap_row[][gross_amount]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
            <th><?= AccountingUiText::e('Belegart') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'gap_row[][voucher_type]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
            <th><?= AccountingUiText::e('Kontakt') ?></th>
            <th><?= AccountingUiText::e('Aktion') ?>
              <?php
              $helpFieldPage = 'buchhaltung-belege';
              $helpFieldTab = '';
              $helpFieldName = 'gap_row[][action]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($gapRows as $gr) : ?>
            <?php
              $line = (int) ($gr['line'] ?? 0);
              $gaps = is_array($gr['gaps'] ?? null) ? $gr['gaps'] : [];
              $missing = [];
              foreach ($gaps as $g) {
                  if (isset($gapLabels[$g])) {
                      $missing[] = $gapLabels[$g];
                  }
              }
              $needInvoice = in_array('invoice_number', $gaps, true);
              $needDate = in_array('voucher_date', $gaps, true);
              $needGross = in_array('gross_amount', $gaps, true);
              $needType = in_array('document_type', $gaps, true);
              $invoiceVal = (string) ($gr['invoice_number'] ?? '');
              $dateVal = (string) ($gr['voucher_date'] ?? '');
              $grossVal = $gr['gross_amount'] !== null && $gr['gross_amount'] !== ''
                  ? number_format((float) $gr['gross_amount'], 2, ',', '')
                  : '';
              $typeVal = (string) ($gr['voucher_type'] ?? '');
            ?>
            <tr>
              <td><?= $line ?></td>
              <td><?= View::escape(implode(', ', $missing)) ?></td>
              <td>
                <?php if ($needInvoice) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Belegnummer Zeile <?= $line ?></span>
                    <input
                      type="text"
                      name="gap_row[<?= $line ?>][invoice_number]"
                      value="<?= View::escape($invoiceVal) ?>"
                      class="dg-input dg-input--mid"
                      autocomplete="off"
                    >
                  </label>
                <?php else : ?>
                  <?= $invoiceVal !== '' ? View::escape($invoiceVal) : '—' ?>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($needDate) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Datum Zeile <?= $line ?></span>
                    <input
                      type="text"
                      name="gap_row[<?= $line ?>][voucher_date]"
                      value="<?= View::escape(DateDisplay::inputValue($dateVal)) ?>"
                      class="dg-input dg-input--mid dg-date-de"
                      placeholder="TT.MM.JJJJ"
                      autocomplete="off"
                    >
                  </label>
                <?php else : ?>
                  <?= View::escape(View::formatDateDeLabel($dateVal)) ?>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($needGross) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Betrag Zeile <?= $line ?></span>
                    <input
                      type="text"
                      name="gap_row[<?= $line ?>][gross_amount]"
                      value="<?= View::escape($grossVal) ?>"
                      class="dg-input dg-input--sm"
                      placeholder="0,00"
                      autocomplete="off"
                    >
                  </label>
                <?php else : ?>
                  <?= $grossVal !== '' ? View::escape($grossVal) : '—' ?>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($needType) : ?>
                  <label class="dg-field">
                    <span class="dg-visually-hidden">Belegart Zeile <?= $line ?></span>
                    <select name="gap_row[<?= $line ?>][voucher_type]">
                      <option value=""><?= AccountingUiText::e('— bitte wählen —') ?></option>
                      <option value="income"<?= $typeVal === 'income' ? ' selected' : '' ?>><?= AccountingUiText::e('Ausgangsrechnung') ?></option>
                      <option value="expense"<?= $typeVal === 'expense' ? ' selected' : '' ?>><?= AccountingUiText::e('Eingangsrechnung') ?></option>
                    </select>
                  </label>
                <?php else : ?>
                  <?php
                    if ($typeVal === 'income') {
                        echo 'Ausgangsrechnung';
                    } elseif ($typeVal === 'expense') {
                        echo 'Eingangsrechnung';
                    } else {
                        echo '—';
                    }
                  ?>
                <?php endif; ?>
              </td>
              <td><?= View::escape((string) ($gr['contact_name'] ?? '—')) ?></td>
              <td>
                <label class="dg-field">
                  <span class="dg-visually-hidden">Aktion Zeile <?= $line ?></span>
                  <select name="gap_row[<?= $line ?>][action]">
                    <option value=""><?= AccountingUiText::e('— bitte wählen —') ?></option>
                    <option value="save"><?= AccountingUiText::e('Korrektur speichern') ?></option>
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
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Pflichtfelder übernehmen') ?></button>
    </div>
  </form>
</section>
