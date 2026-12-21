<?php
/**
 * Übersicht des Zeitplans. Tabelle und Balken. Vorgangsbalken erst nach Bestätigung verschieben.
 * Keine Schritte, keine Marge, kein Ergebnis, kein CSV.
 *
 * @var array<string, mixed> $orderScheduleOverview
 * @var bool $orderScheduleOwnLocked
 * @var array<string, mixed>|null $orderScheduleMove
 * @var array{type: string, message: string}|null $flash
 * @var bool $dbConnected
 */
$overview = is_array($orderScheduleOverview ?? null) ? $orderScheduleOverview : [];
$rows = is_array($overview['rows'] ?? null) ? $overview['rows'] : [];
$columns = is_array($overview['columns'] ?? null) ? $overview['columns'] : [];
$owners = is_array($overview['owners'] ?? null) ? $overview['owners'] : [];
$from = (string) ($overview['from'] ?? '');
$to = (string) ($overview['to'] ?? '');
$scale = OrderJobScheduleService::normalizeScale((string) ($overview['scale'] ?? ''));
$statusFilter = OrderJobService::normalizeStatusFilter((string) ($overview['status'] ?? ''));
$ownerUserId = max(0, (int) ($overview['owner_user_id'] ?? 0));
$ownLocked = !empty($orderScheduleOwnLocked);
$overdueOnly = !empty($overview['overdue']);
$total = (int) ($overview['total'] ?? 0);
$limited = !empty($overview['limited']);
$limit = (int) ($overview['limit'] ?? OrderJobScheduleService::VIEW_LIMIT);
$scheduleMove = is_array($orderScheduleMove ?? null) ? $orderScheduleMove : null;
$statusLabels = OrderJobService::catalogStatusLabels();
$fmtDate = static function (string $iso): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) !== 1) {
        return $iso !== '' ? $iso : '—';
    }

    return $m[3] . '.' . $m[2] . '.' . $m[1];
};
$toolbar = [
    [
        'label' => 'Zur Liste',
        'href' => '/app?page=auftraege',
    ],
];

