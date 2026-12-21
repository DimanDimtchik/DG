<?php
/**
 * @var list<array<string, mixed>> $complaintList
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$complaintPaged = is_array($complaintPaged ?? null) ? $complaintPaged : null;
if ($complaintPaged !== null && isset($complaintPaged['items'])) {
    $rows = $complaintPaged['items'];
    $complaintTotal = (int) ($complaintPaged['total'] ?? count($rows));
    $complaintPageNum = (int) ($complaintPaged['page'] ?? 1);
    $complaintTotalPages = (int) ($complaintPaged['total_pages'] ?? 1);
    $complaintPerPageKey = (string) ($complaintPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $rows = $complaintList ?? [];
    $complaintTotal = count($rows);
    $complaintPageNum = 1;
    $complaintTotalPages = 1;
    $complaintPerPageKey = ListPagination::DEFAULT;
}
$statusLabels = ComplaintRepository::statusOptions();
$faultLabels = ComplaintRepository::faultOptions();
$complaintSort = TableSort::normalizeColumn($complaintSort ?? '', array_keys(ComplaintRepository::LIST_SORT_COLUMNS));
$complaintSortDir = TableSort::normalizeDir($complaintSortDir ?? 'asc');
$complaintTableSort = new TableSort(
    array_keys(ComplaintRepository::LIST_SORT_COLUMNS),
    '/app?page=reklamation',
    $complaintSort,
    $complaintSortDir,
    array_filter([
        'per_page' => $complaintPerPageKey !== ListPagination::DEFAULT ? $complaintPerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$complaintExtra = $complaintTableSort->queryParams();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WarehouseUiText::e('Reklamation') ?></h1>
      <p class="dg-lead"><?= WarehouseUiText::e('Annahme, Beurteilung, Stellungnahme, Maßnahmen.') ?></p>
    </div>
    <div class="dg-toolbar">
      <?php if ($canEdit && $dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=reklamation-form&amp;action=new"><?= WarehouseUiText::e('Neue Reklamation') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php
    View::partial('partials/list-per-page', [
        'total' => $complaintTotal,
        'perPageKey' => $complaintPerPageKey,
        'listPage' => 'reklamation',
        'extraQuery' => $complaintExtra,
    ]);
  ?>
  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <?php foreach (['number' => 'Nr.', 'subject' => 'Betreff', 'status' => 'Status', 'fault' => 'Schuld'] as $ck => $cl) :
              $aria = $complaintTableSort->ariaSort($ck);
          ?>
          <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
            <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($complaintTableSort->columnUrl($ck, ['paged' => null])) ?>"
               title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"><?= View::escape(WarehouseUiText::shown($cl)) ?></a>
          </th>
          <?php endforeach; ?>
          <th><?= WarehouseUiText::e('Kontakt') ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($rows === []) : ?>
          <tr><td colspan="6" class="dg-table__empty"><?= WarehouseUiText::e('Noch keine Reklamationen.') ?></td></tr>
        <?php else : ?>
          <?php foreach ($rows as $row) : ?>
            <?php
              $cid = (int) ($row['id'] ?? 0);
              $status = (string) ($row['status'] ?? '');
              $fault = (string) ($row['fault'] ?? '');
            ?>
            <tr>
              <td><?= View::escape((string) ($row['complaint_number'] ?? '')) ?></td>
              <td><strong><?= View::escape((string) ($row['subject'] ?? '')) ?></strong></td>
              <td><?= View::escape(WarehouseUiText::shown($statusLabels[$status] ?? $status)) ?></td>
              <td><?= View::escape(WarehouseUiText::shown($faultLabels[$fault] ?? $fault)) ?></td>
              <td><?= View::escape((string) ($row['contact_name'] ?? '—')) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="/app?page=reklamation-form&amp;action=edit&amp;id=<?= $cid ?>"><?= $canEdit ? WarehouseUiText::e('Bearbeiten') : WarehouseUiText::e('Anzeigen') ?></a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php
    View::partial('partials/list-pagination-nav', [
        'total' => $complaintTotal,
        'page' => $complaintPageNum,
        'totalPages' => $complaintTotalPages,
        'perPageKey' => $complaintPerPageKey,
        'listPage' => 'reklamation',
        'extraQuery' => $complaintExtra,
    ]);
  ?>
</div>
