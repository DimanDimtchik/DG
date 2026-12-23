<?php
/**
 * @var list<array<string, mixed>> $calendarArticles
 * @var list<array<string, mixed>> $calendarAreas
 * @var list<array<string, mixed>> $articlePropertyGroups
 * @var list<array<string, mixed>> $articlePropertyFormGroups
 * @var bool $dbConnected
 */
$staffMode = CalendarStaffRepository::hasActiveEmployees();
$presets = CalendarArticleRepository::WORK_MINUTE_PRESETS;
$taxTypes = CalendarArticleValidator::taxTypes();
$units = CalendarArticleValidator::units();
$catalogBaseUrl = $catalogBaseUrl ?? SettingsRegistry::tabUrl('leistungen');
$catalogFilter = $catalogFilter ?? 'all';
$catalogSort = CalendarArticleCatalogSorter::normalizeColumn($catalogSort ?? '');
$catalogSortDir = CalendarArticleCatalogSorter::normalizeDir($catalogSortDir ?? 'asc');
$catalogKinds = CalendarArticleCatalog::kinds();
$catalogSearchQuery = trim((string) ($catalogSearchQuery ?? ''));
$catalogSearchNeedsQuery = !empty($catalogSearchNeedsQuery);
$catalogSearchMatchCount = (int) ($catalogSearchMatchCount ?? count($calendarArticles));
$catalogSearchLimit = (int) ($catalogSearchLimit ?? ArticlePropertyRepository::CATALOG_SEARCH_LIMIT);
$catalogFilterFields = is_array($catalogFilterFields ?? null) ? $catalogFilterFields : [];
if ($catalogFilterFields === [] && class_exists('ArticlePropertyRepository') && ArticlePropertyRepository::tablesReady()) {
    $catalogFilterFields = ArticlePropertyRepository::catalogFilterFields();
}
$catalogFilterValues = is_array($catalogFilterValues ?? null) ? $catalogFilterValues : [];
if ($catalogFilterValues === [] && $catalogFilterFields !== []) {
    $catalogFilterValues = ArticlePropertyRepository::catalogFilterValuesFromRequest($_GET, $catalogFilterFields);
}
$catalogFiltersActive = $catalogFilterValues !== [];
$catalogPreserved = $catalogFilter !== 'all' ? ['kind' => $catalogFilter] : [];
if ($catalogSearchQuery !== '') {
    $catalogPreserved['q'] = $catalogSearchQuery;
}
foreach ($catalogFilterValues as $filterPropertyId => $filterValue) {
    $filterKey = ArticlePropertyRepository::catalogFilterQueryKey((int) $filterPropertyId);
    $filterText = trim((string) $filterValue);
    if ($filterText !== '') {
        $catalogPreserved[$filterKey] = $filterText;
    }
}
$catalogTableSort = CalendarArticleCatalogSorter::tableSort(
    $catalogBaseUrl,
    $catalogSort,
    $catalogSortDir,
    $catalogPreserved
);
$catalogSortQuerySuffix = static function (string $kindKey = '') use ($catalogTableSort, $catalogFilter): string {
    $kind = $kindKey !== '' ? $kindKey : $catalogFilter;
    $overrides = [];
    if ($kind !== 'all' && $kind !== '') {
        $overrides['kind'] = $kind;
    } else {
        $overrides['kind'] = null;
    }

    return $catalogTableSort->preserveUrl($overrides);
};
$catalogColumnSortUrl = static function (string $column) use ($catalogTableSort): string {
    return $catalogTableSort->columnUrl($column);
};
$catalogSortAria = static function (string $column) use ($catalogTableSort): ?string {
    return $catalogTableSort->ariaSort($column);
};
$suggestedKind = $catalogFilter === CalendarArticleCatalog::KIND_PRODUCT
    ? CalendarArticleCatalog::KIND_PRODUCT
    : CalendarArticleCatalog::KIND_SERVICE;
