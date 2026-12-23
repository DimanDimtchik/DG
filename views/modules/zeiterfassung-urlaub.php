<?php
/**
 * Z4c Urlaub: Antrag + eigene Liste; HR: Freigabe + Anspruch.
 *
 * @var int|null $timeVacContactId
 * @var string $timeVacContactLabel
 * @var int $timeVacYear
 * @var array<string, mixed> $timeVacBalance
 * @var list<array<string, mixed>> $timeVacOwnList
 * @var list<array<string, mixed>> $timeVacPending
 * @var list<array{id: int, label: string}> $timeVacStaffOptions
 * @var int|null $timeVacEntContactId
 * @var array<string, mixed>|null $timeVacEntBalance
 * @var bool $timeVacCanTeam
 * @var bool $timeVacCanApprove
 * @var list<array<string, mixed>> $timeVacPlanningStats
 * @var float $timeVacPlanningThreshold
 * @var array{type: string, message: string}|null $flash
 */
$contactId = (int) ($timeVacContactId ?? 0);
$label = (string) ($timeVacContactLabel ?? '');
$year = (int) ($timeVacYear ?? (int) date('Y'));
$balance = is_array($timeVacBalance ?? null) ? $timeVacBalance : [];
$timeVacExtraQuery = ['year' => $year];
$timeVacOwnPaged = is_array($timeVacOwnPaged ?? null) ? $timeVacOwnPaged : null;
if ($timeVacOwnPaged !== null && isset($timeVacOwnPaged['items'])) {
    $ownList = $timeVacOwnPaged['items'];
    $vacOwnTotal = (int) ($timeVacOwnPaged['total'] ?? count($ownList));
    $vacOwnPageNum = (int) ($timeVacOwnPaged['page'] ?? 1);
    $vacOwnTotalPages = (int) ($timeVacOwnPaged['total_pages'] ?? 1);
    $vacOwnPerPageKey = (string) ($timeVacOwnPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $ownList = is_array($timeVacOwnList ?? null) ? $timeVacOwnList : [];
    $ownList = array_values(array_filter(
        $ownList,
        static fn ($r): bool => is_array($r) && (string) ($r['type'] ?? '') === 'vacation'
    ));
    $vacOwnTotal = count($ownList);
    $vacOwnPageNum = 1;
    $vacOwnTotalPages = 1;
    $vacOwnPerPageKey = ListPagination::DEFAULT;
}
$timeVacPendingPaged = is_array($timeVacPendingPaged ?? null) ? $timeVacPendingPaged : null;
if ($timeVacPendingPaged !== null && isset($timeVacPendingPaged['items'])) {
    $pending = $timeVacPendingPaged['items'];
    $vacPendingTotal = (int) ($timeVacPendingPaged['total'] ?? count($pending));
    $vacPendingPageNum = (int) ($timeVacPendingPaged['page'] ?? 1);
    $vacPendingTotalPages = (int) ($timeVacPendingPaged['total_pages'] ?? 1);
    $vacPendingPerPageKey = (string) ($timeVacPendingPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $pending = is_array($timeVacPending ?? null) ? $timeVacPending : [];
    $vacPendingTotal = count($pending);
    $vacPendingPageNum = 1;
    $vacPendingTotalPages = 1;
    $vacPendingPerPageKey = ListPagination::DEFAULT;
}
$staff = is_array($timeVacStaffOptions ?? null) ? $timeVacStaffOptions : [];
$canTeam = !empty($timeVacCanTeam);
$canApprove = !empty($timeVacCanApprove);
$entCid = (int) ($timeVacEntContactId ?? 0);
$entBal = is_array($timeVacEntBalance ?? null) ? $timeVacEntBalance : null;
$planningStats = is_array($timeVacPlanningStats ?? null) ? $timeVacPlanningStats : [];
$planningThreshold = (float) ($timeVacPlanningThreshold ?? 60);
$belowCount = 0;
foreach ($planningStats as $ps) {
    if (!empty($ps['below_threshold'])) {
        $belowCount++;
    }
}

$staffLabel = static function (int $cid) use ($staff): string {
    foreach ($staff as $opt) {
        if ((int) ($opt['id'] ?? 0) === $cid) {
            return (string) ($opt['label'] ?? ('#' . $cid));
        }
    }

    return '#' . $cid;
};
?>
<div class="dg-wrap dg-zeiterfassung-urlaub">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Urlaub') ?></h1>
      <p class="dg-lead">Antrag, Restanspruch<?= $canTeam ? ', Freigabe' : '' ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=zeiterfassung"><?= HrUiText::e('Stempeluhr') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-monat"><?= HrUiText::e('Monatsblatt') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit"><?= HrUiText::e('Abwesenheit') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-rueckstellung"><?= HrUiText::e('Rückstellungen') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport"><?= HrUiText::e('Lohn-Export') ?></a>
      <?php if ($canTeam) : ?>
        <a class="dg-button" href="/app?page=zeiterfassung-team"><?= HrUiText::e('Team heute') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if ($contactId < 1) : ?>
    <div class="dg-flash dg-flash--warning">
      Kein Mitarbeiter-Kontakt verknüpft — Antrag nicht möglich.
      Bitte in <a href="/app?page=kontakte"><?= HrUiText::e('Kontakte') ?></a> Rolle Mitarbeiter und Login abstimmen.
    </div>
  <?php else : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title">Restanspruch <?= (int) $year ?> — <?= View::escape($label !== '' ? $label : ('#' . $contactId)) ?></h2>
      <p>
        Anspruch: <strong><?= View::escape(number_format((float) ($balance['days_entitled'] ?? 0), 1, ',', '')) ?></strong>
        · Übertrag: <strong><?= View::escape(number_format((float) ($balance['days_carried'] ?? 0), 1, ',', '')) ?></strong>
        · Genommen: <strong><?= View::escape(number_format((float) ($balance['days_used'] ?? 0), 1, ',', '')) ?></strong>
        · Rest: <strong><?= View::escape(number_format((float) ($balance['days_rest'] ?? 0), 1, ',', '')) ?></strong>
      </p>
      <p class="dg-field-hint"><?= HrUiText::e('Werktage Mo–Fr (ohne Feiertage). Halbe Tage möglich.') ?></p>
    </section>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Urlaub beantragen') ?></h2>
      <form method="post" action="/app?page=zeiterfassung-urlaub" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="vacation_action" value="request">
        <div class="dg-form-row">
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Von') ?></span>
            <input type="date" name="date_from" required>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-urlaub';
          $helpFieldTab = '';
          $helpFieldName = 'date_from';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Bis') ?></span>
            <input type="date" name="date_to" required>
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-urlaub';
          $helpFieldTab = '';
          $helpFieldName = 'date_to';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field dg-field--checkbox">
            <span class="dg-field-label"><?= HrUiText::e('Halber Tag') ?></span>
            <input type="checkbox" name="half_day" value="1">
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-urlaub';
          $helpFieldTab = '';
          $helpFieldName = 'half_day';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Begründung') ?></span>
          <textarea name="reason" rows="2" required maxlength="500" placeholder="<?= HrUiText::e('z. B. Erholung / Familienurlaub') ?>"></textarea>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-urlaub';
        $helpFieldTab = '';
        $helpFieldName = 'reason';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--checkbox" style="display:flex;gap:0.5rem;align-items:flex-start">
          <input type="checkbox" name="acknowledge" value="1" required class="dg-mt-1">
          <span><?= View::escape(TimeAbsenceService::requestAcknowledgeText('vacation') ?? '') ?></span>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-urlaub';
        $helpFieldTab = '';
        $helpFieldName = 'acknowledge';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Antrag senden') ?></button>
      </form>
    </section>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Meine Anträge') ?></h2>
      <?php if ($ownList === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Noch keine Urlaubseinträge.') ?></p>
      <?php else : ?>
        <?php
          View::partial('partials/list-per-page', [
              'total' => $vacOwnTotal,
              'perPageKey' => $vacOwnPerPageKey,
              'listPage' => 'zeiterfassung-urlaub',
              'extraQuery' => $timeVacExtraQuery,
          ]);
        ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Zeitraum') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Tage') ?></th>
                <th><?= HrUiText::e('Status') ?></th>
                <th><?= HrUiText::e('Grund') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ownList as $row) : ?>
                <tr>
                  <td>
                    <?= View::escape(View::formatDateLabel((string) ($row['date_from'] ?? ''))) ?>
                    – <?= View::escape(View::formatDateLabel((string) ($row['date_to'] ?? ''))) ?>
                  </td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['days_count'] ?? 0), 1, ',', '')) ?></td>
                  <td><?= View::escape(TimeVacationService::statusLabel((string) ($row['status'] ?? ''))) ?></td>
                  <td><?= View::escape((string) ($row['reason'] ?? '')) ?></td>
                  <td>
                    <?php if ((string) ($row['status'] ?? '') === 'requested') : ?>
                      <form method="post" action="/app?page=zeiterfassung-urlaub" style="display:inline" onsubmit="return confirm('Antrag zurückziehen?');">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="vacation_action" value="cancel">
                        <input type="hidden" name="absence_id" value="<?= (int) ($row['id'] ?? 0) ?>">
                        <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Zurückziehen') ?></button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php
          View::partial('partials/list-pagination-nav', [
              'total' => $vacOwnTotal,
              'page' => $vacOwnPageNum,
              'totalPages' => $vacOwnTotalPages,
              'perPageKey' => $vacOwnPerPageKey,
              'listPage' => 'zeiterfassung-urlaub',
              'extraQuery' => $timeVacExtraQuery,
          ]);
        ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php if ($canApprove) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Offene Freigaben') ?></h2>
      <?php if ($pending === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Keine offenen Urlaubsanträge.') ?></p>
      <?php else : ?>
        <?php
          View::partial('partials/list-per-page', [
              'total' => $vacPendingTotal,
              'perPageKey' => $vacPendingPerPageKey,
              'listPage' => 'zeiterfassung-urlaub',
              'extraQuery' => $timeVacExtraQuery,
          ]);
        ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Mitarbeiter') ?></th>
                <th><?= HrUiText::e('Zeitraum') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Tage') ?></th>
                <th><?= HrUiText::e('Grund') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($pending as $row) : ?>
                <?php $cid = (int) ($row['contact_id'] ?? 0); ?>
                <tr>
                  <td><?= View::escape($staffLabel($cid)) ?></td>
                  <td>
                    <?= View::escape(View::formatDateLabel((string) ($row['date_from'] ?? ''))) ?>
                    – <?= View::escape(View::formatDateLabel((string) ($row['date_to'] ?? ''))) ?>
                  </td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['days_count'] ?? 0), 1, ',', '')) ?></td>
                  <td><?= View::escape((string) ($row['reason'] ?? '')) ?></td>
                  <td>
                    <form method="post" action="/app?page=zeiterfassung-urlaub" style="display:inline">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="vacation_action" value="approve">
                      <input type="hidden" name="absence_id" value="<?= (int) ($row['id'] ?? 0) ?>">
                      <button type="submit" class="dg-button dg-button--small dg-button--primary"><?= HrUiText::e('Genehmigen') ?></button>
                    </form>
                    <form method="post" action="/app?page=zeiterfassung-urlaub" class="dg-form dg-mt-1" style="display:inline-block">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="vacation_action" value="reject">
                      <input type="hidden" name="absence_id" value="<?= (int) ($row['id'] ?? 0) ?>">
                      <input type="text" name="reason" required maxlength="500" placeholder="<?= HrUiText::e('Ablehnungsgrund') ?>" style="min-width:10rem">
                      <?php
                      $helpFieldPage = 'zeiterfassung-urlaub';
                      $helpFieldTab = '';
                      $helpFieldName = 'reason';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Ablehnen') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php
          View::partial('partials/list-pagination-nav', [
              'total' => $vacPendingTotal,
              'page' => $vacPendingPageNum,
              'totalPages' => $vacPendingTotalPages,
              'perPageKey' => $vacPendingPerPageKey,
              'listPage' => 'zeiterfassung-urlaub',
              'extraQuery' => $timeVacExtraQuery,
          ]);
        ?>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php if ($canTeam) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title">Urlaubsplanung <?= (int) $year ?></h2>
      <p class="dg-field-hint">
        Geplant = beantragt + genehmigt. Schwelle:
        <?= View::escape(number_format($planningThreshold, 0, ',', '')) ?>&nbsp;%
        des Anspruchs inkl. Übertrag.
        <?php if ($belowCount > 0) : ?>
          · <strong><?= (int) $belowCount ?></strong> unter der Schwelle.
        <?php endif; ?>
      </p>
      <?php if ($planningStats === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Keine Mitarbeiter-Kontakte.') ?></p>
      <?php else : ?>
        <form method="post" action="/app?page=zeiterfassung-urlaub" class="dg-form dg-form--inline dg-mb-4">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="vacation_action" value="send_planning_reminder">
          <input type="hidden" name="year" value="<?= (int) $year ?>">
          <button type="submit" class="dg-button dg-button--primary"<?= $belowCount < 1 ? ' disabled' : '' ?>
                  onclick="return confirm('Erinnerung an alle unter der Schwelle senden?');">
            Erinnerung an alle unter <?= View::escape(number_format($planningThreshold, 0, ',', '')) ?>&nbsp;% senden
          </button>
        </form>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Mitarbeiter') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Anspruch') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Geplant') ?></th>
                <th class="dg-table__num"><?= HrUiText::e('Davon genehmigt') ?></th>
                <th class="dg-table__num">%</th>
                <th><?= HrUiText::e('Status') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($planningStats as $row) : ?>
                <?php
                  $cid = (int) ($row['contact_id'] ?? 0);
                  $pct = $row['percent'];
                  $below = !empty($row['below_threshold']);
                  $budget = (float) ($row['days_budget'] ?? 0);
                ?>
                <tr<?= $below ? ' class="dg-row--warn"' : '' ?>>
                  <td>
                    <?= View::escape((string) ($row['label'] ?? '')) ?>
                    <?php if ($cid > 0) : ?>
                      <a class="dg-muted" href="/app?page=kontakte&amp;id=<?= $cid ?>"><?= HrUiText::e('Akte') ?></a>
                    <?php endif; ?>
                  </td>
                  <td class="dg-table__num"><?= View::escape(number_format($budget, 1, ',', '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['days_planned'] ?? 0), 1, ',', '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(number_format((float) ($row['days_approved'] ?? 0), 1, ',', '')) ?></td>
                  <td class="dg-table__num">
                    <?= $pct === null
                        ? '—'
                        : View::escape(number_format((float) $pct, 1, ',', '')) . '&nbsp;%' ?>
                  </td>
                  <td>
                    <?php if ($budget <= 0) : ?>
                      <span class="dg-muted"><?= HrUiText::e('Kein Anspruch') ?></span>
                    <?php elseif ($below) : ?>
                      <span class="dg-badge dg-badge--pending"><?= HrUiText::e('unter Schwelle') ?></span>
                    <?php else : ?>
                      <span class="dg-badge">ok</span>
                    <?php endif; ?>
                    <?php if (!empty($row['last_reminder_sent_at'])) : ?>
                      <div class="dg-muted" style="font-size:.8rem">
                        Erinnerung: <?= View::escape(View::formatDateTimeLabel((string) $row['last_reminder_sent_at'])) ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($below && $budget > 0) : ?>
                      <form method="post" action="/app?page=zeiterfassung-urlaub" style="display:inline">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="vacation_action" value="send_planning_reminder">
                        <input type="hidden" name="year" value="<?= (int) $year ?>">
                        <input type="hidden" name="reminder_contact_id" value="<?= $cid ?>">
                        <button type="submit" class="dg-button dg-button--small"><?= HrUiText::e('Erinnern') ?></button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Jahresanspruch pflegen') ?></h2>
      <form method="get" action="/app" class="dg-form dg-form--inline">
        <input type="hidden" name="page" value="zeiterfassung-urlaub">
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Mitarbeiter') ?></span>
          <select name="ent_contact_id" onchange="this.form.submit()">
            <option value=""><?= HrUiText::e('— wählen —') ?></option>
            <?php foreach ($staff as $opt) : ?>
              <option value="<?= (int) ($opt['id'] ?? 0) ?>"<?= (int) ($opt['id'] ?? 0) === $entCid ? ' selected' : '' ?>>
                <?= View::escape((string) ($opt['label'] ?? '')) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-urlaub';
        $helpFieldTab = '';
        $helpFieldName = 'ent_contact_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span class="dg-field-label"><?= HrUiText::e('Jahr') ?></span>
          <input type="number" name="year" value="<?= (int) $year ?>" min="2000" max="2100" onchange="this.form.submit()">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung-urlaub';
        $helpFieldTab = '';
        $helpFieldName = 'year';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </form>
      <?php if ($entCid > 0 && $entBal !== null) : ?>
        <form method="post" action="/app?page=zeiterfassung-urlaub" class="dg-form dg-mt-4">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="vacation_action" value="save_entitlement">
          <input type="hidden" name="contact_id" value="<?= $entCid ?>">
          <input type="hidden" name="year" value="<?= (int) $year ?>">
          <div class="dg-form-row">
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Anspruchstage') ?></span>
              <input type="number" name="days_entitled" step="0.5" min="0" max="366"
                     value="<?= View::escape((string) ($entBal['days_entitled'] ?? '0')) ?>" required>
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-urlaub';
            $helpFieldTab = '';
            $helpFieldName = 'days_entitled';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span class="dg-field-label"><?= HrUiText::e('Übertrag') ?></span>
              <input type="number" name="days_carried" step="0.5" min="0" max="366"
                     value="<?= View::escape((string) ($entBal['days_carried'] ?? '0')) ?>" required>
            </label>
            <?php
            $helpFieldPage = 'zeiterfassung-urlaub';
            $helpFieldTab = '';
            $helpFieldName = 'days_carried';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <label class="dg-field">
            <span class="dg-field-label"><?= HrUiText::e('Notiz') ?></span>
            <input type="text" name="note" maxlength="255" value="<?= View::escape((string) ($entBal['note'] ?? '')) ?>">
          </label>
          <?php
          $helpFieldPage = 'zeiterfassung-urlaub';
          $helpFieldTab = '';
          $helpFieldName = 'note';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <p class="dg-field-hint">
            Aktuell genommen: <?= View::escape(number_format((float) ($entBal['days_used'] ?? 0), 1, ',', '')) ?>
            · Rest nach Speichern: <?= View::escape(number_format((float) ($entBal['days_rest'] ?? 0), 1, ',', '')) ?>
            (Rest aktualisiert sich nach Speichern neu)
          </p>
          <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Anspruch speichern') ?></button>
        </form>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
