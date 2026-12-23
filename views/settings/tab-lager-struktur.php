<?php
/** @var bool $dbConnected */
/** @var string $lagerStrukturTab */
/** @var list<array<string, mixed>> $stockLocations */
/** @var list<array<string, mixed>> $stockHalls */
/** @var list<array<string, mixed>> $stockShelves */
/** @var list<array{id: int, label: string, code: string}> $stockLocationOptions */

$lagerStrukturTab = $lagerStrukturTab ?? 'orte';
$stockLocations = $stockLocations ?? [];
$stockHalls = $stockHalls ?? [];
$stockShelves = $stockShelves ?? [];
$stockLocationOptions = $stockLocationOptions ?? StockStructureRepository::locationOptions();

$editLocationId = $lagerStrukturTab === 'orte' ? (int) ($_GET['edit'] ?? 0) : 0;
$editHallId = $lagerStrukturTab === 'hallen' ? (int) ($_GET['edit'] ?? 0) : 0;
$editShelfId = $lagerStrukturTab === 'regale' ? (int) ($_GET['edit'] ?? 0) : 0;

$editLocation = $editLocationId > 0 ? StockStructureRepository::findLocation($editLocationId) : null;
$editHall = $editHallId > 0 ? StockStructureRepository::findHall($editHallId) : null;
$editShelf = $editShelfId > 0 ? StockStructureRepository::findShelf($editShelfId) : null;
$shelfPlaces = $editShelf ? StockStructureRepository::placesForShelf($editShelfId) : [];

$filterLocationId = (int) ($_GET['location_id'] ?? 0);
$filterHallId = (int) ($_GET['hall_id'] ?? 0);

