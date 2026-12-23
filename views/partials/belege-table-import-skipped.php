<?php
/**
 * Info-/Review-Liste übersprungener Tabellenzeilen (Grund sichtbar).
 *
 * @var list<array{
 *   line: int,
 *   category: string,
 *   skip_reason: string,
 *   can_force: bool,
 *   invoice_number: string|null,
 *   voucher_type: string|null,
 *   contact_name: string|null,
 *   voucher_date: string|null,
 *   gross_amount: float|null,
 *   currency: string|null,
 *   open_status: string|null,
 *   hints: list<string>
 * }> $voucherTableImportSkipped
 * @var bool $canEdit
 */
$skipRows = is_array($voucherTableImportSkipped ?? null) ? $voucherTableImportSkipped : [];
$canEdit = (bool) ($canEdit ?? false);
if ($skipRows === [] || !$canEdit) {
    return;
}

$categoryLabels = [
    'partial' => 'Teilzahlung',
    'excluded' => 'Nicht offen / Storno / Entwurf',
    'unknown_status' => 'Status unklar',
    'currency' => 'Fremdwährung',
    'document_type' => 'Belegart unklar',
    'user' => 'Manuell übersprungen',
    'other' => 'Übersprungen',
];

$anyForce = false;
foreach ($skipRows as $sr) {
    if (!empty($sr['can_force'])) {
        $anyForce = true;
        break;
    }
}
?>
<section class="dg-panel dg-mb-4 dg-stack" id="dg-belege-table-import-skipped">
  <h2 class="dg-subsection-title"><?= AccountingUiText::e('Übersprungene Zeilen') ?></h2>
  <p class="dg-muted">
    Diese Zeilen werden nicht übernommen — der Grund bleibt sichtbar.
    Teilzahlung, Storno, Entwurf-Status und Fremdwährung bleiben gesperrt;
    nur bei unklarer Belegart, unklarem Status oder manuell übersprungenen Zeilen
    kann optional doch ein Entwurf vorgesehen werden.
  </p>
  <?php if ($anyForce) : ?>
  <form class="dg-form" method="post" action="/app?page=buchhaltung-belege">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="crm_voucher_table_import_skipped" value="1">
  <?php endif; ?>
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= AccountingUiText::e('Zeile') ?></th>
            <th><?= AccountingUiText::e('Kategorie') ?></th>
            <th><?= AccountingUiText::e('Grund') ?></th>
            <th><?= AccountingUiText::e('Beleg') ?></th>
            <th><?= AccountingUiText::e('Kontakt') ?></th>
            <th><?= AccountingUiText::e('Hinweis') ?></th>
            <?php if ($anyForce) : ?>
              <th><?= AccountingUiText::e('Aktion') ?>
                <?php
                $helpFieldPage = 'buchhaltung-belege';
                $helpFieldTab = '';
                $helpFieldName = 'skip_row[][voucher_type]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              
                <?php
                $helpFieldPage = 'buchhaltung-belege';
                $helpFieldTab = '';
                $helpFieldName = 'skip_row[][action]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($skipRows as $sr) : ?>
            <?php
              $line = (int) ($sr['line'] ?? 0);
              $category = (string) ($sr['category'] ?? 'other');
              $catLabel = $categoryLabels[$category] ?? 'Übersprungen';
              $reason = trim((string) ($sr['skip_reason'] ?? 'Übersprungen'));
              $invoice = trim((string) ($sr['invoice_number'] ?? ''));
              $typeVal = (string) ($sr['voucher_type'] ?? '');
              $typeLabel = $typeVal === 'income'
                  ? 'AR'
                  : ($typeVal === 'expense' ? 'ER' : '—');
              $belegLabel = $invoice !== '' ? ($typeLabel . ' ' . $invoice) : $typeLabel;
              $currency = trim((string) ($sr['currency'] ?? ''));
              if ($currency !== '' && $currency !== 'EUR') {
                  $belegLabel .= ' · ' . $currency;
              }
              $hints = is_array($sr['hints'] ?? null) ? $sr['hints'] : [];
              $hintText = $hints !== [] ? implode(' ', array_map('strval', $hints)) : '—';
              $canForce = !empty($sr['can_force']);
            ?>
            <tr>
              <td><?= $line ?></td>
              <td><?= View::escape($catLabel) ?></td>
              <td><?= View::escape($reason) ?></td>
              <td><?= View::escape($belegLabel) ?></td>
              <td><?= View::escape((string) ($sr['contact_name'] ?? '—')) ?></td>
              <td><?= View::escape($hintText) ?></td>
              <?php if ($anyForce) : ?>
                <td>
                  <?php if ($canForce) : ?>
                    <?php if ($category === 'document_type') : ?>
                      <label class="dg-field">
                        <span class="dg-visually-hidden">Belegart Zeile <?= $line ?></span>
                        <select name="skip_row[<?= $line ?>][voucher_type]" class="dg-input dg-input--mid">
                          <option value=""><?= AccountingUiText::e('— Belegart —') ?></option>
                          <option value="expense"<?= $typeVal === 'expense' ? ' selected' : '' ?>><?= AccountingUiText::e('Eingangsrechnung') ?></option>
                          <option value="income"<?= $typeVal === 'income' ? ' selected' : '' ?>><?= AccountingUiText::e('Ausgangsrechnung') ?></option>
                        </select>
                      </label>
                    <?php endif; ?>
                    <label class="dg-field">
                      <span class="dg-visually-hidden">Aktion Zeile <?= $line ?></span>
                      <select name="skip_row[<?= $line ?>][action]">
                        <option value="keep"><?= AccountingUiText::e('Übersprungen belassen') ?></option>
                        <option value="force"><?= AccountingUiText::e('Doch als Entwurf') ?></option>
                      </select>
                    </label>
                  <?php else : ?>
                    <span class="dg-muted"><?= AccountingUiText::e('Nur Hinweis') ?></span>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php if ($anyForce) : ?>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Freigaben übernehmen') ?></button>
    </div>
  </form>
  <?php endif; ?>
</section>
