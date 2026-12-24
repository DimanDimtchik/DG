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
$statusCatalog = is_array($settings['status_catalog'] ?? null)
    ? $settings['status_catalog']
    : OrderFulfillmentSettings::normalize($settings)['status_catalog'];
$usedStatusKeys = is_array($settings['used_status_keys'] ?? null)
    ? $settings['used_status_keys']
    : OrderFulfillmentSettings::usedStatusKeys();
$usedLookup = [];
foreach ($usedStatusKeys as $usedKey) {
    $usedLookup[(string) $usedKey] = true;
}
$roleLabels = OrderFulfillmentSettings::roleLabels();
$laborRate = OrderFulfillmentSettings::laborRateFromStored($settings['labor_rate'] ?? '');
$laborRateDisplay = OrderFulfillmentSettings::laborRateDisplay($laborRate);
$acceptanceTemplates = is_array($settings['acceptance_templates'] ?? null)
    ? $settings['acceptance_templates']
    : OrderFulfillmentSettings::normalize($settings)['acceptance_templates'];
$statusLabelByKey = [];
foreach ($statusCatalog as $statusRow) {
    $statusLabelByKey[(string) ($statusRow['key'] ?? '')] = (string) ($statusRow['label'] ?? '');
}
?>
<form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('auftragsbearbeitung')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Auftragsbearbeitung') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Die Bearbeitung liegt auf der bestehenden Belegkette. Ausgeschaltet bleibt die Belegliste unverändert.
      Eingeschaltet folgt der Kern dem Schalter: Liste, Akte, Bearbeitungsstand, Frist und Historie.') ?>
    </p>

    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
      <span>
        <input type="checkbox" name="enabled" value="1"<?= !empty($settings['enabled']) ? ' checked' : '' ?>>
        <?= SettingsUiText::e('Auftragsbearbeitung einschalten') ?>
      </span>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'auftragsbearbeitung';
      $helpFieldName = 'enabled';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Bausteine') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Bausteine wirken nur, wenn die Auftragsbearbeitung eingeschaltet ist.
      Ein ausgeschalteter Baustein blendet die Oberfläche aus. Gespeicherte Angaben bleiben erhalten.') ?>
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
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'auftragsbearbeitung';
  $helpFieldName = 'modules[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Kalkulationssatz') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Satz je Stunde für die Personalkosten der Nachkalkulation.
      Leer oder 0 bedeutet: Personalkosten nicht erfasst.
      Einzelgehälter aus der Lohnabrechnung gehören nicht hierher.') ?>
    </p>
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= SettingsUiText::e('Kalkulationssatz je Stunde') ?></span>
      <input
        type="text"
        name="labor_rate"
        class="dg-input--mid"
        inputmode="decimal"
        value="<?= View::escape($laborRateDisplay) ?>"
        placeholder="leer"
        autocomplete="off"
      >
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'auftragsbearbeitung';
      $helpFieldName = 'labor_rate';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Bearbeitungsstände') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Bezeichnung, Reihenfolge und Sichtbarkeit der Board-Spalten.
      Eine ausgeblendete Spalte bleibt in der Liste sichtbar.
      Start, Abschluss und Abbruch bleiben. Ein benutzter Stand wird ausgeblendet und nicht gelöscht.
      Ein eigener Stand ist nur Bearbeitung. Er setzt weder den Belegstatus noch eine Buchung.') ?>
    </p>
    <input type="hidden" name="status_catalog_set" value="1">
    <input type="hidden" name="board_columns_set" value="1">
    <div class="dg-table-wrap">
      <table class="dg-table dg-table--compact">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Bezeichnung') ?></th>
            <th><?= SettingsUiText::e('Reihenfolge') ?></th>
            <th><?= SettingsUiText::e('Board') ?></th>
            <th><?= SettingsUiText::e('Rolle') ?></th>
            <th class="dg-table__actions"><?= SettingsUiText::e('Aktion') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($statusCatalog as $statusRow) : ?>
            <?php
              $statusKey = (string) ($statusRow['key'] ?? '');
              $statusLabel = (string) ($statusRow['label'] ?? '');
              $statusRole = (string) ($statusRow['role'] ?? OrderFulfillmentSettings::ROLE_OPEN);
              $statusSort = (int) ($statusRow['sort'] ?? 0);
              $statusHidden = !empty($statusRow['hidden']);
              $statusVisible = !empty($statusRow['board_visible']) && !$statusHidden;
              $statusLocked = OrderFulfillmentSettings::isLockedStatusKey($statusKey);
              $statusStart = OrderFulfillmentSettings::isStartStatusKey($statusKey);
              $statusUsed = isset($usedLookup[$statusKey]);
            ?>
            <tr>
              <td>
                <div class="dg-form-section">
      <label class="dg-field">
                  <span class="dg-sr-only"><?= SettingsUiText::e('Bezeichnung') ?></span>
                  <input
                    type="text"
                    name="status_label[<?= View::escape($statusKey) ?>]"
                    value="<?= View::escape($statusLabel) ?>"
                    maxlength="80"
                  >
                  </label>
                  <?php
                  $helpFieldPage = 'einstellungen';
                  $helpFieldTab = 'auftragsbearbeitung';
                  $helpFieldName = 'status_label[]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
                <?php if ($statusHidden) : ?>
                  <p class="dg-field-hint"><?= SettingsUiText::e('Ausgeblendet') ?></p>
                <?php endif; ?>
              </td>
              <td>
                <div class="dg-form-section">
      <label class="dg-field">
                  <span class="dg-sr-only"><?= SettingsUiText::e('Reihenfolge') ?></span>
                  <input
                    type="number"
                    name="status_sort[<?= View::escape($statusKey) ?>]"
                    value="<?= $statusSort ?>"
                    min="1"
                    max="99"
                  >
                  </label>
                  <?php
                  $helpFieldPage = 'einstellungen';
                  $helpFieldTab = 'auftragsbearbeitung';
                  $helpFieldName = 'status_sort[]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </div>
              </td>
              <td>
                <label class="dg-field dg-field--checkbox">
                  <span>
                    <?php if ($statusStart) : ?>
                      <input
                        type="checkbox"
                        name="board_columns[]"
                        value="<?= View::escape($statusKey) ?>"
                        <?= $statusVisible ? ' checked' : '' ?>
                        <?= $statusHidden ? ' disabled' : '' ?>
                      >
                    <?php else : ?>
                      <input
                        type="checkbox"
                        name="status_board[<?= View::escape($statusKey) ?>]"
                        value="1"
                        <?= $statusVisible ? ' checked' : '' ?>
                        <?= $statusHidden ? ' disabled' : '' ?>
                      >
                    <?php endif; ?>
                    Sichtbar
                  </span>
                </label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'auftragsbearbeitung';
  $helpFieldName = 'status_board[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'auftragsbearbeitung';
  $helpFieldName = 'board_columns[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
              </td>
              <td>
                <?php if ($statusStart) : ?>
                  <?= View::escape($roleLabels[$statusRole] ?? $statusRole) ?>
                <?php else : ?>
                  <div class="dg-form-section">
      <label class="dg-field">
                    <span class="dg-sr-only"><?= SettingsUiText::e('Rolle') ?></span>
                    <select name="status_role[<?= View::escape($statusKey) ?>]">
                      <option value="<?= View::escape(OrderFulfillmentSettings::ROLE_OPEN) ?>"<?= $statusRole === OrderFulfillmentSettings::ROLE_OPEN ? ' selected' : '' ?>><?= SettingsUiText::e('Offen') ?></option>
                      <option value="<?= View::escape(OrderFulfillmentSettings::ROLE_CLOSABLE) ?>"<?= $statusRole === OrderFulfillmentSettings::ROLE_CLOSABLE ? ' selected' : '' ?>><?= SettingsUiText::e('Abschlussfähig') ?></option>
                    </select>
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'auftragsbearbeitung';
                    $helpFieldName = 'status_role[]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                <?php endif; ?>
              </td>
              <td class="dg-table__actions">
                <div class="dg-table__actions-group">
                  <?php if ($statusLocked) : ?>
                    <span class="dg-muted"><?= SettingsUiText::e('Bleibt') ?></span>
                  <?php elseif ($statusUsed || $statusStart) : ?>
                    <label class="dg-field dg-field--checkbox">
                      <span>
                        <input
                          type="checkbox"
                          name="status_hidden[<?= View::escape($statusKey) ?>]"
                          value="1"
                          <?= $statusHidden ? ' checked' : '' ?>
                        >
                        <?= SettingsUiText::e('Ausblenden') ?>
                      </span>
                    </label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'auftragsbearbeitung';
  $helpFieldName = 'status_hidden[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
                  <?php else : ?>
                    <label class="dg-field dg-field--checkbox">
                      <span>
                        <input
                          type="checkbox"
                          name="status_remove[<?= View::escape($statusKey) ?>]"
                          value="1"
                        >
                        <?= SettingsUiText::e('Entfernen') ?>
                      </span>
                    </label>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'auftragsbearbeitung';
  $helpFieldName = 'status_remove[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
        </tbody>
      </table>
    </div>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Eigener Stand') ?></span>
        <input type="text" name="status_new_label" value="" maxlength="80" placeholder="<?= SettingsUiText::e('Bezeichnung') ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'status_new_label';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Reihenfolge') ?></span>
        <input type="number" name="status_new_sort" value="" min="1" max="99">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'status_new_sort';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Rolle') ?></span>
        <select name="status_new_role">
          <option value="<?= View::escape(OrderFulfillmentSettings::ROLE_OPEN) ?>"><?= SettingsUiText::e('Offen') ?></option>
          <option value="<?= View::escape(OrderFulfillmentSettings::ROLE_CLOSABLE) ?>"><?= SettingsUiText::e('Abschlussfähig') ?></option>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'status_new_role';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="status_new_board" value="1" checked>
          <?= SettingsUiText::e('Auf dem Board sichtbar') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'status_new_board';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <p class="dg-field-hint"><?= SettingsUiText::e('Leer lassen, wenn kein neuer Stand angelegt werden soll. Der Schlüssel bleibt nach dem Speichern fest.') ?></p>
  </section>

  <section class="dg-form-section">
    <h3 class="dg-subsection-title"><?= SettingsUiText::e('Abnahme') ?></h3>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Pflichtkriterien je Bearbeitungsstand. Beliebig viele, eine leere Liste ist erlaubt.
      Beim Eintritt in den Stand übernimmt der Vorgang diese Liste. Eine spätere Änderung schreibt einen schon begonnenen Durchgang nicht um.
      Zusatzkriterien ergänzt der Vorgang selbst. Die Abnahme wirkt, wenn der Baustein Checkliste eingeschaltet ist.
      Ein ausgeblendeter Stand behält seine Vorlage.
      Bestätigung braucht kein Foto. Foto hochladen ist erfüllt, wenn das Foto am Kriterium hängt.
      Foto als Nachweis gilt zusätzlich zur Bestätigung oder zur Datei. Die Datei, auch PDF, gilt nur wenn das Kriterium sie verlangt.
      Unterschrift am Kriterium ist zusätzlich einstellbar. Ohne diesen Schalter braucht das Kriterium keine eigene Unterschrift.') ?>
    </p>
    <input type="hidden" name="acceptance_templates_set" value="1">
    <?php if ($acceptanceTemplates === []) : ?>
      <p class="dg-field-hint"><?= SettingsUiText::e('Noch keine Pflichtkriterien hinterlegt.') ?></p>
    <?php else : ?>
      <div class="dg-table-wrap">
        <table class="dg-table dg-table--compact">
          <thead>
            <tr>
              <th><?= SettingsUiText::e('Stand') ?></th>
              <th><?= SettingsUiText::e('Bezeichnung') ?></th>
              <th><?= SettingsUiText::e('Art') ?></th>
              <th><?= SettingsUiText::e('Foto als Nachweis') ?></th>
              <th><?= SettingsUiText::e('Unterschrift') ?></th>
              <th><?= SettingsUiText::e('Reihenfolge') ?></th>
              <th class="dg-table__actions"><?= SettingsUiText::e('Aktion') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($acceptanceTemplates as $acceptanceIndex => $acceptanceRow) : ?>
              <?php
                $acceptanceStatus = (string) ($acceptanceRow['status_key'] ?? '');
                $acceptanceLabel = (string) ($acceptanceRow['label'] ?? '');
                $acceptanceSort = (int) ($acceptanceRow['sort'] ?? 0);
                $acceptanceProof = OrderFulfillmentSettings::normalizeAcceptanceProof($acceptanceRow);
                $acceptanceProofKind = $acceptanceProof['proof_kind'];
                $acceptanceRequiresPhoto = !empty($acceptanceProof['requires_photo']);
                $acceptanceRequiresSignature = !empty($acceptanceProof['requires_signature']);
                $acceptanceProofLabels = OrderFulfillmentSettings::acceptanceProofKindLabels();
                $acceptanceStatusLabel = $statusLabelByKey[$acceptanceStatus] ?? $acceptanceStatus;
                $acceptanceHidden = false;
                foreach ($statusCatalog as $statusRow) {
                    if ((string) ($statusRow['key'] ?? '') === $acceptanceStatus) {
                        $acceptanceHidden = !empty($statusRow['hidden']);
                        break;
                    }
                }
              ?>
              <tr>
                <td>
                  <?= View::escape($acceptanceStatusLabel) ?>
                  <?php if ($acceptanceHidden) : ?>
                    <p class="dg-field-hint"><?= SettingsUiText::e('Ausgeblendet') ?></p>
                  <?php endif; ?>
                  <input type="hidden" name="acceptance_status[<?= (int) $acceptanceIndex ?>]" value="<?= View::escape($acceptanceStatus) ?>">
                </td>
                <td>
                  <div class="dg-form-section">
      <label class="dg-field">
                    <span class="dg-sr-only"><?= SettingsUiText::e('Bezeichnung') ?></span>
                    <input
                      type="text"
                      name="acceptance_label[<?= (int) $acceptanceIndex ?>]"
                      value="<?= View::escape($acceptanceLabel) ?>"
                      maxlength="120"
                    >
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'auftragsbearbeitung';
                    $helpFieldName = 'acceptance_label[]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                </td>
                <td>
                  <div class="dg-form-section">
      <label class="dg-field">
                    <span class="dg-sr-only"><?= SettingsUiText::e('Art') ?></span>
                    <select name="acceptance_proof_kind[<?= (int) $acceptanceIndex ?>]">
                      <?php foreach ($acceptanceProofLabels as $proofKey => $proofLabel) : ?>
                        <option value="<?= View::escape($proofKey) ?>"<?= $acceptanceProofKind === $proofKey ? ' selected' : '' ?>><?= SettingsUiText::e($proofLabel) ?></option>
                      <?php endforeach; ?>
                    </select>
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'auftragsbearbeitung';
                    $helpFieldName = 'acceptance_proof_kind[]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                </td>
                <td>
                  <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
                    <span>
                      <input
                        type="checkbox"
                        name="acceptance_requires_photo[<?= (int) $acceptanceIndex ?>]"
                        value="1"
                        <?= $acceptanceRequiresPhoto ? 'checked' : '' ?>
                      >
                      <?= SettingsUiText::e('Foto als Nachweis') ?>
                    </span>
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'auftragsbearbeitung';
                    $helpFieldName = 'acceptance_requires_photo[]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                </td>
                <td>
                  <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
                    <span>
                      <input
                        type="checkbox"
                        name="acceptance_requires_signature[<?= (int) $acceptanceIndex ?>]"
                        value="1"
                        <?= $acceptanceRequiresSignature ? 'checked' : '' ?>
                      >
                      <?= SettingsUiText::e('Unterschrift verlangen') ?>
                    </span>
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'auftragsbearbeitung';
                    $helpFieldName = 'acceptance_requires_signature[]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                </td>
                <td>
                  <div class="dg-form-section">
      <label class="dg-field">
                    <span class="dg-sr-only"><?= SettingsUiText::e('Reihenfolge') ?></span>
                    <input
                      type="number"
                      name="acceptance_sort[<?= (int) $acceptanceIndex ?>]"
                      value="<?= $acceptanceSort ?>"
                      min="1"
                      max="99"
                    >
                    </label>
                    <?php
                    $helpFieldPage = 'einstellungen';
                    $helpFieldTab = 'auftragsbearbeitung';
                    $helpFieldName = 'acceptance_sort[]';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  </div>
                </td>
                <td class="dg-table__actions">
                  <div class="dg-table__actions-group">
                    <label class="dg-field dg-field--checkbox">
                      <span>
                        <input
                          type="checkbox"
                          name="acceptance_remove[<?= (int) $acceptanceIndex ?>]"
                          value="1"
                        >
                        <?= SettingsUiText::e('Entfernen') ?>
                      </span>
                    </label>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'auftragsbearbeitung';
  $helpFieldName = 'acceptance_remove[]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Stand') ?></span>
        <select name="acceptance_new_status">
          <?php foreach ($statusCatalog as $statusRow) : ?>
            <?php
              $newStatusKey = (string) ($statusRow['key'] ?? '');
              $newStatusLabel = (string) ($statusRow['label'] ?? $newStatusKey);
              if (!empty($statusRow['hidden'])) {
                  $newStatusLabel .= ' (ausgeblendet)';
              }
            ?>
            <option value="<?= View::escape($newStatusKey) ?>"><?= View::escape($newStatusLabel) ?></option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'acceptance_new_status';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Pflichtkriterium') ?></span>
        <input type="text" name="acceptance_new_label" value="" maxlength="120" placeholder="<?= SettingsUiText::e('Bezeichnung') ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'acceptance_new_label';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Art') ?></span>
        <select name="acceptance_new_proof_kind">
          <?php foreach (OrderFulfillmentSettings::acceptanceProofKindLabels() as $proofKey => $proofLabel) : ?>
            <option value="<?= View::escape($proofKey) ?>"><?= SettingsUiText::e($proofLabel) ?></option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'acceptance_new_proof_kind';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="acceptance_new_requires_photo" value="1">
          <?= SettingsUiText::e('Foto als Nachweis') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'acceptance_new_requires_photo';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <span>
          <input type="checkbox" name="acceptance_new_requires_signature" value="1">
          <?= SettingsUiText::e('Unterschrift verlangen') ?>
        </span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'acceptance_new_requires_signature';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Reihenfolge') ?></span>
        <input type="number" name="acceptance_new_sort" value="" min="1" max="99">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'auftragsbearbeitung';
        $helpFieldName = 'acceptance_new_sort';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <p class="dg-field-hint"><?= SettingsUiText::e('Leer lassen, wenn kein neues Pflichtkriterium angelegt werden soll.') ?></p>
  </section>

  <div class="dg-form-actions">
    <button type="submit" name="order_fulfillment_save" value="1" class="dg-button dg-button--primary"<?= $dbConnected ? '' : ' disabled' ?>><?= SettingsUiText::e('Speichern') ?></button>
  </div>
</form>
