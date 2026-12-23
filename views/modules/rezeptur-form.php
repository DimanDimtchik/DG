<?php
/**
 * @var array<string, mixed> $recipeForm
 * @var int|null $recipeId
 * @var list<array{id: int, title: string}> $recipeArticleOptions
 * @var list<array{id: int, name: string}> $recipeWorkCenterOptions
 * @var array<string, mixed>|null $recipeCalc
 * @var list<array<string, mixed>> $recipeSnapshots
 * @var array<int, array<string, mixed>> $recipeActuals
 * @var list<array<string, mixed>> $recipeAuxiliaryMaterials
 * @var string|null $formError
 * @var bool $canEdit
 * @var array{type: string, message: string}|null $flash
 */
$isEdit = ($recipeId ?? 0) > 0;
$readOnly = !($canEdit ?? false);
$form = $recipeForm ?? RecipeRepository::emptyForm();
$bom = is_array($form['bom'] ?? null) ? $form['bom'] : [RecipeRepository::emptyBomLine()];
$routing = is_array($form['routing'] ?? null) ? $form['routing'] : [RecipeRepository::emptyRoutingLine()];
$statusOptions = RecipeRepository::statusOptions();
$articles = $recipeArticleOptions ?? [];
$workCenters = $recipeWorkCenterOptions ?? [];
$calc = is_array($recipeCalc ?? null) ? $recipeCalc : null;
$snapshots = $recipeSnapshots ?? [];
$actualsMap = $recipeActuals ?? [];
$auxiliaryMaterials = $recipeAuxiliaryMaterials ?? [];
$auxiliaryRoleLabels = [
    'packaging' => 'Verpackung',
    'additive' => 'Zusatzstoff',
    'consumable' => 'Hilfs-/Verbrauchsmaterial',
    'other' => 'Sonstiges',
];
$plannedPreview = ($calc !== null)
    ? RecipeActualRepository::plannedFromRecipe($form, $routing, $calc)
    : null;
