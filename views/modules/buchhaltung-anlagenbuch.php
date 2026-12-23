<?php
/**
 * Anlagenbuch — Liste der Anlagenkarten + AfA-Vorschau/Freigabe.
 * Optional Vorschläge aus gebuchten Eingangsbelegen (Bestätigung → Karte).
 *
 * @var list<array<string, mixed>> $fixedAssetList
 * @var list<array<string, mixed>> $fixedAssetVoucherSuggestions
 * @var list<array<string, mixed>> $fixedAssetAfaPreview
 * @var int $fixedAssetAfaYear
 * @var bool $fixedAssetAfaYearClosed
 * @var string $fixedAssetStatusFilter
 * @var int $fixedAssetYearFilter
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$rows = is_array($fixedAssetList ?? null) ? $fixedAssetList : [];
$suggestions = is_array($fixedAssetVoucherSuggestions ?? null) ? $fixedAssetVoucherSuggestions : [];
$afaPreview = is_array($fixedAssetAfaPreview ?? null) ? $fixedAssetAfaPreview : [];
$statusFilter = trim((string) ($fixedAssetStatusFilter ?? ''));
$yearFilter = (int) ($fixedAssetYearFilter ?? 0);
$afaYear = (int) ($fixedAssetAfaYear ?? date('Y'));
$afaYearClosed = !empty($fixedAssetAfaYearClosed);
$statusLabels = FixedAssetRepository::statusOptions();
$methodLabels = FixedAssetRepository::methodOptions();
$fmtMoney = static fn (float $v): string => number_format($v, 2, ',', '.') . ' €';
$fmtDate = static function (string $iso): string {
    return View::formatDateDeLabel($iso);
};
$currentYear = (int) date('Y');
$yearOptions = range($currentYear, $currentYear - 15);
?>
<div class="dg-wrap dg-buchhaltung-anlagenbuch">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= AccountingUiText::e('Anlagenbuch') ?></h1>
      <p class="dg-lead"><?= AccountingUiText::e('Anlagenkarten pflegen und Jahresabschreibung nach Vorschau freigeben.') ?></p>
    </div>
    <?php if ($canEdit && $dbConnected) : ?>
      <div class="dg-page-header__actions">
        <a class="dg-button dg-button--primary" href="/app?page=buchhaltung-anlagenbuch-form&amp;action=new"><?= AccountingUiText::e('Anlage anlegen') ?></a>
      </div>
    <?php endif; ?>
  </header>

  <div class="dg-flash dg-flash--info">
    Orientierung: Nutzungsdauer und AfA-Typen wie im Anschaffungsrechner.
    Eine Anlagenkarte allein bucht nichts — Abschreibung nur nach Bestätigung der Vorschau.
  </div>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      Datenbank nicht verbunden.
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= AccountingUiText::e('Einstellungen → Datenbank') ?></a>
    </div>
  <?php else : ?>
    <?php if ($suggestions !== []) : ?>
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= AccountingUiText::e('Vorschläge aus Eingangsbelegen') ?></h2>
        <p class="dg-field-hint"><?= View::escape(FixedAssetService::voucherSuggestionNotice()) ?></p>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Datum') ?></th>
                <th><?= AccountingUiText::e('Beleg') ?></th>
                <th><?= AccountingUiText::e('Lieferant / Text') ?></th>
                <th class="dg-table__num"><?= AccountingUiText::e('Netto') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($suggestions as $sug) : ?>
                <?php
                  $vid = (int) ($sug['id'] ?? 0);
                  $sugInvoice = trim((string) ($sug['invoice_number'] ?? ''));
                  $sugText = trim((string) ($sug['supplier_name'] ?? ''));
                  if ($sugText === '') {
                      $sugText = trim((string) ($sug['description'] ?? ''));
                  }
                ?>
                <tr>
                  <td><?= View::escape($fmtDate((string) ($sug['voucher_date'] ?? ''))) ?></td>
                  <td><?= View::escape($sugInvoice !== '' ? $sugInvoice : ('#' . $vid)) ?></td>
                  <td><?= View::escape($sugText !== '' ? $sugText : '—') ?></td>
                  <td class="dg-table__num"><?= View::escape($fmtMoney((float) ($sug['net_amount'] ?? 0))) ?></td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <?php if ($canEdit) : ?>
                        <a class="dg-button dg-button--small dg-button--primary"
                           href="/app?page=buchhaltung-anlagenbuch-form&amp;action=new&amp;apply_voucher=1&amp;voucher_id=<?= $vid ?>">
                          Übernehmen
                        </a>
                        <form method="post" action="/app?page=buchhaltung-anlagenbuch" class="dg-inline-form">
                          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                          <input type="hidden" name="fixed_asset_voucher_reject" value="1">
                          <input type="hidden" name="voucher_id" value="<?= $vid ?>">
                          <button type="submit" class="dg-button dg-button--small dg-button--ghost"><?= AccountingUiText::e('Ablehnen') ?></button>
                        </form>
                      <?php else : ?>
                        <span class="dg-field-hint"><?= AccountingUiText::e('Nur Anzeige') ?></span>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Abschreibung — Vorschau') ?></h2>
      <p class="dg-field-hint"><?= View::escape(FixedAssetDepreciationPostingService::previewNotice()) ?></p>
      <?php if ($afaYearClosed) : ?>
        <div class="dg-flash dg-flash--warning">
          Geschäftsjahr <?= (int) $afaYear ?> ist abgeschlossen — neue Abschreibungen sind gesperrt.
        </div>
      <?php endif; ?>
      <form class="dg-form dg-ledger-filters" method="get" action="/app">
        <input type="hidden" name="page" value="buchhaltung-anlagenbuch">
        <?php if ($statusFilter !== '') : ?>
          <input type="hidden" name="status" value="<?= View::escape($statusFilter) ?>">
        <?php endif; ?>
        <?php if ($yearFilter > 0) : ?>
          <input type="hidden" name="year" value="<?= (int) $yearFilter ?>">
        <?php endif; ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Geschäftsjahr Abschreibung') ?></span>
          <select name="afa_year">
            <?php foreach ($yearOptions as $y) : ?>
              <option value="<?= (int) $y ?>"<?= $afaYear === (int) $y ? ' selected' : '' ?>><?= (int) $y ?></option>
            <?php endforeach; ?>
          </select>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-anlagenbuch';
          $helpFieldTab = '';
          $helpFieldName = 'afa_year';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button"><?= AccountingUiText::e('Vorschau laden') ?></button>
        </div>
      </form>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Nummer') ?></th>
              <th><?= AccountingUiText::e('Bezeichnung') ?></th>
              <th><?= AccountingUiText::e('Aufwand') ?></th>
              <th><?= AccountingUiText::e('Bestand') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Rest danach') ?></th>
              <th><?= AccountingUiText::e('Status') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($afaPreview === []) : ?>
              <tr>
                <td colspan="8" class="dg-table__empty"><?= AccountingUiText::e('Keine Abschreibungszeilen für dieses Jahr.') ?></td>
              </tr>
            <?php else : ?>
              <?php foreach ($afaPreview as $afaRow) : ?>
                <?php
                  $afaAssetId = (int) ($afaRow['asset_id'] ?? 0);
                  $afaAmount = (float) ($afaRow['amount'] ?? 0);
                  $afaCanPost = !empty($afaRow['can_post']);
                  $afaPosted = !empty($afaRow['already_posted']);
                  $afaReason = trim((string) ($afaRow['reason'] ?? ''));
                  $afaMethod = (string) ($afaRow['method'] ?? '');
                ?>
                <tr>
                  <td><strong><?= View::escape((string) ($afaRow['asset_number'] ?? '')) ?></strong></td>
                  <td>
                    <?= View::escape((string) ($afaRow['name'] ?? '')) ?>
                    <span class="dg-field-hint"><?= View::escape($methodLabels[$afaMethod] ?? $afaMethod) ?></span>
                  </td>
                  <td><?= View::escape((string) ($afaRow['expense_account'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($afaRow['asset_account'] ?? '')) ?></td>
                  <td class="dg-table__num"><?= View::escape($fmtMoney($afaAmount)) ?></td>
                  <td class="dg-table__num"><?= View::escape($fmtMoney((float) ($afaRow['book_value_after'] ?? 0))) ?></td>
                  <td>
                    <?php if ($afaPosted) : ?>
                      <span class="dg-badge dg-badge--ok"><?= AccountingUiText::e('Gebucht') ?></span>
                    <?php elseif ($afaCanPost) : ?>
                      <span class="dg-badge"><?= AccountingUiText::e('Vorschau') ?></span>
                    <?php elseif ($afaYearClosed) : ?>
                      <span class="dg-badge dg-badge--muted"><?= AccountingUiText::e('Jahr gesperrt') ?></span>
                    <?php else : ?>
                      <span class="dg-badge dg-badge--muted"><?= AccountingUiText::e('Nicht buchbar') ?></span>
                    <?php endif; ?>
                    <?php if ($afaReason !== '') : ?>
                      <span class="dg-field-hint"><?= View::escape($afaReason) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <?php if ($canEdit && $afaCanPost) : ?>
                        <form method="post" action="/app?page=buchhaltung-anlagenbuch" class="dg-inline-form">
                          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                          <input type="hidden" name="fixed_asset_afa_post" value="1">
                          <input type="hidden" name="asset_id" value="<?= $afaAssetId ?>">
                          <input type="hidden" name="afa_year" value="<?= (int) $afaYear ?>">
                          <button type="submit" class="dg-button dg-button--small dg-button--primary"><?= AccountingUiText::e('Abschreibung buchen') ?></button>
                        </form>
                      <?php elseif ($afaPosted) : ?>
                        <span class="dg-field-hint">
                          <?php
                            $batchId = (int) ($afaRow['manual_batch_id'] ?? 0);
                            echo $batchId > 0 ? ('Stapel #' . $batchId) : 'Freigegeben';
                          ?>
                        </span>
                      <?php else : ?>
                        <span class="dg-field-hint">—</span>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <form class="dg-panel dg-ledger-filters" method="get" action="/app">
      <input type="hidden" name="page" value="buchhaltung-anlagenbuch">
      <input type="hidden" name="afa_year" value="<?= (int) $afaYear ?>">
      <label class="dg-field">
        <span><?= AccountingUiText::e('Status') ?></span>
        <select name="status">
          <option value=""><?= AccountingUiText::e('Alle') ?></option>
          <?php foreach ($statusLabels as $statusKey => $statusLabel) : ?>
            <option value="<?= View::escape($statusKey) ?>"<?= $statusFilter === $statusKey ? ' selected' : '' ?>>
              <?= View::escape($statusLabel) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch';
        $helpFieldTab = '';
        $helpFieldName = 'status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <label class="dg-field">
        <span><?= AccountingUiText::e('Anschaffungsjahr') ?></span>
        <select name="year">
          <option value=""><?= AccountingUiText::e('Alle') ?></option>
          <?php foreach ($yearOptions as $y) : ?>
            <option value="<?= (int) $y ?>"<?= $yearFilter === (int) $y ? ' selected' : '' ?>><?= (int) $y ?></option>
          <?php endforeach; ?>
        </select>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-anlagenbuch';
        $helpFieldTab = '';
        $helpFieldName = 'year';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <button type="submit" class="dg-button"><?= AccountingUiText::e('Filtern') ?></button>
    </form>

    <section class="dg-panel">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Anlagen') ?></h2>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Nummer') ?></th>
              <th><?= AccountingUiText::e('Bezeichnung') ?></th>
              <th><?= AccountingUiText::e('Anschaffung') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('AK netto') ?></th>
              <th class="dg-table__num"><?= AccountingUiText::e('Restbuchwert') ?></th>
              <th><?= AccountingUiText::e('Methode') ?></th>
              <th><?= AccountingUiText::e('Status') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($rows === []) : ?>
              <tr>
                <td colspan="8" class="dg-table__empty"><?= AccountingUiText::e('Noch keine Anlagenkarten.') ?></td>
              </tr>
            <?php else : ?>
              <?php foreach ($rows as $row) : ?>
                <?php
                  $aid = (int) ($row['id'] ?? 0);
                  $status = (string) ($row['status'] ?? '');
                  $method = (string) ($row['afa_method'] ?? '');
                ?>
                <tr>
                  <td><strong><?= View::escape((string) ($row['asset_number'] ?? '')) ?></strong></td>
                  <td><?= View::escape((string) ($row['name'] ?? '')) ?></td>
                  <td><?= View::escape($fmtDate((string) ($row['acquisition_date'] ?? ''))) ?></td>
                  <td class="dg-table__num"><?= View::escape($fmtMoney((float) ($row['acquisition_cost_net'] ?? 0))) ?></td>
                  <td class="dg-table__num"><?= View::escape($fmtMoney((float) ($row['book_value_net'] ?? 0))) ?></td>
                  <td><?= View::escape($methodLabels[$method] ?? $method) ?></td>
                  <td>
                    <span class="dg-badge <?= $status === FixedAssetRepository::STATUS_ACTIVE ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                      <?= View::escape($statusLabels[$status] ?? $status) ?>
                    </span>
                  </td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <a class="dg-button dg-button--small" href="/app?page=buchhaltung-anlagenbuch-form&amp;action=edit&amp;id=<?= $aid ?>">
                        <?= $canEdit ? 'Bearbeiten' : 'Anzeigen' ?>
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>
</div>
