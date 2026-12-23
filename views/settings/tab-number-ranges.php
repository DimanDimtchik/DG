<?php
/**
 * @var string $numberRangeType
 * @var array<string, mixed> $numberRangeDoc
 * @var array<string, string> $numberRangeTypes
 * @var bool $dbConnected
 * @var list<array<string, mixed>> $numberRangeHistory
 */
$referenceGroups = InvoiceNumberTokens::referenceGroups();
$numberBases = InvoiceNumberTokens::numberBases();
$countryCodes = CountryCodes::all();
$preview = NumberRangeSettings::preview($numberRangeType);
$seqDecimal = InvoiceNumberBuilder::sequenceCounter($numberRangeDoc);
$seqDisplay = InvoiceNumberBuilder::formatSequenceValue(
    $seqDecimal,
    (string) ($numberRangeDoc['number_display'] ?? 'decimal'),
    (int) ($numberRangeDoc['number_pad'] ?? 0)
);
$usesCountry = InvoiceNumberTokens::usesCountryPlaceholder($numberRangeDoc);
$typeLabel = $numberRangeTypes[$numberRangeType] ?? $numberRangeType;
$typeGroups = NumberRangeSettings::typeGroups();
$historyActive = array_values(array_filter(
    $numberRangeHistory,
    static fn(array $row): bool => !empty($row['is_active'])
));
$historyArchive = array_values(array_filter(
    $numberRangeHistory,
    static fn(array $row): bool => empty($row['is_active'])
));
?>
<form
  class="dg-form"
  method="post"
  action="<?= View::escape(SettingsRegistry::tabUrl('nummernkreise') . '&ntype=' . rawurlencode($numberRangeType)) ?>"
  id="dg-number-range-form"
  data-number-range-form