?>
<div class="dg-wrap">
  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=rezeptur',
        'label' => WarehouseUiText::shown('Zurück zur Rezeptur'),
    ]);
  ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= $isEdit ? WarehouseUiText::e('Rezept bearbeiten') : WarehouseUiText::e('Neues Rezept') ?></h1>
      <p class="dg-lead"><?= WarehouseUiText::e('Stückliste, Arbeitsplan, Vorkalkulation und Soll/Ist-Protokoll — Snapshot beim Speichern und beim Produktionslauf.') ?></p>
    </div>
    <div class="dg-toolbar">
      <a class="dg-button" href="/app?page=rezeptur-maschinen"><?= WarehouseUiText::e('Maschinen') ?></a>
    </div>
  </header>

  <?php View::render('partials/flash', compact('flash')); ?>
  <?php if (!empty($formError)) : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape(WarehouseUiText::message($formError)) ?></div>
  <?php endif; ?>

  <div style="display:grid;gap:20px;grid-template-columns:minmax(0,1.5fr) minmax(260px,0.9fr);align-items:start;">
  <form method="post" action="/app?page=rezeptur-form" class="dg-form" id="dg-recipe-form">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <?php if ($isEdit) : ?>
      <input type="hidden" name="id" value="<?= (int) $recipeId ?>">
    <?php endif; ?>

    <fieldset class="dg-fieldset" <?= $readOnly ? 'disabled' : '' ?>>
      <legend><?= WarehouseUiText::e('Stammdaten') ?></legend>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Titel') ?></span>
        <input name="title" required maxlength="191" value="<?= View::escape((string) ($form['title'] ?? '')) ?>">
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'title';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Zielmenge') ?></span>
        <input name="target_qty" inputmode="decimal" value="<?= View::escape((string) ($form['target_qty'] ?? '1')) ?>">
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'target_qty';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Zusatzzeit ohne Maschine (Min.)') ?></span>
        <input name="labor_minutes" inputmode="decimal" value="<?= View::escape((string) ($form['labor_minutes'] ?? '0')) ?>">
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'labor_minutes';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Wunsch-Marge (%)') ?></span>
        <input name="margin_pct" inputmode="decimal" value="<?= View::escape((string) ($form['margin_pct'] ?? '0')) ?>">
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'margin_pct';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Status') ?></span>
        <select name="status">
          <?php foreach ($statusOptions as $value => $label) : ?>
            <option value="<?= View::escape($value) ?>"<?= (($form['status'] ?? '') === $value) ? ' selected' : '' ?>><?= View::escape(WarehouseUiText::shown($label)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'status';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Version') ?></span>
        <input name="version" type="number" min="1" step="1" value="<?= (int) ($form['version'] ?? 1) ?>">
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'version';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <label class="dg-field">
        <span><?= WarehouseUiText::e('Notizen') ?></span>
        <textarea name="notes" rows="3" maxlength="1000"><?= View::escape((string) ($form['notes'] ?? '')) ?></textarea>
      </label>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'notes';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </fieldset>

    <fieldset class="dg-fieldset" <?= $readOnly ? 'disabled' : '' ?>>
      <legend><?= WarehouseUiText::e('Stückliste (BOM)') ?></legend>
      <p class="dg-field-hint"><?= WarehouseUiText::e('EK: Preferred-Einkaufspreis des Artikels, oder manueller EK/Einheit.') ?></p>
      <div class="dg-table-wrap">
        <table class="dg-table" id="dg-recipe-bom">
          <thead>
            <tr>
              <th><?= WarehouseUiText::e('Material') ?></th>
              <th><?= WarehouseUiText::e('Artikel') ?></th>
              <th><?= WarehouseUiText::e('Menge') ?></th>
              <th><?= WarehouseUiText::e('Verschnitt %') ?></th>
              <th><?= WarehouseUiText::e('Einheit') ?></th>
              <th><?= WarehouseUiText::e('EK/Einh. (opt.)') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bom as $i => $line) : ?>
              <tr class="dg-recipe-bom-row">
                <td><input name="bom[<?= (int) $i ?>][material_label]" value="<?= View::escape((string) ($line['material_label'] ?? '')) ?>" placeholder="<?= WarehouseUiText::e('Grundstoff') ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'bom[][material_label]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td>
                  <select name="bom[<?= (int) $i ?>][article_id]">
                    <option value="0"><?= WarehouseUiText::e('— keiner —') ?></option>
                    <?php foreach ($articles as $art) : ?>
                      <option value="<?= (int) $art['id'] ?>"<?= ((int) ($line['article_id'] ?? 0) === (int) $art['id']) ? ' selected' : '' ?>><?= View::escape((string) $art['title']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php
                  $helpFieldPage = 'rezeptur-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'bom[][article_id]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </td>
                <td><input name="bom[<?= (int) $i ?>][qty]" inputmode="decimal" value="<?= View::escape((string) ($line['qty'] ?? '1')) ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'bom[][qty]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td><input name="bom[<?= (int) $i ?>][scrap_pct]" inputmode="decimal" value="<?= View::escape((string) ($line['scrap_pct'] ?? '0')) ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'bom[][scrap_pct]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td><input name="bom[<?= (int) $i ?>][unit]" value="<?= View::escape((string) ($line['unit'] ?? 'Stk')) ?>" maxlength="32">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'bom[][unit]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td><input name="bom[<?= (int) $i ?>][unit_cost]" inputmode="decimal" value="<?= View::escape((string) ($line['unit_cost'] ?? '')) ?>" placeholder="<?= WarehouseUiText::e('auto') ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'bom[][unit_cost]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td><?php if (!$readOnly) : ?><button type="button" class="dg-button dg-button--danger" data-bom-remove>×</button><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (!$readOnly) : ?>
        <button type="button" class="dg-button dg-mt-2" id="dg-recipe-bom-add"><?= WarehouseUiText::e('Material hinzufügen') ?></button>
      <?php endif; ?>
    </fieldset>

    <fieldset class="dg-fieldset" id="auxiliary" <?= $readOnly ? 'disabled' : '' ?>>
      <legend><?= WarehouseUiText::e('Zusatz- und Verpackungsmaterial') ?></legend>
      <p class="dg-field-hint"><?= WarehouseUiText::e('Material je Ausgabeeinheit, z. B. Flasche, Etikett, Umkarton oder Prozesshilfsstoff. Aktive Positionen fließen in K') ?><sub>mat</sub> <?= WarehouseUiText::e('ein.') ?></p>
      <?php if (!$isEdit) : ?>
        <p class="dg-field-hint"><?= WarehouseUiText::e('Rezept zuerst speichern, danach Zusatz-/Verpackungsmaterial erfassen.') ?></p>
      <?php elseif (!$readOnly) : ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;align-items:end;">
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Material') ?></span>
            <input name="material_label" maxlength="191" placeholder="<?= WarehouseUiText::e('z. B. Etikett') ?>">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'material_label';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Artikel') ?></span>
            <select name="article_id">
              <option value="0"><?= WarehouseUiText::e('— keiner —') ?></option>
              <?php foreach ($articles as $art) : ?>
                <option value="<?= (int) $art['id'] ?>"><?= View::escape((string) $art['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'article_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Rolle') ?></span>
            <select name="role">
              <?php foreach ($auxiliaryRoleLabels as $value => $label) : ?>
                <option value="<?= View::escape($value) ?>"><?= View::escape(WarehouseUiText::shown($label)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'role';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Menge je Einheit') ?></span>
            <input name="qty_per_output_unit" inputmode="decimal" value="1">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'qty_per_output_unit';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Einheit') ?></span>
            <input name="unit" maxlength="50" value="Stk">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'unit';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('EK/Einh.') ?></span>
            <input name="cost_per_unit" inputmode="decimal" value="0">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'cost_per_unit';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <button type="submit" class="dg-button" name="recipe_auxiliary_save" value="1"><?= WarehouseUiText::e('Zusatzmaterial speichern') ?></button>
        </div>
      <?php endif; ?>

      <div class="dg-table-wrap dg-mt-3">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= WarehouseUiText::e('Material') ?></th>
              <th><?= WarehouseUiText::e('Rolle') ?></th>
              <th><?= WarehouseUiText::e('Menge je Einheit') ?></th>
              <th><?= WarehouseUiText::e('EK/Einh.') ?></th>
              <th><?= WarehouseUiText::e('Status') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php if ($auxiliaryMaterials === []) : ?>
              <tr><td colspan="6" class="dg-muted"><?= WarehouseUiText::e('Noch keine Zusatz-/Verpackungsmaterialien erfasst.') ?></td></tr>
            <?php else : ?>
              <?php foreach ($auxiliaryMaterials as $aux) : ?>
                <tr>
                  <td><?= View::escape((string) ($aux['material_label'] ?? '')) ?></td>
                  <td><?= View::escape(WarehouseUiText::shown($auxiliaryRoleLabels[(string) ($aux['role'] ?? 'other')] ?? 'Sonstiges')) ?></td>
                  <td><?= View::escape(number_format((float) ($aux['qty_per_output_unit'] ?? 0), 4, ',', '.')) ?> <?= View::escape((string) ($aux['unit'] ?? '')) ?></td>
                  <td><?= View::escape(RecipeCostService::formatEur((float) ($aux['cost_per_unit'] ?? 0), 4)) ?></td>
                  <td><?= !empty($aux['is_active']) ? 'aktiv' : 'inaktiv' ?></td>
                  <td>
                    <?php if (!$readOnly && !empty($aux['is_active'])) : ?>
                      <button type="submit" class="dg-button dg-button--danger" name="recipe_auxiliary_deactivate" value="<?= (int) ($aux['id'] ?? 0) ?>"><?= WarehouseUiText::e('Deaktivieren') ?></button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </fieldset>

    <fieldset class="dg-fieldset" <?= $readOnly ? 'disabled' : '' ?>>
      <legend><?= WarehouseUiText::e('Arbeitsplan (Routing)') ?></legend>
      <p class="dg-field-hint"><?= WarehouseUiText::e('Schritte mit Maschine, Rüst- und Laufzeit. Stundensatz aus Maschinen-Stammdaten.') ?></p>
      <div class="dg-table-wrap">
        <table class="dg-table" id="dg-recipe-routing">
          <thead>
            <tr>
              <th><?= WarehouseUiText::e('Schritt') ?></th>
              <th><?= WarehouseUiText::e('Maschine / Platz') ?></th>
              <th><?= WarehouseUiText::e('Rüst (Min.)') ?></th>
              <th><?= WarehouseUiText::e('Lauf (Min.)') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($routing as $i => $step) : ?>
              <tr class="dg-recipe-routing-row">
                <td><input name="routing[<?= (int) $i ?>][label]" value="<?= View::escape((string) ($step['label'] ?? '')) ?>" placeholder="<?= WarehouseUiText::e('z. B. Mischen') ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'routing[][label]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td>
                  <select name="routing[<?= (int) $i ?>][work_center_id]">
                    <option value="0"><?= WarehouseUiText::e('— wählen —') ?></option>
                    <?php foreach ($workCenters as $wc) : ?>
                      <option value="<?= (int) $wc['id'] ?>"<?= ((int) ($step['work_center_id'] ?? 0) === (int) $wc['id']) ? ' selected' : '' ?>><?= View::escape((string) $wc['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php
                  $helpFieldPage = 'rezeptur-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'routing[][work_center_id]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </td>
                <td><input name="routing[<?= (int) $i ?>][setup_min]" inputmode="decimal" value="<?= View::escape((string) ($step['setup_min'] ?? '0')) ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'routing[][setup_min]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td><input name="routing[<?= (int) $i ?>][run_min]" inputmode="decimal" value="<?= View::escape((string) ($step['run_min'] ?? '0')) ?>">
                <?php
                $helpFieldPage = 'rezeptur-form';
                $helpFieldTab = '';
                $helpFieldName = 'routing[][run_min]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?></td>
                <td><?php if (!$readOnly) : ?><button type="button" class="dg-button dg-button--danger" data-routing-remove>×</button><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (!$readOnly) : ?>
        <button type="button" class="dg-button dg-mt-2" id="dg-recipe-routing-add"><?= WarehouseUiText::e('Schritt hinzufügen') ?></button>
      <?php endif; ?>
      <?php if ($workCenters === []) : ?>
        <p class="dg-field-hint"><?= WarehouseUiText::e('Noch keine Maschinen — zuerst unter') ?> <a href="/app?page=rezeptur-maschinen"><?= WarehouseUiText::e('Maschinen & Stundensatz') ?></a> <?= WarehouseUiText::e('anlegen.') ?></p>
      <?php else : ?>
        <p class="dg-field-hint"><?= WarehouseUiText::e('Laufzeit 0 Min. wird aus dem Kapazitätsprofil der Maschine berechnet (Zielmenge ÷ Ausgabe/h × Ausbeute). Abweichung > 15 % zur manuellen Laufzeit erscheint als Hinweis.') ?></p>
      <?php endif; ?>
    </fieldset>

    <?php if (!$readOnly) : ?>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary" name="recipe_save" value="1"><?= WarehouseUiText::e('Speichern') ?></button>
        <?php if ($isEdit) : ?>
          <button type="submit" class="dg-button dg-button--danger" name="recipe_delete" value="1"><?= WarehouseUiText::e('Löschen') ?></button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </form>

  <aside>
    <div class="dg-card dg-mb-4" style="padding:16px;">
      <h2 class="dg-subsection-title dg-mt-0"><?= WarehouseUiText::e('Vorkalkulation') ?></h2>
      <?php if ($calc === null) : ?>
        <p class="dg-field-hint"><?= WarehouseUiText::e('Nach dem Speichern erscheint die Kalkulation. Speichern legt zusätzlich einen Snapshot an.') ?></p>
      <?php else : ?>
        <?php if (!empty($calc['warnings']) && is_array($calc['warnings'])) : ?>
          <div class="dg-flash dg-flash--warning dg-mb-3" id="dg-recipe-calc-warnings">
            <?php foreach ($calc['warnings'] as $w) : ?>
              <div><?= View::escape((string) $w) ?></div>
            <?php endforeach; ?>
          </div>
        <?php else : ?>
          <div id="dg-recipe-calc-warnings" hidden></div>
        <?php endif; ?>
        <dl class="dg-mt-0 dg-mb-0" style="display:grid;gap:6px;font-size:0.95rem;" id="dg-recipe-calc-dl">
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><dt>K<sub>mat</sub></dt><dd class="dg-mt-0 dg-mb-0" style="font-weight:600;" data-calc="k_mat"><?= View::escape(RecipeCostService::formatEur((float) ($calc['k_mat'] ?? 0), 2)) ?></dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><dt>K<sub>fert</sub></dt><dd class="dg-mt-0 dg-mb-0" style="font-weight:600;" data-calc="k_fert"><?= View::escape(RecipeCostService::formatEur((float) ($calc['k_fert'] ?? 0), 2)) ?></dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;border-top:1px solid var(--dg-border,#ddd);padding-top:6px;"><dt><?= WarehouseUiText::e('Selbstkosten') ?></dt><dd class="dg-mt-0 dg-mb-0" style="font-weight:700;" data-calc="self_cost"><?= View::escape(RecipeCostService::formatEur((float) ($calc['self_cost'] ?? 0), 2)) ?></dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><dt><?= WarehouseUiText::e('VK (mit Marge)') ?></dt><dd class="dg-mt-0 dg-mb-0" style="font-weight:700;" data-calc="vk"><?= View::escape(RecipeCostService::formatEur((float) ($calc['vk'] ?? 0), 2)) ?></dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><dt><?= WarehouseUiText::e('je Einheit (SK)') ?></dt><dd class="dg-mt-0 dg-mb-0" data-calc="unit_self_cost"><?= View::escape(RecipeCostService::formatEur((float) ($calc['unit_self_cost'] ?? 0), 4)) ?></dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><dt><?= WarehouseUiText::e('je Einheit (VK)') ?></dt><dd class="dg-mt-0 dg-mb-0" data-calc="unit_vk"><?= View::escape(RecipeCostService::formatEur((float) ($calc['unit_vk'] ?? 0), 4)) ?></dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;border-top:1px dashed var(--dg-border,#ddd);padding-top:6px;"><dt><?= WarehouseUiText::e('Δ Selbstkosten') ?></dt><dd class="dg-mt-0 dg-mb-0" data-calc="delta_self_cost">0,00 €</dd></div>
          <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><dt><?= WarehouseUiText::e('Δ VK') ?></dt><dd class="dg-mt-0 dg-mb-0" data-calc="delta_vk">0,00 €</dd></div>
        </dl>
        <div class="dg-field-hint dg-mt-3" style="<?= empty($calc['auxiliary_lines']) ? 'display:none;' : '' ?>" id="dg-recipe-aux-hint">
          <?= WarehouseUiText::e('Zusatzmaterial in K') ?><sub>mat</sub>:
          <span id="dg-recipe-aux-hint-body">
            <?php if (!empty($calc['auxiliary_lines']) && is_array($calc['auxiliary_lines'])) : ?>
              <?php foreach ($calc['auxiliary_lines'] as $auxLine) : ?>
                <span><?= View::escape((string) ($auxLine['material_label'] ?? 'Material')) ?> <?= View::escape(RecipeCostService::formatEur((float) ($auxLine['line_cost'] ?? 0), 2)) ?></span>
              <?php endforeach; ?>
            <?php endif; ?>
          </span>
        </div>
        <?php
          $capLinesUi = is_array($calc['capacity_lines'] ?? null) ? $calc['capacity_lines'] : [];
          $capUsed = array_values(array_filter($capLinesUi, static fn ($row): bool => is_array($row) && (($row['run_source'] ?? '') === 'capacity')));
        ?>
        <div class="dg-field-hint dg-mt-2" style="<?= $capUsed === [] ? 'display:none;' : '' ?>" id="dg-recipe-cap-hint">
          <?= WarehouseUiText::e('Laufzeit aus Kapazität:') ?>
          <span id="dg-recipe-cap-hint-body">
            <?php foreach ($capUsed as $capLine) : ?>
              <span><?= View::escape((string) ($capLine['work_center_name'] ?? ('WP #' . (int) ($capLine['work_center_id'] ?? 0)))) ?>
                <?= View::escape(number_format((float) ($capLine['run_min_used'] ?? 0), 1, ',', '.')) ?> <?= WarehouseUiText::e('Min.') ?></span>
            <?php endforeach; ?>
          </span>
        </div>
        <?php
          $maintLinesUi = is_array($calc['maintenance_lines'] ?? null) ? $calc['maintenance_lines'] : [];
          $kMaintUi = (float) ($calc['k_maint_suggested'] ?? 0);
        ?>
        <div class="dg-field-hint dg-mt-2" style="<?= $maintLinesUi === [] ? 'display:none;' : '' ?>" id="dg-recipe-maint-hint">
          <?= WarehouseUiText::e('Wartung Vorschlag (nicht in SK/VK, keine FiBu):') ?>
          <strong data-calc="k_maint_suggested"><?= View::escape(RecipeCostService::formatEur($kMaintUi, 2)) ?></strong>
          <span id="dg-recipe-maint-hint-body">
            <?php foreach ($maintLinesUi as $maintLine) : ?>
              <?php if (!is_array($maintLine)) { continue; } ?>
              <span><?= View::escape((string) ($maintLine['title'] ?? 'Plan')) ?>
                <?= View::escape(RecipeCostService::formatEur((float) ($maintLine['suggested_share'] ?? 0), 2)) ?>
                (<?= View::escape((string) ($maintLine['note'] ?? '')) ?>)</span>
            <?php endforeach; ?>
          </span>
        </div>
        <?php
          $ohRateUi = $calc['overhead_per_machine_hour'] ?? null;
          $kOhUi = (float) ($calc['k_overhead_suggested'] ?? 0);
          $ohShow = $ohRateUi !== null || $kOhUi > 0.0005;
        ?>
        <div class="dg-field-hint dg-mt-2" style="<?= $ohShow ? '' : 'display:none;' ?>" id="dg-recipe-overhead-hint">
          <?= WarehouseUiText::e('Gemeinkosten Vorschlag (nicht in SK/VK, keine FiBu):') ?>
          <strong data-calc="overhead_per_machine_hour"><?= $ohRateUi !== null ? View::escape(RecipeCostService::formatEur((float) $ohRateUi, 4)) . '/h' : '—' ?></strong>
          <?= WarehouseUiText::e('· Anteil') ?>
          <strong data-calc="k_overhead_suggested"><?= View::escape(RecipeCostService::formatEur($kOhUi, 2)) ?></strong>
        </div>
      <?php endif; ?>

      <?php if ($calc !== null && $canEdit) : ?>
        <?php $baseElec = (float) (($calc['rates']['electricity_eur_per_kwh'] ?? RecipeCostSettings::get()['electricity_eur_per_kwh'] ?? 0.3)); ?>
        <div class="dg-card dg-mt-4" style="padding:12px;background:color-mix(in srgb, var(--dg-primary,#336) 6%, #fff);" id="dg-recipe-whatif"
          data-csrf="<?= View::escape(Csrf::token()) ?>"
          data-recipe-id="<?= (int) ($recipeId ?? 0) ?>"
          data-base-elec="<?= View::escape((string) $baseElec) ?>">
          <h3 class="dg-subsection-title dg-mb-2" style="font-size:1rem;"><?= WarehouseUiText::e('Was wäre wenn…') ?></h3>
          <p class="dg-field-hint dg-mt-0"><?= WarehouseUiText::e('Slider ändern nur die Anzeige. „Übernehmen“ schreibt in die Formularfelder (Strom zusätzlich in die Kostensätze).') ?></p>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Strompreis:') ?> <strong data-whatif-label="elec"><?= View::escape(number_format($baseElec, 2, ',', '.')) ?></strong> <?= WarehouseUiText::e('€/kWh') ?></span>
            <input type="range" min="0.05" max="1.00" step="0.01" value="<?= View::escape((string) round($baseElec, 2)) ?>" data-whatif="elec">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = '€/kWh';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Charge:') ?> <strong data-whatif-label="charge">1,00</strong><?= WarehouseUiText::e('× (Menge & Laufzeit)') ?></span>
            <input type="range" min="0.25" max="4" step="0.05" value="1" data-whatif="charge">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = '× (Menge & Laufzeit)';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Rüstzeit:') ?> <strong data-whatif-label="setup">1,00</strong>×</span>
            <input type="range" min="0.25" max="4" step="0.05" value="1" data-whatif="setup">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'Rüstzeit:';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <div class="dg-toolbar dg-mt-2">
            <button type="button" class="dg-button" data-whatif-reset><?= WarehouseUiText::e('Zurücksetzen') ?></button>
            <button type="button" class="dg-button dg-button--primary" data-whatif-apply><?= WarehouseUiText::e('Übernehmen') ?></button>
          </div>
          <p class="dg-field-hint dg-mb-0" id="dg-whatif-status"></p>
        </div>
      <?php endif; ?>

      <?php if ($isEdit && $canEdit && $plannedPreview !== null) : ?>
        <form method="post" action="/app?page=rezeptur-form&amp;action=edit&amp;id=<?= (int) $recipeId ?>" class="dg-form dg-mt-4" id="dg-recipe-run-form">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="id" value="<?= (int) $recipeId ?>">
          <h3 class="dg-subsection-title dg-mb-2" style="font-size:1rem;"><?= WarehouseUiText::e('Produktionsdurchlauf') ?></h3>
          <p class="dg-field-hint dg-mt-0"><?= WarehouseUiText::e('Speichert unveränderlichen Soll-Snapshot und Ist-Werte. Keine Buchung.') ?></p>
          <div class="dg-mb-3 dg-gap-2" style="display:grid;font-size:0.9rem;">
            <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><span><?= WarehouseUiText::e('Soll Menge') ?></span><strong><?= View::escape(number_format((float) $plannedPreview['planned_qty'], 3, ',', '.')) ?></strong></div>
            <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><span><?= WarehouseUiText::e('Soll Rüst (Min.)') ?></span><strong><?= View::escape(number_format((float) $plannedPreview['planned_setup_min'], 2, ',', '.')) ?></strong></div>
            <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><span><?= WarehouseUiText::e('Soll Lauf (Min.)') ?></span><strong><?= View::escape(number_format((float) $plannedPreview['planned_run_min'], 2, ',', '.')) ?></strong></div>
            <div class="dg-gap-2" style="display:flex;justify-content:space-between;"><span><?= WarehouseUiText::e('Soll SK') ?></span><strong><?= View::escape(RecipeCostService::formatEur((float) $plannedPreview['planned_self_cost'], 2)) ?></strong></div>
          </div>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Ist Menge') ?></span>
            <input name="actual_qty" inputmode="decimal" value="<?= View::escape((string) $plannedPreview['planned_qty']) ?>">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'actual_qty';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Ist Rüstzeit (Min.)') ?></span>
            <input name="actual_setup_min" inputmode="decimal" value="<?= View::escape((string) $plannedPreview['planned_setup_min']) ?>">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'actual_setup_min';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Ist Laufzeit (Min.)') ?></span>
            <input name="actual_run_min" inputmode="decimal" value="<?= View::escape((string) $plannedPreview['planned_run_min']) ?>">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'actual_run_min';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Ist Selbstkosten (€, optional)') ?></span>
            <input name="actual_self_cost" inputmode="decimal" placeholder="<?= WarehouseUiText::e('leer = ohne') ?>">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'actual_self_cost';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Notiz') ?></span>
            <textarea name="actual_note" rows="2" maxlength="1000"></textarea>
          </label>
          <?php
          $helpFieldPage = 'rezeptur-form';
          $helpFieldTab = '';
          $helpFieldName = 'actual_note';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary" name="recipe_run_snapshot" value="1"><?= WarehouseUiText::e('Produktionsdurchlauf protokollieren') ?></button>
          </div>
        </form>
      <?php elseif ($isEdit && $canEdit) : ?>
        <p class="dg-field-hint dg-mt-4"><?= WarehouseUiText::e('Nach Speichern / Kalkulation kann ein Produktionsdurchlauf protokolliert werden.') ?></p>
      <?php endif; ?>
    </div>

    <?php if ($snapshots !== []) : ?>
      <div class="dg-card" style="padding:16px;">
        <h2 class="dg-subsection-title dg-mt-0"><?= WarehouseUiText::e('Snapshots & Soll/Ist') ?></h2>
        <ul class="dg-mt-0 dg-mb-0" style="padding-left:0;list-style:none;font-size:0.9rem;">
          <?php foreach ($snapshots as $snap) : ?>
            <?php
              $kind = (string) ($snap['kind'] ?? 'save');
              $when = (string) ($snap['created_at'] ?? '');
              $whenLabel = View::formatDateTimeLabel($when);
              $res = is_array($snap['result'] ?? null) ? $snap['result'] : [];
              $snapId = (int) ($snap['id'] ?? 0);
              $act = $actualsMap[$snapId] ?? null;
            ?>
            <li class="dg-mb-3" style="padding-bottom:10px;border-bottom:1px solid var(--dg-border,#eee);">
              <div>
                <strong><?= $kind === 'run' ? WarehouseUiText::e('Lauf') : WarehouseUiText::e('Speichern') ?></strong>
                · <?= View::escape($whenLabel) ?>
                <?= WarehouseUiText::e('· SK') ?> <?= View::escape(RecipeCostService::formatEur((float) ($res['self_cost'] ?? 0), 2)) ?>
                <?= WarehouseUiText::e('· VK') ?> <?= View::escape(RecipeCostService::formatEur((float) ($res['vk'] ?? 0), 2)) ?>
                <?php
                  $snapAuxLines = is_array($res['auxiliary_lines'] ?? null) ? $res['auxiliary_lines'] : [];
                  $snapAuxCost = 0.0;
                  foreach ($snapAuxLines as $snapAuxLine) {
                      if (is_array($snapAuxLine)) {
                          $snapAuxCost += (float) ($snapAuxLine['line_cost'] ?? 0);
                      }
                  }
                ?>
                <?php
                  $snapCapLines = is_array($res['capacity_lines'] ?? null) ? $res['capacity_lines'] : [];
                  $snapCapUsed = 0;
                  foreach ($snapCapLines as $snapCapLine) {
                      if (is_array($snapCapLine) && (($snapCapLine['run_source'] ?? '') === 'capacity')) {
                          $snapCapUsed++;
                      }
                  }
                ?>
                <?php if ($snapAuxLines !== []) : ?>
                  <?= WarehouseUiText::e('· Zusatz') ?> <?= View::escape(RecipeCostService::formatEur($snapAuxCost, 2)) ?>
                  (<?= count($snapAuxLines) ?>)
                <?php endif; ?>
                <?php
                  $snapMaintLines = is_array($res['maintenance_lines'] ?? null) ? $res['maintenance_lines'] : [];
                  $snapMaintSuggested = (float) ($res['k_maint_suggested'] ?? 0);
                ?>
                <?php if ($snapCapUsed > 0) : ?>
                  <?= WarehouseUiText::e('· Kapazität') ?> <?= (int) $snapCapUsed ?>
                <?php endif; ?>
                <?php if ($snapMaintLines !== [] || $snapMaintSuggested > 0) : ?>
                  <?= WarehouseUiText::e('· Wartung') ?> <?= View::escape(RecipeCostService::formatEur($snapMaintSuggested, 2)) ?>
                <?php endif; ?>
              </div>
              <?php if ($snapAuxLines !== []) : ?>
                <div class="dg-field-hint dg-mt-1">
                  <?= WarehouseUiText::e('Zusatzmaterial im Snapshot:') ?>
                  <?php foreach ($snapAuxLines as $snapAuxLine) : ?>
                    <?php if (!is_array($snapAuxLine)) { continue; } ?>
                    <span><?= View::escape((string) ($snapAuxLine['material_label'] ?? 'Material')) ?>
                      <?= View::escape(RecipeCostService::formatEur((float) ($snapAuxLine['line_cost'] ?? 0), 2)) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if ($snapCapUsed > 0) : ?>
                <div class="dg-field-hint dg-mt-1">
                  <?= WarehouseUiText::e('Kapazität im Snapshot:') ?>
                  <?php foreach ($snapCapLines as $snapCapLine) : ?>
                    <?php if (!is_array($snapCapLine) || (($snapCapLine['run_source'] ?? '') !== 'capacity')) { continue; } ?>
                    <span><?= View::escape((string) ($snapCapLine['work_center_name'] ?? ('WP #' . (int) ($snapCapLine['work_center_id'] ?? 0)))) ?>
                      <?= View::escape(number_format((float) ($snapCapLine['run_min_used'] ?? 0), 1, ',', '.')) ?> <?= WarehouseUiText::e('Min.') ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if ($snapMaintLines !== []) : ?>
                <div class="dg-field-hint dg-mt-1">
                  <?= WarehouseUiText::e('Wartung Vorschlag im Snapshot:') ?>
                  <?php foreach ($snapMaintLines as $snapMaintLine) : ?>
                    <?php if (!is_array($snapMaintLine)) { continue; } ?>
                    <span><?= View::escape((string) ($snapMaintLine['title'] ?? 'Plan')) ?>
                      <?= View::escape(RecipeCostService::formatEur((float) ($snapMaintLine['suggested_share'] ?? 0), 2)) ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if (is_array($act)) : ?>
                <?php
                  $dQty = (float) ($act['actual_qty'] ?? 0) - (float) ($act['planned_qty'] ?? 0);
                  $dSetup = (float) ($act['actual_setup_min'] ?? 0) - (float) ($act['planned_setup_min'] ?? 0);
                  $dRun = (float) ($act['actual_run_min'] ?? 0) - (float) ($act['planned_run_min'] ?? 0);
                  $fmtDelta = static function (float $v, int $dec = 2): string {
                      $sign = $v > 0 ? '+' : '';
                      return $sign . number_format($v, $dec, ',', '.');
                  };
                ?>
                <div class="dg-field-hint dg-mt-2 dg-mb-2">
                  <?= WarehouseUiText::e('Soll/Ist Menge') ?> <?= View::escape(number_format((float) ($act['planned_qty'] ?? 0), 3, ',', '.')) ?>
                  → <?= View::escape(number_format((float) ($act['actual_qty'] ?? 0), 3, ',', '.')) ?>
                  (Δ <?= View::escape($fmtDelta($dQty, 3)) ?><?= WarehouseUiText::e(') · Rüst Δ') ?> <?= View::escape($fmtDelta($dSetup)) ?> <?= WarehouseUiText::e('Min · Lauf Δ') ?> <?= View::escape($fmtDelta($dRun)) ?> <?= WarehouseUiText::e('Min') ?>
                  <?php if (($act['note'] ?? '') !== '') : ?>
                    · <?= View::escape((string) $act['note']) ?>
                  <?php endif; ?>
                </div>
                <?php if ($canEdit) : ?>
                  <details class="dg-mt-1">
                    <summary style="cursor:pointer;"><?= WarehouseUiText::e('Ist anpassen') ?></summary>
                    <form method="post" action="/app?page=rezeptur-form&amp;action=edit&amp;id=<?= (int) $recipeId ?>" class="dg-form dg-mt-2">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="id" value="<?= (int) $recipeId ?>">
                      <input type="hidden" name="actual_id" value="<?= (int) ($act['id'] ?? 0) ?>">
                      <label class="dg-field"><span><?= WarehouseUiText::e('Ist Menge') ?></span>
                        <input name="actual_qty" inputmode="decimal" value="<?= View::escape((string) ($act['actual_qty'] ?? '')) ?>">
                      </label>
                      <?php
                      $helpFieldPage = 'rezeptur-form';
                      $helpFieldTab = '';
                      $helpFieldName = 'actual_qty';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <label class="dg-field"><span><?= WarehouseUiText::e('Ist Rüst (Min.)') ?></span>
                        <input name="actual_setup_min" inputmode="decimal" value="<?= View::escape((string) ($act['actual_setup_min'] ?? '')) ?>">
                      </label>
                      <?php
                      $helpFieldPage = 'rezeptur-form';
                      $helpFieldTab = '';
                      $helpFieldName = 'actual_setup_min';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <label class="dg-field"><span><?= WarehouseUiText::e('Ist Lauf (Min.)') ?></span>
                        <input name="actual_run_min" inputmode="decimal" value="<?= View::escape((string) ($act['actual_run_min'] ?? '')) ?>">
                      </label>
                      <?php
                      $helpFieldPage = 'rezeptur-form';
                      $helpFieldTab = '';
                      $helpFieldName = 'actual_run_min';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <label class="dg-field"><span><?= WarehouseUiText::e('Ist SK (€)') ?></span>
                        <input name="actual_self_cost" inputmode="decimal" value="<?= View::escape($act['actual_self_cost'] !== null && $act['actual_self_cost'] !== '' ? (string) $act['actual_self_cost'] : '') ?>">
                      </label>
                      <?php
                      $helpFieldPage = 'rezeptur-form';
                      $helpFieldTab = '';
                      $helpFieldName = 'actual_self_cost';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <label class="dg-field"><span><?= WarehouseUiText::e('Notiz') ?></span>
                        <textarea name="note" rows="2" maxlength="1000"><?= View::escape((string) ($act['note'] ?? '')) ?></textarea>
                      </label>
                      <?php
                      $helpFieldPage = 'rezeptur-form';
                      $helpFieldTab = '';
                      $helpFieldName = 'note';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                      <div class="dg-form-actions">
                        <button type="submit" class="dg-button" name="recipe_actual_update" value="1"><?= WarehouseUiText::e('Ist speichern') ?></button>
                      </div>
                    </form>
                  </details>
                <?php endif; ?>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </aside>
  </div>

  <section class="dg-recipe-flow" id="dg-recipe-flow"
    data-wc-names="<?= View::escape(json_encode(array_reduce($workCenters, static function (array $acc, array $w): array {
        $acc[(string) (int) ($w['id'] ?? 0)] = (string) ($w['name'] ?? '');
        return $acc;
    }, []), JSON_UNESCAPED_UNICODE) ?: '{}') ?>">
    <h2 class="dg-recipe-flow__title"><?= WarehouseUiText::e('Ablaufgraph') ?></h2>
    <p class="dg-field-hint dg-recipe-flow__hint"><?= WarehouseUiText::e('Live aus Stückliste und Arbeitsplan — nur Anzeige, keine Bearbeitung im Graphen.') ?></p>
    <p class="dg-recipe-flow__empty" data-rf-empty><?= WarehouseUiText::e('Material oder Arbeitsschritte eintragen, dann erscheint der Ablauf.') ?></p>
    <div class="dg-recipe-flow__canvas" data-rf-canvas></div>
  </section>
</div>

<?php if (!$readOnly) : ?>
<script>
(function () {
  var articleOptions = <?= json_encode(array_map(static fn ($a) => ['id' => (int) $a['id'], 'title' => (string) $a['title']], $articles), JSON_UNESCAPED_UNICODE) ?>;
  var wcOptions = <?= json_encode(array_map(static fn ($w) => ['id' => (int) $w['id'], 'name' => (string) $w['name']], $workCenters), JSON_UNESCAPED_UNICODE) ?>;

  function wireTable(tableId, addId, removeAttr, prefix, buildRow) {
    var table = document.getElementById(tableId);
    var addBtn = document.getElementById(addId);
    if (!table || !addBtn) return;
    var tbody = table.querySelector('tbody');
    function reindex() {
      Array.prototype.forEach.call(tbody.querySelectorAll('tr'), function (tr, i) {
        tr.querySelectorAll('[name]').forEach(function (el) {
          el.name = el.name.replace(new RegExp(prefix + '\\[\\d+\\]'), prefix + '[' + i + ']');
        });
      });
    }
    addBtn.addEventListener('click', function () {
      tbody.appendChild(buildRow(tbody.querySelectorAll('tr').length));
      reindex();
    });
    tbody.addEventListener('click', function (e) {
      var btn = e.target.closest('[' + removeAttr + ']');
      if (!btn) return;
      var rows = tbody.querySelectorAll('tr');
      if (rows.length <= 1) {
        rows[0].querySelectorAll('input').forEach(function (inp) {
          if (/qty|run_min/.test(inp.name)) inp.value = '1';
          else if (/scrap|setup_min/.test(inp.name)) inp.value = '0';
          else if (/unit\]/.test(inp.name) && !/unit_cost/.test(inp.name)) inp.value = 'Stk';
          else inp.value = '';
        });
        rows[0].querySelectorAll('select').forEach(function (sel) { sel.value = '0'; });
        return;
      }
      btn.closest('tr').remove();
      reindex();
    });
  }

  wireTable('dg-recipe-bom', 'dg-recipe-bom-add', 'data-bom-remove', 'bom', function (index) {
    var opts = '<option value="0">— keiner —</option>';
    articleOptions.forEach(function (a) {
      opts += '<option value="' + a.id + '">' + String(a.title).replace(/</g, '&lt;') + '</option>';
    });
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td><input name="bom[' + index + '][material_label]" placeholder="Grundstoff">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'bom[][material_label]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><select name="bom[' + index + '][article_id]">' + opts + '</select>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'bom[][article_id]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><input name="bom[' + index + '][qty]" value="1" inputmode="decimal">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'bom[][qty]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><input name="bom[' + index + '][scrap_pct]" value="0" inputmode="decimal">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'bom[][scrap_pct]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><input name="bom[' + index + '][unit]" value="Stk" maxlength="32">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'bom[][unit]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><input name="bom[' + index + '][unit_cost]" inputmode="decimal" placeholder="auto">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'bom[][unit_cost]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><button type="button" class="dg-button dg-button--danger" data-bom-remove>×</button></td>';
    return tr;
  });

  wireTable('dg-recipe-routing', 'dg-recipe-routing-add', 'data-routing-remove', 'routing', function (index) {
    var opts = '<option value="0">— wählen —</option>';
    wcOptions.forEach(function (w) {
      opts += '<option value="' + w.id + '">' + String(w.name).replace(/</g, '&lt;') + '</option>';
    });
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td><input name="routing[' + index + '][label]" placeholder="Schritt">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'routing[][label]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><select name="routing[' + index + '][work_center_id]">' + opts + '</select>
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'routing[][work_center_id]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><input name="routing[' + index + '][setup_min]" value="0" inputmode="decimal">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'routing[][setup_min]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><input name="routing[' + index + '][run_min]" value="0" inputmode="decimal">
      <?php
      $helpFieldPage = 'rezeptur-form';
      $helpFieldTab = '';
      $helpFieldName = 'routing[][run_min]';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?></td>' +
      '<td><button type="button" class="dg-button dg-button--danger" data-routing-remove>×</button></td>';
    return tr;
  });

  var form = document.getElementById('dg-recipe-form');
  if (form) {
    form.addEventListener('submit', function (e) {
      if (e.submitter && e.submitter.name === 'recipe_delete' && !window.confirm('Rezept wirklich löschen?')) {
        e.preventDefault();
      }
    });
  }

  (function wireWhatIf() {
    var box = document.getElementById('dg-recipe-whatif');
    if (!box || !form) return;
    var csrf = box.getAttribute('data-csrf') || '';
    var statusEl = document.getElementById('dg-whatif-status');
    var timer = null;

    function fmtFactor(v) {
      return (Math.round(v * 100) / 100).toFixed(2).replace('.', ',');
    }
    function fmtElec(v) {
      return (Math.round(v * 100) / 100).toFixed(2).replace('.', ',');
    }
    function readNum(name) {
      var el = form.querySelector('[name="' + name + '"]');
      if (!el) return 0;
      return parseFloat(String(el.value).replace(',', '.')) || 0;
    }
    function collectPayload() {
      var bom = [];
      form.querySelectorAll('#dg-recipe-bom tbody tr').forEach(function (tr) {
        var get = function (n) {
          var el = tr.querySelector('[name*="[' + n + ']"]');
          return el ? el.value : '';
        };
        bom.push({
          material_label: get('material_label'),
          article_id: parseInt(get('article_id'), 10) || 0,
          qty: get('qty'),
          scrap_pct: get('scrap_pct'),
          unit: get('unit'),
          unit_cost: get('unit_cost')
        });
      });
      var routing = [];
      form.querySelectorAll('#dg-recipe-routing tbody tr').forEach(function (tr) {
        var get = function (n) {
          var el = tr.querySelector('[name*="[' + n + ']"]');
          return el ? el.value : '';
        };
        routing.push({
          label: get('label'),
          work_center_id: parseInt(get('work_center_id'), 10) || 0,
          setup_min: get('setup_min'),
          run_min: get('run_min')
        });
      });
      return {
        recipe: {
          id: parseInt(box.getAttribute('data-recipe-id') || '0', 10) || 0,
          title: (form.querySelector('[name="title"]') || {}).value || '',
          target_qty: readNum('target_qty'),
          labor_minutes: readNum('labor_minutes'),
          margin_pct: readNum('margin_pct'),
          status: (form.querySelector('[name="status"]') || {}).value || 'draft',
          version: readNum('version') || 1
        },
        bom: bom,
        routing: routing
      };
    }
    function sliderVals() {
      var elec = parseFloat((box.querySelector('[data-whatif="elec"]') || {}).value || '0') || 0;
      var charge = parseFloat((box.querySelector('[data-whatif="charge"]') || {}).value || '1') || 1;
      var setup = parseFloat((box.querySelector('[data-whatif="setup"]') || {}).value || '1') || 1;
      return { elec: elec, charge: charge, setup: setup };
    }
    function updateLabels() {
      var v = sliderVals();
      var le = box.querySelector('[data-whatif-label="elec"]');
      var lc = box.querySelector('[data-whatif-label="charge"]');
      var ls = box.querySelector('[data-whatif-label="setup"]');
      if (le) le.textContent = fmtElec(v.elec);
      if (lc) lc.textContent = fmtFactor(v.charge);
      if (ls) ls.textContent = fmtFactor(v.setup);
    }
    function paintCalc(data) {
      var fmt = data.formatted || {};
      Object.keys(fmt).forEach(function (key) {
        var el = document.querySelector('#dg-recipe-calc-dl [data-calc="' + key + '"]');
        if (el) el.textContent = fmt[key];
      });
      var warnBox = document.getElementById('dg-recipe-calc-warnings');
      if (warnBox) {
        var warnings = data.warnings || [];
        if (warnings.length) {
          warnBox.hidden = false;
          warnBox.className = 'dg-flash dg-flash--warning';
          warnBox.style.marginBottom = '10px';
          warnBox.innerHTML = warnings.map(function (w) {
            return '<div>' + String(w).replace(/</g, '&lt;') + '</div>';
          }).join('');
        } else {
          warnBox.hidden = true;
          warnBox.innerHTML = '';
        }
      }
      var auxHint = document.getElementById('dg-recipe-aux-hint');
      var auxBody = document.getElementById('dg-recipe-aux-hint-body');
      if (auxHint && auxBody) {
        var auxLines = data.auxiliary_lines || [];
        if (auxLines.length) {
          auxHint.style.display = '';
          auxBody.innerHTML = auxLines.map(function (line) {
            var label = String((line && line.material_label) || 'Material').replace(/</g, '&lt;');
            var cost = Number((line && line.line_cost) || 0).toFixed(2).replace('.', ',') + ' €';
            return '<span>' + label + ' ' + cost + '</span>';
          }).join(' ');
        } else {
          auxHint.style.display = 'none';
          auxBody.innerHTML = '';
        }
      }
      var capHint = document.getElementById('dg-recipe-cap-hint');
      var capBody = document.getElementById('dg-recipe-cap-hint-body');
      if (capHint && capBody) {
        var capLines = (data.capacity_lines || []).filter(function (line) {
          return line && line.run_source === 'capacity';
        });
        if (capLines.length) {
          capHint.style.display = '';
          capBody.innerHTML = capLines.map(function (line) {
            var label = String((line && line.work_center_name) || ('WP #' + (line.work_center_id || 0))).replace(/</g, '&lt;');
            var mins = Number((line && line.run_min_used) || 0).toFixed(1).replace('.', ',') + ' Min.';
            return '<span>' + label + ' ' + mins + '</span>';
          }).join(' ');
        } else {
          capHint.style.display = 'none';
          capBody.innerHTML = '';
        }
      }
      var maintHint = document.getElementById('dg-recipe-maint-hint');
      var maintBody = document.getElementById('dg-recipe-maint-hint-body');
      if (maintHint && maintBody) {
        var maintLines = data.maintenance_lines || [];
        var maintFmt = (data.formatted && data.formatted.k_maint_suggested)
          ? data.formatted.k_maint_suggested
          : (Number(data.k_maint_suggested || 0).toFixed(2).replace('.', ',') + ' €');
        var maintTotalEl = maintHint.querySelector('[data-calc="k_maint_suggested"]');
        if (maintTotalEl) maintTotalEl.textContent = maintFmt;
        if (maintLines.length) {
          maintHint.style.display = '';
          maintBody.innerHTML = maintLines.map(function (line) {
            var title = String((line && line.title) || 'Plan').replace(/</g, '&lt;');
            var share = Number((line && line.suggested_share) || 0).toFixed(2).replace('.', ',') + ' €';
            var note = String((line && line.note) || '').replace(/</g, '&lt;');
            return '<span>' + title + ' ' + share + (note ? ' (' + note + ')' : '') + '</span>';
          }).join(' ');
        } else {
          maintHint.style.display = 'none';
          maintBody.innerHTML = '';
        }
      }
      var ohHint = document.getElementById('dg-recipe-overhead-hint');
      if (ohHint) {
        var ohRate = data.overhead_per_machine_hour;
        var ohK = Number(data.k_overhead_suggested || 0);
        var ohRateEl = ohHint.querySelector('[data-calc="overhead_per_machine_hour"]');
        var ohKEl = ohHint.querySelector('[data-calc="k_overhead_suggested"]');
        var ohRateFmt = (data.formatted && data.formatted.overhead_per_machine_hour)
          ? data.formatted.overhead_per_machine_hour
          : (ohRate == null ? '—' : (Number(ohRate).toFixed(4).replace('.', ',') + ' €/h'));
        var ohKFmt = (data.formatted && data.formatted.k_overhead_suggested)
          ? data.formatted.k_overhead_suggested
          : (ohK.toFixed(2).replace('.', ',') + ' €');
        if (ohRateEl) ohRateEl.textContent = ohRateFmt;
        if (ohKEl) ohKEl.textContent = ohKFmt;
        ohHint.style.display = (ohRate != null || ohK > 0.0005) ? '' : 'none';
      }
    }
    function postWhatIf() {
      var v = sliderVals();
      var body = new FormData();
      body.append('_csrf', csrf);
      body.append('action', 'whatif');
      body.append('recipe_id', box.getAttribute('data-recipe-id') || '0');
      body.append('payload', JSON.stringify(collectPayload()));
      body.append('electricity_eur_per_kwh', String(v.elec));
      body.append('charge_factor', String(v.charge));
      body.append('setup_factor', String(v.setup));
      return fetch('/api/recipe-cost', { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (!json || !json.success) {
            throw new Error((json && json.message) || 'Kalkulation fehlgeschlagen');
          }
          paintCalc(json.data || {});
          if (statusEl) statusEl.textContent = '';
        })
        .catch(function (err) {
          if (statusEl) statusEl.textContent = err.message || 'Fehler';
        });
    }
    function schedule() {
      updateLabels();
      clearTimeout(timer);
      timer = setTimeout(postWhatIf, 180);
    }
    function scaleField(el, factor) {
      if (!el) return;
      var n = parseFloat(String(el.value).replace(',', '.'));
      if (!isFinite(n)) n = 0;
      var out = Math.round(n * factor * 10000) / 10000;
      el.value = String(out);
    }
    function applyToForm() {
      var v = sliderVals();
      if (Math.abs(v.charge - 1) > 0.0001) {
        scaleField(form.querySelector('[name="target_qty"]'), v.charge);
        form.querySelectorAll('#dg-recipe-bom tbody tr [name*="[qty]"]').forEach(function (el) {
          scaleField(el, v.charge);
        });
        form.querySelectorAll('#dg-recipe-routing tbody tr [name*="[run_min]"]').forEach(function (el) {
          scaleField(el, v.charge);
        });
      }
      if (Math.abs(v.setup - 1) > 0.0001) {
        form.querySelectorAll('#dg-recipe-routing tbody tr [name*="[setup_min]"]').forEach(function (el) {
          scaleField(el, v.setup);
        });
      }
      var body = new FormData();
      body.append('_csrf', csrf);
      body.append('action', 'apply_electricity');
      body.append('electricity_eur_per_kwh', String(v.elec));
      return fetch('/api/recipe-cost', { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (!json || !json.success) {
            throw new Error((json && json.message) || 'Strompreis nicht übernommen');
          }
          box.setAttribute('data-base-elec', String(v.elec));
          var chargeEl = box.querySelector('[data-whatif="charge"]');
          var setupEl = box.querySelector('[data-whatif="setup"]');
          if (chargeEl) chargeEl.value = '1';
          if (setupEl) setupEl.value = '1';
          updateLabels();
          if (statusEl) statusEl.textContent = 'Übernommen in Formular + Stromsatz. Bitte speichern, um das Rezept zu sichern.';
          return postWhatIf();
        })
        .catch(function (err) {
          if (statusEl) statusEl.textContent = err.message || 'Fehler';
        });
    }
    function reset() {
      var base = parseFloat(box.getAttribute('data-base-elec') || '0.3') || 0.3;
      var elecEl = box.querySelector('[data-whatif="elec"]');
      var chargeEl = box.querySelector('[data-whatif="charge"]');
      var setupEl = box.querySelector('[data-whatif="setup"]');
      if (elecEl) elecEl.value = String(Math.round(base * 100) / 100);
      if (chargeEl) chargeEl.value = '1';
      if (setupEl) setupEl.value = '1';
      if (statusEl) statusEl.textContent = '';
      schedule();
    }

    box.querySelectorAll('[data-whatif]').forEach(function (el) {
      el.addEventListener('input', schedule);
    });
    var resetBtn = box.querySelector('[data-whatif-reset]');
    var applyBtn = box.querySelector('[data-whatif-apply]');
    if (resetBtn) resetBtn.addEventListener('click', reset);
    if (applyBtn) applyBtn.addEventListener('click', function () {
      applyBtn.disabled = true;
      applyToForm().finally(function () { applyBtn.disabled = false; });
    });
    updateLabels();
  })();
})();
</script>
<?php endif; ?>
