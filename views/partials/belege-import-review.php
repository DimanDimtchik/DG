<?php
/**
 * Review-Liste Import-Entwürfe mit Lücken + Aktionen geprüft/ausblenden (ohne Buchung).
 *
 * @var array{
 *   items?: list<array<string, mixed>>,
 *   total?: int,
 *   gap_filter?: string,
 *   status_filter?: string,
 *   gap_counts?: array{any?: int, contact?: int, amount?: int, date?: int, file?: int},
 *   status_counts?: array{open?: int, reviewed?: int, hidden?: int}
 * }|null $voucherImportReview
 * @var bool $dbConnected
 * @var bool $isDienstleistungenFocus
 * @var bool $canEdit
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
$statusFilter = VoucherImportReviewService::sanitizeStatusFilter((string) ($review['status_filter'] ?? VoucherImportReviewService::STATUS_OPEN));
$gapCounts = is_array($review['gap_counts'] ?? null) ? $review['gap_counts'] : [];
$statusCounts = is_array($review['status_counts'] ?? null) ? $review['status_counts'] : [];
$anyCount = (int) ($gapCounts['any'] ?? 0);
$openCount = (int) ($statusCounts['open'] ?? 0);
$reviewedCount = (int) ($statusCounts['reviewed'] ?? 0);
$hiddenCount = (int) ($statusCounts['hidden'] ?? 0);
$filterOptions = VoucherImportReviewService::gapFilterOptions();
$statusOptions = VoucherImportReviewService::statusFilterOptions();
$canEdit = !empty($canEdit);
$csrf = Csrf::token();

$hasAnyImport = $openCount > 0 || $reviewedCount > 0 || $hiddenCount > 0 || $items !== [];
if (!$hasAnyImport && $statusFilter === VoucherImportReviewService::STATUS_OPEN && $gapFilter === VoucherImportReviewService::GAP_ANY) {
    return;
}

$filterBase = '/app?page=buchhaltung-belege#dg-belege-import-review';
?>
<section class="dg-panel dg-mb-4 dg-stack" id="dg-belege-import-review">
  <h2 class="dg-subsection-title"><?= View::escape(VoucherDraftImportService::userPhraseReviewDrafts()) ?></h2>
  <p class="dg-muted">
    Entwürfe aus dem Beleg-Import (CRM oder Installation). Fehlende Angaben ergänzen — ohne automatische Buchung.
    „Geprüft“ oder „Ausblenden“ entfernt nur aus dieser Liste, ohne zu buchen.
  </p>

  <form class="dg-form" method="get" action="/app" id="dg-belege-import-review-filter">
    <input type="hidden" name="page" value="buchhaltung-belege">
    <div class="dg-form-grid dg-form-grid--compact">
      <label class="dg-field">
        <span><?= AccountingUiText::e('Ansicht') ?></span>
        <select name="<?= View::escape(VoucherImportReviewService::STATUS_PARAM) ?>">
          <?php foreach ($statusOptions as $opt) : ?>
            <?php
              $value = (string) ($opt['value'] ?? '');
              $count = (int) ($statusCounts[$value] ?? 0);
            ?>
            <option value="<?= View::escape($value) ?>"<?= $statusFilter === $value ? ' selected' : '' ?>>
              <?= View::escape((string) ($opt['label'] ?? '')) ?> (<?= $count ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-belege';
        $helpFieldTab = '';
        $helpFieldName = 'import_review';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <?php if ($statusFilter === VoucherImportReviewService::STATUS_OPEN) : ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Lücken-Filter') ?></span>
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
          <?php
          $helpFieldPage = 'buchhaltung-belege';
          $helpFieldTab = '';
          $helpFieldName = 'import_gap';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      <?php endif; ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Filtern') ?></button>
        <?php if ($statusFilter !== VoucherImportReviewService::STATUS_OPEN || $gapFilter !== VoucherImportReviewService::GAP_ANY) : ?>
          <a class="dg-button" href="<?= View::escape($filterBase) ?>"><?= AccountingUiText::e('Offene mit Lücken') ?></a>
        <?php endif; ?>
      </div>
    </div>
  </form>

  <p class="dg-muted">
    <?= (int) $total ?> Entwurf<?= $total === 1 ? '' : 'e' ?> in dieser Auswahl
    <?php if ($statusFilter === VoucherImportReviewService::STATUS_OPEN && $anyCount > 0) : ?>
      · insgesamt <?= (int) $anyCount ?> offen mit Lücken
    <?php endif; ?>
  </p>

  <div class="dg-table-wrap">
    <table class="dg-table dg-table--compact">
      <thead>
        <tr>
          <th><?= AccountingUiText::e('Bezeichnung') ?></th>
          <th><?= AccountingUiText::e('Herkunft') ?></th>
          <th><?= AccountingUiText::e('Datum') ?></th>
          <th><?= AccountingUiText::e('Lücken') ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($items === []) : ?>
          <tr>
            <td colspan="5" class="dg-table__empty">
              <?php if ($statusFilter === VoucherImportReviewService::STATUS_REVIEWED) : ?>
                Keine als geprüft markierten Import-Entwürfe.
              <?php elseif ($statusFilter === VoucherImportReviewService::STATUS_HIDDEN) : ?>
                Keine ausgeblendeten Import-Entwürfe.
              <?php else : ?>
                Keine offenen Import-Entwürfe mit dieser Lücke.
              <?php endif; ?>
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
              $dateLabel = View::formatDateDeLabel($dateRaw);
              $gapLabels = is_array($row['gap_labels'] ?? null) ? $row['gap_labels'] : [];
              $editUrl = (string) ($row['edit_url'] ?? ('/app?page=buchhaltung-beleg-form&action=edit&id=' . $id));
              $reviewStatus = VoucherImportReviewService::sanitizeStatusFilter((string) ($row['review_status'] ?? VoucherImportReviewService::STATUS_OPEN));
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
                  <span class="dg-badge dg-badge--ok"><?= AccountingUiText::e('vollständig') ?></span>
                <?php else : ?>
                  <?php foreach ($gapLabels as $gapLabel) : ?>
                    <span class="dg-badge dg-badge--pending"><?= View::escape((string) $gapLabel) ?></span>
                  <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($reviewStatus === VoucherImportReviewService::STATUS_REVIEWED) : ?>
                  <span class="dg-badge dg-badge--ok"><?= AccountingUiText::e('geprüft') ?></span>
                <?php elseif ($reviewStatus === VoucherImportReviewService::STATUS_HIDDEN) : ?>
                  <span class="dg-badge">ausgeblendet</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="<?= View::escape($editUrl) ?>"><?= AccountingUiText::e('Öffnen') ?></a>
                  <?php if ($canEdit && $id > 0) : ?>
                    <?php if ($reviewStatus === VoucherImportReviewService::STATUS_OPEN) : ?>
                      <form class="dg-inline-form" method="post" action="/app?page=buchhaltung-belege">
                        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
                        <input type="hidden" name="voucher_id" value="<?= $id ?>">
                        <button type="submit" name="<?= View::escape(VoucherImportReviewService::ACTION_MARK) ?>" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Geprüft') ?></button>
                      </form>
                      <form class="dg-inline-form" method="post" action="/app?page=buchhaltung-belege">
                        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
                        <input type="hidden" name="voucher_id" value="<?= $id ?>">
                        <button type="submit" name="<?= View::escape(VoucherImportReviewService::ACTION_HIDE) ?>" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Ausblenden') ?></button>
                      </form>
                    <?php else : ?>
                      <form class="dg-inline-form" method="post" action="/app?page=buchhaltung-belege">
                        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
                        <input type="hidden" name="voucher_id" value="<?= $id ?>">
                        <button type="submit" name="<?= View::escape(VoucherImportReviewService::ACTION_REOPEN) ?>" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Wieder anzeigen') ?></button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
