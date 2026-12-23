<?php
/**
 * @var list<array<string, mixed>> $stockItems
 * @var list<array<string, mixed>> $stockMovements
 * @var list<array<string, mixed>> $stockInventories
 * @var array<string, mixed>|null $activeInventory
 * @var list<array<string, mixed>> $activeInventoryLines
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var string $lagerView
 * @var list<array<string, mixed>> $stockOutboundVouchers
 * @var list<array<string, mixed>> $stockPlaces
 * @var list<array{id: int, label: string, code: string}> $stockLocationOptions
 * @var list<array<string, mixed>> $stockHalls
 * @var list<array<string, mixed>> $stockShelves
 * @var array{type: string, message: string}|null $flash
 */
$stockList = is_array($stockList ?? null) ? $stockList : null;
if ($stockList !== null && isset($stockList['items'])) {
    $stockItems = $stockList['items'];
    $stockTotal = (int) ($stockList['total'] ?? count($stockItems));
    $stockPageNum = (int) ($stockList['page'] ?? 1);
    $stockTotalPages = (int) ($stockList['total_pages'] ?? 1);
    $stockPerPageKey = (string) ($stockList['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $stockItems = $stockItems ?? [];
    $stockTotal = count($stockItems);
    $stockPageNum = 1;
    $stockTotalPages = 1;
    $stockPerPageKey = ListPagination::DEFAULT;
}
$stockMovementList = is_array($stockMovementList ?? null) ? $stockMovementList : null;
if ($stockMovementList !== null && isset($stockMovementList['items'])) {
    $stockMovements = $stockMovementList['items'];
    $movTotal = (int) ($stockMovementList['total'] ?? count($stockMovements));
    $movPageNum = (int) ($stockMovementList['page'] ?? 1);
    $movTotalPages = (int) ($stockMovementList['total_pages'] ?? 1);
    $movPerPageKey = (string) ($stockMovementList['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $stockMovements = $stockMovements ?? [];
    $movTotal = count($stockMovements);
    $movPageNum = 1;
    $movTotalPages = 1;
    $movPerPageKey = ListPagination::DEFAULT;
}
$stockInventories = $stockInventories ?? [];
$stockOutboundVouchers = $stockOutboundVouchers ?? [];
$stockPlaces = $stockPlaces ?? [];
$stockLocationOptions = $stockLocationOptions ?? StockStructureRepository::locationOptions();
$stockHalls = $stockHalls ?? [];
$stockShelves = $stockShelves ?? [];
$activeInventory = $activeInventory ?? null;
$activeInventoryLines = $activeInventoryLines ?? [];
$lagerView = $lagerView ?? 'overview';
$lagerSort = TableSort::normalizeColumn($lagerSort ?? '', ['number', 'title', 'position', 'stock', 'available', 'min']);
$lagerSortDir = TableSort::normalizeDir($lagerSortDir ?? 'asc');
$lagerTableSort = new TableSort(
    ['number', 'title', 'position', 'stock', 'available', 'min'],
    '/app?page=lager',
    $lagerSort,
    $lagerSortDir,
    ['view' => $lagerView]
);
$lagerExtraQuery = array_merge(['view' => $lagerView], $lagerTableSort->queryParams());
$csrf = Csrf::token();
$fmtQty = static fn (float $v): string => rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
?>
<div class="dg-wrap dg-lager">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WarehouseUiText::e('Lager') ?></h1>
      <p class="dg-lead"><?= WarehouseUiText::e('Bestände, Bewegungen und Inventur — Artikel mit aktivierter Lagerführung und Positionscode aus der Lagerstruktur.') ?></p>
    </div>
    <div class="dg-page-header__actions">
      <a class="dg-button" href="<?= View::escape(SettingsRegistry::tabUrl('lager-struktur')) ?>"><?= WarehouseUiText::e('Lagerstruktur') ?></a>
      <a class="dg-button" href="/app?page=lager&amp;download=csv"><?= WarehouseUiText::e('Bestand CSV') ?></a>
      <?php if ($activeInventory !== null) : ?>
        <a class="dg-button" href="/app?page=lager&amp;view=inventur&amp;download=inventory&amp;id=<?= (int) ($activeInventory['id'] ?? 0) ?>"><?= WarehouseUiText::e('Inventur CSV') ?></a>
        <a class="dg-button" target="_blank" rel="noopener" href="/app?page=lager&amp;view=inventur&amp;download=inventur-print&amp;mode=blank&amp;id=<?= (int) ($activeInventory['id'] ?? 0) ?>"><?= WarehouseUiText::e('Zählliste leer') ?></a>
        <a class="dg-button" target="_blank" rel="noopener" href="/app?page=lager&amp;view=inventur&amp;download=inventur-print&amp;mode=expected&amp;id=<?= (int) ($activeInventory['id'] ?? 0) ?>"><?= WarehouseUiText::e('Zählliste mit Soll') ?></a>
      <?php else : ?>
        <a class="dg-button" target="_blank" rel="noopener" href="/app?page=lager&amp;view=inventur&amp;download=inventur-print&amp;mode=blank"><?= WarehouseUiText::e('Zählliste leer') ?></a>
        <a class="dg-button" target="_blank" rel="noopener" href="/app?page=lager&amp;view=inventur&amp;download=inventur-print&amp;mode=expected"><?= WarehouseUiText::e('Zählliste mit Soll') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <nav class="dg-subtabs" aria-label="<?= WarehouseUiText::e('Lager-Bereiche') ?>">
    <a href="/app?page=lager&amp;view=overview" class="dg-subtabs__link<?= $lagerView === 'overview' ? ' is-active' : '' ?>"><?= WarehouseUiText::e('Bestandsübersicht') ?></a>
    <a href="/app?page=lager&amp;view=wareneingang" class="dg-subtabs__link<?= $lagerView === 'wareneingang' ? ' is-active' : '' ?>"><?= WarehouseUiText::e('Wareneingang') ?></a>
    <a href="/app?page=lager&amp;view=warenausgang" class="dg-subtabs__link<?= $lagerView === 'warenausgang' ? ' is-active' : '' ?>"><?= WarehouseUiText::e('Warenausgang') ?></a>
    <a href="/app?page=lager&amp;view=platz-check" class="dg-subtabs__link<?= $lagerView === 'platz-check' ? ' is-active' : '' ?>"><?= WarehouseUiText::e('Platz-Check') ?></a>
    <a href="/app?page=lager&amp;view=bewegungen" class="dg-subtabs__link<?= $lagerView === 'bewegungen' ? ' is-active' : '' ?>"><?= WarehouseUiText::e('Bewegungen') ?></a>
    <a href="/app?page=lager&amp;view=inventur" class="dg-subtabs__link<?= $lagerView === 'inventur' ? ' is-active' : '' ?>"><?= WarehouseUiText::e('Inventur') ?></a>
  </nav>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning"><?= WarehouseUiText::e('Datenbank nicht verbunden.') ?></div>
  <?php else : ?>

  <?php if ($lagerView === 'overview') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Artikel mit Lagerführung') ?></h2>
    <?php if ($stockTotal === 0) : ?>
      <p class="dg-muted"><?= WarehouseUiText::e('Noch keine Artikel mit Lagerführung.') ?></p>
      <p><a class="dg-button dg-button--primary" href="/app?page=artikel-leistungen&amp;kind=product&amp;focus=stock"><?= WarehouseUiText::e('Artikel anlegen — Lager führen') ?></a></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $stockTotal,
            'perPageKey' => $stockPerPageKey,
            'listPage' => 'lager',
            'extraQuery' => $lagerExtraQuery,
        ]);
      ?>
      <?php $reorderSuggestions = PurchaseListService::suggestionsForStockRows($stockItems); ?>
      <p class="dg-field-hint"><?= WarehouseUiText::e('Der Vorschlag nennt die Nachbestellmenge. Bestellt wird weiter über Nachbestellen. Die Lieferzeit steht nur daneben.') ?></p>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <?php
                $lagerHeaders = [
                    'number' => 'Nr.',
                    'title' => 'Bezeichnung',
                    'position' => 'Positionscode',
                    'stock' => 'Bestand',
                ];
                foreach ($lagerHeaders as $lk => $ll) :
                    $aria = $lagerTableSort->ariaSort($lk);
              ?>
              <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
                <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
                   href="<?= View::escape($lagerTableSort->columnUrl($lk, ['paged' => null])) ?>"
                   title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"><?= View::escape($ll) ?></a>
              </th>
              <?php endforeach; ?>
              <th><?= WarehouseUiText::e('Reserviert') ?></th>
              <th><?= WarehouseUiText::e('In Auslief.') ?></th>
              <th><?= WarehouseUiText::e('Nachbestellt') ?></th>
              <?php $ariaAv = $lagerTableSort->ariaSort('available'); ?>
              <th<?= $ariaAv !== null ? ' aria-sort="' . View::escape($ariaAv) . '"' : '' ?>>
                <a class="dg-table__sort<?= $ariaAv !== null ? ' is-active' : '' ?>"
                   href="<?= View::escape($lagerTableSort->columnUrl('available', ['paged' => null])) ?>"
                   title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"><?= WarehouseUiText::e('Verfügbar') ?></a>
              </th>
              <?php $ariaMin = $lagerTableSort->ariaSort('min'); ?>
              <th<?= $ariaMin !== null ? ' aria-sort="' . View::escape($ariaMin) . '"' : '' ?>>
                <a class="dg-table__sort<?= $ariaMin !== null ? ' is-active' : '' ?>"
                   href="<?= View::escape($lagerTableSort->columnUrl('min', ['paged' => null])) ?>"
                   title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"><?= WarehouseUiText::e('Mindest') ?></a>
              </th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($stockItems as $item) : ?>
              <tr<?= !empty($item['is_low']) ? ' class="dg-row--warning"' : '' ?>>
                <td><?= View::escape((string) ($item['article_number'] ?? '')) ?></td>
                <td><?= View::escape((string) ($item['title'] ?? '')) ?></td>
                <td><?= ($item['stock_position_code'] ?? '') !== '' ? View::escape((string) $item['stock_position_code']) : '—' ?></td>
                <td><?= View::escape((string) ($item['stock_label'] ?? '')) ?></td>
                <td><?= View::escape((string) ($item['reserved_label'] ?? '0')) ?></td>
                <td><?= View::escape((string) ($item['in_transit_label'] ?? '0')) ?></td>
                <td><?= View::escape((string) ($item['on_order_label'] ?? '0')) ?></td>
                <td><strong><?= View::escape((string) ($item['available_label'] ?? '')) ?></strong></td>
                <td><?= (float) ($item['min_stock'] ?? 0) > 0 ? View::escape($fmtQty((float) $item['min_stock']) . ' ' . ($item['unit'] ?? '')) : '—' ?></td>
                <td class="dg-table__actions">
                  <?php
                    $reorderUrl = trim((string) ($item['reorder_url'] ?? ''));
                    $reorderLabel = trim((string) ($item['reorder_label'] ?? ''));
                    $hasSource = !empty($item['has_purchase_source']);
                    $onOrderQty = (float) ($item['on_order_qty'] ?? 0);
                    $isLow = !empty($item['is_low']);
                    $reorderPrice = $item['reorder_price'] ?? null;
                    $reorderTitle = $reorderLabel !== '' ? $reorderLabel : 'Einkauf';
                    if ($reorderPrice !== null && (float) $reorderPrice > 0) {
                        $reorderTitle .= ' · EK ' . number_format((float) $reorderPrice, 2, ',', '.') . ' €';
                    }
                  ?>
                  <?php if ($onOrderQty > 0.0005) : ?>
                    <a class="dg-button dg-button--small dg-button--secondary" href="/app?page=artikel-leistungen&amp;list=ordered" title="<?= WarehouseUiText::e('Unterwegs — Menge unter Nachbestellt anpassen') ?>"><?= WarehouseUiText::e('Nachbestellt') ?></a>
                    <?php elseif ($isLow && $reorderUrl !== '') : ?>
                    <a class="dg-button dg-button--small" href="<?= View::escape($reorderUrl) ?>" target="_blank" rel="noopener" title="<?= View::escape($reorderTitle) ?>"><?= WarehouseUiText::e('Nachbestellen') ?></a>
                  <?php elseif ($isLow && $hasSource) : ?>
                    <span class="dg-button dg-button--small" title="<?= View::escape($reorderTitle . ' — Shop-URL optional, manuell recherchieren/bestellen') ?>"><?= WarehouseUiText::e('Nachbestellen') ?><?= $reorderLabel !== '' ? ': ' . View::escape($reorderLabel) : '' ?></span>
                  <?php elseif ($isLow) : ?>
                    <span class="dg-muted" title="<?= WarehouseUiText::e('Keine Einkaufsquelle hinterlegt — manuell recherchieren und bestellen') ?>"><?= WarehouseUiText::e('Nachbestellen (manuell)') ?></span>
                  <?php endif; ?>
                  <?php
                    $reorderSuggestion = $reorderSuggestions[(int) ($item['id'] ?? 0)] ?? null;
                  ?>
                  <?php if ($isLow && is_array($reorderSuggestion)) : ?>
                    <br><small class="dg-muted"><?= WarehouseUiText::e('Vorschlag:') ?> <?= View::escape((string) ($reorderSuggestion['suggested_label'] ?? '')) ?><?php if (trim((string) ($reorderSuggestion['order_qty_label'] ?? '')) !== '') : ?> · <?= View::escape((string) $reorderSuggestion['order_qty_label']) ?><?php endif; ?></small>
                    <br><small class="dg-muted"><?= WarehouseUiText::e('Mindestmenge:') ?> <?= View::escape((string) ($reorderSuggestion['min_order_label'] ?? WarehouseUiText::shown('nicht erfasst'))) ?> <?= WarehouseUiText::e('· Lieferzeit:') ?> <?= View::escape((string) ($reorderSuggestion['lead_time_label'] ?? WarehouseUiText::shown('nicht erfasst'))) ?> <?= WarehouseUiText::e('· Bestelleinheit:') ?> <?= View::escape((string) ($reorderSuggestion['order_unit_label'] ?? WarehouseUiText::shown('nicht erfasst'))) ?></small>
                  <?php endif; ?>
                  <?php if ($canEdit) : ?>
                    <button type="button" class="dg-button dg-button--small dg-stock-adjust-btn"
                      data-article-id="<?= (int) ($item['id'] ?? 0) ?>"
                      data-article-title="<?= View::escape((string) ($item['title'] ?? '')) ?>"><?= WarehouseUiText::e('Korrigieren') ?></button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $stockTotal,
            'page' => $stockPageNum,
            'totalPages' => $stockTotalPages,
            'perPageKey' => $stockPerPageKey,
            'listPage' => 'lager',
            'extraQuery' => $lagerExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>

  <?php if ($canEdit) : ?>
  <section class="dg-panel" id="dg-stock-adjust-panel" hidden>
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Manuelle Korrektur') ?></h2>
    <form method="post" action="/app?page=lager" class="dg-form-grid">
      <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
      <input type="hidden" name="stock_adjust" value="1">
      <input type="hidden" name="article_id" id="dg-stock-adjust-article-id" value="">
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Artikel') ?></span>
        <input type="text" id="dg-stock-adjust-article-label" readonly>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'dg-stock-adjust-article-label';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Menge (+ Zugang / − Abgang) *') ?></span>
        <input type="text" name="quantity_delta" inputmode="decimal" placeholder="<?= WarehouseUiText::e('z. B. -2 oder 5,5') ?>" required>
        <small class="dg-field-hint"><?= WarehouseUiText::e('Negative Zahl = Abgang, positive = Zugang.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'quantity_delta';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Grund *') ?></span>
        <input type="text" name="adjust_note" maxlength="500" placeholder="<?= WarehouseUiText::e('z. B. Schwund, Retoure ohne Beleg') ?>" required>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'adjust_note';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= WarehouseUiText::e('Buchen') ?></button>
      </div>
    </form>
  </section>
  <?php endif; ?>

  <?php elseif ($lagerView === 'wareneingang') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Wareneingang') ?></h2>
    <p class="dg-field-hint"><?= WarehouseUiText::e('Strichcode scannen: Palette/Platz, Karton oder Artikel (EAN/GTIN). Optional Karton mit eigenem Code anlegen.') ?></p>
    <?php if (!$canEdit) : ?>
      <p class="dg-muted"><?= WarehouseUiText::e('Keine Berechtigung zum Buchen.') ?></p>
    <?php else : ?>
      <form class="dg-form-grid dg-form-grid--compact" data-lager-scan="receipt" autocomplete="off">
        <label class="dg-field dg-field--wide">
          <span><?= WarehouseUiText::e('Strichcode scannen') ?></span>
          <input type="text" data-scan-input inputmode="numeric" autofocus placeholder="<?= WarehouseUiText::e('Scanner oder Eingabe + Enter') ?>">
        </label>
        <?php
        $helpFieldPage = 'lager';
        $helpFieldTab = '';
        $helpFieldName = 'Scanner oder Eingabe + Enter';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-field dg-field--wide">
          <div data-scan-message class="dg-scan-result" hidden></div>
        </div>
      </form>

      <form method="post" action="/app?page=lager&amp;view=wareneingang" class="dg-form" id="dg-receipt-form">
        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
        <input type="hidden" name="view" value="wareneingang">
        <input type="hidden" name="stock_receipt" value="1">
        <div class="dg-table-wrap" id="dg-receipt-lines">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr><th><?= WarehouseUiText::e('Artikel') ?></th><th><?= WarehouseUiText::e('Menge') ?></th><th><?= WarehouseUiText::e('Charge/Serie') ?></th><th><?= WarehouseUiText::e('MHD') ?></th><th><?= WarehouseUiText::e('Platz') ?></th><th><?= WarehouseUiText::e('Karton') ?></th><th><?= WarehouseUiText::e('Karton-Code') ?></th><th></th></tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        <label class="dg-field dg-field--wide">
          <span><?= WarehouseUiText::e('Notiz') ?></span>
          <input type="text" name="note" maxlength="500" placeholder="<?= WarehouseUiText::e('Optional') ?>">
        </label>
        <?php
        $helpFieldPage = 'lager';
        $helpFieldTab = '';
        $helpFieldName = 'note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= WarehouseUiText::e('Wareneingang buchen') ?></button>
        </div>
      </form>
    <?php endif; ?>
  </section>

  <?php elseif ($lagerView === 'warenausgang') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Warenausgang') ?></h2>
    <p class="dg-field-hint"><?= WarehouseUiText::e('Verknüpfung mit Lieferschein oder Auftrag — oder manuell per Strichcode (Artikel/Karton).') ?></p>
    <?php if (!$canEdit) : ?>
      <p class="dg-muted"><?= WarehouseUiText::e('Keine Berechtigung zum Buchen.') ?></p>
    <?php else : ?>
      <form class="dg-form-grid dg-form-grid--compact" data-lager-scan="issue" autocomplete="off">
        <label class="dg-field dg-field--wide">
          <span><?= WarehouseUiText::e('Strichcode scannen') ?></span>
          <input type="text" data-scan-input inputmode="numeric" placeholder="<?= WarehouseUiText::e('Artikel, Karton oder Palette') ?>">
        </label>
        <?php
        $helpFieldPage = 'lager';
        $helpFieldTab = '';
        $helpFieldName = 'Artikel, Karton oder Palette';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-field dg-field--wide">
          <div data-scan-message class="dg-scan-result" hidden></div>
        </div>
      </form>

      <form method="post" action="/app?page=lager&amp;view=warenausgang" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
        <input type="hidden" name="view" value="warenausgang">
        <input type="hidden" name="stock_issue" value="1">
        <div class="dg-form-grid dg-form-grid--compact">
          <label class="dg-field dg-field--wide">
            <span><?= WarehouseUiText::e('Beleg (Lieferschein / Auftrag)') ?></span>
            <select name="voucher_id" id="dg-issue-voucher">
              <option value=""><?= WarehouseUiText::e('— manuell / Scan —') ?></option>
              <?php foreach ($stockOutboundVouchers as $voucher) : ?>
                <option value="<?= (int) ($voucher['id'] ?? 0) ?>"><?= View::escape((string) ($voucher['label'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'lager';
          $helpFieldTab = '';
          $helpFieldName = 'voucher_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field dg-field--wide">
            <span><?= WarehouseUiText::e('Notiz') ?></span>
            <input type="text" name="note" maxlength="500" placeholder="<?= WarehouseUiText::e('Optional') ?>">
          </label>
          <?php
          $helpFieldPage = 'lager';
          $helpFieldTab = '';
          $helpFieldName = 'note';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-table-wrap" id="dg-issue-lines">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr><th><?= WarehouseUiText::e('Artikel') ?></th><th><?= WarehouseUiText::e('Menge') ?></th><th><?= WarehouseUiText::e('Charge/Serie') ?></th><th><?= WarehouseUiText::e('MHD') ?></th><th><?= WarehouseUiText::e('Notiz (FEFO)') ?></th><th><?= WarehouseUiText::e('Karton-Scan') ?></th><th></th></tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"><?= WarehouseUiText::e('Warenausgang buchen') ?></button>
        </div>
      </form>
    <?php endif; ?>
  </section>

  <?php elseif ($lagerView === 'platz-check') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Platz-Check (Mini-Audit)') ?></h2>
    <p class="dg-field-hint"><?= WarehouseUiText::e('Strichcode scannen') ?> <strong><?= WarehouseUiText::e('oder') ?></strong> <?= WarehouseUiText::e('Lagerstruktur manuell wählen — Anzeige von Belegung, Reservierung (fest/flexibel) und letzten Bewegungen. Scan per Handscanner, Tastatureingabe oder') ?> <strong><?= WarehouseUiText::e('Kamera') ?></strong> <?= WarehouseUiText::e('(Tablet/Smartphone, HTTPS).') ?></p>
    <form class="dg-form-grid dg-form-grid--compact" id="dg-place-audit-form" autocomplete="off">
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Strichcode scannen') ?></span>
        <div class="dg-scan-input-row">
          <input type="text" data-scan-input inputmode="numeric" autofocus placeholder="<?= WarehouseUiText::e('Platz, Regal, Halle, Karton oder Artikel') ?>">
          <button type="button" class="dg-button dg-camera-scan-btn" data-camera-scan-trigger><?= WarehouseUiText::e('Kamera') ?></button>
        </div>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'Platz, Regal, Halle, Karton oder Artikel';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </form>

    <form class="dg-form-grid dg-form-grid--compact dg-audit-manual" id="dg-place-audit-manual-form" autocomplete="off">
      <h3 class="dg-subsection-title dg-field--wide"><?= WarehouseUiText::e('Manuell auswählen') ?></h3>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Ebene') ?></span>
        <select id="dg-audit-level" data-audit-level>
          <?php foreach (StockLabelService::levelOptions() as $levelKey => $levelLabel) : ?>
            <option value="<?= View::escape($levelKey) ?>"<?= $levelKey === StockLabelService::LEVEL_PLACE ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::shown($levelLabel)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'dg-audit-level';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field" data-audit-field="location">
        <span><?= WarehouseUiText::e('Lagerort') ?></span>
        <select id="dg-audit-location" data-audit-location>
          <option value=""><?= WarehouseUiText::e('— wählen —') ?></option>
          <?php foreach ($stockLocationOptions as $opt) : ?>
            <option value="<?= (int) $opt['id'] ?>"><?= View::escape($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'dg-audit-location';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field" data-audit-field="hall">
        <span><?= WarehouseUiText::e('Halle') ?></span>
        <select id="dg-audit-hall" data-audit-hall>
          <option value=""><?= WarehouseUiText::e('— wählen —') ?></option>
          <?php foreach ($stockHalls as $hall) : ?>
            <option value="<?= (int) $hall['id'] ?>" data-location-id="<?= (int) ($hall['location_id'] ?? 0) ?>"><?= View::escape((string) ($hall['location_code'] ?? '') . ' / ' . (string) $hall['code']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'dg-audit-hall';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field" data-audit-field="shelf">
        <span><?= WarehouseUiText::e('Regal') ?></span>
        <select id="dg-audit-shelf" data-audit-shelf>
          <option value=""><?= WarehouseUiText::e('— wählen —') ?></option>
          <?php foreach ($stockShelves as $shelf) : ?>
            <option value="<?= (int) $shelf['id'] ?>" data-hall-id="<?= (int) ($shelf['hall_id'] ?? 0) ?>" data-location-id="<?= (int) ($shelf['location_id'] ?? 0) ?>"><?= View::escape((string) ($shelf['position_prefix'] ?? $shelf['code'])) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'dg-audit-shelf';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field" data-audit-field="place">
        <span><?= WarehouseUiText::e('Stellplatz') ?></span>
        <select id="dg-audit-place" data-audit-place>
          <option value=""><?= WarehouseUiText::e('— wählen —') ?></option>
          <?php foreach ($stockPlaces as $place) : ?>
            <option value="<?= (int) $place['id'] ?>" data-shelf-id="<?= (int) ($place['shelf_id'] ?? 0) ?>" data-hall-id="<?= (int) ($place['hall_id'] ?? 0) ?>" data-location-id="<?= (int) ($place['location_id'] ?? 0) ?>"><?= View::escape((string) ($place['position_code'] ?? '')) ?> · <?= View::escape(WarehouseUiText::shown((string) ($place['kind_label'] ?? ''))) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'lager';
      $helpFieldTab = '';
      $helpFieldName = 'dg-audit-place';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--wide dg-audit-manual__actions">
        <button type="submit" class="dg-button dg-button--primary"><?= WarehouseUiText::e('Prüfen') ?></button>
      </div>
    </form>

    <div class="dg-place-audit-output">
      <div id="dg-place-audit-message" class="dg-scan-result" hidden></div>
      <div id="dg-place-audit-panel" class="dg-panel dg-panel--nested" hidden></div>
    </div>

    <?php
      $placeSuggestionArticleId = (int) ($_GET['article_id'] ?? 0);
      $placeSuggestionArticles = [];
      if ($dbConnected) {
          $placeSuggestionArticles = StockMovementService::stockOverview(false);
      }
      $placeSuggestion = $placeSuggestionArticleId > 0
          ? StockPlaceSuggestion::forArticle($placeSuggestionArticleId)
          : null;
    ?>
    <section class="dg-panel dg-panel--nested dg-mt-4" id="dg-place-suggestion">
      <h3 class="dg-subsection-title"><?= WarehouseUiText::e('Vorschlag Lagerplatz') ?></h3>
      <p class="dg-field-hint"><?= WarehouseUiText::e('Der Vorschlag nennt freie Plätze und feste Plätze dieses Artikels. Maße, Gewicht, Temperatur und Gefahrstoff stehen daneben. Fehlt die Angabe am Platz, heißt das Kriterium nicht erfasst und der Platz gilt nicht als geeignet. Die Einlagerung bleibt der Wareneingang.') ?></p>
      <form method="get" action="/app" class="dg-form">
        <input type="hidden" name="page" value="lager">
        <input type="hidden" name="view" value="platz-check">
        <div class="dg-form-grid dg-form-grid--compact">
          <label class="dg-field dg-field--wide">
            <span><?= WarehouseUiText::e('Artikel') ?></span>
            <select name="article_id"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— wählen —') ?></option>
              <?php foreach ($placeSuggestionArticles as $suggestionArticle) : ?>
                <?php $suggestionArticleId = (int) ($suggestionArticle['id'] ?? 0); ?>
                <option value="<?= $suggestionArticleId ?>"<?= $suggestionArticleId === $placeSuggestionArticleId ? ' selected' : '' ?>><?= View::escape((string) ($suggestionArticle['article_number'] ?? '')) ?> — <?= View::escape((string) ($suggestionArticle['title'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'lager';
          $helpFieldTab = '';
          $helpFieldName = 'article_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Vorschlag anzeigen') ?></button>
        </div>
      </form>
      <?php if (is_array($placeSuggestion)) : ?>
        <dl class="dg-dl dg-dl--compact dg-mt-3">
          <div><dt><?= WarehouseUiText::e('Maße') ?></dt><dd><?= View::escape(WarehouseUiText::shown((string) ($placeSuggestion['measures_label'] ?? ''))) ?></dd></div>
          <div><dt><?= WarehouseUiText::e('Gewicht') ?></dt><dd><?= View::escape(WarehouseUiText::shown((string) ($placeSuggestion['weight_label'] ?? ''))) ?></dd></div>
          <div><dt><?= WarehouseUiText::e('Temperatur') ?></dt><dd><?= View::escape(WarehouseUiText::shown((string) ($placeSuggestion['temp_label'] ?? ''))) ?></dd></div>
          <div><dt><?= WarehouseUiText::e('Gefahrstoff') ?></dt><dd><?= View::escape(WarehouseUiText::shown((string) ($placeSuggestion['hazard_label'] ?? ''))) ?></dd></div>
          <?php if ((string) ($placeSuggestion['cooling_label'] ?? '') !== '') : ?>
            <div><dt><?= WarehouseUiText::e('Kühltransport') ?></dt><dd><?= View::escape(WarehouseUiText::message((string) $placeSuggestion['cooling_label'])) ?></dd></div>
          <?php endif; ?>
          <?php if ((string) ($placeSuggestion['bulky_label'] ?? '') !== '') : ?>
            <div><dt><?= WarehouseUiText::e('Sperrgut') ?></dt><dd><?= View::escape(WarehouseUiText::message((string) $placeSuggestion['bulky_label'])) ?></dd></div>
          <?php endif; ?>
          <?php if ((string) ($placeSuggestion['fragile_label'] ?? '') !== '') : ?>
            <div><dt><?= WarehouseUiText::e('Zerbrechlich') ?></dt><dd><?= View::escape(WarehouseUiText::message((string) $placeSuggestion['fragile_label'])) ?></dd></div>
          <?php endif; ?>
        </dl>
        <?php if ((string) ($placeSuggestion['measures_note'] ?? '') !== '') : ?>
          <p class="dg-field-hint"><?= View::escape(WarehouseUiText::message((string) $placeSuggestion['measures_note'])) ?></p>
        <?php endif; ?>
        <?php if ((string) ($placeSuggestion['hazard_hint'] ?? '') !== '') : ?>
          <p class="dg-field-hint dg-field-hint--warn"><?= View::escape(WarehouseUiText::message((string) $placeSuggestion['hazard_hint'])) ?></p>
        <?php endif; ?>
        <?php if (($placeSuggestion['rows'] ?? []) === []) : ?>
          <p class="dg-muted"><?= View::escape(WarehouseUiText::message((string) ($placeSuggestion['empty_note'] ?? ''))) ?></p>
        <?php else : ?>
          <div class="dg-table-wrap dg-mt-3">
            <table class="dg-table dg-table--compact">
              <thead>
                <tr>
                  <th><?= WarehouseUiText::e('Lagerplatz') ?></th>
                  <th><?= WarehouseUiText::e('Art') ?></th>
                  <th><?= WarehouseUiText::e('Modus') ?></th>
                  <th><?= WarehouseUiText::e('Belegung') ?></th>
                  <th><?= WarehouseUiText::e('Kapazität') ?></th>
                  <th><?= WarehouseUiText::e('Maße') ?></th>
                  <th><?= WarehouseUiText::e('Gewicht') ?></th>
                  <th><?= WarehouseUiText::e('Temperatur') ?></th>
                  <th><?= WarehouseUiText::e('Gefahrstoff') ?></th>
                  <th><?= WarehouseUiText::e('Eignung') ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($placeSuggestion['rows'] as $suggestionRow) : ?>
                  <tr>
                    <td><?= View::escape((string) ($suggestionRow['place_label'] ?? '')) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['kind_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['mode_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['occupancy_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['capacity_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['measures_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['weight_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['temp_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['hazard_label'] ?? ''))) ?></td>
                    <td><?= View::escape(WarehouseUiText::shown((string) ($suggestionRow['fit_label'] ?? ''))) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
        <p class="dg-field-hint"><?= View::escape(WarehouseUiText::message((string) ($placeSuggestion['putaway_note'] ?? ''))) ?></p>
        <p class="dg-btn-row dg-mt-2">
          <a class="dg-button" href="/app?page=lager&amp;view=wareneingang"><?= WarehouseUiText::e('Zum Wareneingang') ?></a>
        </p>
      <?php endif; ?>
    </section>
  </section>

  <?php elseif ($lagerView === 'bewegungen') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Letzte Bewegungen') ?></h2>
    <?php if ($movTotal === 0) : ?>
      <p class="dg-muted"><?= WarehouseUiText::e('Noch keine Lagerbewegungen.') ?></p>
    <?php else : ?>
      <?php
        View::partial('partials/list-per-page', [
            'total' => $movTotal,
            'perPageKey' => $movPerPageKey,
            'listPage' => 'lager',
            'extraQuery' => $lagerExtraQuery,
        ]);
      ?>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr><th><?= WarehouseUiText::e('Datum') ?></th><th><?= WarehouseUiText::e('Artikel') ?></th><th><?= WarehouseUiText::e('Menge') ?></th><th><?= WarehouseUiText::e('Art') ?></th><th><?= WarehouseUiText::e('Notiz') ?></th></tr>
          </thead>
          <tbody>
            <?php foreach ($stockMovements as $mov) : ?>
              <tr>
                <td><?= View::escape(View::formatDateLabel((string) ($mov['movement_date'] ?? ''))) ?></td>
                <td><?= View::escape((string) ($mov['article_number'] ?? '')) ?> — <?= View::escape((string) ($mov['title'] ?? '')) ?></td>
                <td><?= View::escape($fmtQty((float) ($mov['quantity'] ?? 0))) ?> <?= View::escape((string) ($mov['unit'] ?? '')) ?></td>
                <td><?= View::escape(WarehouseUiText::shown(StockMovementRepository::reasonLabel((string) ($mov['reason'] ?? '')))) ?></td>
                <td><?= View::escape((string) ($mov['note'] ?? '')) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        View::partial('partials/list-pagination-nav', [
            'total' => $movTotal,
            'page' => $movPageNum,
            'totalPages' => $movTotalPages,
            'perPageKey' => $movPerPageKey,
            'listPage' => 'lager',
            'extraQuery' => $lagerExtraQuery,
        ]);
      ?>
    <?php endif; ?>
  </section>

  <?php elseif ($lagerView === 'inventur') : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Inventur') ?></h2>
    <div class="dg-page-header__actions dg-mb-4">
      <?php
        $printId = $activeInventory !== null ? (int) ($activeInventory['id'] ?? 0) : 0;
        $printBase = '/app?page=lager&view=inventur&download=inventur-print'
          . ($printId > 0 ? '&id=' . $printId : '');
      ?>
      <a class="dg-button" target="_blank" rel="noopener" href="<?= View::escape($printBase . '&mode=blank') ?>"><?= WarehouseUiText::e('PDF: Zählliste leer (Blindzählung)') ?></a>
      <a class="dg-button" target="_blank" rel="noopener" href="<?= View::escape($printBase . '&mode=expected') ?>"><?= WarehouseUiText::e('PDF: Zählliste mit Sollbestand') ?></a>
    </div>
    <p class="dg-field-hint"><?= WarehouseUiText::e('Zähllisten öffnen im Browser — dort „Drucken / PDF speichern“. Gruppiert nach Ort · Halle · Regal mit Unterschriftsfeld.') ?></p>
    <?php if ($activeInventory === null && $canEdit) : ?>
      <form method="post" action="/app?page=lager&amp;view=inventur" class="dg-form-grid dg-form-grid--compact">
        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
        <input type="hidden" name="inventory_start" value="1">
        <label class="dg-field">
          <span><?= WarehouseUiText::e('Stichtag *') ?></span>
          <input type="date" name="inventory_date" value="<?= View::escape(date('Y-m-d')) ?>" required>
        </label>
        <?php
        $helpFieldPage = 'lager';
        $helpFieldTab = '';
        $helpFieldName = 'inventory_date';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= WarehouseUiText::e('Notiz') ?></span>
          <input type="text" name="inventory_note" maxlength="500" placeholder="<?= WarehouseUiText::e('Optional') ?>">
        </label>
        <?php
        $helpFieldPage = 'lager';
        $helpFieldTab = '';
        $helpFieldName = 'inventory_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-field dg-field--actions dg-field--wide">
          <button type="submit" class="dg-button dg-button--primary"><?= WarehouseUiText::e('Inventur starten') ?></button>
        </div>
      </form>
      <p class="dg-field-hint dg-mt-3"><?= WarehouseUiText::e('Es kann jeweils nur eine offene Inventur existieren. Alle Artikel mit Lagerführung werden übernommen.') ?></p>
    <?php elseif ($activeInventory === null) : ?>
      <p class="dg-muted"><?= WarehouseUiText::e('Keine offene Inventur.') ?></p>
    <?php else : ?>
      <p class="dg-field-hint">
        <?= WarehouseUiText::e('Offene Inventur #') ?><?= (int) ($activeInventory['id'] ?? 0) ?>
        <?= WarehouseUiText::e('· Stichtag') ?> <?= View::escape(View::formatDateLabel((string) ($activeInventory['inventory_date'] ?? ''))) ?>
        <?php if (($activeInventory['note'] ?? '') !== '') : ?>
          · <?= View::escape((string) $activeInventory['note']) ?>
        <?php endif; ?>
      </p>
      <?php if ($canEdit) : ?>
      <form method="post" action="/app?page=lager&amp;view=inventur" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
        <input type="hidden" name="inventory_save" value="1">
        <input type="hidden" name="inventory_id" value="<?= (int) ($activeInventory['id'] ?? 0) ?>">
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr><th><?= WarehouseUiText::e('Pos.') ?></th><th><?= WarehouseUiText::e('Nr.') ?></th><th><?= WarehouseUiText::e('Bezeichnung') ?></th><th><?= WarehouseUiText::e('Charge/Serie') ?></th><th><?= WarehouseUiText::e('MHD') ?></th><th><?= WarehouseUiText::e('Buchbestand') ?></th><th><?= WarehouseUiText::e('Gezählt') ?></th><th><?= WarehouseUiText::e('Differenz') ?></th></tr>
            </thead>
            <tbody>
              <?php
                $inventurHintIds = array_map(
                    static fn (array $l): int => (int) ($l['article_id'] ?? 0),
                    $activeInventoryLines
                );
                $inventurHints = StockArticlePropertyHints::forArticles($inventurHintIds);
              ?>
              <?php foreach ($activeInventoryLines as $line) : ?>
                <?php
                  $book = (float) ($line['book_quantity'] ?? 0);
                  $counted = (float) ($line['counted_quantity'] ?? 0);
                  $diff = round($counted - $book, 3);
                  $posCode = StockPositionCode::fromRow($line);
                  $lineAid = (int) ($line['article_id'] ?? 0);
                  $lineId = (int) ($line['id'] ?? 0);
                  $lineHint = (string) (($inventurHints[$lineAid]['summary_label'] ?? '') ?: '');
                  $lineHazard = !empty($inventurHints[$lineAid]['is_hazardous']);
                  $lotCode = (string) ($line['lot_code'] ?? '');
                  $lotExpiry = (string) ($line['lot_expiry_date'] ?? '');
                  $lotKind = (string) ($line['lot_kind'] ?? '');
                ?>
                <tr>
                  <td><?= View::escape($posCode) ?></td>
                  <td><?= View::escape((string) ($line['article_number'] ?? '')) ?></td>
                  <td>
                    <?= View::escape((string) ($line['title'] ?? '')) ?>
                    <?php if ($lineHint !== '') : ?>
                      <div class="dg-field-hint<?= $lineHazard ? ' dg-field-hint--warn' : '' ?>"><?= View::escape($lineHint) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= View::escape($lotCode !== '' ? (($lotKind === 'serial' ? 'Serie ' : '') . $lotCode) : '—') ?></td>
                  <td><?= View::escape($lotExpiry !== '' ? View::formatDateLabel($lotExpiry) : '—') ?></td>
                  <td><?= View::escape($fmtQty($book)) ?> <?= View::escape((string) ($line['unit'] ?? '')) ?></td>
                  <td>
                    <input type="text" name="counted[<?= $lineId > 0 ? $lineId : $lineAid ?>]"
                      value="<?= $counted != 0.0 ? View::escape($fmtQty($counted)) : '' ?>"
                      inputmode="decimal" class="dg-input--compact" placeholder="0">
                      <?php
                      $helpFieldPage = 'lager';
                      $helpFieldTab = '';
                      $helpFieldName = 'counted[]';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                  </td>
                  <td><?= View::escape($fmtQty($diff)) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button"><?= WarehouseUiText::e('Zählung speichern') ?></button>
        </div>
      </form>
      <form method="post" action="/app?page=lager&amp;view=inventur" class="dg-form dg-mt-4"
        onsubmit="return confirm('Inventur abschließen und Differenzen ins Lager buchen?');">
        <input type="hidden" name="_csrf" value="<?= View::escape($csrf) ?>">
        <input type="hidden" name="inventory_close" value="1">
        <input type="hidden" name="inventory_id" value="<?= (int) ($activeInventory['id'] ?? 0) ?>">
        <button type="submit" class="dg-button dg-button--primary"><?= WarehouseUiText::e('Inventur abschließen') ?></button>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <?php if ($stockInventories !== []) : ?>
  <section class="dg-panel">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Abgeschlossene Inventuren') ?></h2>
    <div class="dg-table-wrap">
    <table class="dg-table dg-table--compact">
      <thead><tr><th><?= WarehouseUiText::e('ID') ?></th><th><?= WarehouseUiText::e('Stichtag') ?></th><th><?= WarehouseUiText::e('Abgeschlossen') ?></th><th><?= WarehouseUiText::e('Notiz') ?></th><th></th></tr></thead>
      <tbody>
        <?php foreach ($stockInventories as $inv) : ?>
          <?php if (($inv['status'] ?? '') !== 'closed') { continue; } ?>
          <?php $closedId = (int) ($inv['id'] ?? 0); ?>
          <tr>
            <td><?= $closedId ?></td>
            <td><?= View::escape(View::formatDateLabel((string) ($inv['inventory_date'] ?? ''))) ?></td>
            <td><?= View::escape(View::formatDateTimeLabel((string) ($inv['closed_at'] ?? ''))) ?></td>
            <td><?= View::escape((string) ($inv['note'] ?? '')) ?></td>
            <td>
              <a class="dg-button dg-button--small" target="_blank" rel="noopener"
                 href="/app?page=lager&amp;view=inventur&amp;download=inventur-print&amp;mode=expected&amp;id=<?= $closedId ?>"><?= WarehouseUiText::e('PDF') ?></a>
              <a class="dg-button dg-button--small"
                 href="/app?page=lager&amp;view=inventur&amp;download=inventory&amp;id=<?= $closedId ?>"><?= WarehouseUiText::e('CSV') ?></a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <?php endif; ?>

  <?php endif; ?>
  <?php endif; ?>
</div>
<?php if (in_array($lagerView, ['wareneingang', 'warenausgang', 'platz-check'], true)) : ?>
<script>
window.dgLagerScanConfig = {
  scanApiUrl: '/api/stock-scan',
  csrf: <?= json_encode($csrf, JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="<?= View::escape(Asset::url('/assets/js/vendor/html5-qrcode.min.js')) ?>" defer></script>
<script src="<?= View::escape(Asset::url('/assets/js/lager-camera-scan.js')) ?>" defer></script>
<?php if (in_array($lagerView, ['wareneingang', 'warenausgang'], true) && $canEdit) : ?>
<script src="<?= View::escape(Asset::url('/assets/js/lager-scan.js')) ?>" defer></script>
<?php endif; ?>
<?php if ($lagerView === 'platz-check') : ?>
<script src="<?= View::escape(Asset::url('/assets/js/lager-audit.js')) ?>" defer></script>
<?php endif; ?>
<?php endif; ?>
<script>
(function () {
  document.querySelectorAll('.dg-stock-adjust-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var panel = document.getElementById('dg-stock-adjust-panel');
      var idInput = document.getElementById('dg-stock-adjust-article-id');
      var labelInput = document.getElementById('dg-stock-adjust-article-label');
      if (!panel || !idInput || !labelInput) return;
      idInput.value = btn.getAttribute('data-article-id') || '';
      labelInput.value = btn.getAttribute('data-article-title') || '';
      panel.hidden = false;
      panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
  });
})();
</script>
