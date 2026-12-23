<?php
/**
 * @var array<string, mixed> $timeClockSummary
 * @var array{state: string, label: string, since_display: string|null} $timeClockStatus
 * @var int|null $timeClockContactId
 * @var string $timeClockEmployeeLabel
 * @var bool $timeClockCanTeam
 * @var array{type: string, message: string}|null $flash
 */
$summary = $timeClockSummary ?? [];
$status = $timeClockStatus ?? ['state' => 'off', 'label' => 'Nicht eingestempelt', 'since_display' => null];
$contactId = (int) ($timeClockContactId ?? 0);
$employeeLabel = (string) ($timeClockEmployeeLabel ?? '');
$events = is_array($summary['events'] ?? null) ? $summary['events'] : [];
$warnings = is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [];
$compliance = is_array($summary['break_compliance'] ?? null) ? $summary['break_compliance'] : [];
$autoBreakMinutes = (int) ($summary['auto_break_minutes'] ?? 0);
$blocksClockOut = !empty($compliance['blocks_clock_out']);
$state = (string) ($status['state'] ?? 'off');
?>
<div class="dg-wrap dg-zeiterfassung">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Zeiterfassung') ?></h1>
      <p class="dg-lead"><?= HrUiText::e('Einstempeln, Pausen und Tagesübersicht') ?></p>
    </div>
    <?php if ($timeClockCanTeam ?? false) : ?>
      <div class="dg-toolbar">
        <a class="dg-button" href="/app?page=zeiterfassung-monat"><?= HrUiText::e('Monatsblatt') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-arbeitsplan"><?= HrUiText::e('Arbeitsplan') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-urlaub"><?= HrUiText::e('Urlaub') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit"><?= HrUiText::e('Abwesenheit') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-team"><?= HrUiText::e('Team heute') ?></a>
      </div>
    <?php else : ?>
      <div class="dg-toolbar">
        <a class="dg-button" href="/app?page=zeiterfassung-monat"><?= HrUiText::e('Monatsblatt') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-arbeitsplan"><?= HrUiText::e('Arbeitsplan') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-urlaub"><?= HrUiText::e('Urlaub') ?></a>
        <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit"><?= HrUiText::e('Abwesenheit') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <?php if ($contactId < 1) : ?>
    <div class="dg-flash dg-flash--warning">
      Kein Mitarbeiter-Kontakt mit Ihrem Login verknüpft. Bitte in
      <a href="/app?page=kontakte"><?= HrUiText::e('Kontakte') ?></a> die Rolle Mitarbeiter setzen und E-Mail oder Login abstimmen.
    </div>
  <?php else : ?>
    <section class="dg-panel dg-time-clock-card">
      <h2 class="dg-subsection-title">Guten Tag, <?= View::escape($employeeLabel) ?></h2>
      <p class="dg-time-clock-status">
        Status:
        <strong class="dg-time-clock-status__value dg-time-clock-status--<?= View::escape($state) ?>">
          <?= View::escape((string) ($status['label'] ?? '')) ?>
        </strong>
        <?php if (!empty($status['since_display'])) : ?>
          <span class="dg-muted">seit <?= View::escape((string) $status['since_display']) ?></span>
        <?php endif; ?>
      </p>

      <div class="dg-time-clock-actions">
        <?php if ($state === 'off') : ?>
          <form method="post" action="/app?page=zeiterfassung">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="time_clock_action" value="clock_in">
            <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Einstempeln') ?></button>
          </form>
        <?php elseif ($state === 'working') : ?>
          <form method="post" action="/app?page=zeiterfassung" class="dg-inline-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="time_clock_action" value="clock_out">
            <button type="submit" class="dg-button dg-button--warning"<?= $blocksClockOut ? ' disabled' : '' ?>><?= HrUiText::e('Ausstempeln') ?></button>
          </form>
          <form method="post" action="/app?page=zeiterfassung" class="dg-inline-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="time_clock_action" value="break_start">
            <button type="submit" class="dg-button"><?= HrUiText::e('Pause starten') ?></button>
          </form>
        <?php elseif ($state === 'break') : ?>
          <form method="post" action="/app?page=zeiterfassung">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="time_clock_action" value="break_end">
            <button type="submit" class="dg-button dg-button--primary"><?= HrUiText::e('Pause beenden') ?></button>
          </form>
        <?php endif; ?>
      </div>

      <div class="dg-time-clock-summary">
        <p><strong><?= HrUiText::e('Heute:') ?></strong> <?= View::escape((string) ($summary['worked_display'] ?? '0:00')) ?> h
          (Pause gesamt: <?= View::escape((string) ($summary['break_display'] ?? '0:00')) ?> h
          <?php if ($autoBreakMinutes > 0) : ?>
            — davon <?= View::escape((string) ($summary['auto_break_display'] ?? '0:00')) ?> h automatisch
          <?php endif; ?>
          )</p>
        <p><strong><?= HrUiText::e('Soll heute:') ?></strong> <?= View::escape((string) ($summary['scheduled_display'] ?? '0:00')) ?> h
          <?php if (($summary['schedule_source'] ?? '') === 'absence' && ($summary['absence_label'] ?? '') !== '') : ?>
            <span class="dg-muted">(Abwesenheit: <?= View::escape((string) $summary['absence_label']) ?>)</span>
          <?php elseif (($summary['schedule_source'] ?? '') === 'shift' && ($summary['shift_name'] ?? '') !== '') : ?>
            <span class="dg-muted">(Schicht: <?= View::escape((string) $summary['shift_name']) ?>)</span>
          <?php endif; ?>
        </p>
      </div>

      <?php if ($blocksClockOut) : ?>
        <div class="dg-flash dg-flash--warning">
          <?= HrUiText::e('Ausstempeln gesperrt: Bitte zuerst Pause starten und die gesetzliche Mindestpause einhalten.') ?>
        </div>
      <?php endif; ?>

      <?php foreach ($warnings as $warning) : ?>
        <div class="dg-flash dg-flash--warning"><?= View::escape((string) $warning) ?></div>
      <?php endforeach; ?>
    </section>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Stempel heute') ?></h2>
      <?php if ($events === []) : ?>
        <p class="dg-muted"><?= HrUiText::e('Noch keine Stempelungen heute.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= HrUiText::e('Zeit') ?></th>
                <th><?= HrUiText::e('Aktion') ?></th>
                <th><?= HrUiText::e('Quelle') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($events as $event) : ?>
                <tr>
                  <td><?= View::escape((string) ($event['occurred_display'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($event['event_label'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($event['source_label'] ?? ($event['source'] ?? ''))) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <?php if ($contactId > 0) : ?>
    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= HrUiText::e('Stempeluhr-PIN (Kiosk / Tablet)') ?></h2>
      <p class="dg-muted">
        Öffentliche Stempeluhr ohne CRM-Login: <a href="/stempeluhr" target="_blank" rel="noopener">/stempeluhr</a>
        <?php if (!empty($timeClockHasKioskPin)) : ?>
          — PIN ist gesetzt.
        <?php else : ?>
          — noch keine PIN gesetzt.
        <?php endif; ?>
      </p>
      <form method="post" action="/app?page=zeiterfassung" class="dg-form dg-form--inline">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="kiosk_own_pin" value="1">
        <label>
          <span><?= HrUiText::e('Neue PIN (4–8 Ziffern)') ?></span>
          <input type="password" name="pin" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="8" required autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung';
        $helpFieldTab = '';
        $helpFieldName = 'pin';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label>
          <span><?= HrUiText::e('Wiederholen') ?></span>
          <input type="password" name="pin_confirm" inputmode="numeric" pattern="[0-9]*" minlength="4" maxlength="8" required autocomplete="new-password">
        </label>
        <?php
        $helpFieldPage = 'zeiterfassung';
        $helpFieldTab = '';
        $helpFieldName = 'pin_confirm';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <button type="submit" class="dg-button"><?= HrUiText::e('PIN speichern') ?></button>
      </form>
      <?php if ($timeClockCanTeam ?? false) : ?>
        <p class="dg-muted dg-mt-3"><a href="/app?page=zeiterfassung-kiosk"><?= HrUiText::e('PIN-Anfragen & PIN für Team (HR)') ?></a></p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</div>
