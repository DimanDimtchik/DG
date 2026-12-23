<?php
/**
 * Schritte am einzelnen Vorgang. Tabelle, Balken und Abhängigkeit Ende vor Anfang.
 * Meilenstein und Einsatz erscheinen nur als Marke. Der Zeitplan legt keinen Termin an.
 *
 * @var int $jobId
 * @var array<string, mixed>|null $orderJobStepChart
 * @var list<array<string, mixed>> $orderJobStepRows
 * @var list<array<string, mixed>> $orderJobStepLinks
 * @var array<string, mixed>|null $orderJobStepEdit
 * @var list<array<string, mixed>> $orderJobScheduleMarks
 * @var bool $orderJobCanOpenCalendar
 * @var array<string, mixed>|null $orderJobScheduleMove
 * @var callable $fmtDate
 */
$jobId = (int) ($jobId ?? 0);
$chart = is_array($orderJobStepChart ?? null) ? $orderJobStepChart : [];
$stepRows = is_array($orderJobStepRows ?? null) ? $orderJobStepRows : [];
$linkRows = is_array($orderJobStepLinks ?? null) ? $orderJobStepLinks : [];
$edit = is_array($orderJobStepEdit ?? null) ? $orderJobStepEdit : null;
$markRows = is_array($orderJobScheduleMarks ?? null) ? $orderJobScheduleMarks : [];
$canOpenCalendar = !empty($orderJobCanOpenCalendar);
$scheduleMove = is_array($orderJobScheduleMove ?? null) ? $orderJobScheduleMove : null;
$showMarks = OrderJobScheduleMarkService::milestonesOn() || OrderJobScheduleMarkService::dispatchOn();
$columns = is_array($chart['columns'] ?? null) ? $chart['columns'] : [];
$chartRows = is_array($chart['rows'] ?? null) ? $chart['rows'] : [];
$scale = OrderJobScheduleService::normalizeScale((string) ($chart['scale'] ?? ''));
$colCount = count($columns);
?>
<section class="dg-panel">
  <h2 class="dg-subsection-title"><?= OrderUiText::e('Schritte') ?></h2>
  <p class="dg-field-hint"><?= OrderUiText::e('Schritte planen die Bearbeitung. Ein leerer Beginn wird nicht ergänzt. Das Ende darf nicht vor dem Beginn liegen.') ?></p>

  <form class="dg-form dg-mb-4" method="get" action="/app">
    <input type="hidden" name="page" value="auftrag">
    <input type="hidden" name="id" value="<?= $jobId ?>">
    <?php if (is_array($edit)) : ?>
      <input type="hidden" name="schritt" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <?php endif; ?>
    <div class="dg-form-grid">
      <label class="dg-field">
        <span><?= OrderUiText::e('Maßstab') ?></span>
        <select name="massstab">
          <option value="tag"<?= $scale === 'tag' ? ' selected' : '' ?>><?= OrderUiText::e('Tag') ?></option>
          <option value="woche"<?= $scale === 'woche' ? ' selected' : '' ?>><?= OrderUiText::e('Woche') ?></option>
        </select>
      </label>
      <?php
      $helpFieldPage = 'auftrag';
      $helpFieldTab = '';
      $helpFieldName = 'massstab';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Anzeigen') ?></button>
    </div>
  </form>

  <?php if ($colCount > 0 && $chartRows !== []) : ?>
    <div class="dg-gantt dg-mb-4" style="--dg-gantt-cols: <?= $colCount ?>;">
      <div class="dg-gantt__head">
        <div class="dg-gantt__label"><?= OrderUiText::e('Schritt') ?></div>
        <div class="dg-gantt__axis">
          <?php foreach ($columns as $column) : ?>
            <div class="dg-gantt__tick"><?= View::escape((string) ($column['label'] ?? '')) ?></div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php foreach ($chartRows as $row) :
          $shape = (string) ($row['shape'] ?? '');
          $kind = (string) ($row['kind'] ?? '');
          $markId = (int) ($row['id'] ?? 0);
          $offset = (int) ($row['offset'] ?? 0);
          $span = (int) ($row['span'] ?? 0);
          $hint = trim((string) ($row['hint'] ?? ''));
          $overdue = !empty($row['overdue']);
          $done = !empty($row['done']);
          $barClass = 'dg-gantt__bar';
          if ($shape === 'marker') {
              $barClass .= ' dg-gantt__bar--marker';
          }
          if ($done) {
              $barClass .= ' dg-gantt__bar--done';
          }
          if ($overdue) {
              $barClass .= ' dg-gantt__bar--overdue';
          }
          ?>
        <div class="dg-gantt__row">
          <div class="dg-gantt__label">
            <span class="dg-gantt__name"><?= View::escape((string) ($row['label'] ?? '')) ?></span>
            <span class="dg-gantt__status"><?= View::escape(OrderUiText::shown((string) ($row['status_label'] ?? ''))) ?></span>
            <?php if ($hint !== '') : ?>
              <span class="dg-gantt__hint"><?= View::escape(OrderUiText::message($hint)) ?></span>
            <?php endif; ?>
            <?php if ($overdue) : ?>
              <span class="dg-gantt__hint"><?= OrderUiText::e('überfällig') ?></span>
            <?php endif; ?>
            <?php if ($done) : ?>
              <span class="dg-gantt__hint"><?= OrderUiText::e('fertig') ?></span>
            <?php endif; ?>
            <?php if ($kind === 'milestone' && $markId > 0) : ?>
              <span class="dg-gantt__open"><?= CrmDataTable::actionButton(OrderUiText::shown('Meilenstein öffnen'), '/app?page=auftrag&id=' . $jobId . '#meilenstein-' . $markId) ?></span>
            <?php elseif ($kind === 'dispatch' && $markId > 0 && $canOpenCalendar) : ?>
              <span class="dg-gantt__open"><?= CrmDataTable::actionButton(OrderUiText::shown('Termin öffnen'), '/app?page=terminkalender&action=view&id=' . $markId) ?></span>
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
  <?php endif; ?>

  <?php
    $stepJobId = $jobId;
    CrmDataTable::make(
        [
            [
                'key' => 'label',
                'label' => OrderUiText::shown('Bezeichnung'),
                'cell' => static function (array $row): string {
                    $label = trim((string) ($row['label'] ?? ''));
                    $html = View::escape($label !== '' ? $label : '—');
                    $hint = trim((string) ($row['hint'] ?? ''));
                    if ($hint !== '') {
                        $html .= ' <span class="dg-field-hint">' . View::escape(OrderUiText::message($hint)) . '</span>';
                    }

                    return $html;
                },
            ],
            [
                'key' => 'start_date',
                'label' => OrderUiText::shown('Beginn'),
                'cell' => static function (array $row) use ($fmtDate): string {
                    return View::escape($fmtDate((string) ($row['start_date'] ?? '')));
                },
            ],
            [
                'key' => 'end_date',
                'label' => OrderUiText::shown('Ende'),
                'cell' => static function (array $row) use ($fmtDate): string {
                    $date = View::escape($fmtDate((string) ($row['end_date'] ?? '')));
                    if (empty($row['overdue'])) {
                        return $date;
                    }

                    return $date . ' <span class="dg-badge dg-badge--error">' . OrderUiText::e('überfällig') . '</span>';
                },
            ],
            [
                'key' => 'status_label',
                'label' => OrderUiText::shown('Stand'),
                'cell' => static function (array $row): string {
                    $status = trim((string) ($row['status_label'] ?? ''));

                    return View::escape($status !== '' ? OrderUiText::shown($status) : '—');
                },
            ],
        ],
        $stepRows,
        null,
        OrderUiText::shown('Noch kein Schritt an diesem Auftrag.'),
        false,
        static function (array $row) use ($stepJobId): string {
            $stepId = (int) ($row['id'] ?? 0);
            if ($stepId < 1) {
                return '—';
            }
            $html = CrmDataTable::actionButton(
                OrderUiText::shown('Ändern'),
                '/app?page=auftrag&id=' . $stepJobId . '&schritt=' . $stepId
            );
            $shape = (string) ($row['shape'] ?? '');
            if ($shape === 'bar' || $shape === 'marker') {
                $html .= CrmDataTable::actionButton(
                    OrderUiText::shown('Verschieben'),
                    '/app?page=auftrag&id=' . $stepJobId . '&verschieben=schritt&schritt_id=' . $stepId
                );
            }
            $action = !empty($row['done']) ? 'order_job_step_reopen' : 'order_job_step_done';
            $label = !empty($row['done']) ? OrderUiText::shown('Wieder öffnen') : OrderUiText::shown('Fertig');
            $html .= '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $stepJobId . '">'
                . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                . '<input type="hidden" name="id" value="' . $stepJobId . '">'
                . '<input type="hidden" name="step_id" value="' . $stepId . '">'
                . '<input type="hidden" name="' . $action . '" value="1">'
                . '<button type="submit" class="dg-button dg-button--small">' . View::escape($label) . '</button>'
                . '</form>';
            $html .= '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $stepJobId . '">'
                . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                . '<input type="hidden" name="id" value="' . $stepJobId . '">'
                . '<input type="hidden" name="step_id" value="' . $stepId . '">'
                . '<input type="hidden" name="order_job_step_remove" value="1">'
                . '<button type="submit" class="dg-button dg-button--small">' . OrderUiText::e('Entfernen') . '</button>'
                . '</form>';

            return $html;
        }
    )->render();
  ?>

  <?php if (is_array($scheduleMove) && (string) ($scheduleMove['kind'] ?? '') === 'step') : ?>
    <?php View::partial('partials/auftrag-zeitplan-verschieben', [
        'scheduleMove' => $scheduleMove,
        'scheduleMoveAction' => '/app?page=auftrag&id=' . $jobId,
        'scheduleMoveCancel' => '/app?page=auftrag&id=' . $jobId,
        'scheduleMoveHidden' => [],
        'fmtDate' => $fmtDate,
    ]); ?>
  <?php endif; ?>

  <?php if (is_array($edit)) : ?>
    <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="id" value="<?= $jobId ?>">
      <input type="hidden" name="step_id" value="<?= (int) ($edit['id'] ?? 0) ?>">
      <input type="hidden" name="order_job_step_save" value="1">
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= OrderUiText::e('Bezeichnung') ?></span>
          <input type="text" name="step_title" maxlength="191" required value="<?= View::escape((string) ($edit['title'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'auftrag';
        $helpFieldTab = '';
        $helpFieldName = 'step_title';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= OrderUiText::e('Beginn') ?></span>
          <input type="date" name="step_start_date" value="<?= View::escape((string) ($edit['start_date'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'auftrag';
        $helpFieldTab = '';
        $helpFieldName = 'step_start_date';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= OrderUiText::e('Ende') ?></span>
          <input type="date" name="step_end_date" value="<?= View::escape((string) ($edit['end_date'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'auftrag';
        $helpFieldTab = '';
        $helpFieldName = 'step_end_date';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <p class="dg-field-hint"><?= OrderUiText::e('Leere Felder bleiben leer. Das Ende darf nicht vor dem Beginn liegen.') ?></p>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Schritt speichern') ?></button>
        <a class="dg-button" href="/app?page=auftrag&amp;id=<?= $jobId ?>"><?= OrderUiText::e('Abbrechen') ?></a>
      </div>
    </form>
  <?php endif; ?>

  <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="id" value="<?= $jobId ?>">
    <input type="hidden" name="order_job_step_create" value="1">
    <div class="dg-form-grid">
      <label class="dg-field dg-field--wide">
        <span><?= OrderUiText::e('Bezeichnung') ?></span>
        <input type="text" name="step_title" maxlength="191" required>
      </label>
      <?php
      $helpFieldPage = 'auftrag';
      $helpFieldTab = '';
      $helpFieldName = 'step_title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= OrderUiText::e('Beginn') ?></span>
        <input type="date" name="step_start_date">
      </label>
      <?php
      $helpFieldPage = 'auftrag';
      $helpFieldTab = '';
      $helpFieldName = 'step_start_date';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= OrderUiText::e('Ende') ?></span>
        <input type="date" name="step_end_date">
      </label>
      <?php
      $helpFieldPage = 'auftrag';
      $helpFieldTab = '';
      $helpFieldName = 'step_end_date';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
    <p class="dg-field-hint"><?= OrderUiText::e('Der Schritt bleibt am Auftrag und ändert keinen Beleg.') ?></p>
    <div class="dg-form-actions">
      <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Schritt anlegen') ?></button>
    </div>
  </form>