$suggestedNumber = CalendarArticleRepository::suggestArticleNumber($suggestedKind);
$areaNames = [];
foreach ($calendarAreas as $area) {
    $areaNames[(int) $area['id']] = (string) $area['name'];
}
$importFormats = implode(', ', CalendarArticleImportReader::supportedExtensions());
$supplierContactOptions = $supplierContactOptions ?? [];
$stockLocationOptions = StockStructureRepository::locationOptions();
$catalogView = $catalogView ?? 'catalog'; // catalog | purchase | ordered | ignored
$purchaseListOpen = $purchaseListOpen ?? [];
$purchaseListOrdered = $purchaseListOrdered ?? [];
$purchaseListIgnored = $purchaseListIgnored ?? [];
$purchaseOrderArticleOptions = $purchaseOrderArticleOptions ?? [];
$openOrderUrl = $openOrderUrl ?? '';
$articlePropertyGroups = is_array($articlePropertyGroups ?? null) ? $articlePropertyGroups : [];
if ($articlePropertyGroups === [] && class_exists('ArticlePropertyRepository') && ArticlePropertyRepository::tablesReady()) {
    $articlePropertyGroups = ArticlePropertyRepository::listGroups();
    foreach ($articlePropertyGroups as &$propertyGroup) {
        $propertyGroup['property_count'] = count(ArticlePropertyRepository::listProperties((int) ($propertyGroup['id'] ?? 0), false));
    }
    unset($propertyGroup);
}
$articlePropertyFormGroups = is_array($articlePropertyFormGroups ?? null) ? $articlePropertyFormGroups : [];
if ($articlePropertyFormGroups === [] && class_exists('ArticlePropertyRepository') && ArticlePropertyRepository::tablesReady()) {
    $articlePropertyFormGroups = ArticlePropertyRepository::activeFormGroups();
}
$jsonEmbedFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
$stockStructureJson = json_encode([
    'halls' => StockStructureRepository::allHalls(),
    'shelves' => StockStructureRepository::allShelves(),
    'places' => StockStructureRepository::placeOptions(),
], $jsonEmbedFlags);
$supplierOptionsJson = json_encode($supplierContactOptions, $jsonEmbedFlags);
$afaPresets = AfaCatalog::presets();
$fixedAssetRoleHint = ArticleFixedAssetHooks::roleHint();
$variantHint = ArticleVariantHooks::hint();
$packUnitHint = ArticleUnitConversion::hint();
$packSuggestionsByArticle = [];
if ($dbConnected && class_exists('ArticlePackSuggestion')) {
    $packSuggestionsByArticle = ArticlePackSuggestion::forArticleRows($calendarArticles);
}
$variantParentOptions = ArticleVariantHooks::parentOptions();
$variantParentOptionsJson = json_encode($variantParentOptions, $jsonEmbedFlags);
?>
<div class="dg-form">
  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= WarehouseUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= WarehouseUiText::e('Datenbankverbindung') ?></a> <?= WarehouseUiText::e('erforderlich.') ?>
    </div>
  <?php endif; ?>

  <p class="dg-lead">
    <?= WarehouseUiText::e('Artikel (Waren/Material) und Leistungen (buchbar im Kalender) mit Preis, Steuer und Dauer. Leistungen können einem') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('kalender-team')) ?>"><?= WarehouseUiText::e('Kalender-Bereich') ?></a> <?= WarehouseUiText::e('zugeordnet werden. Nummern kommen aus den') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('nummernkreise')) ?>"><?= WarehouseUiText::e('Nummernkreisen') ?></a> <?= WarehouseUiText::e('(Artikel / Leistung). Import:') ?> <?= View::escape($importFormats) ?>.
  </p>

  <nav class="dg-subtabs" aria-label="<?= WarehouseUiText::e('Artikel-Bereiche') ?>">
    <a
      href="<?= View::escape($catalogSortQuerySuffix()) ?>"
      class="dg-subtabs__link<?= $catalogView === 'catalog' ? ' is-active' : '' ?>"
      <?= $catalogView === 'catalog' ? 'aria-current="page"' : '' ?>
    ><?= WarehouseUiText::e('Katalog') ?></a>
    <a
      href="<?= View::escape($catalogBaseUrl . '&list=purchase') ?>"
      class="dg-subtabs__link<?= $catalogView === 'purchase' ? ' is-active' : '' ?>"
      <?= $catalogView === 'purchase' ? 'aria-current="page"' : '' ?>
    ><?= WarehouseUiText::e('Einkaufsliste') ?></a>
    <a
      href="<?= View::escape($catalogBaseUrl . '&list=ordered') ?>"
      class="dg-subtabs__link<?= $catalogView === 'ordered' ? ' is-active' : '' ?>"
      <?= $catalogView === 'ordered' ? 'aria-current="page"' : '' ?>
    ><?= WarehouseUiText::e('Nachbestellt') ?></a>
    <a
      href="<?= View::escape($catalogBaseUrl . '&list=ignored') ?>"
      class="dg-subtabs__link<?= $catalogView === 'ignored' ? ' is-active' : '' ?>"
      <?= $catalogView === 'ignored' ? 'aria-current="page"' : '' ?>
    ><?= WarehouseUiText::e('Ignoriert') ?></a>
  </nav>

  <?php $propertyGroupCount = count($articlePropertyGroups ?? []); ?>
  <details class="dg-collapsible-form" id="dg-article-property-groups">
    <summary class="dg-subsection-title dg-collapsible-form__summary">
      <?= WarehouseUiText::e('Eigenschaftsgruppen') ?><?= $propertyGroupCount > 0 ? ' (' . $propertyGroupCount . ')' : '' ?>
    </summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-muted"><?= WarehouseUiText::e('Hier legst du fest, welche Merkmal-Gruppen in der Artikelmaske sichtbar sind. Deaktivierte Gruppen bleiben gespeichert, erscheinen aber nicht beim Bearbeiten.') ?></p>
      <?php if ($propertyGroupCount === 0) : ?>
        <p class="dg-muted"><?= WarehouseUiText::e('Noch keine Merkmal-Gruppen vorhanden. Sobald Gruppen angelegt sind, kannst du sie hier aktivieren.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr>
                <th><?= WarehouseUiText::e('Gruppe') ?></th>
                <th><?= WarehouseUiText::e('Kurzname') ?></th>
                <th><?= WarehouseUiText::e('Merkmale') ?></th>
                <th><?= WarehouseUiText::e('Status') ?></th>
                <th class="dg-table__actions"><?= WarehouseUiText::e('Aktion') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($articlePropertyGroups as $group) : ?>
                <?php
                  $isActiveGroup = !empty($group['instance_active']);
                  $propertyCount = (int) ($group['property_count'] ?? 0);
                ?>
                <tr>
                  <td>
                    <strong><?= View::escape((string) ($group['label'] ?? '')) ?></strong>
                    <?php if (!empty($group['description'])) : ?>
                      <br><small class="dg-muted"><?= View::escape((string) $group['description']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td><code><?= View::escape((string) ($group['code'] ?? '')) ?></code></td>
                  <td><?= $propertyCount ?></td>
                  <td>
                    <span class="dg-badge <?= $isActiveGroup ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                      <?= $isActiveGroup ? WarehouseUiText::e('Aktiv') : WarehouseUiText::e('Inaktiv') ?>
                    </span>
                  </td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <form method="post" action="<?= View::escape($catalogBaseUrl) ?>" class="dg-inline-form">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="group_id" value="<?= (int) ($group['id'] ?? 0) ?>">
                        <input type="hidden" name="list_kind" value="<?= View::escape($catalogFilter) ?>">
                        <?php if ($isActiveGroup) : ?>
                          <button type="submit" name="article_property_group_deactivate" value="1" class="dg-button dg-button--small"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Deaktivieren') ?></button>
                        <?php else : ?>
                          <button type="submit" name="article_property_group_activate" value="1" class="dg-button dg-button--small dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Aktivieren') ?></button>
                        <?php endif; ?>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </details>

<?php if ($catalogView === 'purchase') : ?>
  <?php $purchaseOpenCount = count($purchaseListOpen); ?>
  <details class="dg-collapsible-form" open id="dg-article-purchase-list">
    <summary class="dg-subsection-title dg-collapsible-form__summary">
      <?= WarehouseUiText::e('Offene Einkaufsliste (') ?><?= $purchaseOpenCount ?>)
    </summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-lead"><?= WarehouseUiText::e('Artikel mit Nachbestellbedarf (Ziel: Mindestbestand + 1, sonst 1 Stück im Lager). Die Mindestmenge der Einkaufsquelle hebt den Vorschlag an, wenn sie größer als die Fehlmenge ist. Lieferzeit, Mindestmenge und Bestelleinheit stehen nur daneben. Fehlt die Quelle, bleibt die Menge beim Mindestbestand und diese Angaben heißen nicht erfasst. „Bestellen“ öffnet den Shop, wenn eine URL hinterlegt ist; sonst erscheint ein Hinweis mit Lieferant und Menge. Der Vorschlag bestellt nicht. Nachbestellte Mengen zählen unterwegs, bis „Erledigt“.') ?></p>
      <?php if ($openOrderUrl !== '') : ?>
        <script>
          (function () {
            var u = <?= json_encode($openOrderUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
            if (u) {
              window.open(u, '_blank', 'noopener');
            }
          })();
        </script>
      <?php endif; ?>
      <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=purchase') ?>" class="dg-inline-form dg-mb-4">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <button type="submit" name="purchase_list_rebuild" value="1" class="dg-button dg-button--small"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Liste aus Bestand aktualisieren') ?></button>
      </form>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= WarehouseUiText::e('Artikel') ?></th>
              <th><?= WarehouseUiText::e('Bestand / Verfügbar / Min') ?></th>
              <th><?= WarehouseUiText::e('Vorschlag') ?></th>
              <th><?= WarehouseUiText::e('Mindestmenge') ?></th>
              <th><?= WarehouseUiText::e('Lieferzeit') ?></th>
              <th><?= WarehouseUiText::e('Bestelleinheit') ?></th>
              <th><?= WarehouseUiText::e('Menge') ?></th>
              <th><?= WarehouseUiText::e('Grund') ?></th>
              <th><?= WarehouseUiText::e('Nachbestellen') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($purchaseListOpen === []) : ?>
              <tr><td colspan="10" class="dg-muted"><?= WarehouseUiText::e('Keine offenen Einträge.') ?></td></tr>
            <?php else : ?>
              <?php foreach ($purchaseListOpen as $pli) : ?>
                <?php
                  $ru = trim((string) ($pli['reorder_url'] ?? ''));
                  $hint = (string) ($pli['manual_order_hint'] ?? '');
                  $orderTitle = $ru !== ''
                    ? (WarehouseUiText::shown('Shop öffnen und als bestellt markieren') . (($pli['reorder_label'] ?? '') !== '' ? ': ' . $pli['reorder_label'] : ''))
                    : WarehouseUiText::message($hint);
                  $qtyDisplay = rtrim(rtrim(number_format((float) ($pli['suggested_qty'] ?? 0), 3, ',', '.'), '0'), ',');
                ?>
                <tr>
                  <td>
                    <?= View::escape((string) ($pli['article_number'] ?? '')) ?>
                    — <?= View::escape((string) ($pli['article_title'] ?? '')) ?>
                  </td>
                  <td>
                    <?= View::escape((string) ($pli['stock_label'] ?? '')) ?>
                    / <?= View::escape((string) ($pli['available_label'] ?? '')) ?>
                    / <?= View::escape((string) ($pli['min_label'] ?? '')) ?>
                  </td>
                  <td>
                    <?= View::escape((string) ($pli['suggested_label'] ?? '')) ?>
                    <?php if (trim((string) ($pli['order_qty_label'] ?? '')) !== '') : ?>
                      <br><small class="dg-muted"><?= View::escape((string) $pli['order_qty_label']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td><?= View::escape((string) ($pli['min_order_label'] ?? WarehouseUiText::shown('nicht erfasst'))) ?></td>
                  <td><?= View::escape((string) ($pli['lead_time_label'] ?? WarehouseUiText::shown('nicht erfasst'))) ?></td>
                  <td><?= View::escape((string) ($pli['order_unit_label'] ?? WarehouseUiText::shown('nicht erfasst'))) ?></td>
                  <td>
                    <?php $amazonCanOrder = AmazonBusinessOrderService::canOrderItem($pli); ?>
                    <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=ordered') ?>" class="dg-inline-form">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="list" value="ordered">
                      <input type="hidden" name="purchase_list_id" value="<?= (int) ($pli['id'] ?? 0) ?>">
                      <label class="dg-field dg-field--compact">
                        <span class="dg-visually-hidden"><?= WarehouseUiText::e('Bestellmenge') ?></span>
                        <input type="text" name="suggested_qty" inputmode="decimal" value="<?= View::escape($qtyDisplay) ?>" style="width:5.5rem" title="<?= View::escape($orderTitle) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
                      </label>
                      <?php
                      $helpFieldPage = 'artikel-leistungen';
                      $helpFieldTab = '';
                      $helpFieldName = 'suggested_qty';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <button type="submit" name="purchase_list_ordered" value="1" class="dg-button dg-button--small" title="<?= View::escape($orderTitle) ?>"<?= !$dbConnected ? ' disabled' : '' ?><?= $ru !== '' ? ' data-order-url="' . View::escape($ru) . '" onclick="var u=this.getAttribute(\'data-order-url\'); if(u){window.open(u,\'_blank\',\'noopener\');}"' : '' ?>><?= WarehouseUiText::e('Bestellen') ?></button>
                      <?php if ($amazonCanOrder) : ?>
                        <button type="submit" name="purchase_list_amazon_order" value="1" class="dg-button dg-button--small dg-button--secondary" title="<?= WarehouseUiText::e('Über Amazon Business Ordering API bestellen (ASIN der bevorzugten Einkaufsquelle)') ?>"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Bei Amazon Business bestellen') ?></button>
                      <?php endif; ?>
                    </form>
                  </td>
                  <td><?= View::escape((string) ($pli['reason_label'] ?? '')) ?></td>
                  <td>
                    <?php if ($ru !== '') : ?>
                      <a class="dg-button dg-button--small" href="<?= View::escape($ru) ?>" target="_blank" rel="noopener"><?= View::escape((string) ($pli['reorder_label'] !== '' ? $pli['reorder_label'] : 'Shop')) ?></a>
                    <?php else : ?>
                      <span class="dg-muted" title="<?= View::escape($hint) ?>">—</span>
                    <?php endif; ?>
                  </td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                      <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=purchase') ?>" class="dg-inline-form">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="purchase_list_id" value="<?= (int) ($pli['id'] ?? 0) ?>">
                        <button type="submit" name="purchase_list_ignore" value="1" class="dg-button dg-button--small"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Ignorieren') ?></button>
                      </form>
                      <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=purchase') ?>" class="dg-inline-form">
                        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                        <input type="hidden" name="list" value="purchase">
                        <input type="hidden" name="purchase_list_id" value="<?= (int) ($pli['id'] ?? 0) ?>">
                        <button type="submit" name="purchase_list_done" value="1" class="dg-button dg-button--small" title="<?= WarehouseUiText::e('Ware eingetroffen — aus Nachbestellt entfernen') ?>"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Erledigt') ?></button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </details>
<?php elseif ($catalogView === 'ordered') : ?>
  <?php $purchaseOrderedCount = count($purchaseListOrdered); ?>
  <p class="dg-lead"><?= WarehouseUiText::e('Bereits bestellt, Ware noch nicht eingetroffen — auch manuell erfassbar (z. B. Jahresvorrat / Sonderangebot), ohne dass der Artikel auf der Einkaufsliste stand. Zählt im Bestand als „Nachbestellt“, bis „Erledigt“.') ?></p>
  <?php if ($openOrderUrl !== '') : ?>
    <script>
      (function () {
        var u = <?= json_encode($openOrderUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
        if (u) {
          window.open(u, '_blank', 'noopener');
        }
      })();
    </script>
  <?php endif; ?>

  <details class="dg-collapsible-form" id="dg-article-manual-order">
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= WarehouseUiText::e('Nachbestellung manuell eintragen') ?></summary>
    <div class="dg-collapsible-form__body">
      <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=ordered') ?>" class="dg-form dg-form-grid dg-form-grid--compact">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="list" value="ordered">
        <label class="dg-field dg-field--wide">
          <span><?= WarehouseUiText::e('Artikel (mit Lagerführung)') ?></span>
          <select name="manual_order_article_id" required<?= !$dbConnected || $purchaseOrderArticleOptions === [] ? ' disabled' : '' ?>>
            <option value=""><?= WarehouseUiText::e('— bitte wählen —') ?></option>
            <?php foreach ($purchaseOrderArticleOptions as $opt) : ?>
              <option value="<?= (int) ($opt['id'] ?? 0) ?>"><?= View::escape((string) ($opt['label'] ?? '')) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php
        $helpFieldPage = 'artikel-leistungen';
        $helpFieldTab = '';
        $helpFieldName = 'manual_order_article_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field">
          <span><?= WarehouseUiText::e('Bestellmenge') ?></span>
          <input type="text" name="manual_order_qty" inputmode="decimal" required placeholder="<?= WarehouseUiText::e('z. B. 120') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'artikel-leistungen';
        $helpFieldTab = '';
        $helpFieldName = 'manual_order_qty';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <label class="dg-field dg-field--wide">
          <span><?= WarehouseUiText::e('Notiz (optional)') ?></span>
          <input type="text" name="manual_order_note" maxlength="500" placeholder="<?= WarehouseUiText::e('z. B. Jahresvorrat Sonderangebot') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
        </label>
        <?php
        $helpFieldPage = 'artikel-leistungen';
        $helpFieldTab = '';
        $helpFieldName = 'manual_order_note';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <div class="dg-field dg-field--actions">
          <button type="submit" name="purchase_list_manual_order" value="1" class="dg-button dg-button--primary"<?= !$dbConnected || $purchaseOrderArticleOptions === [] ? ' disabled' : '' ?>><?= WarehouseUiText::e('Als nachbestellt speichern') ?></button>
        </div>
      </form>
      <?php if ($purchaseOrderArticleOptions === []) : ?>
        <p class="dg-muted"><?= WarehouseUiText::e('Keine Artikel mit Lagerführung — zuerst unter Katalog anlegen und „Lager führen“ aktivieren.') ?></p>
      <?php endif; ?>
    </div>
  </details>

  <details class="dg-collapsible-form" open id="dg-article-ordered-list">
    <summary class="dg-subsection-title dg-collapsible-form__summary">
      <?= WarehouseUiText::e('Nachbestellt (') ?><?= $purchaseOrderedCount ?>)
    </summary>
    <div class="dg-collapsible-form__body">
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= WarehouseUiText::e('Artikel') ?></th>
              <th><?= WarehouseUiText::e('Bestand / Verfügbar / Min') ?></th>
              <th><?= WarehouseUiText::e('Nachbestellt') ?></th>
              <th><?= WarehouseUiText::e('Shop') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($purchaseListOrdered === []) : ?>
              <tr><td colspan="5" class="dg-muted"><?= WarehouseUiText::e('Keine nachbestellten Einträge.') ?></td></tr>
            <?php else : ?>
              <?php foreach ($purchaseListOrdered as $pli) : ?>
                <?php
                  $ru = trim((string) ($pli['reorder_url'] ?? ''));
                  $qtyDisplay = rtrim(rtrim(number_format((float) ($pli['suggested_qty'] ?? 0), 3, ',', '.'), '0'), ',');
                  $note = trim((string) ($pli['note'] ?? ''));
                  $extOrderId = trim((string) ($pli['external_order_id'] ?? ''));
                  $extOrderChannel = trim((string) ($pli['external_order_channel'] ?? ''));
                ?>
                <tr>
                  <td>
                    <?= View::escape((string) ($pli['article_number'] ?? '')) ?>
                    — <?= View::escape((string) ($pli['article_title'] ?? '')) ?>
                    <?php if ($note !== '') : ?>
                      <br><small class="dg-muted"><?= View::escape($note) ?></small>
                    <?php endif; ?>
                    <?php if ($extOrderId !== '') : ?>
                      <br><small class="dg-muted" title="<?= View::escape($extOrderChannel !== '' ? $extOrderChannel : WarehouseUiText::shown('externe Bestellreferenz')) ?>"><?= WarehouseUiText::e('Bestellnr.') ?><?= $extOrderChannel === PurchaseListRepository::CHANNEL_AMAZON_BUSINESS ? WarehouseUiText::e('Amazon Business') : View::escape('') ?>: <?= View::escape($extOrderId) ?></small>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?= View::escape((string) ($pli['stock_label'] ?? '')) ?>
                    / <?= View::escape((string) ($pli['available_label'] ?? '')) ?>
                    / <?= View::escape((string) ($pli['min_label'] ?? '')) ?>
                  </td>
                  <td>
                    <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=ordered') ?>" class="dg-inline-form">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="list" value="ordered">
                      <input type="hidden" name="purchase_list_id" value="<?= (int) ($pli['id'] ?? 0) ?>">
                      <label class="dg-field dg-field--compact">
                        <span class="dg-visually-hidden"><?= WarehouseUiText::e('Nachbestellte Menge') ?></span>
                        <input type="text" name="suggested_qty" inputmode="decimal" value="<?= View::escape($qtyDisplay) ?>" style="width:5.5rem"<?= !$dbConnected ? ' disabled' : '' ?>>
                        <span class="dg-muted"><?= View::escape((string) ($pli['unit'] ?? '')) ?></span>
                      </label>
                      <?php
                      $helpFieldPage = 'artikel-leistungen';
                      $helpFieldTab = '';
                      $helpFieldName = 'suggested_qty';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <button type="submit" name="purchase_list_qty" value="1" class="dg-button dg-button--small"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Speichern') ?></button>
                    </form>
                  </td>
                  <td>
                    <?php if ($ru !== '') : ?>
                      <a class="dg-button dg-button--small" href="<?= View::escape($ru) ?>" target="_blank" rel="noopener"><?= View::escape((string) ($pli['reorder_label'] !== '' ? $pli['reorder_label'] : 'Shop')) ?></a>
                    <?php else : ?>
                      <span class="dg-muted">—</span>
                    <?php endif; ?>
                  </td>
                  <td class="dg-table__actions">
                    <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=ordered') ?>" class="dg-inline-form">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="list" value="ordered">
                      <input type="hidden" name="purchase_list_id" value="<?= (int) ($pli['id'] ?? 0) ?>">
                      <button type="submit" name="purchase_list_done" value="1" class="dg-button dg-button--small" title="<?= WarehouseUiText::e('Ware eingetroffen') ?>"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Erledigt') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </details>
<?php elseif ($catalogView === 'ignored') : ?>
  <?php $purchaseIgnoredCount = count($purchaseListIgnored); ?>
  <details class="dg-collapsible-form" open id="dg-article-ignored-list">
    <summary class="dg-subsection-title dg-collapsible-form__summary">
      <?= WarehouseUiText::e('Ignoriert (') ?><?= $purchaseIgnoredCount ?>)
    </summary>
    <div class="dg-collapsible-form__body">
      <p class="dg-lead"><?= WarehouseUiText::e('Ignorierte Artikel erscheinen nicht wieder auf der Einkaufsliste, bis sie reaktiviert werden.') ?></p>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= WarehouseUiText::e('Artikel') ?></th>
              <th><?= WarehouseUiText::e('Bestand / Verfügbar / Min') ?></th>
              <th><?= WarehouseUiText::e('Grund') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($purchaseListIgnored === []) : ?>
              <tr><td colspan="4" class="dg-muted"><?= WarehouseUiText::e('Keine ignorierten Einträge.') ?></td></tr>
            <?php else : ?>
              <?php foreach ($purchaseListIgnored as $pli) : ?>
                <tr>
                  <td>
                    <?= View::escape((string) ($pli['article_number'] ?? '')) ?>
                    — <?= View::escape((string) ($pli['article_title'] ?? '')) ?>
                  </td>
                  <td>
                    <?= View::escape((string) ($pli['stock_label'] ?? '')) ?>
                    / <?= View::escape((string) ($pli['available_label'] ?? '')) ?>
                    / <?= View::escape((string) ($pli['min_label'] ?? '')) ?>
                  </td>
                  <td><?= View::escape((string) ($pli['reason_label'] ?? '')) ?></td>
                  <td class="dg-table__actions">
                    <form method="post" action="<?= View::escape($catalogBaseUrl . '&list=ignored') ?>" class="dg-inline-form">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="purchase_list_id" value="<?= (int) ($pli['id'] ?? 0) ?>">
                      <button type="submit" name="purchase_list_restore" value="1" class="dg-button dg-button--small"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Wieder aktivieren') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </details>
<?php else : ?>
  <?php $catalogArticleCount = $catalogSearchNeedsQuery ? $catalogSearchMatchCount : count($calendarArticles); ?>
  <?php
    $catalogSearchReset = $catalogBaseUrl;
    if ($catalogFilter !== 'all') {
        $catalogSearchReset .= '&kind=' . rawurlencode($catalogFilter);
    }
    if ($catalogSort !== '') {
        $catalogSearchReset .= '&sort=' . rawurlencode($catalogSort) . '&dir=' . rawurlencode($catalogSortDir);
    }
    foreach ($catalogFilterValues as $filterPropertyId => $filterValue) {
        $filterText = trim((string) $filterValue);
        if ($filterText !== '') {
            $catalogSearchReset .= '&' . rawurlencode(ArticlePropertyRepository::catalogFilterQueryKey((int) $filterPropertyId))
                . '=' . rawurlencode($filterText);
        }
    }
    $catalogFilterReset = $catalogBaseUrl;
    if ($catalogFilter !== 'all') {
        $catalogFilterReset .= '&kind=' . rawurlencode($catalogFilter);
    }
    if ($catalogSort !== '') {
        $catalogFilterReset .= '&sort=' . rawurlencode($catalogSort) . '&dir=' . rawurlencode($catalogSortDir);
    }
    if ($catalogSearchQuery !== '') {
        $catalogFilterReset .= '&q=' . rawurlencode($catalogSearchQuery);
    }
  ?>

  <details class="dg-collapsible-form" open id="dg-article-catalog-list">
    <summary class="dg-subsection-title dg-collapsible-form__summary">
      <?= WarehouseUiText::e('Katalog (') ?><?= $catalogArticleCount ?>)
    </summary>
    <div class="dg-collapsible-form__body">
      <form class="dg-search" method="get" action="/app">
        <input type="hidden" name="page" value="artikel-leistungen">
        <?php if ($catalogFilter !== 'all') : ?>
          <input type="hidden" name="kind" value="<?= View::escape($catalogFilter) ?>">
        <?php endif; ?>
        <?php if ($catalogSort !== '') : ?>
          <input type="hidden" name="sort" value="<?= View::escape($catalogSort) ?>">
          <input type="hidden" name="dir" value="<?= View::escape($catalogSortDir) ?>">
        <?php endif; ?>
        <label class="dg-search__label" for="dg-article-catalog-search"><?= WarehouseUiText::e('Merkmal suchen') ?></label>
        <input
          class="dg-search__input"
          type="search"
          id="dg-article-catalog-search"
          name="q"
          value="<?= View::escape($catalogSearchQuery) ?>"
          placeholder="<?= WarehouseUiText::e('Nummer, Bezeichnung, GTIN oder Merkmal') ?>"
        >
        <?php
        $helpFieldPage = 'artikel-leistungen';
        $helpFieldTab = '';
        $helpFieldName = 'q';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <?php foreach ($catalogFilterValues as $filterPropertyId => $filterValue) : ?>
          <?php $filterText = trim((string) $filterValue); ?>
          <?php if ($filterText !== '') : ?>
            <input type="hidden" name="<?= View::escape(ArticlePropertyRepository::catalogFilterQueryKey((int) $filterPropertyId)) ?>" value="<?= View::escape($filterText) ?>">
          <?php endif; ?>
        <?php endforeach; ?>
        <button class="dg-button dg-button--primary" type="submit"><?= WarehouseUiText::e('Suchen') ?></button>
        <?php if ($catalogSearchQuery !== '') : ?>
          <a class="dg-button" href="<?= View::escape($catalogSearchReset) ?>"><?= WarehouseUiText::e('Zurücksetzen') ?></a>
        <?php endif; ?>
      </form>
      <?php if ($catalogFilterFields !== []) : ?>
        <form class="dg-form dg-mb-4" method="get" action="/app">
          <input type="hidden" name="page" value="artikel-leistungen">
          <?php if ($catalogFilter !== 'all') : ?>
            <input type="hidden" name="kind" value="<?= View::escape($catalogFilter) ?>">
          <?php endif; ?>
          <?php if ($catalogSort !== '') : ?>
            <input type="hidden" name="sort" value="<?= View::escape($catalogSort) ?>">
            <input type="hidden" name="dir" value="<?= View::escape($catalogSortDir) ?>">
          <?php endif; ?>
          <?php if ($catalogSearchQuery !== '') : ?>
            <input type="hidden" name="q" value="<?= View::escape($catalogSearchQuery) ?>">
          <?php endif; ?>
          <div class="dg-form-grid dg-form-grid--compact">
            <?php foreach ($catalogFilterFields as $filterField) : ?>
              <?php
                $filterPid = (int) ($filterField['id'] ?? 0);
                if ($filterPid < 1) {
                    continue;
                }
                $filterType = (string) ($filterField['data_type'] ?? 'text');
                $filterLabel = (string) ($filterField['label'] ?? WarehouseUiText::shown('Merkmal'));
                $filterUnit = trim((string) ($filterField['unit'] ?? ''));
                if ($filterUnit !== '') {
                    $filterLabel .= ' (' . $filterUnit . ')';
                }
                $filterName = ArticlePropertyRepository::catalogFilterQueryKey($filterPid);
                $filterCurrent = trim((string) ($catalogFilterValues[$filterPid] ?? ''));
                $filterAllowed = is_array($filterField['allowed_values'] ?? null) ? $filterField['allowed_values'] : [];
              ?>
              <label class="dg-field">
                <span><?= View::escape($filterLabel) ?></span>
                <?php if ($filterType === 'boolean') : ?>
                  <select name="<?= View::escape($filterName) ?>">
                    <option value=""><?= WarehouseUiText::e('— alle —') ?></option>
                    <option value="1"<?= $filterCurrent === '1' ? ' selected' : '' ?>><?= WarehouseUiText::e('Ja') ?></option>
                    <option value="0"<?= $filterCurrent === '0' ? ' selected' : '' ?>><?= WarehouseUiText::e('Nein') ?></option>
                  </select>
                <?php elseif (($filterType === 'select' || $filterType === 'multi_select') && $filterAllowed !== []) : ?>
                  <select name="<?= View::escape($filterName) ?>">
                    <option value=""><?= WarehouseUiText::e('— alle —') ?></option>
                    <?php foreach ($filterAllowed as $filterOption) : ?>
                      <?php $filterOptionText = (string) $filterOption; ?>
                      <option value="<?= View::escape($filterOptionText) ?>"<?= $filterCurrent === $filterOptionText ? ' selected' : '' ?>><?= View::escape($filterOptionText) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php elseif ($filterType === 'date') : ?>
                  <input type="date" name="<?= View::escape($filterName) ?>" value="<?= View::escape($filterCurrent) ?>">
                <?php elseif ($filterType === 'integer') : ?>
                  <input type="number" step="1" name="<?= View::escape($filterName) ?>" value="<?= View::escape($filterCurrent) ?>">
                <?php elseif ($filterType === 'decimal') : ?>
                  <input type="text" inputmode="decimal" name="<?= View::escape($filterName) ?>" value="<?= View::escape($filterCurrent) ?>">
                <?php else : ?>
                  <input type="text" name="<?= View::escape($filterName) ?>" value="<?= View::escape($filterCurrent) ?>">
                <?php endif; ?>
              </label>
              <?php
              $helpFieldPage = 'artikel-leistungen';
              $helpFieldTab = '';
              $helpFieldName = 'pf[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            <?php endforeach; ?>
          </div>
          <div class="dg-form-actions">
            <button class="dg-button dg-button--primary" type="submit"><?= WarehouseUiText::e('Merkmal filtern') ?></button>
            <?php if ($catalogFiltersActive) : ?>
              <a class="dg-button" href="<?= View::escape($catalogFilterReset) ?>"><?= WarehouseUiText::e('Filter zurücksetzen') ?></a>
            <?php endif; ?>
          </div>
        </form>
      <?php endif; ?>
      <?php if ($catalogSearchNeedsQuery) : ?>
        <p class="dg-flash dg-flash--warning"><?= View::escape(WarehouseUiText::message(ArticlePropertyRepository::catalogSearchLimitMessage($catalogSearchMatchCount, $catalogSearchQuery))) ?></p>
      <?php endif; ?>
      <nav class="dg-subtabs" aria-label="<?= WarehouseUiText::e('Katalogfilter') ?>">
        <?php foreach (['all' => 'Alle', 'service' => 'Leistungen', 'product' => 'Artikel'] as $kindKey => $kindLabel) : ?>
          <a
            href="<?= View::escape($catalogSortQuerySuffix($kindKey)) ?>"
            class="dg-subtabs__link<?= $catalogFilter === $kindKey ? ' is-active' : '' ?>"
            <?= $catalogFilter === $kindKey ? 'aria-current="page"' : '' ?>
          ><?= View::escape(WarehouseUiText::shown($kindLabel)) ?></a>
        <?php endforeach; ?>
      </nav>

      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <?php
                $catalogSortHeaders = [
                    'kind' => 'Art',
                    'number' => 'Nr.',
                    'title' => 'Bezeichnung',
                    'unit' => 'Einheit',
                    'tax' => 'Steuer',
                    '' => 'Preis (brutto)',
                    'duration' => 'Dauer',
                    'stock' => 'Bestand',
                    'position' => 'Positionscode',
                    'area' => 'Bereich',
                    'online' => 'Online',
                ];
              ?>
              <?php foreach ($catalogSortHeaders as $sortKey => $sortLabel) : ?>
                <?php if ($sortKey === '') : ?>
                  <th><?= View::escape(WarehouseUiText::shown($sortLabel)) ?></th>
                <?php else : ?>
                  <?php $ariaSort = $catalogSortAria($sortKey); ?>
                  <th<?= $ariaSort !== null ? ' aria-sort="' . View::escape($ariaSort) . '"' : '' ?>>
                    <a
                      class="dg-table__sort<?= $ariaSort !== null ? ' is-active' : '' ?>"
                      href="<?= View::escape($catalogColumnSortUrl($sortKey)) ?>"
                      title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"
                    ><?= View::escape(WarehouseUiText::shown($sortLabel)) ?></a>
                  </th>
                <?php endif; ?>
              <?php endforeach; ?>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($calendarArticles === []) : ?>
              <tr><td colspan="12" class="dg-muted"><?php
                if ($catalogSearchNeedsQuery) {
                    echo View::escape(WarehouseUiText::message(ArticlePropertyRepository::catalogSearchLimitMessage($catalogSearchMatchCount, $catalogSearchQuery)));
                } elseif ($catalogSearchQuery !== '' || $catalogFiltersActive) {
                    echo WarehouseUiText::e('Keine Treffer.');
                } else {
                    echo WarehouseUiText::e('Noch keine Einträge angelegt.');
                }
              ?></td></tr>
            <?php else : ?>
              <?php foreach ($calendarArticles as $article) : ?>
                <tr>
                  <td><?= View::escape((string) ($article['kind_label'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($article['article_number'] ?? '')) ?></td>
                  <td><?= View::escape((string) $article['title']) ?></td>
                  <td><?= View::escape((string) ($article['unit'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($article['tax_label'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($article['price_label'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($article['duration_label'] ?? '')) ?></td>
                  <td><?php
                    $showFixed = !empty($article['is_fixed_asset']);
                    $showStock = !empty($article['track_stock']);
                  ?>
                  <?php if ($showFixed) : ?>
                    <span class="dg-badge"><?= WarehouseUiText::e('Anlage') ?></span><?php if ($showStock) : ?><br><?php endif; ?>
                  <?php endif; ?>
                  <?php if ($showStock) : ?>
                    <?= View::escape((string) ($article['stock_label'] ?? '')) ?>
                    <?php if ((float) ($article['reserved_qty'] ?? 0) > 0 || (float) ($article['in_transit_qty'] ?? 0) > 0 || (float) ($article['on_order_qty'] ?? 0) > 0) : ?>
                      <br><small class="dg-muted"><?= WarehouseUiText::e('Res.') ?> <?= View::escape((string) ($article['reserved_label'] ?? '0')) ?>
                      <?= WarehouseUiText::e('· Auslief.') ?> <?= View::escape((string) ($article['in_transit_label'] ?? '0')) ?>
                      <?= WarehouseUiText::e('· Nachbest.') ?> <?= View::escape((string) ($article['on_order_label'] ?? '0')) ?>
                      <?= WarehouseUiText::e('· Verf.') ?> <?= View::escape((string) ($article['available_label'] ?? '')) ?></small>
                    <?php endif; ?>
                    <?php if (!empty($article['is_low_stock'])) : ?> <span class="dg-badge dg-badge--warning"><?= WarehouseUiText::e('Min.') ?></span><?php endif; ?>
                    <?php
                      $reorderUrl = trim((string) ($article['reorder_url'] ?? ''));
                      $reorderLabel = trim((string) ($article['reorder_label'] ?? ''));
                      $hasSource = !empty($article['has_purchase_source']);
                      $onOrderQty = (float) ($article['on_order_qty'] ?? 0);
                      $isLowStock = !empty($article['is_low_stock']);
                    ?>
                    <?php if ($onOrderQty > 0.0005) : ?>
                      <br><a class="dg-button dg-button--small dg-button--secondary" href="<?= View::escape($catalogBaseUrl . '&list=ordered') ?>" title="<?= WarehouseUiText::e('Unterwegs — Menge unter Nachbestellt anpassen') ?>"><?= WarehouseUiText::e('Nachbestellt') ?></a>
                    <?php elseif ($isLowStock && $reorderUrl !== '') : ?>
                      <br><a class="dg-button dg-button--small" href="<?= View::escape($reorderUrl) ?>" target="_blank" rel="noopener" title="<?= View::escape($reorderLabel !== '' ? $reorderLabel : 'Shop') ?>"><?= WarehouseUiText::e('Nachbestellen') ?></a>
                    <?php elseif ($isLowStock && $hasSource) : ?>
                      <br><small class="dg-muted" title="<?= WarehouseUiText::e('Shop-URL optional — Chef recherchiert und bestellt manuell') ?>"><?= WarehouseUiText::e('Nachbestellen') ?><?= $reorderLabel !== '' ? ': ' . View::escape($reorderLabel) : '' ?></small>
                    <?php elseif ($isLowStock) : ?>
                      <br><small class="dg-muted"><?= WarehouseUiText::e('Nachbestellen (manuell)') ?></small>
                    <?php endif; ?>
                  <?php elseif (!$showFixed) : ?>—<?php endif; ?></td>
                  <td><?= !empty($article['stock_position_code']) ? View::escape((string) $article['stock_position_code']) : '—' ?></td>
                  <td><?= View::escape($areaNames[(int) ($article['area_id'] ?? 0)] ?? '—') ?></td>
                  <td><?= CalendarArticleRepository::isPriceListOnline($article) ? 'Ja' : 'Nein' ?></td>
                  <td class="dg-table__actions">
                    <div class="dg-table__actions-group">
                    <button
                      type="button"
                      class="dg-button dg-button--small dg-cal-edit-article"
                      data-article-id="<?= (int) $article['id'] ?>"
                      data-article="<?= View::escape(json_encode([
                          'id' => (int) $article['id'],
                          'article_number' => (string) ($article['article_number'] ?? ''),
                          'catalog_kind' => (string) ($article['catalog_kind'] ?? CalendarArticleCatalog::KIND_SERVICE),
                          'gtin' => (string) ($article['gtin'] ?? ''),
                          'title' => (string) $article['title'],
                          'description' => (string) ($article['description'] ?? ''),
                          'note' => (string) ($article['note'] ?? ''),
                          'warranty_kind' => (string) ($article['warranty_kind'] ?? ArticleWarranty::KIND_NONE),
                          'warranty_months' => (int) ($article['warranty_months'] ?? 0),
                          'warranty_text' => (string) ($article['warranty_text'] ?? ''),
                          'unit' => (string) ($article['unit'] ?? 'Stück'),
                          'tax_type' => (string) ($article['tax_type'] ?? 'ust19'),
                          'price_gross' => (float) ($article['price_gross'] ?? 0),
                          'work_minutes' => (int) $article['work_minutes'],
                          'area_id' => (int) $article['area_id'],
                          'sort_order' => (int) $article['sort_order'],
                          'is_active' => (int) $article['is_active'],
                          'price_list_online' => CalendarArticleRepository::isPriceListOnline($article) ? 1 : 0,
                          'track_stock' => (int) ($article['track_stock'] ?? 0),
                          'track_lot' => !empty($article['track_lot']) ? 1 : 0,
                          'track_serial' => !empty($article['track_serial']) ? 1 : 0,
                          'track_expiry' => !empty($article['track_expiry']) ? 1 : 0,
                          'class_system' => (string) ($article['class_system'] ?? ''),
                          'class_code' => (string) ($article['class_code'] ?? ''),
                          'class_label' => (string) ($article['class_label'] ?? ''),
                          'hs_code' => (string) ($article['hs_code'] ?? ''),
                          'origin_country' => (string) ($article['origin_country'] ?? ''),
                          'manufacturer_sku' => (string) ($article['manufacturer_sku'] ?? ''),
                          'stock_lots' => $article['stock_lots'] ?? [],
                          'is_fixed_asset' => !empty($article['is_fixed_asset']) ? 1 : 0,
                          'fixed_asset_afa_preset' => (string) ($article['fixed_asset_afa_preset'] ?? ''),
                          'fixed_asset_useful_life_years' => $article['fixed_asset_useful_life_years'] ?? null,
                          'variant_parent_id' => $article['variant_parent_id'] ?? null,
                          'variant_label' => (string) ($article['variant_label'] ?? ''),
                          'pack_units' => $article['pack_units'] ?? [],
                          'pack_suggestion' => $packSuggestionsByArticle[(int) $article['id']] ?? ArticlePackSuggestion::empty((string) ($article['unit'] ?? 'Stück')),
                          'min_stock' => (float) ($article['min_stock'] ?? 0),
                          'stock_location_id' => (int) ($article['stock_location_id'] ?? 0),
                          'stock_hall_id' => (int) ($article['stock_hall_id'] ?? 0),
                          'stock_shelf_id' => (int) ($article['stock_shelf_id'] ?? 0),
                          'stock_place_id' => (int) ($article['stock_place_id'] ?? 0),
                          'stock_place_mode' => (string) ($article['stock_place_mode'] ?? 'flexible'),
                          'stock_ort' => (string) ($article['stock_ort'] ?? ''),
                          'stock_halle' => (string) ($article['stock_halle'] ?? ''),
                          'stock_regal' => (string) ($article['stock_regal'] ?? ''),
                          'stock_platz' => (string) ($article['stock_platz'] ?? ''),
                          'purchase_sources' => $article['purchase_sources'] ?? [],
                          'property_values' => $article['property_values'] ?? [],
                          'reorder_url' => (string) ($article['reorder_url'] ?? ''),
                      ], JSON_THROW_ON_ERROR)) ?>"
                    ><?= WarehouseUiText::e('Bearbeiten') ?></button>
                    <form method="post" action="<?= View::escape($catalogBaseUrl) ?>" class="dg-inline-form">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="list_kind" value="<?= View::escape($catalogFilter) ?>">
                      <input type="hidden" name="article_id" value="<?= (int) $article['id'] ?>">
                      <button type="submit" name="articles_delete" value="1" class="dg-button dg-button--danger dg-button--small"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Löschen') ?></button>
                    </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </details>

  <details class="dg-collapsible-form" id="dg-article-form-panel">
    <summary class="dg-subsection-title dg-collapsible-form__summary" id="dg-article-form-title"><?= WarehouseUiText::e('Neu anlegen') ?></summary>
    <div class="dg-collapsible-form__body">
  <form class="dg-form" method="post" action="<?= View::escape($catalogBaseUrl) ?>" id="dg-calendar-article-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="list_kind" value="<?= View::escape($catalogFilter) ?>">
    <input type="hidden" name="article_id" id="dg_article_id" value="">

    <div class="dg-form-grid">
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Art *') ?></span>
        <select name="catalog_kind" id="dg_article_catalog_kind" required<?= !$dbConnected ? ' disabled' : '' ?>>
          <?php foreach ($catalogKinds as $kindKey => $kindLabel) : ?>
            <option value="<?= View::escape($kindKey) ?>"<?= $kindKey === $suggestedKind ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::shown($kindLabel)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'catalog_kind';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Artikelnummer *') ?></span>
        <input type="text" name="article_number" id="dg_article_number" value="<?= View::escape($suggestedNumber) ?>" required<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'article_number';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('EAN / Strichcode (GTIN)') ?></span>
        <input type="text" name="gtin" id="dg_article_gtin" inputmode="numeric"<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'gtin';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Bezeichnung *') ?></span>
        <input type="text" name="title" id="dg_article_title" required<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Einheit *') ?></span>
        <select name="unit" id="dg_article_unit" required<?= !$dbConnected ? ' disabled' : '' ?>>
          <?php foreach ($units as $unit) : ?>
            <option value="<?= View::escape($unit) ?>"<?= $unit === 'Stück' ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::shown($unit)) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint"><?= WarehouseUiText::e('Liste unter') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('einheiten')) ?>"><?= WarehouseUiText::e('Einstellungen → Einheiten') ?></a>.</small>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'unit';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Steuer *') ?></span>
        <select name="tax_type" id="dg_article_tax_type" required<?= !$dbConnected ? ' disabled' : '' ?>>
          <?php foreach ($taxTypes as $key => $label) : ?>
            <option value="<?= View::escape($key) ?>"<?= $key === 'ust19' ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::shown($label)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'tax_type';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Preis (brutto) *') ?></span>
        <input type="text" name="price_gross" id="dg_article_price" inputmode="decimal" placeholder="0,00" required<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'price_gross';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span id="dg_article_work_label"><?= WarehouseUiText::e('Arbeitszeit') ?><?= $suggestedKind === CalendarArticleCatalog::KIND_SERVICE ? ' *' : '' ?></span>
        <select name="work_minutes" id="dg_article_work_minutes"<?= $suggestedKind === CalendarArticleCatalog::KIND_SERVICE ? ' required' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <option value="0"<?= $suggestedKind === CalendarArticleCatalog::KIND_PRODUCT ? ' selected' : '' ?>><?= WarehouseUiText::e('— keine —') ?></option>
          <?php foreach ($presets as $minutes) : ?>
            <option value="<?= (int) $minutes ?>"<?= $suggestedKind === CalendarArticleCatalog::KIND_SERVICE && $minutes === 30 ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::message(CalendarArticleRepository::formatDuration($minutes))) ?></option>
          <?php endforeach; ?>
          <option value="__custom__"><?= WarehouseUiText::e('— Eigene Dauer —') ?></option>
        </select>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'work_minutes';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field" id="dg_article_custom_minutes_wrap" hidden>
        <span><?= WarehouseUiText::e('Eigene Dauer (Minuten)') ?></span>
        <input type="number" name="custom_work_minutes" id="dg_article_custom_minutes" min="1" max="1440" step="1"<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'custom_work_minutes';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span id="dg_article_area_label"><?= WarehouseUiText::e('Bereich') ?><?= $staffMode && $suggestedKind === CalendarArticleCatalog::KIND_SERVICE ? ' *' : '' ?></span>
        <select name="area_id" id="dg_article_area"<?= $staffMode && $suggestedKind === CalendarArticleCatalog::KIND_SERVICE ? ' required' : '' ?><?= $staffMode ? ' data-staff-required="1"' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>>
          <option value="0"><?= WarehouseUiText::e('— Kein Bereich —') ?></option>
          <?php foreach ($calendarAreas as $area) : ?>
            <?php if (empty($area['is_active'])) { continue; } ?>
            <option value="<?= (int) $area['id'] ?>"><?= View::escape((string) $area['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'area_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Reihenfolge') ?></span>
        <input type="number" name="sort_order" id="dg_article_sort" min="0" value="0"<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'sort_order';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Beschreibung') ?></span>
        <textarea name="description" id="dg_article_description" rows="2"<?= !$dbConnected ? ' disabled' : '' ?>></textarea>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'description';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Interne Notiz') ?></span>
        <textarea name="note" id="dg_article_note" rows="2"<?= !$dbConnected ? ' disabled' : '' ?>></textarea>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'note';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Garantie / Gewährleistung') ?></span>
        <select name="warranty_kind" id="dg_article_warranty_kind"<?= !$dbConnected ? ' disabled' : '' ?>>
          <?php foreach (ArticleWarranty::kindOptions() as $wKey => $wLabel) : ?>
            <option value="<?= View::escape($wKey) ?>"<?= $wKey === ArticleWarranty::KIND_NONE ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::shown($wLabel)) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint"><?= View::escape(WarehouseUiText::shown(ArticleWarranty::hint())) ?></small>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'warranty_kind';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Dauer (Monate)') ?></span>
        <input type="number" name="warranty_months" id="dg_article_warranty_months" min="0" max="1200" value="0"<?= !$dbConnected ? ' disabled' : '' ?>>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'warranty_months';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--wide">
        <span><?= WarehouseUiText::e('Garantie-/Gewährleistungsbeschreibung') ?></span>
        <textarea name="warranty_text" id="dg_article_warranty_text" rows="2" placeholder="<?= WarehouseUiText::e('Was und wie lange gilt — für Reklamation sofort sichtbar') ?>"<?= !$dbConnected ? ' disabled' : '' ?>></textarea>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'warranty_text';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--wide" id="dg_article_kennung_fields">
        <fieldset class="dg-fieldset">
          <legend><?= WarehouseUiText::e('Klassifikation') ?></legend>
          <p class="dg-field-hint"><?= WarehouseUiText::e('Optional. Stammdaten, keine Zollanmeldung. Ersetzt weder GTIN noch Lieferantennummer.') ?></p>
          <div class="dg-form-grid">
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Klassifikationssystem') ?></span>
              <select name="class_system" id="dg_article_class_system"<?= !$dbConnected ? ' disabled' : '' ?>>
                <option value=""><?= WarehouseUiText::e('— keine —') ?></option>
                <option value="gpc"><?= WarehouseUiText::e('GS1 GPC') ?></option>
                <option value="unspsc"><?= WarehouseUiText::e('UNSPSC') ?></option>
                <option value="etim"><?= WarehouseUiText::e('ETIM') ?></option>
                <option value="eclass"><?= WarehouseUiText::e('eCl@ss') ?></option>
                <option value="schema"><?= WarehouseUiText::e('Schema.org') ?></option>
                <option value="eigen"><?= WarehouseUiText::e('Eigene Klassifikation') ?></option>
              </select>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'class_system';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Klassifikationscode') ?></span>
              <input type="text" name="class_code" id="dg_article_class_code" maxlength="64"<?= !$dbConnected ? ' disabled' : '' ?>>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'class_code';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--wide">
              <span><?= WarehouseUiText::e('Klassifikationsbezeichnung') ?></span>
              <input type="text" name="class_label" id="dg_article_class_label" maxlength="191"<?= !$dbConnected ? ' disabled' : '' ?>>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'class_label';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Zolltarifnummer') ?></span>
              <input type="text" name="hs_code" id="dg_article_hs_code" maxlength="16"<?= !$dbConnected ? ' disabled' : '' ?>>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'hs_code';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Ursprungsland') ?></span>
              <input type="text" name="origin_country" id="dg_article_origin_country" maxlength="2" placeholder="<?= WarehouseUiText::e('z. B. DE') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              <small class="dg-field-hint"><?= WarehouseUiText::e('Zwei Buchstaben, leer erlaubt.') ?></small>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'origin_country';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Herstellernummer') ?></span>
              <input type="text" name="manufacturer_sku" id="dg_article_manufacturer_sku" maxlength="64"<?= !$dbConnected ? ' disabled' : '' ?>>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'manufacturer_sku';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </fieldset>
      </div>
      <label class="dg-field dg-field--checkbox">
        <span><input type="checkbox" name="is_active" id="dg_article_active" value="1" checked<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Eintrag ist aktiv') ?></span>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'is_active';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field dg-field--checkbox">
        <span><input type="checkbox" name="price_list_online" id="dg_article_price_list_online" value="1" checked<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Preisliste Online') ?></span>
        <small class="dg-field-hint"><?= WarehouseUiText::e('Wenn nicht gesetzt, erscheint der Eintrag nicht in der Preisliste auf der Website.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'artikel-leistungen';
      $helpFieldTab = '';
      $helpFieldName = 'price_list_online';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--wide" id="dg_article_stock_fields" hidden>
        <fieldset class="dg-fieldset">
          <legend><?= WarehouseUiText::e('Lager (nur Artikel)') ?></legend>
          <label class="dg-field dg-field--checkbox">
            <span><input type="checkbox" name="track_stock" id="dg_article_track_stock" value="1"<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Lager führen') ?></span>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'track_stock';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field" id="dg_article_initial_stock_wrap">
            <span><?= WarehouseUiText::e('Anfangsbestand (nur neu)') ?></span>
            <input type="text" name="initial_stock" id="dg_article_initial_stock" inputmode="decimal" placeholder="0"<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'initial_stock';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Mindestbestand') ?></span>
            <input type="text" name="min_stock" id="dg_article_min_stock" inputmode="decimal" placeholder="0"<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'min_stock';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <p class="dg-field-hint dg-field--wide" id="dg_article_stock_availability" hidden>
            <?= WarehouseUiText::e('Bestand / Reserviert / In Auslieferung / Nachbestellt / Verfügbar erscheinen nach dem Speichern in der Liste. Angebot & AB reservieren ab Status') ?> <strong><?= WarehouseUiText::e('Versendet') ?></strong> <?= WarehouseUiText::e('oder') ?> <strong><?= WarehouseUiText::e('Angenommen') ?></strong> <?= WarehouseUiText::e('(ohne Bestand abzubuchen). „Bestellen“ auf der Einkaufsliste markiert Nachbestellt (unterwegs), bis die Ware mit „Erledigt“ bzw. Wareneingang ankommt.') ?>
          </p>
          <p class="dg-field-hint dg-field--wide"><?= WarehouseUiText::e('Stammdaten unter') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('lager-struktur')) ?>"><?= WarehouseUiText::e('Einstellungen → Lagerstruktur') ?></a>.</p>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Lagerort') ?></span>
            <select name="stock_location_id" id="dg_article_stock_location"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— optional —') ?></option>
              <?php foreach ($stockLocationOptions as $opt) : ?>
                <option value="<?= (int) $opt['id'] ?>"><?= View::escape($opt['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'stock_location_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Halle') ?></span>
            <select name="stock_hall_id" id="dg_article_stock_hall"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— optional —') ?></option>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'stock_hall_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Regal / Stellplätze') ?></span>
            <select name="stock_shelf_id" id="dg_article_stock_shelf"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— optional —') ?></option>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'stock_shelf_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Platz') ?></span>
            <select name="stock_place_id" id="dg_article_stock_place"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— optional —') ?></option>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'stock_place_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Platz-Modus') ?></span>
            <select name="stock_place_mode" id="dg_article_stock_place_mode"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value="flexible"><?= WarehouseUiText::e('flexibel (Platz bei Einnahme)') ?></option>
              <option value="fixed"><?= WarehouseUiText::e('fest (Ein-/Ausgang nur hier)') ?></option>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'stock_place_mode';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <p class="dg-field dg-field--wide dg-field-hint" id="dg_article_stock_position_preview" hidden>
            <?= WarehouseUiText::e('Positionscode:') ?> <strong id="dg_article_stock_position_code">—</strong>
          </p>
          <p class="dg-field-hint"><?= WarehouseUiText::e('Positionscode = Ort-Halle-Regal-Platz. Feste Plätze erfordern einen konkreten Stellplatz. Bestandsänderungen aus Belegen unter') ?> <a href="/app?page=lager"><?= WarehouseUiText::e('Lager') ?></a>.</p>
          <div id="dg_article_lot_flags" class="dg-field dg-field--wide">
            <label class="dg-field dg-field--checkbox">
              <span><input type="checkbox" name="track_lot" id="dg_article_track_lot" value="1"<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Charge führen') ?></span>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'track_lot';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--checkbox">
              <span><input type="checkbox" name="track_serial" id="dg_article_track_serial" value="1"<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Seriennummer führen') ?></span>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'track_serial';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--checkbox">
              <span><input type="checkbox" name="track_expiry" id="dg_article_track_expiry" value="1"<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Mindesthaltbarkeit (MHD) beachten') ?></span>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'track_expiry';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <p class="dg-field-hint dg-field--wide"><?= View::escape(StockLotService::flagsHint()) ?></p>
          </div>
          <div id="dg_article_stock_lots_wrap" class="dg-field dg-field--wide" hidden>
            <p class="dg-field-hint"><?= WarehouseUiText::e('Vorhandene Chargen / Serien (nur Anzeige — buchen unter Lager):') ?></p>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact" id="dg_article_stock_lots_table">
                <thead>
                  <tr>
                    <th><?= WarehouseUiText::e('Art') ?></th>
                    <th><?= WarehouseUiText::e('Nummer') ?></th>
                    <th><?= WarehouseUiText::e('MHD') ?></th>
                    <th><?= WarehouseUiText::e('Bestand') ?></th>
                  </tr>
                </thead>
                <tbody id="dg_article_stock_lots_body">
                  <tr><td colspan="4" class="dg-muted"><?= WarehouseUiText::e('Keine Einträge.') ?></td></tr>
                </tbody>
              </table>
            </div>
          </div>
          <script type="application/json" id="dg-stock-structure-data"><?= $stockStructureJson ?></script>
        </fieldset>
      </div>

      <div class="dg-field dg-field--wide" id="dg_article_fixed_asset_fields" hidden>
        <fieldset class="dg-fieldset">
          <legend><?= WarehouseUiText::e('Anlagevermögen') ?></legend>
          <label class="dg-field dg-field--checkbox">
            <span><input type="checkbox" name="is_fixed_asset" id="dg_article_is_fixed_asset" value="1"<?= !$dbConnected ? ' disabled' : '' ?>> <?= WarehouseUiText::e('Als Anlagevermögen führen') ?></span>
            <small class="dg-field-hint"><?= View::escape($fixedAssetRoleHint) ?></small>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'is_fixed_asset';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('AfA-Typ (Vorschlag)') ?></span>
            <select name="fixed_asset_afa_preset" id="dg_article_afa_preset"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— optional —') ?></option>
              <?php foreach ($afaPresets as $preset) : ?>
                <option
                  value="<?= View::escape((string) ($preset['id'] ?? '')) ?>"
                  data-useful-life="<?= (int) ($preset['useful_life_years'] ?? 0) ?>"
                ><?= View::escape((string) ($preset['label'] ?? '')) ?> (<?= (int) ($preset['useful_life_years'] ?? 0) ?> <?= WarehouseUiText::e('J.)') ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'fixed_asset_afa_preset';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Nutzungsdauer (Jahre)') ?></span>
            <input type="number" name="fixed_asset_useful_life_years" id="dg_article_useful_life" min="1" max="100" placeholder="<?= WarehouseUiText::e('optional') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
            <small class="dg-field-hint"><?= WarehouseUiText::e('Leer = Vorschlag aus AfA-Typ. Noch keine Abschreibungsbuchung — nur Stammdaten für späteres Anlagenbuch.') ?></small>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'fixed_asset_useful_life_years';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </fieldset>
      </div>

      <div class="dg-field dg-field--wide" id="dg_article_variant_fields" hidden>
        <fieldset class="dg-fieldset">
          <legend><?= WarehouseUiText::e('Variante') ?></legend>
          <p class="dg-field-hint"><?= View::escape($variantHint) ?></p>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Eltern-Artikel') ?></span>
            <select name="variant_parent_id" id="dg_article_variant_parent"<?= !$dbConnected ? ' disabled' : '' ?>>
              <option value=""><?= WarehouseUiText::e('— kein Eltern-Artikel —') ?></option>
              <?php foreach ($variantParentOptions as $parentOpt) : ?>
                <option value="<?= (int) ($parentOpt['id'] ?? 0) ?>"><?= View::escape((string) ($parentOpt['label'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'variant_parent_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Varianten-Bezeichnung') ?></span>
            <input type="text" name="variant_label" id="dg_article_variant_label" maxlength="80" placeholder="<?= WarehouseUiText::e('z. B. Größe M / blau') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'variant_label';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <script type="application/json" id="dg-variant-parent-options"><?= $variantParentOptionsJson ?></script>
        </fieldset>
      </div>

      <div class="dg-field dg-field--wide" id="dg_article_pack_unit_fields" hidden>
        <fieldset class="dg-fieldset">
          <legend><?= WarehouseUiText::e('Verpackungskette / Verkaufseinheiten') ?></legend>
          <input type="hidden" name="pack_units_present" value="1">
          <p class="dg-field-hint"><?= View::escape($packUnitHint) ?></p>
          <div id="dg-pack-units-list" class="dg-pack-units"></div>
          <div class="dg-btn-row dg-mt-2">
            <button type="button" class="dg-button dg-button--small" id="dg-pack-unit-add"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('+ Einheit') ?></button>
          </div>
          <div class="dg-mt-3" id="dg_article_pack_suggestion">
            <p class="dg-field-hint"><?= WarehouseUiText::e('Vorschlag aus der gespeicherten Verpackungskette. Er legt keine Einheit an und bucht keinen Bestand.') ?></p>
            <p class="dg-muted" id="dg-pack-suggestion-empty"><?= WarehouseUiText::e('Nur die Lagereinheit ist da.') ?></p>
            <p class="dg-field-hint" id="dg-pack-suggestion-shipping" hidden></p>
            <div class="dg-table-wrap" id="dg-pack-suggestion-table-wrap" hidden>
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th><?= WarehouseUiText::e('Pack-Einheit') ?></th>
                    <th><?= WarehouseUiText::e('Anzahl') ?></th>
                    <th><?= WarehouseUiText::e('Kette') ?></th>
                    <th><?= WarehouseUiText::e('Gewicht') ?></th>
                    <th><?= WarehouseUiText::e('Maße') ?></th>
                  </tr>
                </thead>
                <tbody id="dg-pack-suggestion-body"></tbody>
              </table>
            </div>
          </div>
        </fieldset>
      </div>

      <div class="dg-field dg-field--wide" id="dg_article_purchase_fields" hidden>
        <fieldset class="dg-fieldset">
          <legend><?= WarehouseUiText::e('Einkaufsquellen (Lieferant / Shop)') ?></legend>
          <p class="dg-field-hint"><?= WarehouseUiText::e('Mehrere Quellen möglich. Unter') ?> <strong><?= WarehouseUiText::e('Firma / Lieferant') ?></strong> <?= WarehouseUiText::e('erscheinen Kontakte mit Anrede „Firma“ bzw. Firmennamen (CRM-Rolle ist meist „Kunde“). Shop-URL ist optional — Chef kann recherchieren und manuell bestellen. Bei Amazon Business die ASIN unter Lieferanten-Artikelnr. eintragen (bevorzugte Quelle). Mindestmenge, Lieferzeit und Bestelleinheit sind optional. Leer bleibt leer. Die Einkaufsliste beginnt beim Mindestbestand. Die Mindestmenge der Quelle hebt den Vorschlag an, wenn sie größer ist. Die Lieferzeit wird nur angezeigt.') ?></p>
          <div id="dg-purchase-sources-list" class="dg-purchase-sources"></div>
          <button type="button" class="dg-button dg-button--small" id="dg-purchase-source-add"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('+ Einkaufsquelle') ?></button>
          <script type="application/json" id="dg-supplier-options"><?= $supplierOptionsJson ?></script>
        </fieldset>
      </div>

      <div class="dg-field dg-field--wide" id="dg_article_property_fields">
        <input type="hidden" name="property_values_present" value="1">
        <?php if ($articlePropertyFormGroups === []) : ?>
          <p class="dg-muted" id="dg-article-property-empty"><?= WarehouseUiText::e('Keine aktiven Merkmal-Gruppen. Aktiviere oben eine Gruppe, damit die Felder hier erscheinen.') ?></p>
        <?php else : ?>
          <p class="dg-field-hint dg-mb-3" id="dg-article-property-hint"><?= WarehouseUiText::e('Felder mit * müssen ausgefüllt werden.') ?></p>
          <?php foreach ($articlePropertyFormGroups as $formGroup) : ?>
            <fieldset class="dg-fieldset dg-mb-4" data-property-group="<?= (int) ($formGroup['id'] ?? 0) ?>">
              <legend><?= View::escape((string) ($formGroup['label'] ?? 'Merkmale')) ?></legend>
              <div class="dg-form-grid">
                <?php foreach (($formGroup['properties'] ?? []) as $prop) : ?>
                  <?php
                    $propId = (int) ($prop['id'] ?? 0);
                    $propType = (string) ($prop['data_type'] ?? 'text');
                    $propLabel = (string) ($prop['label'] ?? '');
                    $propUnit = trim((string) ($prop['unit'] ?? ''));
                    $propRequired = !empty($prop['is_required']);
                    $fieldLabel = $propLabel . ($propUnit !== '' ? ' (' . $propUnit . ')' : '');
                    if ($propRequired) {
                        $fieldLabel .= ' *';
                    }
                    $fieldName = 'property_values[' . $propId . ']';
                    $allowed = is_array($prop['allowed_values'] ?? null) ? $prop['allowed_values'] : [];
                    $requiredAttr = $propRequired && $dbConnected ? ' required' : '';
                    $minAttr = ($prop['min_value'] ?? null) !== null ? ' min="' . View::escape((string) $prop['min_value']) . '"' : '';
                    $maxAttr = ($prop['max_value'] ?? null) !== null ? ' max="' . View::escape((string) $prop['max_value']) . '"' : '';
                  ?>
                  <?php if ($propType === 'boolean') : ?>
                    <label class="dg-field dg-field--checkbox">
                      <span>
                        <input
                          type="checkbox"
                          name="<?= View::escape($fieldName) ?>"
                          value="1"
                          data-property-id="<?= $propId ?>"
                          data-property-type="boolean"
                          <?= $propRequired ? ' data-property-required="1"' : '' ?>
                          <?= !$dbConnected ? ' disabled' : '' ?>
                        >
                        <?= View::escape($fieldLabel) ?>
                      </span>
                    </label>
                  <?php elseif ($propType === 'multi_select') : ?>
                    <fieldset class="dg-field dg-field--wide"<?= $propRequired ? ' data-property-required="1"' : '' ?>>
                      <legend><?= View::escape($fieldLabel) ?></legend>
                      <div class="dg-form-section">
                        <?php foreach ($allowed as $option) : ?>
                          <label class="dg-field dg-field--checkbox">
                            <span>
                              <input
                                type="checkbox"
                                name="<?= View::escape($fieldName) ?>[]"
                                value="<?= View::escape((string) $option) ?>"
                                data-property-id="<?= $propId ?>"
                                data-property-type="multi_select"
                                <?= !$dbConnected ? ' disabled' : '' ?>
                              >
                              <?= View::escape((string) $option) ?>
                            </span>
                          </label>
                        <?php endforeach; ?>
                      </div>
                    </fieldset>
                  <?php elseif ($propType === 'select') : ?>
                    <label class="dg-field">
                      <span><?= View::escape($fieldLabel) ?></span>
                      <select
                        name="<?= View::escape($fieldName) ?>"
                        data-property-id="<?= $propId ?>"
                        data-property-type="select"
                        <?= $requiredAttr ?>
                        <?= !$dbConnected ? ' disabled' : '' ?>
                      >
                        <option value=""><?= WarehouseUiText::e('— bitte wählen —') ?></option>
                        <?php foreach ($allowed as $option) : ?>
                          <option value="<?= View::escape((string) $option) ?>"><?= View::escape((string) $option) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </label>
                  <?php elseif ($propType === 'date') : ?>
                    <label class="dg-field">
                      <span><?= View::escape($fieldLabel) ?></span>
                      <input
                        type="date"
                        name="<?= View::escape($fieldName) ?>"
                        data-property-id="<?= $propId ?>"
                        data-property-type="date"
                        <?= $requiredAttr ?>
                        <?= !$dbConnected ? ' disabled' : '' ?>
                      >
                    </label>
                  <?php elseif ($propType === 'integer') : ?>
                    <label class="dg-field">
                      <span><?= View::escape($fieldLabel) ?></span>
                      <input
                        type="number"
                        step="1"
                        name="<?= View::escape($fieldName) ?>"
                        data-property-id="<?= $propId ?>"
                        data-property-type="integer"
                        <?= $requiredAttr ?>
                        <?= $minAttr ?>
                        <?= $maxAttr ?>
                        <?= !$dbConnected ? ' disabled' : '' ?>
                      >
                    </label>
                  <?php elseif ($propType === 'decimal') : ?>
                    <label class="dg-field">
                      <span><?= View::escape($fieldLabel) ?></span>
                      <input
                        type="text"
                        inputmode="decimal"
                        name="<?= View::escape($fieldName) ?>"
                        data-property-id="<?= $propId ?>"
                        data-property-type="decimal"
                        <?= $requiredAttr ?>
                        <?= !$dbConnected ? ' disabled' : '' ?>
                      >
                    </label>
                  <?php else : ?>
                    <label class="dg-field<?= in_array($propType, ['text'], true) ? ' dg-field--wide' : '' ?>">
                      <span><?= View::escape($fieldLabel) ?></span>
                      <input
                        type="text"
                        name="<?= View::escape($fieldName) ?>"
                        data-property-id="<?= $propId ?>"
                        data-property-type="text"
                        <?= $requiredAttr ?>
                        <?= !$dbConnected ? ' disabled' : '' ?>
                      >
                    </label>
                  <?php endif; ?>
                  <?php
                  $helpFieldPage = 'artikel-leistungen';
                  $helpFieldTab = '';
                  $helpFieldName = $propType === 'multi_select' ? 'property_values[][]' : 'property_values[]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                <?php endforeach; ?>
              </div>
            </fieldset>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <div class="dg-form-actions">
      <button type="submit" name="articles_save" value="1" class="dg-button dg-button--primary" id="dg-article-submit"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Speichern') ?></button>
      <button type="button" class="dg-button" id="dg-article-cancel" hidden><?= WarehouseUiText::e('Abbrechen') ?></button>
    </div>
  </form>
    </div>
  </details>

  <details class="dg-collapsible-form" id="dg-article-import-panel">
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= WarehouseUiText::e('Import aus Datei') ?></summary>
    <div class="dg-collapsible-form__body">
      <form class="dg-form" method="post" action="<?= View::escape($catalogBaseUrl) ?>" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="list_kind" value="<?= View::escape($catalogFilter) ?>">
        <p class="dg-field-hint">
          <?= WarehouseUiText::e('Leistungskatalog importieren:') ?> <?= View::escape($importFormats) ?><?= WarehouseUiText::e('. Spalten werden flexibel erkannt (Artikelnummer, Bezeichnung, Einheit, Steuerart, VK brutto/netto, optional Arbeitszeit). Mit Artikelnummer: Aktualisierung bestehender Einträge. Ohne Nummer: Vergabe aus dem Nummernkreis (Artikel/Leistung). Bei PDF muss der Text tabellarisch lesbar sein — sonst bitte Excel oder CSV exportieren.') ?>
          <a href="/api/calendar-articles-template.csv"><?= WarehouseUiText::e('CSV-Vorlage') ?></a> ·
          <a href="/api/calendar-articles-template.json"><?= WarehouseUiText::e('JSON-Vorlage') ?></a>
        </p>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Datei *') ?></span>
            <input type="file" name="import_file" accept=".csv,.txt,.xlsx,.xls,.xml,.json,.pdf,text/csv,application/json,application/xml,text/xml,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'import_file';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <?php if ($staffMode && $calendarAreas !== []) : ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Standard-Bereich (optional)') ?></span>
              <select name="import_area_id"<?= !$dbConnected ? ' disabled' : '' ?>>
                <option value="0"><?= WarehouseUiText::e('— Kein Bereich —') ?></option>
                <?php foreach ($calendarAreas as $area) : ?>
                  <?php if (empty($area['is_active'])) { continue; } ?>
                  <option value="<?= (int) $area['id'] ?>"><?= View::escape((string) $area['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <small class="dg-field-hint"><?= WarehouseUiText::e('Wird gesetzt, wenn in der Datei kein Bereich enthalten ist.') ?></small>
            </label>
            <?php
            $helpFieldPage = 'artikel-leistungen';
            $helpFieldTab = '';
            $helpFieldName = 'import_area_id';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          <?php endif; ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" name="articles_import" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Import starten') ?></button>
        </div>
      </form>
    </div>
  </details>

  <?php
    $standardImportPreview = ($dbConnected && class_exists('ArticleStandardImportService'))
        ? ArticleStandardImportService::latestPreview()
        : null;
  ?>
  <details class="dg-collapsible-form" id="dg-article-standard-import"<?= $standardImportPreview !== null ? ' open' : '' ?>>
    <summary class="dg-subsection-title dg-collapsible-form__summary"><?= WarehouseUiText::e('Klassifikation einlesen') ?></summary>
    <div class="dg-collapsible-form__body">
      <form class="dg-form" method="post" action="<?= View::escape($catalogBaseUrl) ?>" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="list_kind" value="<?= View::escape($catalogFilter) ?>">
        <p class="dg-field-hint">
          <?= WarehouseUiText::e('CSV oder JSON mit Artikelnummer oder GTIN, Klassifikation und Merkmalen. Das Einlesen schreibt nur die Prüfliste. Übernahme erst nach Bestätigung. ETIM und eCl@ss nur aus einer eigenen Datei.') ?>
        </p>
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Datei *') ?></span>
            <input type="file" name="standard_import_file" accept=".csv,.json,text/csv,application/json" required<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'standard_import_file';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" name="articles_standard_import" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Datei einlesen') ?></button>
        </div>
      </form>
      <?php if (is_array($standardImportPreview)) : ?>
        <?php
          $previewImport = is_array($standardImportPreview['import'] ?? null) ? $standardImportPreview['import'] : [];
          $previewRows = is_array($standardImportPreview['rows'] ?? null) ? $standardImportPreview['rows'] : [];
        ?>
        <p class="dg-field-hint">
          <?= WarehouseUiText::e('Prüfliste zu') ?> <?= View::escape((string) ($previewImport['file_name'] ?? '')) ?><?= WarehouseUiText::e('. Alt und neu stehen nebeneinander. Ohne Bestätigung ändert sich kein Artikel. Ein Konflikt bleibt offen, bis Übernehmen oder Behalten gewählt ist.') ?>
        </p>
        <form class="dg-form" method="post" action="<?= View::escape($catalogBaseUrl) ?>">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="list_kind" value="<?= View::escape($catalogFilter) ?>">
          <input type="hidden" name="standard_import_id" value="<?= (int) ($previewImport['id'] ?? 0) ?>">
          <div class="dg-table-wrap">
            <table class="dg-table dg-table--compact">
              <thead>
                <tr>
                  <th><?= WarehouseUiText::e('Übernahme') ?></th>
                  <th><?= WarehouseUiText::e('Zuordnung') ?></th>
                  <th><?= WarehouseUiText::e('Feld') ?></th>
                  <th><?= WarehouseUiText::e('Bisher') ?></th>
                  <th><?= WarehouseUiText::e('Datei') ?></th>
                  <th><?= WarehouseUiText::e('Stand') ?></th>
                </tr>
              </thead>
              <tbody>
                <?php if ($previewRows === []) : ?>
                  <tr>
                    <td class="dg-table__empty" colspan="6"><?= WarehouseUiText::e('Keine Zeilen in der Prüfliste.') ?></td>
                  </tr>
                <?php else : ?>
                  <?php foreach ($previewRows as $previewRow) : ?>
                    <?php
                      $previewRowId = (int) ($previewRow['id'] ?? 0);
                      $previewStatus = (string) ($previewRow['row_status'] ?? '');
                      $previewField = (string) ($previewRow['field_key'] ?? '');
                      $previewGroup = trim((string) ($previewRow['group_code'] ?? ''));
                      if ($previewGroup !== '' && $previewField !== '') {
                          $previewField = $previewGroup . ' · ' . $previewField;
                      }
                      $previewReason = trim((string) ($previewRow['reject_reason'] ?? ''));
                    ?>
                    <tr>
                      <td>
                        <?php if ($previewStatus === 'new') : ?>
                          <label class="dg-field dg-field--checkbox">
                            <span class="dg-checkbox">
                              <input type="checkbox" name="standard_import_apply[]" value="<?= $previewRowId ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
                              <span><?= WarehouseUiText::e('Übernehmen') ?></span>
                            </span>
                          </label>
                          <?php
                          $helpFieldPage = 'artikel-leistungen';
                          $helpFieldTab = '';
                          $helpFieldName = 'standard_import_apply[]';
                          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                          require DG_ROOT . '/views/partials/help-field.php';
                          ?>
                        <?php elseif ($previewStatus === 'conflict') : ?>
                          <label class="dg-field">
                            <span><?= WarehouseUiText::e('Wahl') ?></span>
                            <select name="standard_import_conflict[<?= $previewRowId ?>]"<?= !$dbConnected ? ' disabled' : '' ?>>
                              <option value=""><?= WarehouseUiText::e('Offen') ?></option>
                              <option value="apply"><?= WarehouseUiText::e('Übernehmen') ?></option>
                              <option value="keep"><?= WarehouseUiText::e('Behalten') ?></option>
                            </select>
                          </label>
                          <?php
                          $helpFieldPage = 'artikel-leistungen';
                          $helpFieldTab = '';
                          $helpFieldName = 'standard_import_conflict[]';
                          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                          require DG_ROOT . '/views/partials/help-field.php';
                          ?>
                        <?php else : ?>
                          —
                        <?php endif; ?>
                      </td>
                      <td><?= View::escape((string) ($previewRow['match_key'] ?? '')) ?></td>
                      <td><?= View::escape($previewField !== '' ? $previewField : '—') ?></td>
                      <td><?= View::escape((string) ($previewRow['old_value'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($previewRow['new_value'] ?? '')) ?></td>
                      <td>
                        <?= View::escape(ArticleStandardImportService::statusLabel($previewStatus)) ?>
                        <?php if ($previewReason !== '') : ?>
                          <span class="dg-field-hint"><?= View::escape($previewReason) ?></span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
          <label class="dg-field dg-field--checkbox">
            <span class="dg-checkbox">
              <input type="checkbox" name="standard_import_confirm" value="1"<?= !$dbConnected ? ' disabled' : '' ?>>
              <span><?= WarehouseUiText::e('Übernahme bestätigen') ?></span>
            </span>
          </label>
          <?php
          $helpFieldPage = 'artikel-leistungen';
          $helpFieldTab = '';
          $helpFieldName = 'standard_import_confirm';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <div class="dg-form-actions dg-form-actions--split">
            <button type="submit" name="articles_standard_apply" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Markierte Zeilen übernehmen') ?></button>
            <button type="submit" name="articles_standard_close" value="1" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Lauf abschließen') ?></button>
            <button type="submit" name="articles_standard_discard" value="1" class="dg-button dg-button--danger"<?= !$dbConnected ? ' disabled' : '' ?>><?= WarehouseUiText::e('Lauf verwerfen') ?></button>
          </div>
        </form>
      <?php endif; ?>
    </div>
  </details>
<?php endif; ?>
</div>
