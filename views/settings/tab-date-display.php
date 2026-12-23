<?php
/**
 * Einstellungen → Grundlagen → Datum und Uhrzeit.
 *
 * @var array{date_format: string, time_format: string, timezone: string} $dateDisplayConfig
 * @var bool $dbConnected
 */
$config = $dateDisplayConfig ?? DateDisplaySettings::forForm();
$sample = DateDisplaySettings::SAMPLE_STORED;
$dateChoices = DateDisplay::DATE_FORMATS;
$timeChoices = DateDisplay::TIME_FORMATS;
$zones = DateDisplaySettings::timezoneChoices();
$preview = DateDisplaySettings::preview(
    (string) $config['date_format'],
    (string) $config['time_format'],
    (string) $config['timezone'],
    $sample
);
$previewMatrix = [];
foreach ($zones as $zone) {
    foreach ($dateChoices as $dateFormat) {
        foreach ($timeChoices as $timeFormat) {
            $previewMatrix[$zone][$dateFormat][$timeFormat] = DateDisplaySettings::preview($dateFormat, $timeFormat, $zone, $sample);
        }
    }
}
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('datum-uhrzeit')) ?>" id="dg-date-display-form">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="date_display_save" value="1">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> <?= SettingsUiText::e('erforderlich.') ?>
    </div>
  <?php endif; ?>

  <p class="dg-lead">
    <?= SettingsUiText::e('Hier gilt die Schreibweise für die Oberfläche. Gespeichert bleibt das Datum unverändert.
    Die Buchhaltung zeigt Beleg-, Buchungs- und Fälligkeitstage weiter als 03.04.2026.
    Die Zeitzone ändert nur Uhrzeiten, nicht den Kalendertag.') ?>
  </p>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Datumsformat') ?></h3>
    <p class="dg-field-hint"><?= SettingsUiText::e('Nur eindeutige Schreibweisen. Tag und Monat lassen sich nicht vertauschen.') ?></p>
    <?php foreach ($dateChoices as $dateFormat) : ?>
      <?php $datePreview = DateDisplaySettings::preview($dateFormat, (string) $config['time_format'], (string) $config['timezone'], $sample); ?>
      <label class="dg-field dg-field--checkbox">
        <span>
          <input
            type="radio"
            name="date_format"
            value="<?= View::escape($dateFormat) ?>"
            data-date-preview="<?= View::escape($datePreview['date']) ?>"
            <?= $config['date_format'] === $dateFormat ? ' checked' : '' ?>
            <?= !$dbConnected ? ' disabled' : '' ?>
          >
          <?= View::escape($datePreview['date']) ?>
        </span>
      </label>
    <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'datum-uhrzeit';
  $helpFieldName = 'date_format';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Uhrzeit') ?></h3>
    <?php foreach ($timeChoices as $timeFormat) : ?>
      <?php $timePreview = DateDisplaySettings::preview((string) $config['date_format'], $timeFormat, (string) $config['timezone'], $sample); ?>
      <label class="dg-field dg-field--checkbox">
        <span>
          <input
            type="radio"
            name="time_format"
            value="<?= View::escape($timeFormat) ?>"
            <?= $config['time_format'] === $timeFormat ? ' checked' : '' ?>
            <?= !$dbConnected ? ' disabled' : '' ?>
          >
          <?= View::escape($timePreview['datetime']) ?>
        </span>
      </label>
    <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'datum-uhrzeit';
  $helpFieldName = 'time_format';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Zeitzone für Uhrzeiten') ?></h3>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Zeitzone') ?></span>
      <select name="timezone" id="dg-date-display-timezone" <?= !$dbConnected ? ' disabled' : '' ?>>
        <?php foreach ($zones as $zone) : ?>
          <option value="<?= View::escape($zone) ?>"<?= $config['timezone'] === $zone ? ' selected' : '' ?>><?= View::escape($zone) ?></option>
        <?php endforeach; ?>
      </select>
      <small class="dg-field-hint"><?= SettingsUiText::e('Standard ist Europe/Berlin. Ein Belegdatum bleibt derselbe Kalendertag.') ?></small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'datum-uhrzeit';
      $helpFieldName = 'timezone';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <section class="dg-panel dg-panel--muted">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Vorschau') ?></h3>
    <p><?= SettingsUiText::e('Datum:') ?> <strong id="dg-date-display-preview-date"><?= View::escape($preview['date']) ?></strong></p>
    <p><?= SettingsUiText::e('Datum und Uhrzeit:') ?> <strong id="dg-date-display-preview-datetime"><?= View::escape($preview['datetime']) ?></strong></p>
    <p class="dg-field-hint"><?= SettingsUiText::e('Beispielzeitpunkt 3. April 2026, 11:40 Uhr. Die Buchhaltung bleibt bei 03.04.2026.') ?></p>
  </section>

  <div class="dg-form-actions">
    <button type="submit" class="dg-button dg-button--primary" <?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
<script type="application/json" id="dg-date-display-preview-data"><?= json_encode($previewMatrix, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) ?></script>