</section>

<section class="dg-panel">
  <h2 class="dg-subsection-title"><?= OrderUiText::e('Abhängigkeiten') ?></h2>
  <p class="dg-field-hint"><?= OrderUiText::e('Der Nachfolger beginnt erst am Tag nach dem Ende des Vorgängers. Eine Abhängigkeit verschiebt keine Tage. Beide Schritte brauchen Beginn und Ende.') ?></p>

  <?php
    $linkJobId = $jobId;
    CrmDataTable::make(
        [
            [
                'key' => 'predecessor_title',
                'label' => OrderUiText::shown('Vorgänger'),
                'cell' => static function (array $row): string {
                    $title = trim((string) ($row['predecessor_title'] ?? ''));

                    return View::escape($title !== '' ? $title : '—');
                },
            ],
            [
                'key' => 'predecessor_end',
                'label' => OrderUiText::shown('Ende Vorgänger'),
                'cell' => static function (array $row) use ($fmtDate): string {
                    return View::escape($fmtDate((string) ($row['predecessor_end'] ?? '')));
                },
            ],
            [
                'key' => 'successor_title',
                'label' => OrderUiText::shown('Nachfolger'),
                'cell' => static function (array $row): string {
                    $title = trim((string) ($row['successor_title'] ?? ''));

                    return View::escape($title !== '' ? $title : '—');
                },
            ],
            [
                'key' => 'successor_start',
                'label' => OrderUiText::shown('Beginn Nachfolger'),
                'cell' => static function (array $row) use ($fmtDate): string {
                    return View::escape($fmtDate((string) ($row['successor_start'] ?? '')));
                },
            ],
        ],
        $linkRows,
        null,
        OrderUiText::shown('Noch keine Abhängigkeit an diesem Auftrag.'),
        false,
        static function (array $row) use ($linkJobId): string {
            $linkId = (int) ($row['id'] ?? 0);
            if ($linkId < 1) {
                return '—';
            }

            return '<form class="dg-form" method="post" action="/app?page=auftrag&amp;id=' . $linkJobId . '">'
                . '<input type="hidden" name="_csrf" value="' . View::escape(Csrf::token()) . '">'
                . '<input type="hidden" name="id" value="' . $linkJobId . '">'
                . '<input type="hidden" name="link_id" value="' . $linkId . '">'
                . '<input type="hidden" name="order_job_step_link_remove" value="1">'
                . '<button type="submit" class="dg-button dg-button--small">' . OrderUiText::e('Lösen') . '</button>'
                . '</form>';
        }
    )->render();
  ?>

  <?php if (count($stepRows) >= 2) : ?>
    <form class="dg-form" method="post" action="/app?page=auftrag&amp;id=<?= $jobId ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="id" value="<?= $jobId ?>">
      <input type="hidden" name="order_job_step_link_add" value="1">
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= OrderUiText::e('Vorgänger') ?></span>
          <select name="predecessor_step_id" required>
            <option value=""><?= OrderUiText::e('Bitte wählen') ?></option>
            <?php foreach ($stepRows as $stepOption) : ?>
              <option value="<?= (int) ($stepOption['id'] ?? 0) ?>"><?= View::escape((string) ($stepOption['label'] ?? '')) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'auftrag';
        $helpFieldTab = '';
        $helpFieldName = 'predecessor_step_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= OrderUiText::e('Nachfolger') ?></span>
          <select name="successor_step_id" required>
            <option value=""><?= OrderUiText::e('Bitte wählen') ?></option>
            <?php foreach ($stepRows as $stepOption) : ?>
              <option value="<?= (int) ($stepOption['id'] ?? 0) ?>"><?= View::escape((string) ($stepOption['label'] ?? '')) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'auftrag';
        $helpFieldTab = '';
        $helpFieldName = 'successor_step_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <p class="dg-field-hint"><?= OrderUiText::e('Die Abhängigkeit gilt nur zwischen Schritten dieses Auftrags.') ?></p>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"><?= OrderUiText::e('Abhängigkeit anlegen') ?></button>
      </div>
    </form>
  <?php else : ?>
    <p class="dg-field-hint"><?= OrderUiText::e('Mindestens zwei Schritte sind nötig, bevor eine Abhängigkeit gesetzt werden kann.') ?></p>
  <?php endif; ?>
