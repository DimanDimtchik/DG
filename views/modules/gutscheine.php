<?php
/**
 * @var list<array<string, mixed>> $giftVoucherList
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 * @var string $giftSort
 * @var string $giftSortDir
 */
$giftVoucherPaged = is_array($giftVoucherPaged ?? null) ? $giftVoucherPaged : null;
if ($giftVoucherPaged !== null && isset($giftVoucherPaged['items'])) {
    $rows = $giftVoucherPaged['items'];
    $giftTotal = (int) ($giftVoucherPaged['total'] ?? count($rows));
    $giftPageNum = (int) ($giftVoucherPaged['page'] ?? 1);
    $giftTotalPages = (int) ($giftVoucherPaged['total_pages'] ?? 1);
    $giftPerPageKey = (string) ($giftVoucherPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $rows = $giftVoucherList ?? [];
    $giftTotal = count($rows);
    $giftPageNum = 1;
    $giftTotalPages = 1;
    $giftPerPageKey = ListPagination::DEFAULT;
}
$giftSort = TableSort::normalizeColumn($giftSort ?? '', array_keys(GiftVoucherRepository::LIST_SORT_COLUMNS));
$giftSortDir = TableSort::normalizeDir($giftSortDir ?? 'asc');
$giftTableSort = new TableSort(
    array_keys(GiftVoucherRepository::LIST_SORT_COLUMNS),
    '/app?page=gutscheine',
    $giftSort,
    $giftSortDir,
    array_filter([
        'per_page' => $giftPerPageKey !== ListPagination::DEFAULT ? $giftPerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$listExtraQuery = $giftTableSort->queryParams();
$typeLabels = GiftVoucherRepository::typeOptions();
$statusLabels = GiftVoucherRepository::statusOptions();

$toolbar = [];
if ($canEdit && $dbConnected) {
    $toolbar = [
        ['label' => 'Gutschein ausstellen', 'href' => '/app?page=gutscheine-form&action=new', 'primary' => true],
        ['label' => 'Flyer-Vorlagen', 'href' => '/app?page=gutscheine-flyer-vorlagen'],
        ['label' => 'Flyer drucken', 'href' => '/app?page=website-gutschein-flyer'],
    ];
}

CrmAppScreen::make(
    'gutscheine',
    'Gutscheine',
    'Mehrzweck-Gutscheine: Verkauf ohne USt, Einlösung über Rechnung oder Kasse.',
    [
        CrmAppSection::make('dg-gutscheine-list', 'Gutscheine', static function () use (
            $rows,
            $giftTotal,
            $giftPageNum,
            $giftTotalPages,
            $giftPerPageKey,
            $listExtraQuery,
            $giftTableSort,
            $typeLabels,
            $statusLabels,
            $dbConnected
        ): void {
            if (!$dbConnected) {
                echo '<div class="dg-flash dg-flash--warning">Datenbank nicht verbunden. '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">Einstellungen → Datenbank</a></div>';
                return;
            }
            View::partial('partials/list-per-page', [
                'total' => $giftTotal,
                'perPageKey' => $giftPerPageKey,
                'listPage' => 'gutscheine',
                'extraQuery' => $listExtraQuery,
            ]);
            $headers = [
                'code' => 'Code',
                'type' => 'Typ',
                'status' => 'Status',
                'amount' => 'Betrag',
                'remaining' => 'Rest',
                'valid_until' => 'Gültig bis',
            ];
            ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <?php foreach ($headers as $key => $label) : ?>
                <?php $aria = $giftTableSort->ariaSort($key); ?>
                <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
                  <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                     href="<?= View::escape($giftTableSort->columnUrl($key, ['paged' => null])) ?>"
                     title="<?= AccountingUiText::e('Sortierung umschalten') ?>"><?= AccountingUiText::e($label) ?></a>
                </th>
              <?php endforeach; ?>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($rows === []) : ?>
              <tr><td colspan="7" class="dg-table__empty"><?= AccountingUiText::e('Noch keine Gutscheine.') ?></td></tr>
            <?php else : ?>
              <?php foreach ($rows as $row) : ?>
                <?php
                  $gid = (int) ($row['id'] ?? 0);
                  $status = (string) ($row['status'] ?? '');
                  $type = (string) ($row['voucher_type'] ?? '');
                ?>
                <tr>
                  <td><strong><?= View::escape((string) ($row['code'] ?? '')) ?></strong></td>
                  <td><?= View::escape($typeLabels[$type] ?? $type) ?></td>
                  <td>
                    <span class="dg-badge <?= $status === 'active' ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                      <?= View::escape($statusLabels[$status] ?? $status) ?>
                    </span>
                  </td>
                  <td><?= View::escape(number_format((float) ($row['face_value_gross'] ?? $row['amount'] ?? 0), 2, ',', '.')) ?> €</td>
                  <td><?= View::escape(number_format((float) ($row['remaining_gross'] ?? $row['remaining'] ?? 0), 2, ',', '.')) ?> €</td>
                  <td><?= View::escape(View::formatDateDeLabel((string) ($row['valid_until'] ?? ''))) ?></td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="/app?page=gutscheine-form&amp;action=view&amp;id=<?= $gid ?>"><?= AccountingUiText::e('Anzeigen') ?></a>
                      <a class="dg-button dg-button--small dg-button--ghost" href="/app?page=website-gutschein-flyer&amp;id=<?= $gid ?>"><?= AccountingUiText::e('Flyer') ?></a>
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
                'total' => $giftTotal,
                'page' => $giftPageNum,
                'totalPages' => $giftTotalPages,
                'perPageKey' => $giftPerPageKey,
                'listPage' => 'gutscheine',
                'extraQuery' => $listExtraQuery,
            ]);
        }, (int) $giftTotal, true),
    ],
    $toolbar,
    $flash ?? null
)->render();
