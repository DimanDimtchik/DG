<?php
/**
 * @var string $oposDirection
 * @var string $oposSearch
 * @var array{items: list<array<string, mixed>>, totals: array{receivable: float, payable: float}} $oposData
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$direction = (string) ($oposDirection ?? '');
$search = (string) ($oposSearch ?? '');
$data = $oposData ?? ['items' => [], 'totals' => ['receivable' => 0.0, 'payable' => 0.0]];
$oposPaged = is_array($oposPaged ?? null) ? $oposPaged : null;
if ($oposPaged !== null && isset($oposPaged['items'])) {
    $items = $oposPaged['items'];
    $oposTotal = (int) ($oposPaged['total'] ?? count($items));
    $oposPageNum = (int) ($oposPaged['page'] ?? 1);
    $oposTotalPages = (int) ($oposPaged['total_pages'] ?? 1);
    $oposPerPageKey = (string) ($oposPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $items = $data['items'] ?? [];
    $oposTotal = count($items);
    $oposPageNum = 1;
    $oposTotalPages = 1;
    $oposPerPageKey = ListPagination::DEFAULT;
}
$oposExtraQuery = [
    'direction' => $direction !== '' ? $direction : null,
    's' => $search !== '' ? $search : null,
];
$totals = $data['totals'] ?? ['receivable' => 0.0, 'payable' => 0.0];
$fmt = static fn (float $v): string => number_format($v, 2, ',', '.');
?>
<div class="dg-wrap dg-buchhaltung-opos">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Offene Posten (OPOS)') ?></h1>
      <p class="dg-lead"><?= AccountingUiText::e('Forderungen und Verbindlichkeiten inkl. Anzahlungen auf Angebot/AB — DATEV-konform bei verknüpftem Kontakt.') ?></p>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= AccountingUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php endif; ?>

  <div class="dg-panel dg-opos-summary">
    <p>
      <strong><?= AccountingUiText::e('Forderungen:') ?></strong> <?= $fmt((float) ($totals['receivable'] ?? 0)) ?> €
      &middot;
      <strong><?= AccountingUiText::e('Verbindlichkeiten:') ?></strong> <?= $fmt((float) ($totals['payable'] ?? 0)) ?> €
    </p>
  </div>

  <form class="dg-panel dg-ledger-filters" method="get" action="/app">
    <input type="hidden" name="page" value="buchhaltung-opos">
    <div class="dg-form-grid dg-form-grid--compact">
      <label class="dg-field">
        <span><?= AccountingUiText::e('Richtung') ?></span>
        <select name="direction">
          <option value=""><?= AccountingUiText::e('Alle') ?></option>
          <option value="receivable"<?= $direction === 'receivable' ? ' selected' : '' ?>><?= AccountingUiText::e('Forderungen') ?></option>
          <option value="payable"<?= $direction === 'payable' ? ' selected' : '' ?>><?= AccountingUiText::e('Verbindlichkeiten') ?></option>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-opos';
        $helpFieldTab = '';
        $helpFieldName = 'direction';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('Suche') ?></span>
        <input type="search" name="s" value="<?= View::escape($search) ?>" placeholder="<?= AccountingUiText::e('Rechnungsnr., Kontakt, Personenkonto …') ?>">
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-opos';
        $helpFieldTab = '';
        $helpFieldName = 's';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Filtern') ?></button>
      </div>
    </div>
  </form>

  <section class="dg-panel">
    <?php if ($items === []) : ?>
      <p class="dg-muted"><?= AccountingUiText::e('Keine offenen Posten gefunden.') ?></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $oposTotal,
            'perPageKey' => $oposPerPageKey,
            'listPage' => 'buchhaltung-opos',
            'extraQuery' => $oposExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Datum') ?></th>
              <th><?= AccountingUiText::e('Fällig') ?></th>
              <th><?= AccountingUiText::e('Belegart') ?></th>
              <th><?= AccountingUiText::e('Richtung') ?></th>
              <th><?= AccountingUiText::e('Nummer') ?></th>
              <th><?= AccountingUiText::e('Kontakt') ?></th>
              <th><?= AccountingUiText::e('Personenkonto') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Bezahlt') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Offen') ?></th>
              <th><?= AccountingUiText::e('Mahnung') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item) : ?>
              <tr>
                <td><?= View::escape(View::formatDateDeLabel((string) ($item['voucher_date'] ?? ''))) ?></td>
                <td>
                  <?php
                    $due = (string) ($item['payment_due_date'] ?? '');
                    $overdue = (int) ($item['days_overdue'] ?? 0);
                  ?>
                  <?= View::escape(View::formatDateDeLabel($due)) ?>
                  <?php if ($overdue > 0) : ?>
                    <span class="dg-badge dg-badge--pending"><?= View::escape(AccountingUiText::message($overdue . ' T. überf.')) ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?= View::escape(AccountingUiText::shown((string) ($item['document_kind_label'] ?? '—'))) ?>
                  <?php if (!empty($item['is_advance'])) : ?>
                    <span class="dg-badge dg-badge--muted" title="<?= AccountingUiText::e('Anzahlung vor Rechnung') ?>"><?= AccountingUiText::e('Anzahlung') ?></span>
                  <?php endif; ?>
                </td>
                <td><?= ($item['direction'] ?? '') === 'receivable' ? AccountingUiText::e('Forderung') : AccountingUiText::e('Verbindlichkeit') ?></td>
                <td><?= View::escape((string) ($item['invoice_number'] ?? '—')) ?></td>
                <td><?= View::escape((string) ($item['contact_label'] ?? '')) ?></td>
                <td><?= View::escape((string) ($item['person_account'] ?? '')) ?: '—' ?></td>
                <td class="dg-table__num"><?= $fmt((float) ($item['paid_amount'] ?? 0)) ?> €</td>
                <td class="dg-table__num"><strong><?= $fmt((float) ($item['open_amount'] ?? 0)) ?> €</strong></td>
                <td><?= (int) ($item['dunning_level'] ?? 0) > 0 ? (int) $item['dunning_level'] : '—' ?></td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=buchhaltung-beleg-form&action=edit&id=<?= (int) ($item['voucher_id'] ?? 0) ?>"><?= AccountingUiText::e('Beleg') ?></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $oposTotal,
            'page' => $oposPageNum,
            'totalPages' => $oposTotalPages,
            'perPageKey' => $oposPerPageKey,
            'listPage' => 'buchhaltung-opos',
            'extraQuery' => $oposExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>
</div>