>
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="number_range_type" value="<?= View::escape($numberRangeType) ?>">

  <?php if (!$dbConnected) : ?>
    <div class="dg-flash dg-flash--warning">
      <?= SettingsUiText::e('Zum Speichern ist eine funktionierende') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('datenbank')) ?>"><?= SettingsUiText::e('Datenbankverbindung') ?></a> erforderlich.
    </div>
  <?php endif; ?>

  <p class="dg-lead">
    <?= SettingsUiText::e('Belegnummer aus Prefix, Nummer und Suffix. Schreiben Sie Platzhalter direkt ins Feld — z. B.') ?>
    <code><?= SettingsUiText::e('RE-{JJJJ}-') ?></code> + <code>{NR}</code> + <code><?= SettingsUiText::e('-{LAND}') ?></code><?= SettingsUiText::e('.
    Groß-/Kleinschreibung ist egal (') ?><code>{jj}</code> = <code>{JJ}</code><?= SettingsUiText::e('). Der Zähler für') ?> <code>{NR}</code> <?= SettingsUiText::e('wird intern dezimal geführt (+1 bei Vergabe).') ?>
  </p>

  <nav class="dg-subtabs" aria-label="<?= SettingsUiText::e('Nummernkreis-Typ') ?>">
    <?php foreach ($typeGroups as $groupLabel => $groupTypes) : ?>
      <div class="dg-subtabs__group">
        <span class="dg-subtabs__group-label"><?= View::escape($groupLabel) ?></span>
        <?php foreach ($groupTypes as $typeKey) : ?>
          <?php if (!isset($numberRangeTypes[$typeKey])) { continue; } ?>
          <?php $typeName = $numberRangeTypes[$typeKey]; ?>
          <a
            href="<?= View::escape(SettingsRegistry::tabUrl('nummernkreise') . '&ntype=' . rawurlencode($typeKey)) ?>"
            class="dg-subtabs__link<?= $numberRangeType === $typeKey ? ' is-active' : '' ?>"
            <?= $numberRangeType === $typeKey ? 'aria-current="page"' : '' ?>
          ><?= View::escape($typeName) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="dg-number-range-doc">
    <h3 class="dg-subsection-title"><?= View::escape($typeLabel) ?></h3>

    <section class="dg-number-range-codes" aria-label="<?= SettingsUiText::e('Verfügbare Platzhalter') ?>">
      <h4 class="dg-subsection-title"><?= SettingsUiText::e('Code-Kürzel') ?></h4>
      <p class="dg-field-hint"><?= SettingsUiText::e('Klick auf ein Kürzel fügt es in das zuletzt fokussierte Feld ein (Prefix, Nummer oder Suffix).') ?></p>
      <?php foreach ($referenceGroups as $group) : ?>
        <div class="dg-number-range-code-group">
          <h5 class="dg-number-range-code-group__title"><?= View::escape((string) $group['title']) ?></h5>
          <ul class="dg-number-range-code-list">
            <?php foreach ($group['items'] as $item) : ?>
              <li class="dg-number-range-code-list__item">
                <span class="dg-number-range-code-list__label"><?= View::escape((string) $item['label']) ?></span>
                <span class="dg-number-range-code-list__codes">
                  <?php foreach ($item['codes'] as $codeIndex => $code) : ?>
                    <?php if ($codeIndex > 0) : ?><span class="dg-number-range-code-list__sep">oder</span><?php endif; ?>
                    <button type="button" class="dg-code-chip" data-insert-code="<?= View::escape($code) ?>"><?= View::escape($code) ?></button>
                  <?php endforeach; ?>
                  <?php if (!empty($item['hint'])) : ?>
                    <span class="dg-number-range-code-list__example">→ <?= View::escape((string) $item['hint']) ?></span>
                  <?php endif; ?>
                </span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endforeach; ?>
    </section>

    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Prefix') ?></span>
        <input
          type="text"
          class="dg-input"
          name="number_range[prefix]"
          value="<?= View::escape((string) ($numberRangeDoc['prefix'] ?? '')) ?>"
          placeholder="<?= SettingsUiText::e('z. B. RE-{JJJJ}-') ?>"
          data-number-range-part
        >
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[prefix]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Nummer') ?></span>
        <input
          type="text"
          class="dg-input"
          name="number_range[number_pattern]"
          value="<?= View::escape((string) ($numberRangeDoc['number_pattern'] ?? '{NR}')) ?>"
          placeholder="{NR}"
          data-number-range-part
        >
        <small class="dg-field-hint"><?= SettingsUiText::e('Laufende Nummer über') ?> <code>{NR}</code> <?= SettingsUiText::e('— Format unten (Dezimal/Hex, führende Nullen).') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[number_pattern]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Suffix') ?></span>
        <input
          type="text"
          class="dg-input"
          name="number_range[suffix]"
          value="<?= View::escape((string) ($numberRangeDoc['suffix'] ?? '')) ?>"
          placeholder="<?= SettingsUiText::e('z. B. -{LAND}') ?>"
          data-number-range-part
        >
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[suffix]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Aktueller Zählerstand') ?></span>
        <input
          type="number"
          min="0"
          step="1"
          class="dg-input dg-input--small"
          name="number_range[counter]"
          value="<?= View::escape((string) ($numberRangeDoc['counter'] ?? '1')) ?>"
          data-number-range-counter
        >
        <small class="dg-field-hint" data-number-range-counter-hint>
          Dezimal <?= View::escape((string) $seqDecimal) ?> → Anzeige für <code>{NR}</code>: <?= View::escape($seqDisplay) ?>
        </small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[counter]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Zähler-Darstellung für') ?> <code>{NR}</code></span>
        <select name="number_range[number_display]" data-number-range-display>
          <?php foreach ($numberBases as $baseKey => $baseLabel) : ?>
            <option value="<?= View::escape($baseKey) ?>"<?= ($numberRangeDoc['number_display'] ?? 'decimal') === $baseKey ? ' selected' : '' ?>>
              <?= View::escape($baseLabel) ?>
            </option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[number_display]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Mindestlänge (Dezimal, führende Nullen)') ?></span>
        <input
          type="number"
          min="0"
          max="12"
          step="1"
          class="dg-input dg-input--small"
          name="number_range[number_pad]"
          value="<?= View::escape((string) (int) ($numberRangeDoc['number_pad'] ?? 0)) ?>"
          data-number-range-pad
        >
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[number_pad]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Standard-Länderkürzel für') ?> <code>{LAND}</code></span>
        <select name="number_range[country_code]" data-number-range-country>
          <?php
            $selectedCountry = strtoupper((string) ($numberRangeDoc['country_code'] ?? 'DE'));
            $countries = $countryCodes;
            if (isset($countries['DE'])) {
                echo '<option value="DE"' . ($selectedCountry === 'DE' ? ' selected' : '') . '>DE – ' . View::escape($countries['DE']) . '</option>';
                unset($countries['DE']);
            }
            foreach ($countries as $code => $name) :
          ?>
            <option value="<?= View::escape($code) ?>"<?= $selectedCountry === $code ? ' selected' : '' ?>>
              <?= View::escape($code . ' – ' . $name) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint" id="dg-number-range-country-hint"<?= $usesCountry ? '' : ' hidden' ?>>
          <?= SettingsUiText::e('Wird verwendet, wenn') ?> <code>{LAND}</code> <?= SettingsUiText::e('in Prefix, Nummer oder Suffix steht.') ?>
        </small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'nummernkreise';
        $helpFieldName = 'number_range[country_code]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <fieldset class="dg-form-section dg-field dg-field--wide dg-number-range-increment">
      <legend><?= SettingsUiText::e('Erhöhen bei nächster Nummer') ?></legend>
      <label><input type="radio" name="number_range[increment_part]" value="prefix"<?= ($numberRangeDoc['increment_part'] ?? 'number') === 'prefix' ? ' checked' : '' ?>> <?= SettingsUiText::e('Prefix') ?></label>
      <label><input type="radio" name="number_range[increment_part]" value="number"<?= ($numberRangeDoc['increment_part'] ?? 'number') === 'number' ? ' checked' : '' ?>> <?= SettingsUiText::e('Nummer (Standard)') ?></label>
      <label><input type="radio" name="number_range[increment_part]" value="suffix"<?= ($numberRangeDoc['increment_part'] ?? 'number') === 'suffix' ? ' checked' : '' ?>> <?= SettingsUiText::e('Suffix') ?></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'nummernkreise';
  $helpFieldName = 'number_range[increment_part]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
    </fieldset>

    <p class="dg-field dg-field--wide">
      <span class="dg-field__label"><?= SettingsUiText::e('Vorschau') ?></span>
      <code class="dg-number-range-preview" id="dg-number-range-preview"><?= View::escape($preview) ?></code>
    </p>
  </div>

  <div class="dg-form-actions">
    <button type="submit" name="number_ranges_save" value="1" class="dg-button dg-button--primary"<?= !$dbConnected ? ' disabled' : '' ?>><?= SettingsUiText::e('Nummernkreis speichern') ?></button>
  </div>
</form>

<section class="dg-panel dg-number-range-history">
  <h3 class="dg-subsection-title"><?= SettingsUiText::e('Frühere Formeln') ?></h3>
  <p class="dg-field-hint">
    <?= SettingsUiText::e('Einträge entstehen beim Speichern, wenn sich die Formel gegenüber dem bisherigen Stand ändert.') ?>
  </p>

  <?php if ($numberRangeHistory === []) : ?>
    <p class="dg-muted"><?= SettingsUiText::e('Noch keine früheren Formeln archiviert.') ?></p>
  <?php else : ?>
    <div class="dg-notify-accordion" id="dg-number-range-history">
      <details class="dg-notify-section">
        <summary class="dg-notify-section__summary">
          <strong>Aktiv<?= $historyActive !== [] ? ' (' . count($historyActive) . ')' : '' ?></strong>
          <span class="dg-muted">Aktuell gültige Formel für <?= View::escape($typeLabel) ?></span>
        </summary>
        <div class="dg-notify-section__body">
          <?php View::partial('settings/partials/number-range-history-table', [
              'historyRows' => $historyActive,
              'showTypeColumn' => false,
          ]); ?>
        </div>
      </details>

      <details class="dg-notify-section">
        <summary class="dg-notify-section__summary">
          <strong>Archiv<?= $historyArchive !== [] ? ' (' . count($historyArchive) . ')' : '' ?></strong>
          <span class="dg-muted"><?= SettingsUiText::e('Beendete Formeln mit Zeitraum und Zählerstand') ?></span>
        </summary>
        <div class="dg-notify-section__body">
          <?php View::partial('settings/partials/number-range-history-table', [
              'historyRows' => $historyArchive,
              'showTypeColumn' => false,
          ]); ?>
        </div>
      </details>
    </div>
  <?php endif; ?>
</section>

<?php
$paymentReferenceFormula = PaymentReferenceFormula::formula();
$paymentReferenceTokens = PaymentReferenceFormula::tokens();
$paymentReferencePreview = PaymentReferenceFormula::resolve($paymentReferenceFormula, [
    'invoice_number' => 'R-2026-0815',
    'invoice_date' => date('Y-m-d'),
    'customer_number' => 'K-4711',
    'company_name' => CompanySettings::displayName() ?: 'Meine Firma',
    'supplier_name' => 'Muster Lieferant GmbH',
    'amount' => 199.00,
]);
?>
<section class="dg-panel dg-payment-reference">
  <h3 class="dg-subsection-title"><?= SettingsUiText::e('Verwendungszweck für Überweisungen') ?></h3>
  <p class="dg-lead">
    <?= SettingsUiText::e('Formel für den Verwendungszweck, wenn aus einem offenen Lieferantenbeleg eine Überweisung vorbereitet wird.
    Platzhalter in eckigen Klammern') ?> <code>[…]</code> <?= SettingsUiText::e('entfallen automatisch, wenn der Wert leer ist
    (z. B.') ?> <code><?= SettingsUiText::e('[ / KdNr {KUNDENNR}]') ?></code>).
  </p>

  <form
    class="dg-form"
    method="post"
    action="<?= View::escape(SettingsRegistry::tabUrl('nummernkreise')) ?>"
    id="dg-payment-reference-form"
  >
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

    <section class="dg-number-range-codes" aria-label="<?= SettingsUiText::e('Verfügbare Platzhalter') ?>">
      <h4 class="dg-subsection-title"><?= SettingsUiText::e('Code-Kürzel') ?></h4>
      <ul class="dg-number-range-code-list">
        <?php foreach ($paymentReferenceTokens as $code => $desc) : ?>
          <li class="dg-number-range-code-list__item">
            <span class="dg-number-range-code-list__codes">
              <button type="button" class="dg-code-chip" data-insert-reference="<?= View::escape($code) ?>"><?= View::escape($code) ?></button>
            </span>
            <span class="dg-number-range-code-list__label"><?= View::escape($desc) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
      <span><?= SettingsUiText::e('Formel') ?></span>
      <input
        type="text"
        class="dg-input"
        name="payment_reference_formula"
        id="dg-payment-reference-input"
        value="<?= View::escape($paymentReferenceFormula) ?>"
        placeholder="<?= SettingsUiText::e('RE {RENR} vom {REDATUM}[ / KdNr {KUNDENNR}] / {FIRMA}') ?>"
      >
      <small class="dg-field-hint">
        <?= SettingsUiText::e('Beispiel:') ?> <code class="dg-payment-reference-preview" id="dg-payment-reference-preview"><?= View::escape($paymentReferencePreview) ?></code>
      </small>
      </label>
      <?php
      $helpFieldPage = 'einstellungen';
      $helpFieldTab = 'nummernkreise';
      $helpFieldName = 'payment_reference_formula';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>

    <div class="dg-form-actions">
      <button type="submit" name="payment_reference_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Verwendungszweck-Formel speichern') ?></button>
    </div>
  </form>
</section>

<script>
  <?= SettingsUiText::e('(function () {
    var input = document.getElementById(\'dg-payment-reference-input\');
    if (!input) { return; }
    document.querySelectorAll(\'[data-insert-reference]\').forEach(function (btn) {
      btn.addEventListener(\'click\', function () {
        var code = btn.getAttribute(\'data-insert-reference\');
        var start = input.selectionStart != null ? input.selectionStart : input.value.length;
        var end = input.selectionEnd != null ? input.selectionEnd : input.value.length;
        input.value = input.value.slice(0, start) + code + input.value.slice(end);
        input.focus();
        input.selectionStart = input.selectionEnd = start + code.length;
      });
    });
  })();') ?>
</script>
