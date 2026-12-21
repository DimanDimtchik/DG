<?php
/**
 * @var list<array<string, mixed>> $recipeList
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$recipePaged = is_array($recipePaged ?? null) ? $recipePaged : null;
if ($recipePaged !== null && isset($recipePaged['items'])) {
    $recipes = $recipePaged['items'];
    $recipeTotal = (int) ($recipePaged['total'] ?? count($recipes));
    $recipePageNum = (int) ($recipePaged['page'] ?? 1);
    $recipeTotalPages = (int) ($recipePaged['total_pages'] ?? 1);
    $recipePerPageKey = (string) ($recipePaged['per_page_key'] ?? ListPagination::DEFAULT);
} else {
    $recipes = $recipeList ?? [];
    $recipeTotal = count($recipes);
    $recipePageNum = 1;
    $recipeTotalPages = 1;
    $recipePerPageKey = ListPagination::DEFAULT;
}
$statusLabels = RecipeRepository::statusOptions();
$recipeSort = TableSort::normalizeColumn($recipeSort ?? '', array_keys(RecipeRepository::LIST_SORT_COLUMNS));
$recipeSortDir = TableSort::normalizeDir($recipeSortDir ?? 'asc');
$recipeTableSort = new TableSort(
    array_keys(RecipeRepository::LIST_SORT_COLUMNS),
    '/app?page=rezeptur',
    $recipeSort,
    $recipeSortDir,
    array_filter([
        'per_page' => $recipePerPageKey !== ListPagination::DEFAULT ? $recipePerPageKey : null,
    ], static fn ($v) => $v !== null && $v !== '')
);
$recipeExtra = $recipeTableSort->queryParams();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WarehouseUiText::e('Rezeptur') ?></h1>
      <p class="dg-lead"><?= WarehouseUiText::e('Stücklisten und Fertigungszeit — Vorkalkulation folgt in späteren Phasen.') ?></p>
    </div>
    <div class="dg-toolbar">
      <?php if ($canEdit && $dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=rezeptur-form&amp;action=new"><?= WarehouseUiText::e('Neues Rezept') ?></a>
        <a class="dg-button" href="/app?page=rezeptur-maschinen"><?= WarehouseUiText::e('Maschinen & Stundensatz') ?></a>
        <a class="dg-button" href="/app?page=rezeptur-fliesslinien"><?= WarehouseUiText::e('Fließlinien') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= WarehouseUiText::e('Datenbank nicht verbunden. Rezeptur benötigt') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= WarehouseUiText::e('Einstellungen → Datenbank') ?></a>.
    </div>
  <?php endif; ?>

  <?php
    View::partial('partials/list-per-page', [
        'total' => $recipeTotal,
        'perPageKey' => $recipePerPageKey,
        'listPage' => 'rezeptur',
        'extraQuery' => $recipeExtra,
    ]);
  ?>
  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <?php foreach (['title' => 'Titel', 'status' => 'Status', 'qty' => 'Zielmenge', 'time' => 'Zeit (Min.)'] as $rk => $rl) :
              $aria = $recipeTableSort->ariaSort($rk);
          ?>
          <th<?= $aria !== null ? ' aria-sort="' . View::escape($aria) . '"' : '' ?>>
            <a class="dg-table__sort<?= $aria !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($recipeTableSort->columnUrl($rk, ['paged' => null])) ?>"
               title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"><?= View::escape(WarehouseUiText::shown($rl)) ?></a>
          </th>
          <?php endforeach; ?>
          <th><?= WarehouseUiText::e('Stückliste') ?></th>
          <th><?= WarehouseUiText::e('Routing') ?></th>
          <?php $ariaVer = $recipeTableSort->ariaSort('version'); ?>
          <th<?= $ariaVer !== null ? ' aria-sort="' . View::escape($ariaVer) . '"' : '' ?>>
            <a class="dg-table__sort<?= $ariaVer !== null ? ' is-active' : '' ?>"
               href="<?= View::escape($recipeTableSort->columnUrl('version', ['paged' => null])) ?>"
               title="<?= WarehouseUiText::e('Sortierung umschalten') ?>"><?= WarehouseUiText::e('Version') ?></a>
          </th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php if ($recipes === []) : ?>
          <tr>
            <td colspan="8" class="dg-table__empty"><?= WarehouseUiText::e('Noch keine Rezepte. Legen Sie ein Rezept mit Materialien und Fertigungszeit an.') ?></td>
          </tr>
        <?php else : ?>
          <?php foreach ($recipes as $row) : ?>
            <?php
              $rid = (int) ($row['id'] ?? 0);
              $status = (string) ($row['status'] ?? 'draft');
            ?>
            <tr>
              <td><strong><?= View::escape((string) ($row['title'] ?? '')) ?></strong></td>
              <td>
                <span class="dg-badge <?= $status === 'active' ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                  <?= View::escape(WarehouseUiText::shown($statusLabels[$status] ?? $status)) ?>
                </span>
              </td>
              <td><?= View::escape((string) ($row['target_qty'] ?? '')) ?></td>
              <td><?= View::escape((string) ($row['labor_minutes'] ?? '')) ?></td>
              <td><?= (int) ($row['bom_count'] ?? 0) ?></td>
              <td><?= (int) ($row['routing_count'] ?? 0) ?></td>
              <td>v<?= (int) ($row['version'] ?? 1) ?></td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="/app?page=rezeptur-form&amp;action=edit&amp;id=<?= $rid ?>"><?= $canEdit ? WarehouseUiText::e('Bearbeiten') : WarehouseUiText::e('Anzeigen') ?></a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php
    View::partial('partials/list-pagination-nav', [
        'total' => $recipeTotal,
        'page' => $recipePageNum,
        'totalPages' => $recipeTotalPages,
        'perPageKey' => $recipePerPageKey,
        'listPage' => 'rezeptur',
        'extraQuery' => $recipeExtra,
    ]);
  ?>
</div>
