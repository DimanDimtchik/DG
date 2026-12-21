<?php
/**
 * @var list<array<string, mixed>> $timeClockTeam
 * @var array{violations: list<array<string, mixed>>} $overtimeReminders
 * @var array{type: string, message: string}|null $flash
 */
$team = $timeClockTeam ?? [];
$violations = $overtimeReminders['violations'] ?? [];
?>
<div class="dg-wrap dg-zeiterfassung-team">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= HrUiText::e('Team heute') ?></h1>
      <p class="dg-lead">Wer ist eingestempelt — <?= View::escape(View::formatDate(date('Y-m-d'))) ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=zeiterfassung"><?= HrUiText::e('Meine Zeiterfassung') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-monat"><?= HrUiText::e('Monatsblatt') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-konto"><?= HrUiText::e('Korrektur / Konto') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-schicht-vorlagen"><?= HrUiText::e('Schicht-Vorlagen') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-schichten"><?= HrUiText::e('Schichtplan') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-urlaub"><?= HrUiText::e('Urlaub') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-lohnexport"><?= HrUiText::e('Lohn-Export') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-stundenimport"><?= HrUiText::e('Stunden-Import') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-kiosk"><?= HrUiText::e('Stempel-PIN') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-rueckstellung"><?= HrUiText::e('Rückstellungen') ?></a>
      <a class="dg-button" href="/app?page=zeiterfassung-abwesenheit"><?= HrUiText::e('Abwesenheit') ?></a>
    </div>
  </header>

  <?php if ($violations !== []) : ?>
    <section class="dg-panel dg-panel--warning">
      <h2 class="dg-subsection-title"><?= HrUiText::e('ArbZG: Wochendurchschnitt über 48 h (6 Monate)') ?></h2>
      <p class="dg-field-hint"><?= HrUiText::e('Prüfung nach §3 ArbZG / Bundestag-WD 6/097/19 — Erinnerung per E-Mail am 1. des Monats nach abgeschlossenem 6-Monats-Zeitraum.') ?></p>
      <ul class="dg-list">
        <?php foreach ($violations as $violation) : ?>
          <li>
            <?= View::escape((string) ($violation['message'] ?? '')) ?>
            <?php if (!empty($violation['avg_weekly_display'])) : ?>
              <span class="dg-muted">(Ø <?= View::escape((string) $violation['avg_weekly_display']) ?> h/Woche)</span>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <section class="dg-panel">
    <?php if ($team === []) : ?>
      <p class="dg-muted"><?= HrUiText::e('Keine Mitarbeiter-Kontakte gefunden.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= HrUiText::e('Mitarbeiter') ?></th>
              <th><?= HrUiText::e('Status') ?></th>
              <th><?= HrUiText::e('Seit') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Ist') ?></th>
              <th class="dg-table__num"><?= HrUiText::e('Soll') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($team as $row) : ?>
              <tr>
                <td><?= View::escape((string) ($row['label'] ?? '')) ?></td>
                <td>
                  <span class="dg-badge dg-badge--<?= ($row['status_state'] ?? '') === 'off' ? 'muted' : 'pending' ?>">
                    <?= View::escape((string) ($row['status_label'] ?? '')) ?>
                  </span>
                </td>
                <td><?= View::escape((string) ($row['since_display'] ?? '—')) ?></td>
                <td class="dg-table__num"><?= View::escape((string) ($row['worked_display'] ?? '0:00')) ?></td>
                <td class="dg-table__num">
                  <?= View::escape((string) ($row['scheduled_display'] ?? '0:00')) ?>
                  <?php if (($row['schedule_source'] ?? '') === 'absence' && ($row['absence_label'] ?? '') !== '') : ?>
                    <br><span class="dg-muted"><?= View::escape((string) $row['absence_label']) ?></span>
                  <?php elseif (($row['schedule_source'] ?? '') === 'shift' && ($row['shift_name'] ?? '') !== '') : ?>
                    <br><span class="dg-muted"><?= View::escape((string) $row['shift_name']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php if (!empty($row['arbzg_warnings']) && is_array($row['arbzg_warnings'])) : ?>
                <tr>
                  <td colspan="5" class="dg-muted">
                    <?php foreach ($row['arbzg_warnings'] as $w) : ?>
                      <div class="dg-flash dg-flash--warning dg-mt-1 dg-mb-1"><?= View::escape((string) $w) ?></div>
                    <?php endforeach; ?>
                  </td>
                </tr>
              <?php endif; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
