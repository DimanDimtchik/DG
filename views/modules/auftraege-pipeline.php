<?php
/**
 * Vertriebssicht der Angebote vor dem Auftrag.
 * Liest den bestehenden Belegstatus. Legt keinen Bearbeitungskopf an.
 *
 * @var list<array<string, mixed>> $orderPipelineList
 * @var string $orderPipelineFilter
 * @var bool $orderPipelineCanOpenVoucher
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$rows = is_array($orderPipelineList ?? null) ? $orderPipelineList : [];
$statusFilter = OrderJobService::normalizePipelineFilter((string) ($orderPipelineFilter ?? ''));
$followUpOnly = $statusFilter === 'nachfassen';
$filterOptions = OrderJobService::pipelineFilterOptions();
$canOpenVoucher = !empty($orderPipelineCanOpenVoucher);
$sortColumns = ['number', 'customer', 'status_label', 'voucher_date'];
$perPageKey = ListPagination::parsePerPageKey(isset($_GET['per_page']) ? (string) $_GET['per_page'] : null);
$tableSort = TableSort::fromRequest(
    $sortColumns,
    '/app?page=auftraege-pipeline',
    array_filter([
        'stand' => $statusFilter !== '' && !$followUpOnly ? $statusFilter : null,
        'nachfassen' => $followUpOnly ? '1' : null,
        'per_page' => $perPageKey !== ListPagination::DEFAULT ? $perPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$rows = $tableSort->sortRows($rows, [
    'number' => 'natural',
    'customer' => 'string',
    'status_label' => 'string',
    'voucher_date' => 'string',
]);
$paged = ListPagination::paginateArray(
    $rows,
    ListPagination::parsePage(isset($_GET['paged']) ? (string) $_GET['paged'] : null),
    $perPageKey
);
$pageRows = $paged['items'];
$total = (int) $paged['total'];
$pageNum = (int) $paged['page'];
$totalPages = (int) $paged['total_pages'];
$listExtraQuery = $tableSort->queryParams();
$fmtDate = static function (string $iso): string {
    return View::formatDateLabel($iso);
};
$toolbar = [
    [
        'label' => OrderUiText::shown('Zur Liste'),
        'href' => '/app?page=auftraege',
    ],
];

CrmAppScreen::make(
    'auftraege-pipeline',
    OrderUiText::shown('Angebote'),
    OrderUiText::shown('Angebote vor dem Auftrag. Nachfassen zeigt versendete Angebote, die noch nicht angenommen sind.'),
    [
        CrmAppSection::make('dg-auftraege-pipeline', OrderUiText::shown('Angebote'), static function () use (
            $pageRows,
            $total,
            $pageNum,
            $totalPages,
            $perPageKey,
            $listExtraQuery,
            $tableSort,
            $statusFilter,
            $followUpOnly,
            $filterOptions,
            $canOpenVoucher,
            $fmtDate,
            $dbConnected
        ): void {
            if (empty($dbConnected)) {
                echo '<div class="dg-flash dg-flash--warning">' . OrderUiText::e('Datenbank nicht verbunden.') . ' '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">' . OrderUiText::e('Einstellungen → Datenbank') . '</a></div>';
                return;
            }
            ?>
      <form class="dg-form dg-mb-4" method="get" action="/app">
        <input type="hidden" name="page" value="auftraege-pipeline">
        <?php if ($tableSort->column() !== '') : ?>
          <input type="hidden" name="sort" value="<?= View::escape($tableSort->column()) ?>">
          <input type="hidden" name="dir" value="<?= View::escape($tableSort->dir()) ?>">
        <?php endif; ?>
        <?php if ($perPageKey !== ListPagination::DEFAULT) : ?>
          <input type="hidden" name="per_page" value="<?= View::escape($perPageKey) ?>">
        <?php endif; ?>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= OrderUiText::e('Stand') ?></span>
            <select name="stand">
              <option value=""><?= OrderUiText::e('Alle') ?></option>
              <?php foreach ($filterOptions as $key => $label) : ?>
                <?php if ($key === 'nachfassen') : ?>
                  <?php continue; ?>
                <?php endif; ?>
                <option value="<?= View::escape($key) ?>"<?= !$followUpOnly && $statusFilter === $key ? ' selected' : '' ?>><?= View::escape(OrderUiText::shown($label)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'auftraege-pipeline';
          $helpFieldTab = '';
          $helpFieldName = 'stand';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field dg-field--checkbox">
            <span>
              <input
                type="checkbox"
                name="nachfassen"
                value="1"
                <?= $followUpOnly ? ' checked' : '' ?>
              >
              <?= OrderUiText::e('Nachfassen') ?>
            </span>
          </label>
          <?php
          $helpFieldPage = 'auftraege-pipeline';
          $helpFieldTab = '';
          $helpFieldName = 'nachfassen';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <p class="dg-field-hint"><?= OrderUiText::e('Nachfassen zeigt versendete Angebote, die noch nicht angenommen sind.') ?></p>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Filtern') ?></button>
        </div>
      </form>

            <?php
            View::partial('partials/list-per-page', [
                'total' => $total,
                'perPageKey' => $perPageKey,
                'listPage' => 'auftraege-pipeline',
                'extraQuery' => $listExtraQuery,
            ]);
            ?>
      <div class="dg-mt-4">
            <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'number',
                        'label' => OrderUiText::shown('Nummer'),
                        'sortable' => true,
                        'cell' => static function (array $row): string {
                            $number = trim((string) ($row['number'] ?? ''));

                            return View::escape($number !== '' ? $number : '—');
                        },
                    ],
                    [
                        'key' => 'customer',
                        'label' => OrderUiText::shown('Kunde'),
                        'sortable' => true,
                        'cell' => static function (array $row): string {
                            $customer = trim((string) ($row['customer'] ?? ''));

                            return View::escape($customer !== '' ? $customer : '—');
                        },
                    ],
                    [
                        'key' => 'status_label',
                        'label' => OrderUiText::shown('Stand'),
                        'sortable' => true,
                        'cell' => static function (array $row): string {
                            $statusLabel = trim((string) ($row['status_label'] ?? ''));
                            $label = View::escape($statusLabel !== '' ? OrderUiText::shown($statusLabel) : '—');
                            if (empty($row['follow_up'])) {
                                return $label;
                            }

                            return $label . ' <span class="dg-badge dg-badge--pending">' . OrderUiText::e('Nachfassen') . '</span>';
                        },
                    ],
                    [
                        'key' => 'voucher_date',
                        'label' => OrderUiText::shown('Datum'),
                        'sortable' => true,
                        'cell' => static function (array $row) use ($fmtDate): string {
                            return View::escape($fmtDate((string) ($row['voucher_date'] ?? '')));
                        },
                    ],
                ],
                $pageRows,
                $tableSort,
                OrderUiText::shown('Keine Angebote.'),
                false,
                static function (array $row) use ($canOpenVoucher): string {
                    $voucherId = (int) ($row['id'] ?? 0);
                    if ($voucherId < 1 || !$canOpenVoucher) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(
                        OrderUiText::shown('Öffnen'),
                        '/app?page=buchhaltung-beleg-form&action=edit&id=' . $voucherId
                    );
                }
            )->render();
            ?>
      </div>
            <?php
            View::partial('partials/list-pagination-nav', [
                'total' => $total,
                'page' => $pageNum,
                'totalPages' => $totalPages,
                'perPageKey' => $perPageKey,
                'listPage' => 'auftraege-pipeline',
                'extraQuery' => $listExtraQuery,
            ]);
        }, $total, true),
    ],
    $toolbar,
    $flash ?? null
)->render();
