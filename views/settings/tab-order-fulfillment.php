<?php
/**
 * Einstellungen → Organisation → Auftragsbearbeitung.
 *
 * @var array<string, mixed> $orderFulfillmentSettings
 * @var bool $dbConnected
 */
$settings = $orderFulfillmentSettings ?? OrderFulfillmentSettings::forForm();
$modules = is_array($settings['modules'] ?? null) ? $settings['modules'] : OrderFulfillmentSettings::defaults()['modules'];
$labels = OrderFulfillmentSettings::moduleLabels();
$hints = OrderFulfillmentSettings::moduleHints();
$boardColumns = OrderFulfillmentSettings::normalizeBoardColumns(
    array_key_exists('board_columns', $settings) ? $settings['board_columns'] : null
);
$boardColumnLabels = OrderJobService::statusLabels();
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('auftragsbearbeitung')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      Zum Speichern ist eine funktionierende <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>">Datenbankverbindung</a> erforderlich.
    </div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title">Auftragsbearbeitung</h3>
    <p class="dg-field-hint">
      Die Bearbeitung liegt auf der bestehenden Belegkette. Ausgeschaltet bleibt die Belegliste unverändert.
      Eingeschaltet folgt der Kern dem Schalter: Liste, Akte, Bearbeitungsstand, Frist und Historie.
    </p>

    <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="enabled" value="1"<?= !empty($settings['enabled']) ? ' checked' : '' ?>>
        Auftragsbearbeitung einschalten
      </span>
    </label>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title">Bausteine</h3>
    <p class="dg-field-hint">
      Bausteine wirken nur, wenn die Auftragsbearbeitung eingeschaltet ist.
      Ein ausgeschalteter Baustein blendet die Oberfläche aus. Gespeicherte Angaben bleiben erhalten.
    </p>

    <?php foreach ($labels as $key => $label) : ?>
      <label class="dg-field dg-field--checkbox">
        <span>
          <input
            type="checkbox"
            name="modules[<?= View::escape($key) ?>]"
            value="1"
            <?= !empty($modules[$key]) ? ' checked' : '' ?>
          >
          <?= View::escape($label) ?>
        </span>
      </label>
      <?php if (($hints[$key] ?? '') !== '') : ?>
        <p class="dg-field-hint"><?= View::escape($hints[$key]) ?></p>
      <?php endif; ?>
    <?php endforeach; ?>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title">Board-Spalten</h3>
    <p class="dg-field-hint">
      Sichtbare Spalten für das Board. Eine ausgeblendete Spalte bleibt in der Liste sichtbar.
      Die Wahl wirkt, wenn der Baustein Board eingeschaltet ist.
    </p>
    <input type="hidden" name="board_columns_set" value="1">
    <?php foreach (OrderFulfillmentSettings::BOARD_COLUMN_KEYS as $columnKey) : ?>
      <label class="dg-field dg-field--checkbox">
        <span>
          <input
            type="checkbox"
            name="board_columns[]"
            value="<?= View::escape($columnKey) ?>"
            <?= in_array($columnKey, $boardColumns, true) ? ' checked' : '' ?>
          >
          <?= View::escape($boardColumnLabels[$columnKey] ?? $columnKey) ?>
        </span>
      </label>
    <?php endforeach; ?>
  </section>

  <div class="dg-form-actions">
    <button type="submit" name="order_fulfillment_save" value="1" class="dg-button dg-button--primary"<?= $dbConnected ? '' : ' disabled' ?>>Speichern</button>
  </div>
</form>