$tabBase = SettingsRegistry::tabUrl('lager-struktur');
?>
<div class="dg-lager-struktur">
  <p class="dg-lead">
    <?= SettingsUiText::e('Lagerorte, Hallen und Regale/Stellplätze als Stammdaten. Der') ?> <strong><?= SettingsUiText::e('Positionscode') ?></strong> <?= SettingsUiText::e('setzt sich aus
    Ortkode-Hallenkode-Regalkode-Platz zusammen. Plätze können') ?> <strong>fest</strong> <?= SettingsUiText::e('(Zwang bei Ein- und Ausgang) oder') ?>
    <strong>flexibel</strong> <?= SettingsUiText::e('(Platz wird bei Einnahme zugewiesen, freie Plätze werden vorgeschlagen) sein.') ?>
  </p>

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <nav class="dg-subtabs dg-mt-4 dg-mb-4" aria-label="<?= SettingsUiText::e('Lagerstruktur') ?>">
    <a href="<?= View::escape($tabBase . '&lager_tab=orte') ?>" class="dg-subtabs__link<?= $lagerStrukturTab === 'orte' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Lagerorte') ?></a>
    <a href="<?= View::escape($tabBase . '&lager_tab=hallen') ?>" class="dg-subtabs__link<?= $lagerStrukturTab === 'hallen' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Hallen') ?></a>
    <a href="<?= View::escape($tabBase . '&lager_tab=regale') ?>" class="dg-subtabs__link<?= $lagerStrukturTab === 'regale' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Regale & Stellplätze') ?></a>
    <a href="<?= View::escape($tabBase . '&lager_tab=etiketten') ?>" class="dg-subtabs__link<?= $lagerStrukturTab === 'etiketten' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Etiketten') ?></a>
    <a href="<?= View::escape($tabBase . '&lager_tab=einkauf') ?>" class="dg-subtabs__link<?= $lagerStrukturTab === 'einkauf' ? ' is-active' : '' ?>"><?= SettingsUiText::e('Einkauf') ?></a>
  </nav>

  <?php if ($lagerStrukturTab === 'einkauf') : ?>
    <?php $stockPurchaseForm = $stockPurchaseForm ?? StockPurchaseSettings::forForm(); ?>
    <p class="dg-lead">
      <?= SettingsUiText::e('Verhalten bei Unterbestand beim Speichern von Angebot, Lieferschein oder Rechnung.
      Einkaufsliste unter') ?> <a href="/app?page=artikel-leistungen&amp;list=purchase"><?= SettingsUiText::e('Artikel & Leistungen → Einkaufsliste') ?></a>.
    </p>
    <form class="dg-form" method="post" action="<?= View::escape($tabBase . '&lager_tab=einkauf') ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="lager_tab" value="einkauf">
      <input type="hidden" name="stock_purchase_save" value="1">
      <div class="dg-form-grid">
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Unterbestand') ?></span>
          <select name="shortage_policy"<?= !$dbConnected ? ' disabled' : '' ?>>
            <option value="warn"<?= ($stockPurchaseForm['shortage_policy'] ?? '') === 'warn' ? ' selected' : '' ?>><?= SettingsUiText::e('Nur warnen (Speichern erlaubt)') ?></option>
            <option value="block"<?= ($stockPurchaseForm['shortage_policy'] ?? '') === 'block' ? ' selected' : '' ?>><?= SettingsUiText::e('Strenger Hinweis (Policy blockieren)') ?></option>
          </select>
          <small class="dg-field-hint dg-mt-2"><?= SettingsUiText::e('„Blockieren“ zeigt einen stärkeren Hinweis; Belegspeichern bleibt vorerst möglich (GoBD-Nacharbeit geplant).') ?></small>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'shortage_policy';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Aktion bei Fehlmenge') ?></span>
          <select name="shortage_action"<?= !$dbConnected ? ' disabled' : '' ?>>
            <option value="purchase_list"<?= ($stockPurchaseForm['shortage_action'] ?? '') === 'purchase_list' ? ' selected' : '' ?>><?= SettingsUiText::e('Auf Einkaufsliste setzen') ?></option>
            <option value="purchase_list_and_open_url"<?= ($stockPurchaseForm['shortage_action'] ?? '') === 'purchase_list_and_open_url' ? ' selected' : '' ?>><?= SettingsUiText::e('Einkaufsliste + Shop-URL bevorzugt') ?></option>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'shortage_action';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <div class="dg-form-actions">
        <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Speichern') ?></button>
      </div>
    </form>

    <?php $amazonBusinessForm = $amazonBusinessForm ?? AmazonBusinessSettings::forForm(); ?>
    <h3 class="dg-subsection-title dg-mt-5"><?= SettingsUiText::e('Amazon Business') ?></h3>
    <p class="dg-lead">
      <?= SettingsUiText::e('Halbautomatische Bestellung aus der Einkaufsliste. Zugang und Zugangsdaten hier hinterlegen.
      Der Bestell-Button an der Einkaufsliste folgt in einem nächsten Schritt.') ?>
    </p>
    <form class="dg-form" method="post" action="<?= View::escape($tabBase . '&lager_tab=einkauf') ?>">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="lager_tab" value="einkauf">
      <div class="dg-form-grid">
        <div class="dg-form-section">
        <label class="dg-field">
          <span><?= SettingsUiText::e('Status') ?></span>
          <input type="text" value="<?= View::escape((string) ($amazonBusinessForm['status_label'] ?? '')) ?>" readonly>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'Status';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Integration') ?></span>
          <select name="amazon_enabled"<?= !$dbConnected ? ' disabled' : '' ?>>
            <option value="0"<?= empty($amazonBusinessForm['enabled']) ? ' selected' : '' ?>><?= SettingsUiText::e('Deaktiviert') ?></option>
            <option value="1"<?= !empty($amazonBusinessForm['enabled']) ? ' selected' : '' ?>><?= SettingsUiText::e('Aktiv') ?></option>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_enabled';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Region') ?></span>
          <select name="amazon_region"<?= !$dbConnected ? ' disabled' : '' ?>>
            <option value="EU"<?= ($amazonBusinessForm['region'] ?? '') === 'EU' ? ' selected' : '' ?>><?= SettingsUiText::e('EU (u. a. DE)') ?></option>
            <option value="NA"<?= ($amazonBusinessForm['region'] ?? '') === 'NA' ? ' selected' : '' ?>><?= SettingsUiText::e('Nordamerika') ?></option>
            <option value="FE"<?= ($amazonBusinessForm['region'] ?? '') === 'FE' ? ' selected' : '' ?>><?= SettingsUiText::e('Fernost') ?></option>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_region';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Max. Bestellwert pro Klick (€)') ?></span>
          <input type="text" name="amazon_max_order_amount" inputmode="decimal"
            value="<?= View::escape(number_format((float) ($amazonBusinessForm['max_order_amount'] ?? 500), 2, ',', '')) ?>"
            <?= !$dbConnected ? ' disabled' : '' ?>>
          <small class="dg-field-hint"><?= SettingsUiText::e('CRM-Schutzlimit — Amazon-Safeguards zusätzlich empfohlen.') ?></small>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_max_order_amount';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Client-ID (LWA)') ?></span>
          <input type="text" name="amazon_client_id" autocomplete="off"
            value="<?= View::escape((string) ($amazonBusinessForm['client_id'] ?? '')) ?>"
            placeholder="<?= SettingsUiText::e('amzn1.application-oa2-client.…') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_client_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Client-Secret') ?></span>
          <input type="password" name="amazon_client_secret" autocomplete="new-password" value=""
            placeholder="<?= !empty($amazonBusinessForm['client_secret_set']) ? '•••••••• (gespeichert — leer lassen zum Behalten)' : '' ?>"
            <?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_client_secret';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Refresh-Token') ?></span>
          <input type="password" name="amazon_refresh_token" autocomplete="new-password" value=""
            placeholder="<?= !empty($amazonBusinessForm['refresh_token_set']) ? '•••••••• (gespeichert — leer lassen zum Behalten)' : '' ?>"
            <?= !$dbConnected ? ' disabled' : '' ?>>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_refresh_token';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
          <span><?= SettingsUiText::e('Amazon-Nutzer-E-Mail (x-amz-user-email)') ?></span>
          <input type="email" name="amazon_user_email"
            value="<?= View::escape((string) ($amazonBusinessForm['user_email'] ?? '')) ?>"
            placeholder="<?= SettingsUiText::e('einkauf@firma.de') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
          <small class="dg-field-hint"><?= SettingsUiText::e('E-Mail des Amazon-Business-Nutzers, der bestellen darf (Gruppe mit Ordering API).') ?></small>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'amazon_user_email';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
      <div class="dg-form-actions">
        <button type="submit" name="amazon_business_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Amazon speichern') ?></button>
        <button type="submit" name="amazon_business_test" value="1" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Verbindung testen') ?></button>
      </div>
    </form>
  <?php elseif ($lagerStrukturTab === 'orte') : ?>
    <details class="dg-notify-section"<?= $editLocation ? ' open' : '' ?>>
      <summary class="dg-notify-section__summary">
        <strong><?= $editLocation ? 'Lagerort bearbeiten' : 'Lagerort anlegen' ?></strong>
        <span class="dg-muted"><?= SettingsUiText::e('Ortkode, Adresse, Funktion') ?></span>
      </summary>
      <div class="dg-notify-section__body">
        <form class="dg-form" method="post" action="<?= View::escape($tabBase) ?>">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="lager_tab" value="orte">
          <input type="hidden" name="stock_location_save" value="1">
          <?php if ($editLocation) : ?>
            <input type="hidden" name="id" value="<?= (int) $editLocation['id'] ?>">
          <?php endif; ?>
          <div class="dg-form-grid">
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Ortkode *') ?></span>
              <input name="code" required maxlength="32" value="<?= View::escape((string) ($editLocation['code'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. WH1') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'code';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Bezeichnung') ?></span>
              <input name="name" maxlength="255" value="<?= View::escape((string) ($editLocation['name'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. Hauptlager') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'name';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
              <span><?= SettingsUiText::e('Adresse') ?></span>
              <textarea name="address" rows="2" placeholder="<?= SettingsUiText::e('Straße, PLZ Ort') ?>"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($editLocation['address'] ?? '')) ?></textarea>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'address';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
              <span><?= SettingsUiText::e('Funktion / Nutzung') ?></span>
              <input name="function_text" maxlength="500" value="<?= View::escape((string) ($editLocation['function_text'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. Baustofflager, Kühlhalle') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'function_text';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
              <span><?= SettingsUiText::e('Besonderheiten') ?></span>
              <textarea name="notes" rows="2"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($editLocation['notes'] ?? '')) ?></textarea>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'notes';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Sortierung') ?></span>
              <input type="number" name="sort_order" value="<?= (int) ($editLocation['sort_order'] ?? 0) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'sort_order';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
              <span><input type="checkbox" name="is_active" value="1"<?= !$editLocation || !empty($editLocation['is_active']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>> <?= SettingsUiText::e('Aktiv') ?></span>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'is_active';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= $editLocation ? 'Speichern' : 'Anlegen' ?></button>
            <?php if ($editLocation) : ?>
              <a class="dg-button" href="<?= View::escape($tabBase . '&lager_tab=orte') ?>"><?= SettingsUiText::e('Abbrechen') ?></a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </details>

    <section class="dg-panel">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Lagerorte') ?></h3>
      <?php if ($stockLocations === []) : ?>
        <p class="dg-muted"><?= SettingsUiText::e('Noch keine Lagerorte angelegt.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr>
                <th><?= SettingsUiText::e('Ortkode') ?></th>
                <th><?= SettingsUiText::e('Bezeichnung / Funktion') ?></th>
                <th><?= SettingsUiText::e('Hallen') ?></th>
                <th><?= SettingsUiText::e('Regale') ?></th>
                <th><?= SettingsUiText::e('Stellplätze') ?></th>
                <th><?= SettingsUiText::e('Gesamt') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($stockLocations as $loc) : ?>
                <tr>
                  <td><strong><?= View::escape((string) $loc['code']) ?></strong></td>
                  <td>
                    <?= View::escape((string) ($loc['display_label'] ?? $loc['code'])) ?>
                    <?php if (trim((string) ($loc['function_text'] ?? '')) !== '') : ?>
                      <br><span class="dg-muted"><?= View::escape((string) $loc['function_text']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?= (int) ($loc['hall_count'] ?? 0) ?></td>
                  <td><?= (int) ($loc['shelf_count'] ?? 0) ?></td>
                  <td><?= View::escape((string) ($loc['slots_summary'] ?? '—')) ?></td>
                  <td><?= (int) ($loc['place_count'] ?? 0) ?></td>
                  <td class="dg-table__actions">
                    <a class="dg-button dg-button--small" href="<?= View::escape($tabBase . '&lager_tab=orte&edit=' . (int) $loc['id']) ?>"><?= SettingsUiText::e('Bearbeiten') ?></a>
                    <form method="post" action="<?= View::escape($tabBase) ?>" class="dg-inline-form" onsubmit="return confirm('Lagerort wirklich löschen?');">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="lager_tab" value="orte">
                      <input type="hidden" name="stock_location_delete" value="1">
                      <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                      <button type="submit" class="dg-button dg-button--small dg-button--danger"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Löschen') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

  <?php elseif ($lagerStrukturTab === 'hallen') : ?>
    <form class="dg-form dg-form--inline-filter" method="get" action="/app">
      <input type="hidden" name="page" value="einstellungen">
      <input type="hidden" name="tab" value="lager-struktur">
      <input type="hidden" name="lager_tab" value="hallen">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Filter Lagerort') ?></span>
        <select name="location_id" onchange="this.form.submit()">
          <option value="0"><?= SettingsUiText::e('— alle —') ?></option>
          <?php foreach ($stockLocationOptions as $opt) : ?>
            <option value="<?= (int) $opt['id'] ?>"<?= $filterLocationId === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lager-struktur';
        $helpFieldName = 'location_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </form>

    <details class="dg-notify-section"<?= $editHall ? ' open' : '' ?>>
      <summary class="dg-notify-section__summary">
        <strong><?= $editHall ? 'Halle bearbeiten' : 'Halle anlegen' ?></strong>
        <span class="dg-muted"><?= SettingsUiText::e('Hallenkode, Nutzung, Besonderheiten') ?></span>
      </summary>
      <div class="dg-notify-section__body">
        <form class="dg-form" method="post" action="<?= View::escape($tabBase) ?>">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="lager_tab" value="hallen">
          <input type="hidden" name="stock_hall_save" value="1">
          <?php if ($editHall) : ?>
            <input type="hidden" name="id" value="<?= (int) $editHall['id'] ?>">
          <?php endif; ?>
          <div class="dg-form-grid">
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Lagerort *') ?></span>
              <select name="location_id" required<?= !$dbConnected ? ' disabled' : '' ?>>
                <option value=""><?= SettingsUiText::e('— wählen —') ?></option>
                <?php foreach ($stockLocationOptions as $opt) : ?>
                  <option value="<?= (int) $opt['id'] ?>"<?= (int) ($editHall['location_id'] ?? $filterLocationId) === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape($opt['label']) ?></option>
                <?php endforeach; ?>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'location_id';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Hallenkode *') ?></span>
              <input name="code" required maxlength="32" value="<?= View::escape((string) ($editHall['code'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. H02') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'code';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
              <span><?= SettingsUiText::e('Nutzung') ?></span>
              <input name="usage_text" maxlength="255" value="<?= View::escape((string) ($editHall['usage_text'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. Trockenlager, Katzenfutter, Tiernahrung') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'usage_text';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
              <span><?= SettingsUiText::e('Besonderheiten') ?></span>
              <textarea name="notes" rows="2"<?= !$dbConnected ? ' disabled' : '' ?>><?= View::escape((string) ($editHall['notes'] ?? '')) ?></textarea>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'notes';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Sortierung') ?></span>
              <input type="number" name="sort_order" value="<?= (int) ($editHall['sort_order'] ?? 0) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'sort_order';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
              <span><input type="checkbox" name="is_active" value="1"<?= !$editHall || !empty($editHall['is_active']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>> <?= SettingsUiText::e('Aktiv') ?></span>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'is_active';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= $editHall ? 'Speichern' : 'Anlegen' ?></button>
            <?php if ($editHall) : ?>
              <a class="dg-button" href="<?= View::escape($tabBase . '&lager_tab=hallen') ?>"><?= SettingsUiText::e('Abbrechen') ?></a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </details>

    <section class="dg-panel">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Hallen') ?></h3>
      <?php
        $hallRows = $filterLocationId > 0
            ? array_values(array_filter($stockHalls, static fn ($h) => (int) ($h['location_id'] ?? 0) === $filterLocationId))
            : $stockHalls;
      ?>
      <?php if ($hallRows === []) : ?>
        <p class="dg-muted"><?= SettingsUiText::e('Noch keine Hallen angelegt.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr>
                <th><?= SettingsUiText::e('Ort') ?></th>
                <th><?= SettingsUiText::e('Hallenkode') ?></th>
                <th><?= SettingsUiText::e('Nutzung') ?></th>
                <th><?= SettingsUiText::e('Regale') ?></th>
                <th><?= SettingsUiText::e('Stellplätze') ?></th>
                <th><?= SettingsUiText::e('Gesamt') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($hallRows as $hall) : ?>
                <tr>
                  <td><?= View::escape((string) ($hall['location_code'] ?? '')) ?></td>
                  <td><strong><?= View::escape((string) $hall['code']) ?></strong></td>
                  <td><?= View::escape((string) ($hall['usage_text'] ?? '—')) ?></td>
                  <td><?= (int) ($hall['shelf_count'] ?? 0) ?></td>
                  <td><?= View::escape((string) ($hall['slots_summary'] ?? '—')) ?></td>
                  <td><?= (int) ($hall['place_count'] ?? 0) ?></td>
                  <td class="dg-table__actions">
                    <a class="dg-button dg-button--small" href="<?= View::escape($tabBase . '&lager_tab=hallen&edit=' . (int) $hall['id']) ?>"><?= SettingsUiText::e('Bearbeiten') ?></a>
                    <form method="post" action="<?= View::escape($tabBase) ?>" class="dg-inline-form" onsubmit="return confirm('Halle wirklich löschen?');">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="lager_tab" value="hallen">
                      <input type="hidden" name="stock_hall_delete" value="1">
                      <input type="hidden" name="id" value="<?= (int) $hall['id'] ?>">
                      <button type="submit" class="dg-button dg-button--small dg-button--danger"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Löschen') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

  <?php elseif ($lagerStrukturTab === 'regale') : ?>
    <form class="dg-form dg-form--inline-filter" method="get" action="/app">
      <input type="hidden" name="page" value="einstellungen">
      <input type="hidden" name="tab" value="lager-struktur">
      <input type="hidden" name="lager_tab" value="regale">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Lagerort') ?></span>
        <select name="location_id" id="dg_lager_filter_location" onchange="this.form.submit()">
          <option value="0"><?= SettingsUiText::e('— alle —') ?></option>
          <?php foreach ($stockLocationOptions as $opt) : ?>
            <option value="<?= (int) $opt['id'] ?>"<?= $filterLocationId === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape($opt['label']) ?></option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lager-struktur';
        $helpFieldName = 'location_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Halle') ?></span>
        <select name="hall_id" onchange="this.form.submit()">
          <option value="0"><?= SettingsUiText::e('— alle —') ?></option>
          <?php foreach ($stockHalls as $hall) : ?>
            <?php if ($filterLocationId > 0 && (int) ($hall['location_id'] ?? 0) !== $filterLocationId) { continue; } ?>
            <option value="<?= (int) $hall['id'] ?>"<?= $filterHallId === (int) $hall['id'] ? ' selected' : '' ?>><?= View::escape((string) ($hall['location_code'] ?? '') . ' / ' . (string) $hall['code']) ?></option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'lager-struktur';
        $helpFieldName = 'hall_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </form>

    <details class="dg-notify-section"<?= $editShelf ? ' open' : '' ?>>
      <summary class="dg-notify-section__summary">
        <strong><?= $editShelf ? 'Regal bearbeiten' : 'Regal anlegen' ?></strong>
        <span class="dg-muted"><?= SettingsUiText::e('Regalkode und Stellplätze nach Paletten, Kartons, Einheiten') ?></span>
      </summary>
      <div class="dg-notify-section__body">
        <form class="dg-form" method="post" action="<?= View::escape($tabBase) ?>">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="lager_tab" value="regale">
          <input type="hidden" name="stock_shelf_save" value="1">
          <?php if ($editShelf) : ?>
            <input type="hidden" name="id" value="<?= (int) $editShelf['id'] ?>">
          <?php endif; ?>
          <div class="dg-form-grid">
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Lagerort *') ?></span>
              <select name="location_id" id="dg_shelf_location" required<?= !$dbConnected ? ' disabled' : '' ?>>
                <option value=""><?= SettingsUiText::e('— wählen —') ?></option>
                <?php foreach ($stockLocationOptions as $opt) : ?>
                  <option value="<?= (int) $opt['id'] ?>"<?= (int) ($editShelf['location_id'] ?? $filterLocationId) === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape($opt['label']) ?></option>
                <?php endforeach; ?>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'location_id';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Halle *') ?></span>
              <select name="hall_id" id="dg_shelf_hall" required<?= !$dbConnected ? ' disabled' : '' ?>>
                <option value=""><?= SettingsUiText::e('— wählen —') ?></option>
                <?php foreach ($stockHalls as $hall) : ?>
                  <option value="<?= (int) $hall['id'] ?>" data-location-id="<?= (int) $hall['location_id'] ?>"<?= (int) ($editShelf['hall_id'] ?? $filterHallId) === (int) $hall['id'] ? ' selected' : '' ?>><?= View::escape((string) ($hall['location_code'] ?? '') . ' / ' . (string) $hall['code']) ?></option>
                <?php endforeach; ?>
              </select>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'hall_id';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Regalkode *') ?></span>
              <input name="code" required maxlength="32" value="<?= View::escape((string) ($editShelf['code'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. R03 oder PAL-A') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'code';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Stellplätze Paletten') ?></span>
              <input type="number" name="slots_pallets" min="0" value="<?= (int) ($editShelf['slots_pallets'] ?? 0) ?>" placeholder="0"<?= !$dbConnected ? ' disabled' : '' ?>>
              <small class="dg-field-hint"><?= SettingsUiText::e('Freie Palettenplätze als Regal — Codes PAL01, PAL02 …') ?></small>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'slots_pallets';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Stellplätze Kartons') ?></span>
              <input type="number" name="slots_cartons" min="0" value="<?= (int) ($editShelf['slots_cartons'] ?? 0) ?>" placeholder="0"<?= !$dbConnected ? ' disabled' : '' ?>>
              <small class="dg-field-hint"><?= SettingsUiText::e('Codes KRT01, KRT02 …') ?></small>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'slots_cartons';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Stellplätze Einheiten') ?></span>
              <input type="number" name="slots_units" min="0" value="<?= (int) ($editShelf['slots_units'] ?? 0) ?>" placeholder="0"<?= !$dbConnected ? ' disabled' : '' ?>>
              <small class="dg-field-hint"><?= SettingsUiText::e('Codes EIN01, EIN02 …') ?></small>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'slots_units';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <p class="dg-field dg-field--wide dg-field-hint"><?= SettingsUiText::e('Mindestens eine Art mit Anzahl > 0. Ein Regal kann Paletten-, Karton- und Einheitsplätze gleichzeitig haben.') ?></p>
            <div class="dg-form-section">
      <label class="dg-field">
              <span><?= SettingsUiText::e('Sortierung') ?></span>
              <input type="number" name="sort_order" value="<?= (int) ($editShelf['sort_order'] ?? 0) ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'sort_order';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
            <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
              <span><input type="checkbox" name="is_active" value="1"<?= !$editShelf || !empty($editShelf['is_active']) ? ' checked' : '' ?><?= !$dbConnected ? ' disabled' : '' ?>> <?= SettingsUiText::e('Aktiv') ?></span>
              </label>
              <?php
              $helpFieldPage = 'einstellungen';
              $helpFieldTab = 'lager-struktur';
              $helpFieldName = 'is_active';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
          <div class="dg-form-actions">
            <button type="submit" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= $editShelf ? 'Speichern' : 'Anlegen' ?></button>
            <?php if ($editShelf) : ?>
              <a class="dg-button" href="<?= View::escape($tabBase . '&lager_tab=regale') ?>"><?= SettingsUiText::e('Abbrechen') ?></a>
            <?php endif; ?>
          </div>
        </form>

        <?php if ($editShelf) : ?>
          <p class="dg-field-hint">
            <a class="dg-button dg-button--small" target="_blank" rel="noopener"
              href="<?= View::escape($tabBase . '&download=labels&label_level=shelf&id=' . $editShelfId . '&label_format=100x50') ?>"><?= SettingsUiText::e('Regal-Etikett drucken') ?></a>
            <?php if ($shelfPlaces !== []) : ?>
              <a class="dg-button dg-button--small" target="_blank" rel="noopener"
                href="<?= View::escape($tabBase . '&download=labels&label_level=place&shelf_id=' . $editShelfId . '&label_format=62x29') ?>"><?= SettingsUiText::e('Alle Stellplatz-Etiketten') ?></a>
            <?php endif; ?>
          </p>
        <?php endif; ?>
        <?php if ($editShelf && $shelfPlaces !== []) : ?>
          <h4 class="dg-subsection-title"><?= SettingsUiText::e('Stellplätze — fest oder flexibel') ?></h4>
          <form class="dg-form" method="post" action="<?= View::escape($tabBase) ?>">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="lager_tab" value="regale">
            <input type="hidden" name="stock_places_save" value="1">
            <input type="hidden" name="shelf_id" value="<?= $editShelfId ?>">
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th><?= SettingsUiText::e('Platz') ?></th>
                    <th><?= SettingsUiText::e('Art') ?></th>
                    <th><?= SettingsUiText::e('Positionscode') ?></th>
                    <th><?= SettingsUiText::e('Strichcode') ?></th>
                    <th><?= SettingsUiText::e('Modus') ?></th>
                    <th><?= SettingsUiText::e('Fester Artikel (ID)') ?></th>
                    <th><?= SettingsUiText::e('Belegt') ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($shelfPlaces as $pi => $place) : ?>
                    <tr>
                      <td>
                        <?= View::escape((string) $place['code']) ?>
                        <input type="hidden" name="places[<?= (int) $pi ?>][id]" value="<?= (int) $place['id'] ?>">
                      </td>
                      <td><?= View::escape((string) ($place['kind_label'] ?? 'Einheit')) ?></td>
                      <td><?= View::escape((string) ($place['position_code'] ?? '')) ?></td>
                      <td><code><?= ($place['barcode'] ?? '') !== '' ? View::escape((string) $place['barcode']) : '—' ?></code></td>
                      <td>
                        <select name="places[<?= (int) $pi ?>][place_mode]"<?= !$dbConnected ? ' disabled' : '' ?>>
                          <option value="flexible"<?= ($place['place_mode'] ?? '') === 'flexible' ? ' selected' : '' ?>>flexibel</option>
                          <option value="fixed"<?= ($place['place_mode'] ?? '') === 'fixed' ? ' selected' : '' ?>>fest</option>
                        </select>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'lager-struktur';
  $helpFieldName = 'places[][place_mode]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
                      </td>
                      <td>
                        <input type="number" name="places[<?= (int) $pi ?>][fixed_article_id]" min="0" value="<?= (int) ($place['fixed_article_id'] ?? 0) ?>" placeholder="<?= SettingsUiText::e('Artikel-ID') ?>"<?= !$dbConnected ? ' disabled' : '' ?>>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'lager-struktur';
  $helpFieldName = 'places[][fixed_article_id]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
                      </td>
                      <td><?= !empty($place['is_occupied']) ? 'ja' : 'nein' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="dg-form-actions">
              <button type="submit" class="dg-button"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Platz-Modi speichern') ?></button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </details>

    <section class="dg-panel">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Regale') ?></h3>
      <?php
        $shelfRows = $stockShelves;
        if ($filterHallId > 0) {
            $shelfRows = array_values(array_filter($shelfRows, static fn ($s) => (int) ($s['hall_id'] ?? 0) === $filterHallId));
        } elseif ($filterLocationId > 0) {
            $shelfRows = array_values(array_filter($shelfRows, static fn ($s) => (int) ($s['location_id'] ?? 0) === $filterLocationId));
        }
      ?>
      <?php if ($shelfRows === []) : ?>
        <p class="dg-muted"><?= SettingsUiText::e('Noch keine Regale angelegt.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table dg-table--compact">
            <thead>
              <tr>
                <th><?= SettingsUiText::e('Ort / Halle') ?></th>
                <th><?= SettingsUiText::e('Code') ?></th>
                <th><?= SettingsUiText::e('Stellplätze') ?></th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($shelfRows as $shelf) : ?>
                <tr>
                  <td><?= View::escape((string) ($shelf['location_code'] ?? '') . ' / ' . (string) ($shelf['hall_code'] ?? '')) ?></td>
                  <td><strong><?= View::escape((string) $shelf['code']) ?></strong></td>
                  <td><?= View::escape((string) ($shelf['capacity_summary'] ?? '—')) ?></td>
                  <td class="dg-table__actions">
                    <a class="dg-button dg-button--small" href="<?= View::escape($tabBase . '&lager_tab=regale&edit=' . (int) $shelf['id']) ?>"><?= SettingsUiText::e('Bearbeiten') ?></a>
                    <form method="post" action="<?= View::escape($tabBase) ?>" class="dg-inline-form" onsubmit="return confirm('Regal wirklich löschen?');">
                      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
                      <input type="hidden" name="lager_tab" value="regale">
                      <input type="hidden" name="stock_shelf_delete" value="1">
                      <input type="hidden" name="id" value="<?= (int) $shelf['id'] ?>">
                      <button type="submit" class="dg-button dg-button--small dg-button--danger"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Löschen') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

  <?php elseif ($lagerStrukturTab === 'etiketten') : ?>
    <?php
      $labelLevel = StockLabelService::sanitizeLevel((string) ($_GET['label_level'] ?? StockLabelService::LEVEL_PLACE));
      $labelFormat = StockLabelService::sanitizeFormat((string) ($_GET['label_format'] ?? 'avery-l7163'));
      $labelLocationId = (int) ($_GET['location_id'] ?? 0);
      $labelHallId = (int) ($_GET['hall_id'] ?? 0);
      $labelShelfId = (int) ($_GET['shelf_id'] ?? 0);
      $labelPrintBase = $tabBase . '&download=labels';
    ?>
    <section class="dg-panel">
      <h3 class="dg-subsection-title"><?= SettingsUiText::e('Strichcode-Etiketten drucken') ?></h3>
      <p class="dg-field-hint">
        <?= SettingsUiText::e('Aufkleber mit lesbarem Code und Strichcode (CODE128). Inhalt je Ebene:') ?>
        <strong><?= SettingsUiText::e('Lagerort') ?></strong> <?= SettingsUiText::e('nur Ortkode ·') ?> <strong><?= SettingsUiText::e('Halle') ?></strong> <?= SettingsUiText::e('Ort-Halle ·') ?>
        <strong><?= SettingsUiText::e('Regal') ?></strong> <?= SettingsUiText::e('Ort-Halle-Regal ·') ?> <strong><?= SettingsUiText::e('Stellplatz') ?></strong> <?= SettingsUiText::e('vollständiger Positionscode inkl. PAL/KRT/EIN.
        Die Vorschau zeigt das Etikettenformat — Skalierung und Rand stellen Sie in der Druckersoftware ein.') ?>
        <strong><?= SettingsUiText::e('Bogen A4') ?></strong> <?= SettingsUiText::e('= normales Papier (210×297 mm) mit vielen kleinen Etiketten; die mm-Angabe ist die Größe') ?> <em>eines</em> <?= SettingsUiText::e('Aufklebers, nicht A4 pro Code.') ?>
      </p>

      <form class="dg-form dg-form-grid" method="get" action="/app" target="_blank">
        <input type="hidden" name="page" value="einstellungen">
        <input type="hidden" name="tab" value="lager-struktur">
        <input type="hidden" name="download" value="labels">
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Ebene *') ?></span>
          <select name="label_level" id="dg_label_level">
            <?php foreach (StockLabelService::levelOptions() as $levelKey => $levelLabel) : ?>
              <option value="<?= View::escape($levelKey) ?>"<?= $labelLevel === $levelKey ? ' selected' : '' ?>><?= View::escape($levelLabel) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'label_level';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Etikettenformat *') ?></span>
          <select name="label_format">
            <?php foreach (StockLabelService::formatPresets() as $formatKey => $format) : ?>
              <option value="<?= View::escape($formatKey) ?>"<?= $labelFormat === $formatKey ? ' selected' : '' ?>><?= View::escape((string) ($format['label'] ?? $formatKey)) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'label_format';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Lagerort') ?></span>
          <select name="location_id" id="dg_label_location">
            <option value="0"><?= SettingsUiText::e('— alle —') ?></option>
            <?php foreach ($stockLocationOptions as $opt) : ?>
              <option value="<?= (int) $opt['id'] ?>"<?= $labelLocationId === (int) $opt['id'] ? ' selected' : '' ?>><?= View::escape($opt['label']) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'location_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Halle') ?></span>
          <select name="hall_id" id="dg_label_hall">
            <option value="0"><?= SettingsUiText::e('— alle —') ?></option>
            <?php foreach ($stockHalls as $hall) : ?>
              <?php if ($labelLocationId > 0 && (int) ($hall['location_id'] ?? 0) !== $labelLocationId) { continue; } ?>
              <option value="<?= (int) $hall['id'] ?>" data-location-id="<?= (int) ($hall['location_id'] ?? 0) ?>"<?= $labelHallId === (int) $hall['id'] ? ' selected' : '' ?>><?= View::escape((string) ($hall['location_code'] ?? '') . ' / ' . (string) $hall['code']) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'hall_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-form-section">
      <label class="dg-field">
          <span><?= SettingsUiText::e('Regal') ?></span>
          <select name="shelf_id" id="dg_label_shelf">
            <option value="0"><?= SettingsUiText::e('— alle —') ?></option>
            <?php foreach ($stockShelves as $shelf) : ?>
              <?php
                if ($labelLocationId > 0 && (int) ($shelf['location_id'] ?? 0) !== $labelLocationId) { continue; }
                if ($labelHallId > 0 && (int) ($shelf['hall_id'] ?? 0) !== $labelHallId) { continue; }
              ?>
              <option value="<?= (int) $shelf['id'] ?>" data-hall-id="<?= (int) ($shelf['hall_id'] ?? 0) ?>" data-location-id="<?= (int) ($shelf['location_id'] ?? 0) ?>"<?= $labelShelfId === (int) $shelf['id'] ? ' selected' : '' ?>><?= View::escape((string) ($shelf['position_prefix'] ?? $shelf['code'])) ?></option>
            <?php endforeach; ?>
          </select>
          </label>
          <?php
          $helpFieldPage = 'einstellungen';
          $helpFieldTab = 'lager-struktur';
          $helpFieldName = 'shelf_id';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
        <div class="dg-field dg-field--actions dg-field--wide">
          <button type="submit" class="dg-button dg-button--primary"><?= SettingsUiText::e('Vorschau / Drucken') ?></button>
        </div>
      </form>
    </section>
  <?php endif; ?>
</div>
