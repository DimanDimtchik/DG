<?php
/**
 * Einstellungen → Lager → Einheiten
 *
 * @var bool $dbConnected
 * @var list<array<string, mixed>> $catalogUnits
 */
$dbConnected = (bool) ($dbConnected ?? false);
$catalogUnits = is_array($catalogUnits ?? null) ? $catalogUnits : UnitCatalogRepository::all();
$systemUnits = [];
$customUnits = [];
foreach ($catalogUnits as $unit) {
    if (!empty($unit['is_system'])) {
        $systemUnits[] = $unit;
    } else {
        $customUnits[] = $unit;
    }
}
?>
<div class="dg-stack">
  <p class="dg-lead">
    <?= SettingsUiText::e('Legen Sie fest, welche Mengeneinheiten in Artikel, Leistungen und Lager wählbar sind.
    Abgewählte Einheiten bleiben an bestehenden Datensätzen erhalten — sie erscheinen nur nicht mehr neu zur Auswahl.') ?>
  </p>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('einheiten')) ?>">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="units_save_active" value="1">

    <section class="dg-form-section">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Standard-Einheiten') ?></h3>
      <p class="dg-field-hint"><?= SettingsUiText::e('Anhaken = für neue Artikel und Leistungen verfügbar. „Stück“ bleibt immer aktiv.') ?></p>

      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= SettingsUiText::e('Aktiv') ?></th>
              <th><?= SettingsUiText::e('Bezeichnung') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($systemUnits as $unit) : ?>
              <?php
                $id = (int) ($unit['id'] ?? 0);
                $locked = !empty($unit['is_locked']);
                $active = !empty($unit['is_active']) || $locked;
              ?>
              <tr>
                <td>
                  <label class="dg-checkbox">
                    <input
                      type="checkbox"
                      name="units_active[<?= $id ?>]"
                      value="1"
                      <?= $active ? ' checked' : '' ?>
                      <?= $locked || !$dbConnected ? ' disabled' : '' ?>
                    >
                    <span class="dg-sr-only"><?= SettingsUiText::e('Aktiv') ?></span>
                  </label>
                  <?php if ($locked) : ?>
                    <input type="hidden" name="units_active[<?= $id ?>]" value="1">
                  <?php endif; ?>
                </td>
                <td>
                  <?= View::escape((string) ($unit['label'] ?? '')) ?>
                  <?php if ($locked) : ?>
                    <span class="dg-muted"> <?= SettingsUiText::e('(immer aktiv)') ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'einheiten';
  $helpFieldName = 'units_active[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
      </div>
    </section>

    <?php if ($customUnits !== []) : ?>
      <section class="dg-form-section dg-mt-4">
        <h3 class="dg-subsection-title"><?= SettingsUiText::e('Eigene Einheiten') ?></h3>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= SettingsUiText::e('Aktiv') ?></th>
                <th><?= SettingsUiText::e('Bezeichnung') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($customUnits as $unit) : ?>
                <?php $id = (int) ($unit['id'] ?? 0); ?>
                <tr>
                  <td>
                    <label class="dg-checkbox">
                      <input
                        type="checkbox"
                        name="units_active[<?= $id ?>]"
                        value="1"
                        <?= !empty($unit['is_active']) ? ' checked' : '' ?>
                        <?= !$dbConnected ? ' disabled' : '' ?>
                      >
                      <span class="dg-sr-only"><?= SettingsUiText::e('Aktiv') ?></span>
                    </label>
                  </td>
                  <td><?= View::escape((string) ($unit['label'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'einheiten';
  $helpFieldName = 'units_active[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
        </div>
      </section>
    <?php endif; ?>

    <p class="dg-form-actions">
      <button type="submit" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Auswahl speichern') ?></button>
    </p>
  </form>

  <div class="dg-panel dg-mt-4">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Eigene Einheit anlegen') ?></h3>
    <form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('einheiten')) ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="units_create" value="1">
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Bezeichnung *') ?></span>
          <input type="text" name="unit_label" maxlength="64" required placeholder="<?= SettingsUiText::e('z. B. Bund') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'einheiten';
          $helpFieldName = 'unit_label';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <label class="dg-field dg-field--actions">
          <span>&nbsp;</span>
          <div class="dg-form-section">
      <label class="dg-checkbox">
            <input type="checkbox" name="unit_active" value="1" checked<?= !$dbConnected ? ' disabled' : '' ?>>
            <span><?= SettingsUiText::e('Sofort aktiv') ?></span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'einheiten';
            $helpFieldName = 'unit_active';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        </label>
      </div>
      <p class="dg-form-actions">
        <button type="submit" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Einheit anlegen') ?></button>
      </p>
    </form>
  </div>

  <?php if ($customUnits !== []) : ?>
    <div class="dg-panel dg-mt-4">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Eigene Einheit entfernen') ?></h3>
      <p class="dg-field-hint"><?= SettingsUiText::e('Nur möglich, wenn die Einheit noch an keinem Artikel oder keiner Leistung hängt.') ?></p>
      <div class="dg-stack">
        <?php foreach ($customUnits as $unit) : ?>
          <?php
            $id = (int) ($unit['id'] ?? 0);
            $inUse = !empty($unit['in_use']);
          ?>
          <form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('einheiten')) ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="units_delete" value="1">
            <input type="hidden" name="unit_id" value="<?= $id ?>">
            <div class="dg-btn-row">
              <span><?= View::escape((string) ($unit['label'] ?? '')) ?></span>
              <button
                type="submit"
                class="dg-button dg-button--danger dg-button--small"
                <?= $inUse || !$dbConnected ? ' disabled' : '' ?>
                <?= $inUse ? ' title="Noch in Verwendung — bitte nur abwählen."' : '' ?>
              ><?= SettingsUiText::e('Löschen') ?></button>
            </div>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
