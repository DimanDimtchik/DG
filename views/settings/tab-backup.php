<?php
/**
 * @var array{last_backup: string|null, last_status: string|null, last_error: string|null, backups: list<array{date: string, size: int}>} $backupInfo
 * @var bool $dbConnected
 */
$backupInfo = is_array($backupInfo ?? null) ? $backupInfo : BackupService::info();
$backups = is_array($backupInfo['backups'] ?? null) ? $backupInfo['backups'] : [];
$lastStatus = (string) ($backupInfo['last_status'] ?? '');
$lastBackup = (string) ($backupInfo['last_backup'] ?? '');
$lastError = (string) ($backupInfo['last_error'] ?? '');
$formatBytes = static function (int $bytes): string {
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $value = $bytes / 1024;
    foreach ($units as $unit) {
        if ($value < 1024 || $unit === 'TB') {
            return number_format($value, 1, ',', '.') . ' ' . $unit;
        }
        $value /= 1024;
    }
    return $bytes . ' B';
};
?>
<section class="dg-panel dg-panel--notice">
  <p>
    <strong><?= SettingsUiText::e('Instanzdaten-Backup:') ?></strong>
    <?= SettingsUiText::e('gesichert werden Datenbank-Dump,') ?> <code>storage/</code> ohne <code>storage/backups/</code> und
    <code>storage/cache/</code><?= SettingsUiText::e(', sowie alle') ?> <code><?= SettingsUiText::e('config/*.local.php') ?></code><?= SettingsUiText::e('.
    Der zentrale CRM-Code wird bewusst nicht pro Kundeninstanz gesichert.') ?>
  </p>
  <p class="dg-muted">
    <?= SettingsUiText::e('Restore bleibt eine Server-Aufgabe mit Protokollierung. Diese Maske zeigt Status und erlaubt ein manuelles Backup.') ?>
  </p>
</section>

<?php if (!$dbConnected) : ?>
  <div class="dg-flash dg-flash--warning"><?= SettingsUiText::e('Datenbank nicht verbunden. Backup ist erst nach eingerichteter Instanz möglich.') ?></div>
<?php endif; ?>

<section class="dg-panel">
  <h3 class="dg-subsection-title"><?= SettingsUiText::e('Status') ?></h3>
  <dl class="dg-dl">
    <div>
      <dt><?= SettingsUiText::e('Letztes Tages-Backup') ?></dt>
      <dd><?= $lastBackup !== '' ? View::escape(View::formatDateLabel($lastBackup)) : 'noch nicht gelaufen' ?></dd>
    </div>
    <div>
      <dt><?= SettingsUiText::e('Status') ?></dt>
      <dd>
        <?php if ($lastStatus === 'ok') : ?>
          <span class="dg-badge dg-badge--ok"><?= SettingsUiText::e('OK') ?></span>
        <?php elseif ($lastStatus === 'error') : ?>
          <span class="dg-badge dg-badge--danger"><?= SettingsUiText::e('Fehler') ?></span>
        <?php elseif ($lastStatus === 'paused_hotfix') : ?>
          <span class="dg-badge dg-badge--pending"><?= SettingsUiText::e('Pausiert') ?></span>
        <?php else : ?>
          <span class="dg-badge dg-badge--pending"><?= SettingsUiText::e('Unbekannt') ?></span>
        <?php endif; ?>
      </dd>
    </div>
    <?php if ($lastError !== '') : ?>
      <div>
        <dt><?= SettingsUiText::e('Letzter Fehler') ?></dt>
        <dd><?= View::escape($lastError) ?></dd>
      </div>
    <?php endif; ?>
    <div>
      <dt><?= SettingsUiText::e('Aufbewahrung lokal') ?></dt>
      <dd><?= SettingsUiText::e('max. 14 Backup-Ordner unter') ?> <code>storage/backups/</code></dd>
    </div>
  </dl>
</section>

<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('backup')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <div class="dg-form-actions">
    <button type="submit" name="backup_action" value="create" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>>
      <?= SettingsUiText::e('Backup jetzt erstellen') ?>
    </button>
  </div>
</form>

<section class="dg-panel">
  <h3 class="dg-subsection-title"><?= SettingsUiText::e('Vorhandene Backups') ?></h3>
  <?php if ($backups === []) : ?>
    <p class="dg-muted"><?= SettingsUiText::e('Noch keine lokalen Backup-Ordner gefunden.') ?></p>
  <?php else : ?>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Ordner') ?></th>
            <th><?= SettingsUiText::e('Größe') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($backups as $backup) : ?>
            <tr>
              <td><?php
                $backupFolder = (string) ($backup['date'] ?? '');
                $backupWhen = $backupFolder;
                if (preg_match('/^(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})(\d{2})/', $backupFolder, $backupMatch) === 1) {
                    $backupWhen = View::formatDateTimeLabel($backupMatch[1] . ' ' . $backupMatch[2] . ':' . $backupMatch[3] . ':' . $backupMatch[4]);
                }
              ?><span title="<?= View::escape($backupFolder) ?>"><?= View::escape($backupWhen) ?></span></td>
              <td><?= View::escape($formatBytes((int) ($backup['size'] ?? 0))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
