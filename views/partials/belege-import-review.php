<?php
/**
 * Review-Liste Import-Entwürfe mit Lücken (Kontakt / Betrag / Datum / Datei).
 *
 * @var array{
 *   items?: list<array<string, mixed>>,
 *   total?: int,
 *   gap_filter?: string,
 *   gap_counts?: array{any?: int, contact?: int, amount?: int, date?: int, file?: int}
 * }|null $voucherImportReview
 * @var bool $dbConnected
 * @var bool $isDienstleistungenFocus
 */
$review = is_array($voucherImportReview ?? null) ? $voucherImportReview : null;
if ($review === null) {
    return;
}
if (!empty($isDienstleistungenFocus)) {
    return;
}
if (empty($dbConnected)) {
    return;
}

$items = is_array($review['items'] ?? null) ? $review['items'] : [];
$total = (int) ($review['total'] ?? count($items));
$gapFilter = VoucherImportReviewService::sanitizeGapFilter((string) ($review['gap_filter'] ?? VoucherImportReviewService::GAP_ANY));
$gapCounts = is_array($review['gap_counts'] ?? null) ? $review['gap_counts'] : [];
$anyCount = (int) ($gapCounts['any'] ?? $total);
$filterOptions = VoucherImportReviewService::gapFilterOptions();

if ($anyCount <= 0 && $items === [] && $gapFilter === VoucherImportReviewService::GAP_ANY) {
    return;
}
?>
<section class="dg-panel dg-mb-4 dg-stack" id="dg-belege-import-review">
  <h2 class="dg-subsection-title"><?= View::escape(VoucherDraftImportService::userPhraseReviewDrafts()) ?></h2>
  <p class="dg-muted">
    Entwürfe aus dem Beleg-Import (CRM oder Installation). Fehlende Angaben ergänzen — ohne automatische Buchung.
  </p>

  <form class="dg-form" method="get" action="/app" id="dg-belege-import-review-filter">
    <input type="hidden" name="page" value="buchhaltung-belege">
    <div class="dg-form-grid dg-form-grid--compact">
      <label class="dg-field">
        <span>Lücken-Filter</span>
        <select name="<?= View::escape(VoucherImportReviewService::FILTER_PARAM) ?>">
          <?php foreach ($filterOptions as $opt) : ?>
            <?php
              $value = (string) ($opt['value'] ?? '');
              $countKey = $value === VoucherImportReviewService::GAP_ANY ? 'any' : $value;
              $count = (int) ($gapCounts[$countKey] ?? 0);
            ?>
            <option value="<?= View::escape($value) ?>"<?= $gapFilter === $value ? ' selected' : '' ?>>
              <?= View::escape((string) ($opt['label'] ?? '')) ?> (<?= $count ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary">Filtern</button>
        <?php if ($gapFilter !== VoucherImportReviewService::GAP_ANY) : ?>
          <a class="dg-button" href="/app?page=buchhaltung-belege#dg-belege-import-review">Alle mit Lücken</a>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <p class="dg-muted">
    <?= (int) $total ?> Entwurf<?= $total === 1 ? '' : 'e' ?> in dieser Auswahl
    <?php if ($anyCount > 0) : ?>
      · insgesamt <?= (int) $anyCount ?> mit offenen Lücken
    <?php endif; ?>
  </p>

  <div class="dg-table-wrap">
    <table class="dg-table dg-table--compact">
      <thead>
        <tr>
          <th>Bezeichnung</th>
          <th>Herkunft</th>
          <th>Datum</th>
          <th>Lücken</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($items === []) : ?>
          <tr>
            <td colspan="5" class="dg-table__empty">
              Keine Import-Entwürfe mit dieser Lücke.
            </td>
          </tr>
        <?php else : ?>
          <?php foreach ($items as $row) : ?>
            <?php
              $id = (int) ($row['id'] ?? 0);
              $label = trim((string) ($row['supplier_name'] ?? ''));
              if ($label === '') {
                  $label = trim((string) ($row['file_name'] ?? ''));
              }
              if ($label === '') {
                  $label = 'Entwurf #' . $id;
              }
              $dateRaw = (string) ($row['voucher_date'] ?? '');
              $dateLabel = $dateRaw !== '' && strtotime($dateRaw) !== false
                  ? date('d.m.Y', strtotime($dateRaw))
                  : '—';
              $gapLabels = is_array($row['gap_labels'] ?? null) ? $row['gap_labels'] : [];
              $editUrl = (string) ($row['edit_url'] ?? ('/app?page=buchhaltung-beleg-form&action=edit&id=' . $id));
            ?>
            <tr>
              <td>
                <?= View::escape($label) ?>
                <?php if ((string) ($row['file_name'] ?? '') !== '' && (string) ($row['file_name'] ?? '') !== $label) : ?>
                  <div class="dg-muted"><?= View::escape((string) $row['file_name']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= View::escape((string) ($row['source_label'] ?? 'Import')) ?></td>
              <td><?= View::escape($dateLabel) ?></td>
              <td>
                <?php if ($gapLabels === []) : ?>
                  <span class="dg-badge dg-badge--ok">vollständig</span>
                <?php else : ?>
                  <?php foreach ($gapLabels as $gapLabel) : ?>
                    <span class="dg-badge dg-badge--pending"><?= View::escape((string) $gapLabel) ?></span>
                  <?php endforeach; ?>
                <?php endif; ?>
              </td>
              <td>
                <span class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="<?= View::escape($editUrl) ?>">Öffnen</a>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