</section>

<?php if ($showMarks) : ?>
<section class="dg-panel">
  <h2 class="dg-subsection-title"><?= OrderUiText::e('Marken') ?></h2>
  <p class="dg-field-hint"><?= OrderUiText::e('Meilenstein und Einsatz werden nur gelesen. Ein offener Meilenstein hat keinen eigenen Tag. Der Zeitplan legt keinen Termin an.') ?></p>
  <?php
    $markJobId = $jobId;
    $markCanOpenCalendar = $canOpenCalendar;
    CrmDataTable::make(
        [
            [
                'key' => 'label',
                'label' => OrderUiText::shown('Bezeichnung'),
                'cell' => static function (array $row): string {
                    $label = trim((string) ($row['label'] ?? ''));
                    $html = View::escape($label !== '' ? $label : '—');
                    $hint = trim((string) ($row['hint'] ?? ''));
                    if ($hint !== '') {
                        $html .= ' <span class="dg-field-hint">' . View::escape(OrderUiText::message($hint)) . '</span>';
                    }

                    return $html;
                },
            ],
            [
                'key' => 'kind',
                'label' => OrderUiText::shown('Art'),
                'cell' => static function (array $row): string {
                    $kind = (string) ($row['kind'] ?? '');
                    if ($kind === 'milestone') {
                        return OrderUiText::shown('Meilenstein');
                    }
                    if ($kind === 'dispatch') {
                        return OrderUiText::shown('Einsatz');
                    }

                    return '—';
                },
            ],
            [
                'key' => 'marker_date',
                'label' => OrderUiText::shown('Tag'),
                'cell' => static function (array $row) use ($fmtDate): string {
                    return View::escape($fmtDate((string) ($row['marker_date'] ?? '')));
                },
            ],
            [
                'key' => 'status_label',
                'label' => OrderUiText::shown('Stand'),
                'cell' => static function (array $row): string {
                    $status = trim((string) ($row['status_label'] ?? ''));

                    return View::escape($status !== '' ? OrderUiText::shown($status) : '—');
                },
            ],
        ],
        $markRows,
        null,
        OrderUiText::shown('Keine Marke an diesem Auftrag.'),
        false,
        static function (array $row) use ($markJobId, $markCanOpenCalendar): string {
            $id = (int) ($row['id'] ?? 0);
            $kind = (string) ($row['kind'] ?? '');
            if ($kind === 'milestone' && $id > 0) {
                return CrmDataTable::actionButton(
                    OrderUiText::shown('Meilenstein öffnen'),
                    '/app?page=auftrag&id=' . $markJobId . '#meilenstein-' . $id
                );
            }
            if ($kind === 'dispatch' && $id > 0 && $markCanOpenCalendar) {
                return CrmDataTable::actionButton(
                    OrderUiText::shown('Termin öffnen'),
                    '/app?page=terminkalender&action=view&id=' . $id
                );
            }

            return '—';
        }
    )->render();
  ?>
</section>
<?php endif; ?>
