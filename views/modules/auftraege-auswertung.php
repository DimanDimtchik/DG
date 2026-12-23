<?php
/**
 * Übersicht der Auftragsauswertung.
 * Zeitraum nach dem Abschlussdatum. Offene Vorgänge zählen nicht.
 *
 * @var array<string, mixed> $orderJobOverview
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 * @var bool $orderJobCanExportCsv
 */
$overview = is_array($orderJobOverview ?? null) ? $orderJobOverview : [];
$rows = is_array($overview['rows'] ?? null) ? $overview['rows'] : [];
$from = (string) ($overview['from'] ?? '');
$to = (string) ($overview['to'] ?? '');
$contactId = (int) ($overview['contact_id'] ?? 0);
$ownerUserId = (int) ($overview['owner_user_id'] ?? 0);
$customers = is_array($overview['customers'] ?? null) ? $overview['customers'] : [];
$owners = is_array($overview['owners'] ?? null) ? $overview['owners'] : [];
$revenue = round((float) ($overview['revenue'] ?? 0), 2);
$count = (int) ($overview['count'] ?? count($rows));
$machineVisible = !empty($overview['machine_visible']);
if (!$machineVisible) {
    foreach ($rows as $row) {
        if (!empty($row['machine_visible'])) {
            $machineVisible = true;
            break;
        }
    }
}
$materialTotal = (string) ($overview['material_label'] ?? OrderJobResultService::NOT_RECORDED);
$laborTotal = (string) ($overview['labor_label'] ?? OrderJobResultService::NOT_RECORDED);
$machineTotal = (string) ($overview['machine_label'] ?? OrderJobResultService::NOT_RECORDED);
$resultTotal = (string) ($overview['result_label'] ?? OrderJobResultService::INCOMPLETE);
$resultComplete = array_key_exists('result_amount', $overview) && $overview['result_amount'] !== null;
$fmtMoney = static function (float $amount): string {
    return VoucherRepository::formatMoney($amount) . ' €';
};
$fmtDate = static function (string $iso): string {
    return View::formatDateLabel($iso);
};
$canExportCsv = !empty($orderJobCanExportCsv);
if (!$canExportCsv) {
    $overviewUser = class_exists('AuthService') ? AuthService::user() : null;
    $canExportCsv = OrderJobResultService::canSeeOverview($overviewUser instanceof User ? $overviewUser : null);
}
$csvQuery = ['page' => 'auftraege-auswertung', 'download' => 'csv'];
if ($from !== '') {
    $csvQuery['von'] = $from;
}
if ($to !== '') {
    $csvQuery['bis'] = $to;
}
if ($contactId > 0) {
    $csvQuery['kunde'] = (string) $contactId;
}
if ($ownerUserId > 0) {
    $csvQuery['verantwortlich'] = (string) $ownerUserId;
}
$overviewToolbar = [
    [
        'label' => OrderUiText::shown('Zur Liste'),
        'href' => '/app?page=auftraege',
    ],
];
if ($canExportCsv) {
    $overviewToolbar[] = [
        'label' => OrderUiText::shown('CSV herunterladen'),
        'href' => '/app?' . http_build_query($csvQuery),
    ];
}
$sortColumns = ['number', 'customer', 'owner', 'closed_day', 'revenue'];
$perPageKey = ListPagination::parsePerPageKey(isset($_GET['per_page']) ? (string) $_GET['per_page'] : null);
$tableSort = TableSort::fromRequest(
    $sortColumns,
    '/app?page=auftraege-auswertung',
    array_filter([
        'von' => $from !== '' ? $from : null,
        'bis' => $to !== '' ? $to : null,
        'kunde' => $contactId > 0 ? (string) $contactId : null,
        'verantwortlich' => $ownerUserId > 0 ? (string) $ownerUserId : null,
        'per_page' => $perPageKey !== ListPagination::DEFAULT ? $perPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$rows = $tableSort->sortRows($rows, [
    'number' => 'natural',
    'customer' => 'string',
    'owner' => 'string',
    'closed_day' => 'string',
    'revenue' => 'number',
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

CrmAppScreen::make(
    'auftraege-auswertung',
    OrderUiText::shown('Auswertung'),
    OrderUiText::shown('Abgeschlossene Aufträge im Zeitraum. Die Zahlen sind Nachkalkulation und buchen nicht.'),
    [
        CrmAppSection::make('dg-auftraege-auswertung', OrderUiText::shown('Auswertung'), static function () use (
            $pageRows,
            $total,
            $pageNum,
            $totalPages,
            $perPageKey,
            $listExtraQuery,
            $tableSort,
            $from,
            $to,
            $contactId,
            $ownerUserId,
            $customers,
            $owners,
            $revenue,
            $count,
            $machineVisible,
            $materialTotal,
            $laborTotal,
            $machineTotal,
            $resultTotal,
            $resultComplete,
            $fmtMoney,
            $fmtDate,
            $dbConnected
        ): void {
            if (empty($dbConnected)) {
                echo '<div class="dg-flash dg-flash--warning">' . OrderUiText::e('Datenbank nicht verbunden.') . ' '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">' . OrderUiText::e('Einstellungen → Datenbank') . '</a></div>';
                return;
            }
            ?>
      <p class="dg-field-hint"><?= OrderUiText::e('Nachkalkulation, keine Buchung. Betriebswirtschaftlich, nicht die Umsatzsteuer-Voranmeldung. Der Zeitraum folgt dem Abschlussdatum. Offene Aufträge zählen nicht.') ?></p>
      <form class="dg-form dg-mb-4" method="get" action="/app">
        <input type="hidden" name="page" value="auftraege-auswertung">
        <?php if ($tableSort->column() !== '') : ?>
          <input type="hidden" name="sort" value="<?= View::escape($tableSort->column()) ?>">
          <input type="hidden" name="dir" value="<?= View::escape($tableSort->dir()) ?>">
        <?php endif; ?>
        <?php if ($perPageKey !== ListPagination::DEFAULT) : ?>
          <input type="hidden" name="per_page" value="<?= View::escape($perPageKey) ?>">
        <?php endif; ?>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= OrderUiText::e('Von') ?></span>
            <input type="date" name="von" value="<?= View::escape($from) ?>">
          </label>
          <?php
          $helpFieldPage = 'auftraege-auswertung';
          $helpFieldTab = '';
          $helpFieldName = 'von';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= OrderUiText::e('Bis') ?></span>
            <input type="date" name="bis" value="<?= View::escape($to) ?>">
          </label>
          <?php
          $helpFieldPage = 'auftraege-auswertung';
          $helpFieldTab = '';
          $helpFieldName = 'bis';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= OrderUiText::e('Kunde') ?></span>
            <select name="kunde">
              <option value=""><?= OrderUiText::e('Alle') ?></option>
              <?php foreach ($customers as $customer) : ?>
                <?php $id = (int) ($customer['id'] ?? 0); ?>
                <option value="<?= $id ?>"<?= $contactId === $id ? ' selected' : '' ?>><?= View::escape((string) ($customer['label'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'auftraege-auswertung';
          $helpFieldTab = '';
          $helpFieldName = 'kunde';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= OrderUiText::e('Verantwortlich') ?></span>
            <select name="verantwortlich">
              <option value=""><?= OrderUiText::e('Alle') ?></option>
              <?php foreach ($owners as $owner) : ?>
                <?php $id = (int) ($owner['id'] ?? 0); ?>
                <option value="<?= $id ?>"<?= $ownerUserId === $id ? ' selected' : '' ?>><?= View::escape((string) ($owner['label'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'auftraege-auswertung';
          $helpFieldTab = '';
          $helpFieldName = 'verantwortlich';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Filtern') ?></button>
        </div>
      </form>

      <section class="dg-panel dg-mb-4">
        <h2 class="dg-subsection-title"><?= OrderUiText::e('Summe') ?></h2>
        <dl class="dg-dl">
          <dt><?= OrderUiText::e('Abgeschlossene Aufträge') ?></dt>
          <dd><?= (int) $count ?></dd>
          <dt><?= OrderUiText::e('Umsatz netto') ?></dt>
          <dd><?= View::escape($fmtMoney($revenue)) ?></dd>
          <dt><?= OrderUiText::e('Material') ?></dt>
          <dd><?= View::escape(OrderUiText::shown($materialTotal !== '' ? $materialTotal : OrderJobResultService::NOT_RECORDED)) ?></dd>
          <dt><?= OrderUiText::e('Personalkosten') ?></dt>
          <dd><?= View::escape(OrderUiText::shown($laborTotal !== '' ? $laborTotal : OrderJobResultService::NOT_RECORDED)) ?></dd>
          <?php if ($machineVisible) : ?>
            <dt><?= OrderUiText::e('Maschinenkosten') ?></dt>
            <dd><?= View::escape(OrderUiText::shown($machineTotal !== '' ? $machineTotal : OrderJobResultService::NOT_RECORDED)) ?></dd>
          <?php endif; ?>
          <dt><?= OrderUiText::e('Auftragsergebnis') ?></dt>
          <dd><?= View::escape(OrderUiText::shown($resultTotal !== '' ? $resultTotal : OrderJobResultService::INCOMPLETE)) ?></dd>
        </dl>
        <?php if (!$resultComplete) : ?>
          <p class="dg-field-hint"><?= OrderUiText::e('Fehlende Kosten zählen nicht als null. Das Ergebnis bleibt offen, solange eine angezeigte Kostenart nicht erfasst ist.') ?></p>
        <?php endif; ?>
      </section>

            <?php
            View::partial('partials/list-per-page', [
                'total' => $total,
                'perPageKey' => $perPageKey,
                'listPage' => 'auftraege-auswertung',
                'extraQuery' => $listExtraQuery,
            ]);
            $columns = [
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
                    'key' => 'owner',
                    'label' => OrderUiText::shown('Verantwortlich'),
                    'sortable' => true,
                    'cell' => static function (array $row): string {
                        $owner = trim((string) ($row['owner'] ?? ''));

                        return View::escape($owner !== '' ? $owner : '—');
                    },
                ],
                [
                    'key' => 'closed_day',
                    'label' => OrderUiText::shown('Abschluss'),
                    'sortable' => true,
                    'cell' => static function (array $row) use ($fmtDate): string {
                        return View::escape($fmtDate((string) ($row['closed_at'] ?? '')));
                    },
                ],
                [
                    'key' => 'revenue',
                    'label' => OrderUiText::shown('Umsatz netto'),
                    'sortable' => true,
                    'num' => true,
                    'cell' => static function (array $row) use ($fmtMoney): string {
                        return View::escape($fmtMoney((float) ($row['revenue'] ?? 0)));
                    },
                ],
                [
                    'key' => 'material_label',
                    'label' => OrderUiText::shown('Material'),
                    'cell' => static function (array $row): string {
                        return View::escape(OrderUiText::shown((string) ($row['material_label'] ?? OrderJobResultService::NOT_RECORDED)));
                    },
                ],
                [
                    'key' => 'labor_label',
                    'label' => OrderUiText::shown('Personalkosten'),
                    'cell' => static function (array $row): string {
                        return View::escape(OrderUiText::shown((string) ($row['labor_label'] ?? OrderJobResultService::NOT_RECORDED)));
                    },
                ],
            ];
            if ($machineVisible) {
                $columns[] = [
                    'key' => 'machine_label',
                    'label' => OrderUiText::shown('Maschinenkosten'),
                    'cell' => static function (array $row): string {
                        return View::escape(OrderUiText::shown((string) ($row['machine_label'] ?? OrderJobResultService::NOT_RECORDED)));
                    },
                ];
            }
            $columns[] = [
                'key' => 'result_label',
                'label' => OrderUiText::shown('Ergebnis'),
                'cell' => static function (array $row): string {
                    return View::escape(OrderUiText::shown((string) ($row['result_label'] ?? OrderJobResultService::INCOMPLETE)));
                },
            ];
            ?>
      <div class="dg-mt-4">
            <?php
            CrmDataTable::make(
                $columns,
                $pageRows,
                $tableSort,
                OrderUiText::shown('Keine abgeschlossenen Aufträge in diesem Zeitraum.'),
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
                'total' => $total,
                'page' => $pageNum,
                'totalPages' => $totalPages,
                'perPageKey' => $perPageKey,
                'listPage' => 'auftraege-auswertung',
                'extraQuery' => $listExtraQuery,
            ]);
        }, $total, true),
    ],
    $overviewToolbar,
    $flash ?? null
)->render();
