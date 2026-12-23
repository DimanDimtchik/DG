<?php
/**
 * Liste der Auftragsbearbeitung.
 *
 * @var list<array<string, mixed>> $orderJobList
 * @var string $orderJobStatusFilter
 * @var bool $orderJobOwnOnly
 * @var bool $orderJobOwnLocked
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$rows = is_array($orderJobList ?? null) ? $orderJobList : [];
$statusFilter = OrderJobService::normalizeStatusFilter((string) ($orderJobStatusFilter ?? ''));
$ownOnly = !empty($orderJobOwnOnly);
$ownLocked = !empty($orderJobOwnLocked);
$overdueOnly = (string) ($_GET['ueberfaellig'] ?? '') === '1';
$statusLabels = OrderJobService::catalogStatusLabels();
$sortColumns = ['number', 'customer', 'status_label', 'due_date', 'owner'];
$perPageKey = ListPagination::parsePerPageKey(isset($_GET['per_page']) ? (string) $_GET['per_page'] : null);
$orderTableSort = TableSort::fromRequest(
    $sortColumns,
    '/app?page=auftraege',
    array_filter([
        'status' => $statusFilter !== '' ? $statusFilter : null,
        'eigene' => $ownOnly ? '1' : null,
        'ueberfaellig' => $overdueOnly ? '1' : null,
        'per_page' => $perPageKey !== ListPagination::DEFAULT ? $perPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
if ($overdueOnly) {
    $rows = array_values(array_filter(
        $rows,
        static fn (array $row): bool => !empty($row['overdue'])
    ));
}
$rows = $orderTableSort->sortRows($rows, [
    'number' => 'natural',
    'customer' => 'string',
    'status_label' => 'string',
    'due_date' => 'string',
    'owner' => 'string',
]);
$paged = ListPagination::paginateArray(
    $rows,
    ListPagination::parsePage(isset($_GET['paged']) ? (string) $_GET['paged'] : null),
    $perPageKey
);
$pageRows = $paged['items'];
$orderTotal = (int) $paged['total'];
$orderPageNum = (int) $paged['page'];
$orderTotalPages = (int) $paged['total_pages'];
$listExtraQuery = $orderTableSort->queryParams();
$fmtDate = static function (string $iso): string {
    return View::formatDateLabel($iso);
};
$orderToolbar = [];
if (OrderFulfillmentSettings::moduleEnabled('board')) {
    $orderToolbar[] = [
        'label' => OrderUiText::shown('Board'),
        'href' => '/app?page=auftraege-board',
    ];
}
$orderListUser = class_exists('AuthService') ? AuthService::user() : null;
if (OrderJobResultService::canSeeOverview($orderListUser instanceof User ? $orderListUser : null)) {
    $orderToolbar[] = [
        'label' => OrderUiText::shown('Auswertung'),
        'href' => '/app?page=auftraege-auswertung',
    ];
}

CrmAppScreen::make(
    'auftraege',
    OrderUiText::shown('Aufträge'),
    OrderUiText::shown('Bearbeitungsstand, Frist und Zuständigkeit der Aufträge.'),
    [
        CrmAppSection::make('dg-auftraege-list', OrderUiText::shown('Aufträge'), static function () use (
            $pageRows,
            $orderTotal,
            $orderPageNum,
            $orderTotalPages,
            $perPageKey,
            $listExtraQuery,
            $orderTableSort,
            $statusFilter,
            $ownOnly,
            $ownLocked,
            $overdueOnly,
            $statusLabels,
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
        <input type="hidden" name="page" value="auftraege">
        <?php if ($ownLocked) : ?>
          <input type="hidden" name="eigene" value="1">
        <?php endif; ?>
        <?php if ($orderTableSort->column() !== '') : ?>
          <input type="hidden" name="sort" value="<?= View::escape($orderTableSort->column()) ?>">
          <input type="hidden" name="dir" value="<?= View::escape($orderTableSort->dir()) ?>">
        <?php endif; ?>
        <?php if ($perPageKey !== ListPagination::DEFAULT) : ?>
          <input type="hidden" name="per_page" value="<?= View::escape($perPageKey) ?>">
        <?php endif; ?>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= OrderUiText::e('Stand') ?></span>
            <select name="status">
              <option value=""><?= OrderUiText::e('Alle') ?></option>
              <?php foreach ($statusLabels as $key => $label) : ?>
                <option value="<?= View::escape($key) ?>"<?= $statusFilter === $key ? ' selected' : '' ?>><?= View::escape(OrderUiText::shown($label)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'auftraege';
          $helpFieldTab = '';
          $helpFieldName = 'status';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field dg-field--checkbox">
            <span>
              <input
                type="checkbox"
                name="eigene"
                value="1"
                <?= $ownOnly ? ' checked' : '' ?>
                <?= $ownLocked ? ' disabled' : '' ?>
              >
              <?= OrderUiText::e('Eigene') ?>
            </span>
          </label>
          <?php
          $helpFieldPage = 'auftraege';
          $helpFieldTab = '';
          $helpFieldName = 'eigene';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field dg-field--checkbox">
            <span>
              <input
                type="checkbox"
                name="ueberfaellig"
                value="1"
                <?= $overdueOnly ? ' checked' : '' ?>
              >
              <?= OrderUiText::e('Überfällig') ?>
            </span>
          </label>
          <?php
          $helpFieldPage = 'auftraege';
          $helpFieldTab = '';
          $helpFieldName = 'ueberfaellig';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <?php if ($ownLocked) : ?>
          <p class="dg-field-hint"><?= OrderUiText::e('Es werden nur eigene Aufträge angezeigt.') ?></p>
        <?php endif; ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Filtern') ?></button>
        </div>
      </form>

            <?php
            View::partial('partials/list-per-page', [
                'total' => $orderTotal,
                'perPageKey' => $perPageKey,
                'listPage' => 'auftraege',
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
                            $statusKey = trim((string) ($row['fulfillment_status'] ?? ''));

                            return View::escape($statusLabel !== '' ? ($statusKey !== '' ? OrderUiText::statusLabel($statusKey, $statusLabel) : OrderUiText::shown($statusLabel)) : '—');
                        },
                    ],
                    [
                        'key' => 'due_date',
                        'label' => OrderUiText::shown('Frist'),
                        'sortable' => true,
                        'cell' => static function (array $row) use ($fmtDate): string {
                            $date = View::escape($fmtDate((string) ($row['due_date'] ?? '')));
                            if (empty($row['overdue'])) {
                                return $date;
                            }

                            return $date . ' <span class="dg-badge dg-badge--error">' . OrderUiText::e('Überfällig') . '</span>';
                        },
                    ],
                    [
                        'key' => 'owner',
                        'label' => OrderUiText::shown('Verantwortlich'),
                        'sortable' => true,
                        'cell' => static function (array $row): string {
                            $owner = trim((string) ($row['owner'] ?? ''));

                            return View::escape($owner !== '' ? $owner : '—');
                        },
                    ],
                ],
                $pageRows,
                $orderTableSort,
                OrderUiText::shown('Keine Aufträge.'),
                false,
                static function (array $row): string {
                    $jobId = (int) ($row['id'] ?? 0);
                    if ($jobId < 1) {
                        return '—';
                    }

                    return CrmDataTable::actionButton(OrderUiText::shown('Öffnen'), '/app?page=auftrag&id=' . $jobId);
                }
            )->render();
            ?>
      </div>
            <?php
            View::partial('partials/list-pagination-nav', [
                'total' => $orderTotal,
                'page' => $orderPageNum,
                'totalPages' => $orderTotalPages,
                'perPageKey' => $perPageKey,
                'listPage' => 'auftraege',
                'extraQuery' => $listExtraQuery,
            ]);
        }, $orderTotal, true),
    ],
    $orderToolbar,
    $flash ?? null
)->render();