CrmAppScreen::make(
    'auftraege-zeitplan',
    'Zeitplan',
    'Aufträge auf einer Zeitachse. Der Zeitplan bucht nicht und ändert keinen Beleg.',
    [
        CrmAppSection::make('dg-auftraege-zeitplan', 'Zeitplan', static function () use (
            $rows,
            $columns,
            $owners,
            $from,
            $to,
            $scale,
            $statusFilter,
            $ownerUserId,
            $ownLocked,
            $overdueOnly,
            $total,
            $limited,
            $limit,
            $statusLabels,
            $fmtDate,
            $dbConnected,
            $scheduleMove
        ): void {
            if (empty($dbConnected)) {
                echo '<div class="dg-flash dg-flash--warning">Datenbank nicht verbunden. '
                    . '<a href="' . View::escape(SettingsRegistry::tabUrl('datenbank')) . '">Einstellungen → Datenbank</a></div>';
                return;
            }
            ?>
      <form class="dg-form dg-mb-4" method="get" action="/app">
        <input type="hidden" name="page" value="auftraege-zeitplan">
        <div class="dg-form-grid">
          <label class="dg-field">
            <span>Von</span>
            <input type="date" name="von" value="<?= View::escape($from) ?>">
          </label>
          <label class="dg-field">
            <span>Bis</span>
            <input type="date" name="bis" value="<?= View::escape($to) ?>">
          </label>
          <label class="dg-field">
            <span>Maßstab</span>
            <select name="massstab">
              <option value="tag"<?= $scale === 'tag' ? ' selected' : '' ?>>Tag</option>
              <option value="woche"<?= $scale === 'woche' ? ' selected' : '' ?>>Woche</option>
            </select>
          </label>
          <label class="dg-field">
            <span>Stand</span>
            <select name="status">
              <option value="">Alle</option>
              <?php foreach ($statusLabels as $key => $label) : ?>
                <option value="<?= View::escape($key) ?>"<?= $statusFilter === $key ? ' selected' : '' ?>><?= View::escape($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php if (!$ownLocked) : ?>
          <label class="dg-field">
            <span>Verantwortlich</span>
            <select name="verantwortlich">
              <option value="">Alle</option>
              <?php foreach ($owners as $owner) : ?>
                <?php $id = (int) ($owner['id'] ?? 0); ?>
                <option value="<?= $id ?>"<?= $ownerUserId === $id ? ' selected' : '' ?>><?= View::escape((string) ($owner['label'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php endif; ?>
          <label class="dg-field dg-field--checkbox">
            <span>
              <input
                type="checkbox"
                name="ueberfaellig"
                value="1"
                <?= $overdueOnly ? ' checked' : '' ?>
              >
              Überfällig
            </span>
          </label>
        </div>
        <?php if ($ownLocked) : ?>
          <p class="dg-field-hint">Es werden nur eigene Aufträge angezeigt.</p>
        <?php endif; ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary">Filtern</button>
        </div>
      </form>

            <?php
            if ($limited) {
                echo '<div class="dg-flash dg-flash--warning">Es sind ' . $total
                    . ' Aufträge. Bitte den Filter enger setzen, höchstens ' . $limit . '.</div>';
            } elseif ($rows === []) {
                echo '<p class="dg-field-hint">Keine Aufträge in diesem Zeitraum.</p>';
            } else {
            $colCount = count($columns);
            ?>
      <div class="dg-gantt dg-mb-4" style="--dg-gantt-cols: <?= $colCount ?>;">
        <div class="dg-gantt__head">
          <div class="dg-gantt__label">Auftrag</div>
          <div class="dg-gantt__axis">
            <?php foreach ($columns as $column) : ?>
              <div class="dg-gantt__tick"><?= View::escape((string) ($column['label'] ?? '')) ?></div>
            <?php endforeach; ?>
          </div>
        </div>
            <?php foreach ($rows as $row) :
                $jobId = (int) ($row['id'] ?? 0);
                $shape = (string) ($row['shape'] ?? '');
                $offset = (int) ($row['offset'] ?? 0);
                $span = (int) ($row['span'] ?? 0);
                $hint = trim((string) ($row['hint'] ?? ''));
                $overdue = !empty($row['overdue']);
                $barClass = 'dg-gantt__bar';
                if ($shape === 'marker') {
                    $barClass .= ' dg-gantt__bar--marker';
                }
                if ($overdue) {
                    $barClass .= ' dg-gantt__bar--overdue';
                }
                ?>
        <div class="dg-gantt__row">
          <div class="dg-gantt__label">
            <span class="dg-gantt__name"><?= View::escape((string) ($row['label'] ?? '')) ?></span>
            <span class="dg-gantt__status"><?= View::escape((string) ($row['status_label'] ?? '')) ?></span>
            <?php if ($hint !== '') : ?>
              <span class="dg-gantt__hint"><?= View::escape($hint) ?></span>
            <?php endif; ?>
            <?php if ($overdue) : ?>
              <span class="dg-gantt__hint">überfällig</span>
            <?php endif; ?>
            <?php if ($jobId > 0) : ?>
              <span class="dg-gantt__open"><?= CrmDataTable::actionButton('Öffnen', '/app?page=auftrag&id=' . $jobId) ?></span>
              <?php if ($shape === 'bar' || $shape === 'marker') : ?>
                <span class="dg-gantt__open"><?= CrmDataTable::actionButton('Verschieben', '/app?page=auftraege-zeitplan&verschieben=' . $jobId . '&von=' . rawurlencode($from) . '&bis=' . rawurlencode($to) . '&massstab=' . rawurlencode($scale)) ?></span>
              <?php endif; ?>
            <?php endif; ?>
          </div>
          <div class="dg-gantt__track">
                <?php if ($offset > 0 && $span > 0) : ?>
            <div class="<?= View::escape($barClass) ?>" style="--dg-gantt-offset: <?= $offset ?>; --dg-gantt-span: <?= $span ?>;"></div>
                <?php endif; ?>
          </div>
        </div>
            <?php endforeach; ?>
      </div>

            <?php
            CrmDataTable::make(
                [
                    [
                        'key' => 'label',
                        'label' => 'Bezeichnung',
                        'cell' => static function (array $row): string {
                            $label = trim((string) ($row['label'] ?? ''));
                            $html = View::escape($label !== '' ? $label : '—');
                            $hint = trim((string) ($row['hint'] ?? ''));
                            if ($hint !== '') {
                                $html .= ' <span class="dg-field-hint">' . View::escape($hint) . '</span>';
                            }

                            return $html;
                        },
                    ],
                    [
                        'key' => 'start_date',
                        'label' => 'Beginn',
                        'cell' => static function (array $row) use ($fmtDate): string {
                            return View::escape($fmtDate((string) ($row['start_date'] ?? '')));
                        },
                    ],
                    [
                        'key' => 'due_date',
                        'label' => 'Frist',
                        'cell' => static function (array $row) use ($fmtDate): string {
                            $date = View::escape($fmtDate((string) ($row['due_date'] ?? '')));
                            if (empty($row['overdue'])) {
                                return $date;
                            }

                            return $date . ' <span class="dg-badge dg-badge--error">überfällig</span>';
                        },
                    ],
                    [
                        'key' => 'status_label',
                        'label' => 'Stand',
                        'cell' => static function (array $row): string {
                            $statusLabel = trim((string) ($row['status_label'] ?? ''));

                            return View::escape($statusLabel !== '' ? $statusLabel : '—');
                        },
                    ],
                ],
                $rows,
                null,
                'Keine Aufträge in diesem Zeitraum.',
                false,
                static function (array $row) use ($from, $to, $scale): string {
                    $jobId = (int) ($row['id'] ?? 0);
                    if ($jobId < 1) {
                        return '—';
                    }

                    $html = CrmDataTable::actionButton('Öffnen', '/app?page=auftrag&id=' . $jobId);
                    $shape = (string) ($row['shape'] ?? '');
                    if ($shape === 'bar' || $shape === 'marker') {
                        $html .= CrmDataTable::actionButton(
                            'Verschieben',
                            '/app?page=auftraege-zeitplan&verschieben=' . $jobId
                                . '&von=' . rawurlencode($from)
                                . '&bis=' . rawurlencode($to)
                                . '&massstab=' . rawurlencode($scale)
                        );
                    }

                    return $html;
                }
            )->render();
            }

            if (is_array($scheduleMove)) {
                $moveQuery = 'von=' . rawurlencode($from)
                    . '&bis=' . rawurlencode($to)
                    . '&massstab=' . rawurlencode($scale)
                    . '&status=' . rawurlencode($statusFilter)
                    . '&verantwortlich=' . ($ownerUserId > 0 ? (string) $ownerUserId : '')
                    . '&ueberfaellig=' . ($overdueOnly ? '1' : '');
                $moveHidden = [
                    ['name' => 'von', 'value' => $from],
                    ['name' => 'bis', 'value' => $to],
                    ['name' => 'massstab', 'value' => $scale],
                    ['name' => 'status', 'value' => $statusFilter],
                    ['name' => 'verantwortlich', 'value' => $ownerUserId > 0 ? (string) $ownerUserId : ''],
                    ['name' => 'ueberfaellig', 'value' => $overdueOnly ? '1' : ''],
                ];
                View::partial('partials/auftrag-zeitplan-verschieben', [
                    'scheduleMove' => $scheduleMove,
                    'scheduleMoveAction' => '/app?page=auftraege-zeitplan&' . $moveQuery,
                    'scheduleMoveCancel' => '/app?page=auftraege-zeitplan&' . $moveQuery,
                    'scheduleMoveHidden' => $moveHidden,
                    'fmtDate' => $fmtDate,
                ]);
            }
        }, $limited ? $total : count($rows), true),
    ],
    $toolbar,
    $flash ?? null
)->render();
