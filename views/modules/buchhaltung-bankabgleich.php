<?php
/**
 * @var list<array<string, mixed>> $bankTransactionsOpen
 * @var list<array<string, mixed>> $bankTransactionsGhosts
 * @var list<array<string, mixed>> $bankTransactionsMatched
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$bankTransactionsOpenPaged = is_array($bankTransactionsOpenPaged ?? null) ? $bankTransactionsOpenPaged : null;
if ($bankTransactionsOpenPaged !== null && isset($bankTransactionsOpenPaged['items'])) {
    $open = $bankTransactionsOpenPaged['items'];
    $bankOpenTotal = (int) ($bankTransactionsOpenPaged['total'] ?? count($open));
    $bankOpenPageNum = (int) ($bankTransactionsOpenPaged['page'] ?? 1);
    $bankOpenTotalPages = (int) ($bankTransactionsOpenPaged['total_pages'] ?? 1);
    $bankOpenPerPageKey = (string) ($bankTransactionsOpenPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $open = $bankTransactionsOpen ?? [];
    $bankOpenTotal = count($open);
    $bankOpenPageNum = 1;
    $bankOpenTotalPages = 1;
    $bankOpenPerPageKey = ListPagination::DEFAULT;
}
$bankTransactionsMatchedPaged = is_array($bankTransactionsMatchedPaged ?? null) ? $bankTransactionsMatchedPaged : null;
if ($bankTransactionsMatchedPaged !== null && isset($bankTransactionsMatchedPaged['items'])) {
    $matched = $bankTransactionsMatchedPaged['items'];
    $bankMatchedTotal = (int) ($bankTransactionsMatchedPaged['total'] ?? count($matched));
    $bankMatchedPageNum = (int) ($bankTransactionsMatchedPaged['page'] ?? 1);
    $bankMatchedTotalPages = (int) ($bankTransactionsMatchedPaged['total_pages'] ?? 1);
    $bankMatchedPerPageKey = (string) ($bankTransactionsMatchedPaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $matched = $bankTransactionsMatched ?? [];
    $bankMatchedTotal = count($matched);
    $bankMatchedPageNum = 1;
    $bankMatchedTotalPages = 1;
    $bankMatchedPerPageKey = ListPagination::DEFAULT;
}
$ghosts = $bankTransactionsGhosts ?? [];
$bankExtraQuery = [];
$csrf = Csrf::token();
?>
<div class="dg-wrap dg-buchhaltung-bankabgleich">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header">
    <h1 class="dg-page-title"><?= AccountingUiText::e('Bankabgleich') ?></h1>
    <p class="dg-lead"><?= AccountingUiText::e('CAMT.053 oder MT940 importieren und offene Belege automatisch zuordnen. Geisterumsätze werden nie automatisch ausgeblendet — Ausblenden oder Verknüpfen nur manuell.') ?></p>
  </header>

  <?php if ($canEdit && $dbConnected) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('CAMT.053 importieren') ?></h2>
    <form method="post" action="/app?page=buchhaltung-bankabgleich" enctype="multipart/form-data" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="camt_import" value="1">
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('SEPA-Kontoauszug (XML)') ?></span>
        <input type="file" name="camt_file" accept=".xml,text/xml,application/xml" required>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-bankabgleich';
        $helpFieldTab = '';
        $helpFieldName = 'camt_file';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('Importieren &amp; abgleichen') ?></button>
    </form>
  </section>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= AccountingUiText::e('MT940 importieren') ?></h2>
    <form method="post" action="/app?page=buchhaltung-bankabgleich" enctype="multipart/form-data" class="dg-form">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="mt940_import" value="1">
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('SWIFT MT940 Kontoauszug') ?></span>
        <input type="file" name="mt940_file" accept=".sta,.940,.txt,text/plain" required>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-bankabgleich';
        $helpFieldTab = '';
        $helpFieldName = 'mt940_file';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <button type="submit" class="dg-button"><?= AccountingUiText::e('Importieren &amp; abgleichen') ?></button>
    </form>
  </section>
  <?php endif; ?>

  <?php if ($ghosts !== []) : ?>
  <section class="dg-panel dg-panel--notice">
    <h2 class="dg-subsection-title">Geisterumsätze (<?= count($ghosts) ?>)</h2>
    <?php if ($canEdit) : ?>
      <form method="post" action="/app?page=buchhaltung-bankabgleich" class="dg-form dg-form--inline dg-mb-4">
        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
        <button type="submit" name="bank_ghost_hide_all" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Alle ausblenden') ?></button>
      </form>
    <?php endif; ?>
    <p class="dg-field-hint">
      Diese Umsätze stammen von der Bank, sind aber bereits verbucht oder doppelt importiert.
      Geisterumsätze werden nie automatisch ausgeblendet — bitte prüfen und manuell
      Verknüpfen (ohne Doppelbuchung) oder Ausblenden wählen.
    </p>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr><th><?= AccountingUiText::e('Datum') ?></th><th><?= AccountingUiText::e('Text') ?></th><th><?= AccountingUiText::e('Gegenseite') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th><th><?= AccountingUiText::e('Hinweis') ?></th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($ghosts as $tx) : ?>
            <tr>
              <td><?= View::escape(View::formatDateDeLabel((string) ($tx['transaction_date'] ?? ''))) ?></td>
              <td><?= View::escape((string) ($tx['reference_text'] ?? '')) ?></td>
              <td><?= View::escape((string) ($tx['counterparty_name'] ?? '')) ?></td>
              <td class="dg-table__num"><?= View::escape((string) ($tx['amount_display'] ?? '')) ?></td>
              <td>
                <span class="dg-badge dg-badge--pending"><?= View::escape((string) ($tx['ghost_label'] ?? '')) ?></span>
                <div class="dg-muted dg-ghost-detail"><?= View::escape((string) ($tx['ghost_detail'] ?? '')) ?></div>
                <?php if (!empty($tx['ghost_voucher_id'])) : ?>
                  <a href="/app?page=buchhaltung-beleg-form&action=edit&id=<?= (int) $tx['ghost_voucher_id'] ?>">
                    Beleg #<?= (int) $tx['ghost_voucher_id'] ?> öffnen
                  </a>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($canEdit) : ?>
                  <form method="post" action="/app?page=buchhaltung-bankabgleich" class="dg-inline-form">
                    <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
                    <input type="hidden" name="bank_tx_id" value="<?= (int) ($tx['id'] ?? 0) ?>">
                    <?php if (!empty($tx['ghost_voucher_id']) || !empty($tx['ghost_payment_id'])) : ?>
                      <button type="submit" name="bank_ghost_link" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Verknüpfen') ?></button>
                    <?php endif; ?>
                    <button type="submit" name="bank_ghost_hide" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Ausblenden') ?></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <section class="dg-panel">
    <h2 class="dg-subsection-title">Offene Umsätze (<?= $bankOpenTotal ?>)</h2>
    <?php if ($open === []) : ?>
      <p class="dg-muted">Keine offenen Bankumsätze<?= $ghosts !== [] ? ' (ohne Geisterumsätze)' : '' ?>.</p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $bankOpenTotal,
            'perPageKey' => $bankOpenPerPageKey,
            'listPage' => 'buchhaltung-bankabgleich',
            'extraQuery' => $bankExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr><th><?= AccountingUiText::e('Datum') ?></th><th><?= AccountingUiText::e('Text') ?></th><th><?= AccountingUiText::e('Gegenseite') ?></th><th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th><th>
              <?php
              $helpFieldPage = 'buchhaltung-bankabgleich';
              $helpFieldTab = '';
              $helpFieldName = 'dg-bank-match-search';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </th></tr>
          </thead>
          <tbody>
            <?php foreach ($open as $tx) : ?>
              <tr>
                <td><?= View::escape(View::formatDateDeLabel((string) ($tx['transaction_date'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($tx['reference_text'] ?? '')) ?></td>
                <td><?= View::escape((string) ($tx['counterparty_name'] ?? '')) ?></td>
                <td class="dg-table__num"><?= View::escape((string) ($tx['amount_display'] ?? '')) ?></td>
                <td>
                  <?php if ($canEdit) : ?>
                    <form method="post" action="/app?page=buchhaltung-bankabgleich" class="dg-inline-form dg-bank-match-form">
                      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
                      <input type="hidden" name="bank_tx_id" value="<?= (int) ($tx['id'] ?? 0) ?>">
                      <div class="dg-bank-match-picker" data-bank-match-picker>
                        <input type="hidden" name="bank_match_voucher_id" value="">
                        <input
                          type="search"
                          class="dg-bank-match-search"
                          placeholder="<?= AccountingUiText::e('Kunde oder Rechnungsnr. tippen…') ?>"
                          autocomplete="off"
                          aria-autocomplete="list"
                          aria-label="<?= AccountingUiText::e('Offenen Beleg suchen') ?>"
                        >
                        <div class="dg-bank-match-results" role="listbox" hidden></div>
                      </div>
                      <button type="submit" name="bank_match_manual" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Zuordnen') ?></button>
                      <button type="submit" name="bank_tx_ignore" value="1" class="dg-button dg-button--small"><?= AccountingUiText::e('Ignorieren') ?></button>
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
            'total' => $bankOpenTotal,
            'page' => $bankOpenPageNum,
            'totalPages' => $bankOpenTotalPages,
            'perPageKey' => $bankOpenPerPageKey,
            'listPage' => 'buchhaltung-bankabgleich',
            'extraQuery' => $bankExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>

  <section class="dg-panel">
    <h2 class="dg-subsection-title">Zugeordnet (<?= $bankMatchedTotal ?>)</h2>
    <?php if ($matched === []) : ?>
      <p class="dg-muted"><?= AccountingUiText::e('Noch keine Zuordnungen.') ?></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $bankMatchedTotal,
            'perPageKey' => $bankMatchedPerPageKey,
            'listPage' => 'buchhaltung-bankabgleich',
            'extraQuery' => $bankExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead><tr><th><?= AccountingUiText::e('Datum') ?></th><th><?= AccountingUiText::e('Betrag') ?></th><th><?= AccountingUiText::e('Beleg') ?></th></tr></thead>
          <tbody>
            <?php foreach ($matched as $tx) : ?>
              <tr>
                <td><?= View::escape(View::formatDateDeLabel((string) ($tx['transaction_date'] ?? ''))) ?></td>
                <td class="dg-table__num"><?= View::escape((string) ($tx['amount_display'] ?? '')) ?></td>
                <td>
                  <?php if (!empty($tx['matched_voucher_id'])) : ?>
                    <a href="/app?page=buchhaltung-beleg-form&action=edit&id=<?= (int) $tx['matched_voucher_id'] ?>">
                      #<?= (int) $tx['matched_voucher_id'] ?> <?= View::escape((string) ($tx['invoice_number'] ?? '')) ?>
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $bankMatchedTotal,
            'page' => $bankMatchedPageNum,
            'totalPages' => $bankMatchedTotalPages,
            'perPageKey' => $bankMatchedPerPageKey,
            'listPage' => 'buchhaltung-bankabgleich',
            'extraQuery' => $bankExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>
</div>
<?php if ($canEdit) : ?>
<script>
  window.dgBankMatchConfig = {
    apiUrl: '/api/bank-match-suggest'
  };
</script>
<script src="<?= View::escape(Asset::url('/assets/js/bankabgleich-match.js')) ?>" defer></script>
<?php endif; ?>
