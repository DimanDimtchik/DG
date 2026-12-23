<?php
/**
 * @var AccountingPeriodFilter $cashPeriod
 * @var int $cashYear
 * @var list<int> $cashYears
 * @var list<array<string, mixed>> $cashEntries
 * @var array{in: float, out: float, balance: float} $cashTotals
 * @var list<array<string, mixed>> $cashClosings
 * @var string $cashCloseDate
 * @var array{opening: float, expected: float, entries_in: float, entries_out: float} $cashDaySummary
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$period = $cashPeriod ?? AccountingPeriodFilter::fromRequest([]);
$year = (int) ($cashYear ?? $period->year);
$years = $cashYears ?? [(int) date('Y')];
$cashEntriesPaged = is_array($cashEntriesPaged ?? null) ? $cashEntriesPaged : null;
if ($cashEntriesPaged !== null && isset($cashEntriesPaged['items'])) {
    $entries = $cashEntriesPaged['items'];
    $cashEntTotal = (int) ($cashEntriesPaged['total'] ?? count($entries));
    $cashEntPageNum = (int) ($cashEntriesPaged['page'] ?? 1);
    $cashEntTotalPages = (int) ($cashEntriesPaged['total_pages'] ?? 1);
    $cashEntPerPageKey = (string) ($cashEntriesPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $entries = $cashEntries ?? [];
    $cashEntTotal = count($entries);
    $cashEntPageNum = 1;
    $cashEntTotalPages = 1;
    $cashEntPerPageKey = ListPagination::DEFAULT;
}
$cashEntExtraQuery = $period->queryParams();
$totals = $cashTotals ?? ['in' => 0.0, 'out' => 0.0, 'balance' => 0.0];
$closings = $cashClosings ?? [];
$closeDate = (string) ($cashCloseDate ?? date('Y-m-d'));
$daySummary = $cashDaySummary ?? ['opening' => 0.0, 'expected' => 0.0, 'entries_in' => 0.0, 'entries_out' => 0.0];
$fmt = static fn (float $v): string => number_format($v, 2, ',', '.');
$printUrl = $period->appendToUrl('/app?page=buchhaltung-kassenbuch&download=print');
$csrf = Csrf::token();
?>
<div class="dg-wrap dg-buchhaltung-kassenbuch">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Kassenbuch') ?></h1>
      <p class="dg-lead">Bar-Ein- und Ausgänge · <?= View::escape($period->label) ?></p>
    </div>
    <div class="dg-page-header__actions">
      <a class="dg-button" href="<?= View::escape($printUrl) ?>" target="_blank" rel="noopener"><?= AccountingUiText::e('Drucken / PDF') ?></a>
    </div>
  </header>

  <div class="dg-flash dg-flash--info">
    Das Kassenbuch ist getrennt von der Registerkasse (Ladenkasse). Der Tagesabschluss hier zählt den
    Kassenbuch-Bestand — nicht die Summen der Ladenkasse. Baranteile aus Registerkassen-Bons erscheinen
    hier als Einzahlungen; alle Zahlarten der Ladenkasse stehen im Bon-Journal.
    <span class="dg-btn-row">
      <a class="dg-button dg-button--small" href="/app?page=registerkasse-journal"><?= AccountingUiText::e('Zum Bon-Journal') ?></a>
      <a class="dg-button dg-button--small" href="/app?page=registerkasse-tagesabschluss"><?= AccountingUiText::e('Zum Register-Tagesabschluss') ?></a>
    </span>
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <form class="dg-panel dg-ledger-filters" method="get" action="/app">
    <input type="hidden" name="page" value="buchhaltung-kassenbuch">
    <?php View::render('partials/accounting-period-filter', [
        'period' => $period,
        'pageSlug' => 'buchhaltung-kassenbuch',
        'years' => $years,
    ]); ?>
    <div class="dg-field dg-field--actions">
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Anzeigen') ?></button>
    </div>
  </form>

  <div class="dg-panel dg-opos-summary">
    <p>
      <strong>Ein:</strong> <?= $fmt((float) ($totals['in'] ?? 0)) ?> €
      &middot;
      <strong>Aus:</strong> <?= $fmt((float) ($totals['out'] ?? 0)) ?> €
      &middot;
      <strong><?= AccountingUiText::e('Saldo (Zeitraum):') ?></strong> <?= $fmt((float) ($totals['balance'] ?? 0)) ?> €
    </p>
  </div>

  <?php if ($canEdit && $dbConnected) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('Tagesabschluss') ?></h2>
    <p class="dg-field-hint">
      Der Soll-Bestand kommt aus dem Kassenbuch (Anfangsbestand + Ein − Aus an diesem Tag) und ist nicht änderbar.
      Den gezählten Bestand tragen Sie nach dem Nachzählen ein — die Differenz wird gespeichert.
      Nicht verwechseln mit dem Tagesabschluss der Registerkasse.
    </p>
    <form method="post" action="/app?page=buchhaltung-kassenbuch" class="dg-form-grid dg-form-grid--compact" id="dg-cash-day-close-form">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="cash_day_close" value="1">
      <input type="hidden" name="year" value="<?= (int) $year ?>">
      <label class="dg-field">
        <span><?= AccountingUiText::e('Datum') ?></span>
        <?= View::dateInputDe('closing_date', $closeDate, [
            'id' => 'dg-cash-closing-date',
            'required' => true,
        ]) ?>
        <input type="hidden" id="dg-cash-closing-date-base" value="<?= View::escape($period->appendToUrl('/app?page=buchhaltung-kassenbuch') . '&close_date=') ?>">
      </label>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Soll-Bestand') ?></span>
        <input type="text" value="<?= View::escape($fmt((float) ($daySummary['expected'] ?? 0))) ?> €" readonly title="<?= AccountingUiText::e('Berechnet aus Kassenbuch — nicht änderbar') ?>">
      </label>
      <?php
      $helpFieldPage = 'buchhaltung-kassenbuch';
      $helpFieldTab = '';
      $helpFieldName = 'Berechnet aus Kassenbuch — nicht änderbar';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Gezählter Bestand') ?></span>
        <input type="number" name="counted_balance" step="0.01" min="0" required>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-kassenbuch';
        $helpFieldTab = '';
        $helpFieldName = 'counted_balance';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('Notiz') ?></span>
        <input type="text" name="closing_note" maxlength="500" placeholder="<?= AccountingUiText::e('Optional') ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-kassenbuch';
        $helpFieldTab = '';
        $helpFieldName = 'closing_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Tag abschließen') ?></button>
      </div>
    </form>
    <script>
      (function () {
        var dateInput = document.getElementById('dg-cash-closing-date');
        var dateBase = document.getElementById('dg-cash-closing-date-base');
        if (!dateInput) return;
        dateInput.addEventListener('change', function () {
          var base = dateBase ? dateBase.value : '';
          if (!base || !dateInput.value) return;
          window.location.href = base + encodeURIComponent(dateInput.value);
        });
      })();
    </script>
    <?php if ($closings !== []) : ?>
      <div class="dg-table-wrap dg-mt-4">
      <table class="dg-table">
        <thead><tr><th><?= AccountingUiText::e('Datum') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Soll') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Ist') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Differenz') ?></th><th><?= AccountingUiText::e('Notiz') ?></th></tr></thead>
        <tbody>
          <?php foreach ($closings as $closing) : ?>
            <tr>
              <td><?= View::escape(View::formatDateDeLabel((string) ($closing['closing_date'] ?? ''))) ?></td>
              <td class="dg-table__num"><?= $fmt((float) ($closing['expected_balance'] ?? 0)) ?> €</td>
              <td class="dg-table__num"><?= $fmt((float) ($closing['counted_balance'] ?? 0)) ?> €</td>
              <td class="dg-table__num"><?= $fmt((float) ($closing['difference'] ?? 0)) ?> €</td>
              <td><?= View::escape((string) ($closing['note'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="dg-panel">
    <?php if ($entries === []) : ?>
      <p class="dg-muted">Keine Kassenbuch-Einträge für <?= View::escape($period->label) ?>.</p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $cashEntTotal,
            'perPageKey' => $cashEntPerPageKey,
            'listPage' => 'buchhaltung-kassenbuch',
            'extraQuery' => $cashEntExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Datum') ?></th>
              <th><?= AccountingUiText::e('Art') ?></th>
              <th><?= AccountingUiText::e('Konto') ?></th>
              <th><?= AccountingUiText::e('Text') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
              <th>TSE</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($entries as $entry) : ?>
              <tr>
                <td><?= View::escape(View::formatDateDeLabel((string) ($entry['entry_date'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($entry['side_label'] ?? '')) ?></td>
                <td><?= View::escape((string) ($entry['account_number'] ?? '')) ?></td>
                <td><?= View::escape((string) ($entry['description'] ?? '')) ?></td>
                <td class="dg-table__num"><?= View::escape((string) ($entry['amount_display'] ?? '')) ?></td>
                <td>
                  <?php if (!empty($entry['tse_signed'])) : ?>
                    <span class="dg-badge dg-badge--ok"><?= AccountingUiText::e('Signiert') ?></span>
                  <?php else : ?>
                    <span class="dg-muted">—</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($entry['voucher_id'])) : ?>
                    <span class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="/app?page=buchhaltung-beleg-form&action=edit&id=<?= (int) $entry['voucher_id'] ?>"><?= AccountingUiText::e('Beleg') ?></a>
                    </span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $cashEntTotal,
            'page' => $cashEntPageNum,
            'totalPages' => $cashEntTotalPages,
            'perPageKey' => $cashEntPerPageKey,
            'listPage' => 'buchhaltung-kassenbuch',
            'extraQuery' => $cashEntExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>
</div>
