<?php
/**
 * Fließlinien Liste + Detail (Stationen/Puffer) — Katalog-UI.
 *
 * @var list<array<string, mixed>> $productionLineList
 * @var array{line: array<string, mixed>, stations: list<array<string, mixed>>}|null $productionLineDetail
 * @var list<array<string, mixed>> $productionLineBuffers
 * @var array<string, mixed>|null $productionLineStatus
 * @var list<array<string, mixed>> $workCenterOptions
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 * @var string|null $formError
 */
$lines = $productionLineList ?? [];
$detail = $productionLineDetail ?? null;
$buffers = $productionLineBuffers ?? [];
$lineStatusEval = $productionLineStatus ?? null;
$wcOptions = $workCenterOptions ?? [];
$canEdit = !empty($canEdit);
$dbConnected = !empty($dbConnected);
$formError = isset($formError) ? (string) $formError : '';
$detailId = is_array($detail) ? (int) ($detail['line']['id'] ?? 0) : 0;
$stations = is_array($detail) ? ($detail['stations'] ?? []) : [];
$bufByOrder = [];
foreach ($buffers as $b) {
    $bufByOrder[(int) ($b['after_station_order'] ?? 0)] = $b;
}
$wcNameById = [];
foreach ($wcOptions as $wc) {
    $wcNameById[(int) ($wc['id'] ?? 0)] = (string) ($wc['name'] ?? '');
}
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <?php
    View::partial('partials/back-nav', [
        'href' => '/app?page=rezeptur-maschinen',
        'label' => WarehouseUiText::shown('Zurück zu Maschinen'),
    ]);
  ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= WarehouseUiText::e('Fließlinien') ?></h1>
      <p class="dg-lead"><?= WarehouseUiText::e('Maschinen hintereinander mit Zwischenpuffern. Status aus Pufferständen und Störungen — keine Fernsteuerung der Maschinen.') ?></p>
    </div>
  </header>

  <?php if ($formError !== '') : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape(WarehouseUiText::message($formError)) ?></div>
  <?php endif; ?>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= WarehouseUiText::e('Datenbank nicht verbunden.') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= WarehouseUiText::e('Einstellungen → Datenbank') ?></a>
    </div>
  <?php endif; ?>

  <section class="dg-panel dg-mb-4">
    <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Linien') ?></h2>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= WarehouseUiText::e('Name') ?></th>
            <th><?= WarehouseUiText::e('Code') ?></th>
            <th><?= WarehouseUiText::e('Status') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($lines === []) : ?>
            <tr>
              <td colspan="4" class="dg-muted"><?= WarehouseUiText::e('Noch keine Fließlinie angelegt.') ?></td>
            </tr>
          <?php else : ?>
            <?php foreach ($lines as $row) :
                $lid = (int) ($row['id'] ?? 0);
                $active = !empty($row['is_active']);
                ?>
              <tr>
                <td><?= View::escape((string) ($row['name'] ?? '')) ?></td>
                <td><?= View::escape((string) ($row['code'] ?? '')) ?></td>
                <td>
                  <span class="dg-badge <?= $active ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                    <?= $active ? View::escape('aktiv') : WarehouseUiText::e('inaktiv') ?>
                  </span>
                </td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="/app?page=rezeptur-fliesslinien&amp;id=<?= $lid ?>"><?= WarehouseUiText::e('Öffnen') ?></a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php if ($canEdit && $dbConnected) : ?>
    <section class="dg-panel dg-mb-4">
      <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Neue Linie') ?></h2>
      <form method="post" action="/app?page=rezeptur-fliesslinien" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <div class="dg-form-grid">
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Name') ?></span>
            <input type="text" name="name" required maxlength="191" value="">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-fliesslinien';
          $helpFieldTab = '';
          $helpFieldName = 'name';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Kurzcode') ?></span>
            <input type="text" name="code" maxlength="64" value="">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-fliesslinien';
          $helpFieldTab = '';
          $helpFieldName = 'code';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <label class="dg-field">
            <span><?= WarehouseUiText::e('Notiz') ?></span>
            <input type="text" name="notes" maxlength="1000" value="">
          </label>
          <?php
          $helpFieldPage = 'rezeptur-fliesslinien';
          $helpFieldTab = '';
          $helpFieldName = 'notes';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-actions">
          <button type="submit" class="dg-button dg-button--primary" name="production_line_save" value="1"><?= WarehouseUiText::e('Linie anlegen') ?></button>
        </div>
      </form>
    </section>
  <?php endif; ?>

  <?php if ($detailId > 0 && is_array($detail)) :
      $line = $detail['line'];
      ?>
    <section class="dg-panel dg-mb-4">
      <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Linie bearbeiten') ?></h2>
      <?php if ($canEdit && $dbConnected) : ?>
        <form method="post" action="/app?page=rezeptur-fliesslinien&amp;id=<?= $detailId ?>" class="dg-form">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="id" value="<?= $detailId ?>">
          <div class="dg-form-grid">
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Name') ?></span>
              <input type="text" name="name" required maxlength="191" value="<?= View::escape((string) ($line['name'] ?? '')) ?>">
            </label>
            <?php
            $helpFieldPage = 'rezeptur-fliesslinien';
            $helpFieldTab = '';
            $helpFieldName = 'name';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Kurzcode') ?></span>
              <input type="text" name="code" maxlength="64" value="<?= View::escape((string) ($line['code'] ?? '')) ?>">
            </label>
            <?php
            $helpFieldPage = 'rezeptur-fliesslinien';
            $helpFieldTab = '';
            $helpFieldName = 'code';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field dg-field--checkbox">
              <input type="checkbox" name="is_active" value="1" <?= !empty($line['is_active']) ? 'checked' : '' ?>>
              <span><?= WarehouseUiText::e('Aktiv') ?></span>
            </label>
            <?php
            $helpFieldPage = 'rezeptur-fliesslinien';
            $helpFieldTab = '';
            $helpFieldName = 'is_active';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <label class="dg-field">
              <span><?= WarehouseUiText::e('Notiz') ?></span>
              <input type="text" name="notes" maxlength="1000" value="<?= View::escape((string) ($line['notes'] ?? '')) ?>">
            </label>
            <?php
            $helpFieldPage = 'rezeptur-fliesslinien';
            $helpFieldTab = '';
            $helpFieldName = 'notes';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <p class="dg-field-hint"><?= WarehouseUiText::e('Deaktivieren statt Löschen — Historie und Nachvollziehbarkeit bleiben erhalten.') ?></p>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary" name="production_line_save" value="1"><?= WarehouseUiText::e('Linie speichern') ?></button>
          </div>
        </form>
      <?php else : ?>
        <p><?= View::escape((string) ($line['name'] ?? '')) ?></p>
      <?php endif; ?>
    </section>

    <?php if (is_array($lineStatusEval) && ($stations !== [])) :
        $lsCode = (string) ($lineStatusEval['line_status'] ?? '');
        $statusStations = is_array($lineStatusEval['stations'] ?? null) ? $lineStatusEval['stations'] : [];
        $rawHint = (string) (($lineStatusEval['raw_material']['hint'] ?? '') ?: '');
        $auxHint = (string) (($lineStatusEval['auxiliary_material']['hint'] ?? '') ?: '');
        $bn = is_array($lineStatusEval['bottleneck'] ?? null) ? $lineStatusEval['bottleneck'] : null;
        $tp = is_array($lineStatusEval['line_throughput'] ?? null) ? $lineStatusEval['line_throughput'] : null;
        ?>
      <section class="dg-panel dg-mb-4">
        <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Aktueller Status') ?></h2>
        <p class="dg-field-hint"><?= WarehouseUiText::e('Kurz: „steht (Puffer voll)“ = Ausgang voll · „steht (kein Material vom Vorgänger)“ = Eingang leer · „außer Betrieb“ = Störung oder Wartung.') ?></p>
        <p>
          <span class="dg-badge <?= View::escape(ProductionLineStatusService::lineStatusBadgeClass($lsCode)) ?>">
            <?= View::escape(WarehouseUiText::shown(ProductionLineStatusService::lineStatusLabel($lsCode))) ?>
          </span>
        </p>
        <?php if ($rawHint !== '' && empty($lineStatusEval['raw_material']['ok'])) : ?>
          <p class="dg-muted"><?= View::escape(WarehouseUiText::message($rawHint)) ?></p>
        <?php endif; ?>
        <?php if ($auxHint !== '' && empty($lineStatusEval['auxiliary_material']['ok'])) : ?>
          <p class="dg-muted"><?= View::escape(WarehouseUiText::message($auxHint)) ?></p>
        <?php endif; ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th>#</th>
                <th><?= WarehouseUiText::e('Maschine') ?></th>
                <th><?= WarehouseUiText::e('Status') ?></th>
                <th><?= WarehouseUiText::e('Hinweise') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($statusStations as $sst) :
                  $stCode = (string) ($sst['status'] ?? '');
                  $wcId = (int) ($sst['work_center_id'] ?? 0);
                  $name = $wcNameById[$wcId] ?? ((string) ($sst['label'] ?? '') !== '' ? (string) $sst['label'] : ('Maschine #' . $wcId));
                  $hints = ProductionLineStatusService::reasonLabels(
                      is_array($sst['reasons'] ?? null) ? $sst['reasons'] : []
                  );
                  if (!empty($sst['block_risk']) && !in_array('Risiko: Nachfolger außer Betrieb', $hints, true)) {
                      $hints[] = WarehouseUiText::shown('Risiko: Nachfolger außer Betrieb');
                  }
                  ?>
                <tr>
                  <td><?= (int) ($sst['station_order'] ?? 0) ?></td>
                  <td><?= View::escape($name) ?></td>
                  <td>
                    <span class="dg-badge <?= View::escape(ProductionLineStatusService::stationStatusBadgeClass($stCode)) ?>">
                      <?= View::escape(WarehouseUiText::shown(ProductionLineStatusService::stationStatusLabel($stCode))) ?>
                    </span>
                  </td>
                  <td class="dg-muted"><?= View::escape($hints === [] ? '—' : implode('; ', array_map(static fn ($hint) => WarehouseUiText::shown((string) $hint), $hints))) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (is_array($bn) && trim((string) ($bn['hint'] ?? '')) !== '') : ?>
          <p class="dg-field-hint dg-mt-3"><?= View::escape(WarehouseUiText::message((string) $bn['hint'])) ?></p>
        <?php endif; ?>
        <?php if (is_array($tp) && trim((string) ($tp['hint'] ?? '')) !== '') : ?>
          <p class="dg-field-hint"><?= View::escape(WarehouseUiText::message((string) $tp['hint'])) ?></p>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <section class="dg-panel dg-mb-4">
      <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Stationen (Reihenfolge)') ?></h2>
      <p class="dg-field-hint"><?= WarehouseUiText::e('Jede Maschine nur einmal. Reihenfolge von oben nach unten = 1…n.') ?></p>
      <?php if ($canEdit && $dbConnected) : ?>
        <form method="post" action="/app?page=rezeptur-fliesslinien&amp;id=<?= $detailId ?>" class="dg-form">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="id" value="<?= $detailId ?>">
          <?php
            $rows = $stations;
            while (count($rows) < 3) {
                $rows[] = ['work_center_id' => 0, 'label' => ''];
            }
            foreach ($rows as $i => $st) :
                ?>
            <div class="dg-form-grid">
              <label class="dg-field">
                <span><?= WarehouseUiText::e('Station') ?> <?= (int) $i + 1 ?> <?= WarehouseUiText::e('— Maschine') ?></span>
                <select name="work_center_id[]">
                  <option value="0"><?= WarehouseUiText::e('— optional leer —') ?></option>
                  <?php foreach ($wcOptions as $wc) :
                      $wid = (int) ($wc['id'] ?? 0);
                      $sel = $wid === (int) ($st['work_center_id'] ?? 0);
                      ?>
                    <option value="<?= $wid ?>" <?= $sel ? 'selected' : '' ?>>
                      <?= View::escape((string) ($wc['name'] ?? ('#' . $wid))) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
              <?php
              $helpFieldPage = 'rezeptur-fliesslinien';
              $helpFieldTab = '';
              $helpFieldName = 'work_center_id[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
              <label class="dg-field">
                <span><?= WarehouseUiText::e('Bezeichnung') ?></span>
                <input type="text" name="station_label[]" maxlength="191" value="<?= View::escape((string) ($st['label'] ?? '')) ?>">
              </label>
              <?php
              $helpFieldPage = 'rezeptur-fliesslinien';
              $helpFieldTab = '';
              $helpFieldName = 'station_label[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          <?php endforeach; ?>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary" name="production_line_stations_save" value="1"><?= WarehouseUiText::e('Stationen speichern') ?></button>
          </div>
        </form>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr><th>#</th><th><?= WarehouseUiText::e('Maschine') ?></th><th><?= WarehouseUiText::e('Label') ?></th></tr>
            </thead>
            <tbody>
              <?php foreach ($stations as $st) : ?>
                <tr>
                  <td><?= (int) ($st['station_order'] ?? 0) ?></td>
                  <td><?= (int) ($st['work_center_id'] ?? 0) ?></td>
                  <td><?= View::escape((string) ($st['label'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <?php if (count($stations) >= 2) : ?>
      <section class="dg-panel">
        <h2 class="dg-subsection-title"><?= WarehouseUiText::e('Zwischenpuffer') ?></h2>
        <p class="dg-field-hint"><?= WarehouseUiText::e('Puffer nach jeder Station außer der letzten. Kapazität muss größer als 0 sein.') ?></p>
        <?php if ($canEdit && $dbConnected) : ?>
          <form method="post" action="/app?page=rezeptur-fliesslinien&amp;id=<?= $detailId ?>" class="dg-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= $detailId ?>">
            <?php
              $nSt = count($stations);
            for ($o = 1; $o < $nSt; $o++) :
                $b = $bufByOrder[$o] ?? [];
                ?>
              <input type="hidden" name="after_station_order[]" value="<?= $o ?>">
              <div class="dg-form-grid">
                <p class="dg-muted"><?= WarehouseUiText::e('Nach Station') ?> <?= $o ?></p>
                <label class="dg-field">
                  <span><?= WarehouseUiText::e('Kapazität') ?></span>
                  <input type="text" name="capacity_qty[]" inputmode="decimal" required value="<?= View::escape((string) ($b['capacity_qty'] ?? '1')) ?>">
                </label>
                <?php
                $helpFieldPage = 'rezeptur-fliesslinien';
                $helpFieldTab = '';
                $helpFieldName = 'capacity_qty[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= WarehouseUiText::e('Mindestmenge') ?></span>
                  <input type="text" name="min_qty[]" inputmode="decimal" value="<?= View::escape((string) ($b['min_qty'] ?? '0')) ?>">
                </label>
                <?php
                $helpFieldPage = 'rezeptur-fliesslinien';
                $helpFieldTab = '';
                $helpFieldName = 'min_qty[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= WarehouseUiText::e('Ist-Menge') ?></span>
                  <input type="text" name="current_qty[]" inputmode="decimal" value="<?= View::escape((string) ($b['current_qty'] ?? '0')) ?>">
                </label>
                <?php
                $helpFieldPage = 'rezeptur-fliesslinien';
                $helpFieldTab = '';
                $helpFieldName = 'current_qty[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
                <label class="dg-field">
                  <span><?= WarehouseUiText::e('Einheit') ?></span>
                  <input type="text" name="unit[]" maxlength="32" value="<?= View::escape((string) ($b['unit'] ?? 'Stk')) ?>">
                </label>
                <?php
                $helpFieldPage = 'rezeptur-fliesslinien';
                $helpFieldTab = '';
                $helpFieldName = 'unit[]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
            <?php endfor; ?>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button dg-button--primary" name="production_line_buffers_save" value="1"><?= WarehouseUiText::e('Puffer speichern') ?></button>
            </div>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  <?php endif; ?>
</div>
