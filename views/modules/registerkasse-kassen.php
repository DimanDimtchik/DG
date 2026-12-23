<?php
/**
 * Registerkasse — Kassen-Liste (K5a), gefiltert nach Filiale; Sitzungsstatus (K11a).
 *
 * @var list<array<string, mixed>> $cashRegisters
 * @var list<array<string, mixed>> $cashLocationOptions
 * @var array<int, array<string, mixed>> $cashOpenSessionsByRegister
 * @var array<int, true> $cashTseOutageByRegister
 * @var list<array<string, mixed>> $cashTseOutages
 * @var int $cashRegisterLocationId 0 = alle
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var array{type: string, message: string}|null $flash
 */
$rows = $cashRegisters ?? [];
$locations = $cashLocationOptions ?? [];
$openSessions = $cashOpenSessionsByRegister ?? [];
$outageByRegister = $cashTseOutageByRegister ?? [];
$cashTseOutages = $cashTseOutages ?? [];
$locationId = (int) ($cashRegisterLocationId ?? 0);
$typeLabels = CashRegisterRepository::typeLabels();
?>
<div class="dg-wrap">
  <?php View::render('partials/flash', compact('flash')); ?>

  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <h1 class="dg-page-title"><?= CashRegisterUiText::e('Kassen') ?></h1>
      <p class="dg-lead"><?= CashRegisterUiText::e('Kassenterminals je Filiale — eigene Kassen-ID und Bon-Nummernkreis.') ?></p>
    </div>
    <div class="dg-page-header__actions">
      <?php if ($canEdit && $dbConnected) : ?>
        <a class="dg-button dg-button--primary" href="/app?page=registerkasse-kasse-form<?= $locationId > 0 ? '&amp;location_id=' . $locationId : '' ?>"><?= CashRegisterUiText::e('Kasse anlegen') ?></a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= CashRegisterUiText::e('Datenbank nicht verbunden.') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= CashRegisterUiText::e('Einstellungen → Datenbank') ?></a>
    </div>
  <?php endif; ?>

  <?php View::render('partials/cash-tse-outage-banner', compact('cashTseOutages')); ?>

  <form class="dg-panel dg-form" method="get" action="/app">
    <input type="hidden" name="page" value="registerkasse-kassen">
    <div class="dg-form-grid">
      <label class="dg-field">
        <span><?= CashRegisterUiText::e('Filiale') ?></span>
        <select name="location_id">
          <option value="0"<?= $locationId === 0 ? ' selected' : '' ?>><?= CashRegisterUiText::e('Alle Filialen') ?></option>
          <?php foreach ($locations as $loc) : ?>
            <?php $lid = (int) ($loc['id'] ?? 0); ?>
            <option value="<?= $lid ?>"<?= $locationId === $lid ? ' selected' : '' ?>>
              <?= View::escape(trim((string) ($loc['code'] ?? '') . ' — ' . (string) ($loc['name'] ?? ''))) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php
      $helpFieldPage = 'registerkasse-kassen';
      $helpFieldTab = '';
      $helpFieldName = 'location_id';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
      <div class="dg-field dg-field--actions">
        <button type="submit" class="dg-button dg-button--primary"><?= CashRegisterUiText::e('Anzeigen') ?></button>
      </div>
    </div>
  </form>

  <div class="dg-panel">
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= CashRegisterUiText::e('Kassen-ID') ?></th>
            <th><?= CashRegisterUiText::e('Name') ?></th>
            <th><?= CashRegisterUiText::e('Filiale') ?></th>
            <th><?= CashRegisterUiText::e('Typ') ?></th>
            <th><?= CashRegisterUiText::e('Nächste Bon-Nr.') ?></th>
            <th><?= CashRegisterUiText::e('Status') ?></th>
            <th><?= CashRegisterUiText::e('Sitzung') ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($rows === []) : ?>
            <tr>
              <td colspan="8" class="dg-table__empty">
                <?php if ($locations === []) : ?>
                  Zuerst eine Filiale anlegen.
                <?php elseif ($locationId > 0) : ?>
                  Keine Kassen für diese Filiale.
                <?php else : ?>
                  Noch keine Kassen.
                <?php endif; ?>
              </td>
            </tr>
          <?php else : ?>
            <?php foreach ($rows as $row) : ?>
              <?php
                $rid = (int) ($row['id'] ?? 0);
                $active = !empty($row['is_active']);
                $type = (string) ($row['register_type'] ?? 'store');
                $locLabel = trim((string) ($row['location_code'] ?? ''));
                if ($locLabel !== '' && trim((string) ($row['location_name'] ?? '')) !== '') {
                    $locLabel .= ' — ' . trim((string) $row['location_name']);
                } elseif (trim((string) ($row['location_name'] ?? '')) !== '') {
                    $locLabel = trim((string) $row['location_name']);
                }
                $prefix = trim((string) ($row['receipt_number_prefix'] ?? ''));
                $nextNo = (int) ($row['next_receipt_number'] ?? 1);
                $nextDisplay = $prefix !== '' ? $prefix . $nextNo : (string) $nextNo;
                $session = $openSessions[$rid] ?? null;
                $hasOutage = isset($outageByRegister[$rid]);
              ?>
              <tr>
                <td><strong><?= View::escape((string) ($row['code'] ?? '')) ?></strong></td>
                <td><?= View::escape((string) ($row['name'] ?? '')) ?></td>
                <td><?= View::escape($locLabel !== '' ? $locLabel : '—') ?></td>
                <td><?= View::escape($typeLabels[$type] ?? $type) ?></td>
                <td><?= View::escape($nextDisplay) ?></td>
                <td>
                  <span class="dg-badge <?= $active ? 'dg-badge--ok' : 'dg-badge--muted' ?>">
                    <?= $active ? CashRegisterUiText::shown('Aktiv') : CashRegisterUiText::shown('Inaktiv') ?>
                  </span>
                  <?php if ($hasOutage) : ?>
                    <span class="dg-badge dg-badge--error" title="TSE-Ausfall"><?= CashRegisterUiText::e('TSE-Ausfall') ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($session !== null) : ?>
                    <span class="dg-badge dg-badge--ok"><?= CashRegisterUiText::e('Offen') ?></span>
                    <small class="dg-field-hint">
                      <?= View::escape(View::formatDateDeLabel((string) ($session['business_date'] ?? ''))) ?>
                      · <?= View::escape(number_format((float) ($session['opening_balance'] ?? 0), 2, ',', '.')) ?> €
                    </small>
                  <?php else : ?>
                    <span class="dg-badge dg-badge--muted"><?= CashRegisterUiText::e('Geschlossen') ?></span>
                  <?php endif; ?>
                </td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <?php if ($canEdit && $rid > 0) : ?>
                      <?php if ($session === null && $active) : ?>
                        <a class="dg-button dg-button--small" href="/app?page=registerkasse-sitzung-oeffnen&amp;register_id=<?= $rid ?>"><?= CashRegisterUiText::e('Öffnen') ?></a>
                      <?php elseif ($session !== null) : ?>
                        <a class="dg-button dg-button--small" href="/app?page=registerkasse-sitzung-schliessen&amp;register_id=<?= $rid ?>"><?= CashRegisterUiText::e('Schließen') ?></a>
                      <?php endif; ?>
                      <a class="dg-button dg-button--small" href="/app?page=registerkasse-kasse-form&amp;id=<?= $rid ?>"><?= CashRegisterUiText::e('Bearbeiten') ?></a>
                      <a class="dg-button dg-button--small" href="/app?page=registerkasse-tse-form&amp;register_id=<?= $rid ?>"><?= CashRegisterUiText::e('TSE') ?></a>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
