<?php
/** @var array<string, string> $companyConfig */
/** @var array<string, mixed> $companyExtended */
$ext = $companyExtended;
$bgData = $ext['bg_data'] ?? [];
$institutions = $ext['institutions'] ?? [];
$employmentAgency = $ext['employment_agency'] ?? [];
$finanzaemter = $ext['finanzaemter'] ?? [CompanyExtendedSettings::emptyFinanzamtRow()];
$professionalChambers = $ext['professional_chambers'] ?? [CompanyExtendedSettings::emptyOrgRow(true)];
$tradeAssociations = $ext['trade_associations'] ?? [CompanyExtendedSettings::emptyOrgRow(true)];
$memberships = $ext['memberships'] ?? [CompanyExtendedSettings::emptyMembershipRow()];
$taxNumbers = $ext['tax_numbers'] ?? [];
$tradeRegister = $ext['trade_register'] ?? ['court' => '', 'number' => ''];
$finanzamtResolved = $ext['finanzamt_resolved'] ?? [];
$addresses = $ext['addresses'] ?? [CompanyExtendedSettings::emptyAddressRow()];
$owners = $ext['owners'] ?? [CompanyExtendedSettings::emptyOwnerRow()];
$bankAccounts = $ext['bank_accounts'] ?? [BankAccountTypes::emptyAccount()];
$bankTypes = BankAccountTypes::labels();
$ownerUserOptions = CompanyExtendedSettings::ownerUserOptions();
$activeEmployeeCount = CompanyExtendedSettings::activeEmployeeCount();
$displayEmployeeCount = CompanyExtendedSettings::displayEmployeeCount($ext);
$ownersShareTotal = 0.0;
foreach ($owners as $ownerRow) {
    $ownersShareTotal += (float) str_replace(',', '.', (string) ($ownerRow['share_percent'] ?? 0));
}
$bgCarrierOptions = UvCarriers::select_options();
$bgCarrierKey = (string) ($bgData['carrier_key'] ?? '');
$industryUvSuggestion = !empty($ext['industry']) ? UvCarriers::suggest_for_industry((string) $ext['industry']) : '';
$institutionLabels = [
    'ihk' => 'Industrie- und Handelskammer (IHK)',
    'hwk' => 'Handwerkskammer (HWK)',
    'union' => 'Gewerkschaft',
    'works_council' => 'Betriebsrat',
];
$countFilledByName = static function (array $rows, string $key = 'name'): int {
    $count = 0;
    foreach ($rows as $row) {
        if (trim((string) ($row[$key] ?? '')) !== '') {
            ++$count;
        }
    }
    return $count;
};
$stammdatenParts = array_filter([
    trim($companyConfig['name']),
    trim($companyConfig['city']),
    trim($companyConfig['email']),
]);
$stammdatenSummary = $stammdatenParts !== [] ? implode(' · ', $stammdatenParts) : 'Noch nicht ausgefüllt';
$filledOwners = $countFilledByName($owners);
$ownersSummaryParts = [];
if ($filledOwners > 0) {
    $ownersSummaryParts[] = $filledOwners === 1 ? '1 Inhaber' : $filledOwners . ' Inhaber';
}
if ($ownersShareTotal > 0) {
    $ownersSummaryParts[] = 'Summe ' . number_format($ownersShareTotal, 0, ',', '.') . ' %';
}
$ownersSummary = $ownersSummaryParts !== [] ? implode(' · ', $ownersSummaryParts) : 'Keine Inhaber';
$filledAddresses = 0;
foreach ($addresses as $addr) {
    if (trim((string) ($addr['street'] ?? '')) !== '' || trim((string) ($addr['city'] ?? '')) !== '') {
        ++$filledAddresses;
    }
}
$addressesSummary = $filledAddresses > 0
    ? ($filledAddresses === 1 ? '1 Standort' : $filledAddresses . ' Standorte')
    : 'Keine Standorte';
$taxSummaryParts = [];
$estTax = trim((string) ($taxNumbers['est'] ?? $companyConfig['tax_number'] ?? ''));
if ($estTax !== '') {
    $taxSummaryParts[] = 'ESt: ' . $estTax;
}
$filledFinanzaemter = $countFilledByName($finanzaemter);
if ($filledFinanzaemter > 0) {
    $taxSummaryParts[] = $filledFinanzaemter === 1 ? '1 Finanzamt' : $filledFinanzaemter . ' Finanzämter';
}
$taxSpecial = is_array($ext['tax_special_cases'] ?? null) ? $ext['tax_special_cases'] : [];
$ku = is_array($taxSpecial['kleinunternehmer'] ?? null) ? $taxSpecial['kleinunternehmer'] : [];
$pv = is_array($taxSpecial['photovoltaik'] ?? null) ? $taxSpecial['photovoltaik'] : [];
$rc13b = is_array($taxSpecial['reverse_charge_13b'] ?? null) ? $taxSpecial['reverse_charge_13b'] : [];
$taxFree4 = is_array($taxSpecial['tax_free_4'] ?? null) ? $taxSpecial['tax_free_4'] : [];
if (!empty($ku['enabled'])) {
    $taxSummaryParts[] = 'Kleinunternehmer § 19';
} elseif (!empty($pv['enabled']) || !empty($rc13b['enabled']) || !empty($taxFree4['enabled'])) {
    $taxSummaryParts[] = 'USt-Sonderfälle';
}
$taxSummary = $taxSummaryParts !== [] ? implode(' · ', $taxSummaryParts) : 'Noch keine Steuerdaten';
$uvCarrier = $bgCarrierKey !== '' ? UvCarriers::get($bgCarrierKey) : null;
$uvSummary = $uvCarrier ? ($uvCarrier['short'] . ' – ' . $uvCarrier['name']) : 'Nicht zugeordnet';
$employmentParts = array_filter([
    trim((string) ($employmentAgency['name'] ?? '')),
    trim((string) ($employmentAgency['betriebsnummer'] ?? '')) !== ''
        ? 'BN ' . trim((string) ($employmentAgency['betriebsnummer'] ?? ''))
        : '',
]);
$employmentSummary = $employmentParts !== [] ? implode(' · ', $employmentParts) : 'Noch nicht ausgefüllt';
$filledInstitutions = $countFilledByName($institutions);
$institutionsSummary = $filledInstitutions > 0
    ? ($filledInstitutions === 1 ? '1 Eintrag' : $filledInstitutions . ' Einträge')
    : 'Keine Kammern hinterlegt';
$filledProfChambers = $countFilledByName($professionalChambers);
$profChambersSummary = $filledProfChambers > 0
    ? ($filledProfChambers === 1 ? '1 Kammer' : $filledProfChambers . ' Kammern')
    : 'Keine Kammern';
$filledTradeAssoc = $countFilledByName($tradeAssociations);
$tradeAssocSummary = $filledTradeAssoc > 0
    ? ($filledTradeAssoc === 1 ? '1 Verband' : $filledTradeAssoc . ' Verbände')
    : 'Keine Verbände';
$filledMemberships = $countFilledByName($memberships);
$membershipsSummary = $filledMemberships > 0
    ? ($filledMemberships === 1 ? '1 Mitgliedschaft' : $filledMemberships . ' Mitgliedschaften')
    : 'Keine Mitgliedschaften';
$filledBanks = 0;
foreach ($bankAccounts as $account) {
    if (trim((string) ($account['iban'] ?? '')) !== '' || trim((string) ($account['bank_name'] ?? '')) !== '') {
        ++$filledBanks;
    }
}
$bankSummary = $filledBanks > 0
    ? ($filledBanks === 1 ? '1 Konto' : $filledBanks . ' Konten')
    : 'Keine Bankverbindung';
?>
<form class="dg-form dg-company-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>">
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">

  <p class="dg-lead">
    <?= SettingsUiText::e('Diese Angaben gelten im CRM als') ?> <strong><?= SettingsUiText::e('Ihre Firma') ?></strong> <?= SettingsUiText::e('— u. a. als') ?>
    <strong><?= SettingsUiText::e('Absendername und Absender-Adresse') ?></strong> <?= SettingsUiText::e('für E-Mails sowie für Behörden, Kammern und Versicherungsträger.') ?>
  </p>

  <div class="dg-dept-accordion__toolbar">
    <button type="button" class="dg-button dg-button--small" id="dg-company-expand-all"><?= SettingsUiText::e('Alle aufklappen') ?></button>
    <button type="button" class="dg-button dg-button--small" id="dg-company-collapse-all"><?= SettingsUiText::e('Alle zuklappen') ?></button>
  </div>

  <div id="dg-company-accordion" class="dg-dept-accordion">

  <section class="dg-dept-card is-open" data-dept-card data-company-section="stammdaten">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="true">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Stammdaten') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($stammdatenSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Firmenname *') ?></span>
        <input type="text" name="name" value="<?= View::escape($companyConfig['name']) ?>" required translate="no">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Firmen-ID (Kürzel)') ?></span>
        <input type="text" name="company_id" value="<?= View::escape($companyConfig['company_id'] ?? '') ?>" maxlength="20" placeholder="<?= SettingsUiText::e('z. B. GOM') ?>" autocapitalize="characters">
        <small class="dg-field-hint"><?= SettingsUiText::e('Für Nummernkreis-Platzhalter') ?> <code>{FIRMA}</code><?= SettingsUiText::e('. Leer lassen: beim Speichern wird das Kürzel aus dem Firmennamen gesetzt, z. B. „Dietrich Ganz OM“ →') ?> <code>DGOM</code>.</small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'company_id';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Rechtlicher Name') ?></span>
        <input type="text" name="legal_name" value="<?= View::escape((string) ($ext['legal_name'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'legal_name';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Unternehmenstyp') ?></span>
        <select name="company_type">
          <option value=""><?= SettingsUiText::e('— Bitte wählen —') ?></option>
          <?php foreach (CompanyTypes::labels() as $typeKey => $typeLabel) : ?>
            <option value="<?= View::escape($typeKey) ?>"<?= ($ext['company_type'] ?? '') === $typeKey ? ' selected' : '' ?>><?= View::escape($typeLabel) ?></option>
          <?php endforeach; ?>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'company_type';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Gewinnermittlung') ?></span>
        <select name="gewinnermittlung">
          <?php foreach (UmfirmierungService::GEWINNERMITTLUNG as $gKey => $gLabel) : ?>
            <option value="<?= View::escape($gKey) ?>"<?= ($ext['gewinnermittlung'] ?? '') === $gKey ? ' selected' : '' ?>><?= View::escape($gLabel) ?></option>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint"><?= SettingsUiText::e('Steuert Hinweise (EÜR vs. Bilanz). Keine automatische Buchungsumstellung.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'gewinnermittlung';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('E-Mail *') ?></span>
        <input type="email" name="email" data-email-assist="1" autocomplete="email" value="<?= View::escape($companyConfig['email']) ?>" required placeholder="<?= SettingsUiText::e('info@firma.de') ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'email';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Telefon') ?></span>
        <input type="tel" name="phone" data-phone-assist="1" autocomplete="tel" inputmode="tel" value="<?= View::escape($companyConfig['phone']) ?>" placeholder="030 123456">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'phone';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Website') ?></span>
        <input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="website" value="<?= View::escape($companyConfig['website']) ?>" placeholder="ganz-om.de">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'website';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Straße') ?></span>
        <input type="text" name="street" value="<?= View::escape($companyConfig['street']) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'street';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span>PLZ</span>
        <input type="text" name="postal" value="<?= View::escape($companyConfig['postal']) ?>" data-company-postal>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'postal';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Ort') ?></span>
        <input type="text" name="city" value="<?= View::escape($companyConfig['city']) ?>" data-company-city>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'city';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Land') ?></span>
        <input type="text" name="country" value="<?= View::escape($companyConfig['country']) ?>" maxlength="2">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'country';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Branche') ?></span>
        <select name="industry" id="dg-company-industry">
          <option value=""><?= SettingsUiText::e('— Bitte wählen —') ?></option>
          <?php foreach (IndustryBranches::groups() as $group => $items) : ?>
            <optgroup label="<?= View::escape($group) ?>">
              <?php foreach ($items as $key => $item) : ?>
                <option value="<?= View::escape($key) ?>"<?= ($ext['industry'] ?? '') === $key ? ' selected' : '' ?>>
                  <?= View::escape($item['label']) ?> (WZ <?= View::escape($item['wz']) ?>, <?= View::escape($item['bg']) ?>)
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <small class="dg-field-hint"><?= SettingsUiText::e('Orientierung an Finanzamt (WZ) und Berufsgenossenschaft.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'industry';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Anzahl Mitarbeiter') ?></span>
        <div class="dg-radio-row">
          <label class="dg-field dg-field--check">
            <input type="radio" name="employee_count_mode" value="auto"<?= ($ext['employee_count_mode'] ?? 'auto') !== 'manual' ? ' checked' : '' ?>>
            <span>Automatisch (<?= (int) $activeEmployeeCount ?> aktive Mitarbeiter-Kontakte)</span>
          </label>
          <label class="dg-field dg-field--check">
            <input type="radio" name="employee_count_mode" value="manual"<?= ($ext['employee_count_mode'] ?? '') === 'manual' ? ' checked' : '' ?>>
            <span><?= SettingsUiText::e('Manuell') ?></span>
            <input type="number" min="0" class="dg-input--narrow" name="employee_count_manual" value="<?= View::escape((string) ($ext['employee_count_manual'] ?? 0)) ?>">
          </label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employee_count_manual';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
        </div>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employee_count_mode';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
        <small class="dg-field-hint">
          <?= SettingsUiText::e('Aktuell verwendet:') ?> <strong><?= (int) $displayEmployeeCount ?></strong>
          <?= SettingsUiText::e('— Zählung aus Kontakten mit Rolle Mitarbeiter/Administrator ohne Austrittsdatum.') ?>
        </small>
      </div>
    </div>
    </div>
  </section>

  <?php
    $companyHistory = CompanyMasterHistoryRepository::tableReady()
      ? CompanyMasterHistoryRepository::listRecent(15)
      : [];
  ?>
  <?php if ($companyHistory !== []) : ?>
  <section class="dg-dept-card" data-dept-card data-company-section="master-history">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Firmendaten-Historie') ?></strong>
          <span class="dg-dept-accordion__meta"><?= count($companyHistory) ?> Einträge</span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
      <p class="dg-field-hint"><?= SettingsUiText::e('Stichtagsbezogene Snapshots bei Änderung von Name, Rechtsform, Gewinnermittlung, Steuernummer — für Prüfung/Impressum.') ?></p>
      <ul class="dg-muted" style="font-size:0.9rem;">
        <?php foreach ($companyHistory as $h) : ?>
          <?php
            $vf = (string) ($h['valid_from'] ?? '');
            $vfLabel = View::formatDateDeLabel($vf);
          ?>
          <li class="dg-mb-2">
            <strong><?= View::escape($vfLabel) ?></strong>
            · <?= View::escape((string) ($h['display_name'] ?? '')) ?>
            <?php if (($h['company_type'] ?? '') !== '') : ?>
              · <?= View::escape((string) $h['company_type']) ?>
            <?php endif; ?>
            <?php if (($h['gewinnermittlung'] ?? '') !== '') : ?>
              · <?= View::escape(UmfirmierungService::GEWINNERMITTLUNG[(string) $h['gewinnermittlung']] ?? (string) $h['gewinnermittlung']) ?>
            <?php endif; ?>
            <?php if (($h['tax_number'] ?? '') !== '') : ?>
              · StNr <?= View::escape((string) $h['tax_number']) ?>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>
  <?php endif; ?>

  <section class="dg-dept-card" data-dept-card data-company-section="owners">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Inhaber / Gesellschafter') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($ownersSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <p class="dg-field-hint"><?= SettingsUiText::e('Ein oder mehrere Inhaber mit prozentualem Anteil am Unternehmen. Der Inhaber mit den meisten Anteilen (CRM-Benutzer verknüpft) wird automatisch Abteilungsleiter der Geschäftsführung; bei gleichen Anteilen der zuerst eingetragene.') ?></p>
    <div class="dg-company-repeater" id="dg-owners-repeater" data-repeater="owners">
      <?php foreach ($owners as $i => $owner) : ?>
        <div class="dg-company-repeater__row dg-company-repeater__row--owners" data-repeater-row>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Name') ?></span><input type="text" name="owners[<?= (int) $i ?>][name]" value="<?= View::escape((string) ($owner['name'] ?? '')) ?>" data-owner-name></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'owners[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Anteil %') ?></span><input type="number" min="0" max="100" step="0.01" name="owners[<?= (int) $i ?>][share_percent]" value="<?= View::escape((string) ($owner['share_percent'] ?? '')) ?>" data-owner-share></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'owners[][share_percent]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
            <span><?= SettingsUiText::e('CRM-Benutzer (optional)') ?></span>
            <select name="owners[<?= (int) $i ?>][user_id]">
              <option value="0"><?= SettingsUiText::e('— optional —') ?></option>
              <?php foreach ($ownerUserOptions as $option) : ?>
                <option value="<?= (int) $option['id'] ?>"<?= (int) ($owner['user_id'] ?? 0) === (int) $option['id'] ? ' selected' : '' ?>><?= View::escape($option['label']) ?></option>
              <?php endforeach; ?>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'firmendaten';
            $helpFieldName = 'owners[][user_id]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p>
      <button type="button" class="dg-button dg-button--secondary" data-repeater-add="owners"><?= SettingsUiText::e('+ Inhaber hinzufügen') ?></button>
      <span id="dg-owners-share-total" class="dg-field-hint<?= abs($ownersShareTotal - 100) > 0.01 && $ownersShareTotal > 0 ? ' dg-owners-share-warning' : '' ?>">
        Summe Anteile: <?= View::escape(number_format($ownersShareTotal, 2, ',', '.')) ?> %
      </span>
    </p>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="addresses">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Standorte / Adressen') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($addressesSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <p class="dg-field-hint"><?= SettingsUiText::e('Zentrale, Lager, Büros und weitere Standorte. Der Hauptsitz wird mit den Stammdaten oben synchronisiert.') ?></p>
    <div class="dg-company-repeater" id="dg-addresses-repeater" data-repeater="addresses">
      <?php foreach ($addresses as $i => $addr) : ?>
        <div class="dg-company-repeater__row" data-repeater-row>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Typ') ?></span>
            <select name="addresses[<?= (int) $i ?>][type]">
              <?php foreach (CompanyAddressTypes::labels() as $typeKey => $typeLabel) : ?>
                <option value="<?= View::escape($typeKey) ?>"<?= ($addr['type'] ?? 'hauptsitz') === $typeKey ? ' selected' : '' ?>><?= View::escape($typeLabel) ?></option>
              <?php endforeach; ?>
            </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'firmendaten';
            $helpFieldName = 'addresses[][type]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Bezeichnung') ?></span><input type="text" name="addresses[<?= (int) $i ?>][label]" value="<?= View::escape((string) ($addr['label'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Straße') ?></span><input type="text" name="addresses[<?= (int) $i ?>][street]" value="<?= View::escape((string) ($addr['street'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][street]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span>PLZ</span><input type="text" name="addresses[<?= (int) $i ?>][postal_code]" value="<?= View::escape((string) ($addr['postal_code'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][postal_code]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ort') ?></span><input type="text" name="addresses[<?= (int) $i ?>][city]" value="<?= View::escape((string) ($addr['city'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][city]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Land') ?></span><input type="text" name="addresses[<?= (int) $i ?>][country]" value="<?= View::escape((string) ($addr['country'] ?? 'DE')) ?>" maxlength="2"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][country]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="dg-button dg-button--secondary" data-repeater-add="addresses"><?= SettingsUiText::e('+ Adresse hinzufügen') ?></button></p>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="tax">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Steuernummern & Handelsregister') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($taxSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <div class="dg-form-grid">
      <div class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('ESt-Steuernummer (Finanzamt-Zuordnung)') ?></span>
        <div class="dg-input-with-action">
          <input type="text" name="tax_numbers[est]" id="dg-tax-number-est" value="<?= View::escape((string) ($taxNumbers['est'] ?? $companyConfig['tax_number'])) ?>" data-tax-est translate="no">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'tax_numbers[est]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
          <button type="button" class="dg-button dg-button--secondary" id="dg-lookup-finanzamt"><?= SettingsUiText::e('Finanzamt ermitteln') ?></button>
        </div>
        <small class="dg-field-hint"><?= SettingsUiText::e('Format z. B. 127/219/40770 oder 13-stelliges ELSTER-Format — nicht die 11-stellige Steuer-ID.') ?></small>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span>USt-IdNr.</span>
        <input type="text" name="tax_numbers[ust]" value="<?= View::escape((string) ($taxNumbers['ust'] ?? $companyConfig['vat_id'])) ?>" translate="no">
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'firmendaten';
            $helpFieldName = 'tax_numbers[ust]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Gewerbesteuer') ?></span>
        <input type="text" name="tax_numbers[gst]" value="<?= View::escape((string) ($taxNumbers['gst'] ?? '')) ?>" translate="no">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_numbers[gst]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Körperschaftsteuer') ?></span>
        <input type="text" name="tax_numbers[kst]" value="<?= View::escape((string) ($taxNumbers['kst'] ?? '')) ?>" translate="no">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_numbers[kst]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Steuer-ID (11-stellig)') ?></span>
        <input type="text" name="tax_numbers[steuer_id]" value="<?= View::escape((string) ($taxNumbers['steuer_id'] ?? '')) ?>" translate="no">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_numbers[steuer_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Wirtschafts-ID') ?></span>
        <input type="text" name="tax_numbers[wirtschafts_id]" value="<?= View::escape((string) ($taxNumbers['wirtschafts_id'] ?? '')) ?>" translate="no">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_numbers[wirtschafts_id]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('GewSt-Hebesatz (%)') ?></span>
        <input type="number" name="tax_rates[gewst_hebesatz]" min="0" max="900" step="1"
               value="<?= View::escape((string) ($ext['tax_rates']['gewst_hebesatz'] ?? 400)) ?>">
        <small class="dg-field-hint"><?= SettingsUiText::e('Gemeinde-Hebesatz, z. B. 400. Für Anschaffungsrechner.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_rates[gewst_hebesatz]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('KSt-Satz (%)') ?></span>
        <input type="number" name="tax_rates[kst_satz]" min="0" max="30" step="0.1"
               value="<?= View::escape((string) ($ext['tax_rates']['kst_satz'] ?? 15)) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_rates[kst_satz]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('SolZ auf KSt (%)') ?></span>
        <input type="number" name="tax_rates[solz_satz]" min="0" max="10" step="0.1"
               value="<?= View::escape((string) ($ext['tax_rates']['solz_satz'] ?? 5.5)) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_rates[solz_satz]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('ESt-Grenzsteuersatz (%)') ?></span>
        <input type="number" name="tax_rates[est_marginal]" min="0" max="55" step="0.1"
               value="<?= View::escape((string) ($ext['tax_rates']['est_marginal'] ?? 42)) ?>">
        <small class="dg-field-hint"><?= SettingsUiText::e('Geschätzter Orientierungswert für den Anschaffungsrechner (Einzelunternehmen / Personengesellschaften) — nicht für die Steuererklärung. Standard 42 % (häufiger Grenzbereich). Nur ändern, wenn Sie Ihren persönlichen Grenzsteuersatz sicher kennen (z. B. aus der letzten Veranlagung oder von Ihrer Steuerberatung). Bei Kapitalgesellschaften (GmbH/UG) wird dieses Feld nicht genutzt (dort KSt + SolZ).') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_rates[est_marginal]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Registergericht') ?></span>
        <input type="text" name="trade_register[court]" value="<?= View::escape((string) ($tradeRegister['court'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'trade_register[court]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Registernummer') ?></span>
        <input type="text" name="trade_register[number]" value="<?= View::escape((string) ($tradeRegister['number'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'trade_register[number]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    <div class="dg-finanzamt-panel" id="dg-finanzamt-panel">
      <p class="dg-field-hint">GemFA-Datenbank: <?= (int) FinanzamtRegistry::count() ?> Finanzämter deutschlandweit.</p>
      <div class="dg-founder-lookup">
        <p class="dg-field-hint"><strong><?= SettingsUiText::e('Noch keine Steuernummer?') ?></strong> <?= SettingsUiText::e('Finanzamt über Standort oder Suche ermitteln.') ?></p>
        <div class="dg-input-with-action">
          <input type="text" id="dg-founder-plz" class="dg-input--narrow" placeholder="PLZ" maxlength="5">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'dg-founder-plz';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
          <input type="text" id="dg-founder-city" placeholder="<?= SettingsUiText::e('Ort') ?>">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'dg-founder-city';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
          <button type="button" class="dg-button dg-button--secondary dg-founder-lookup__action" id="dg-lookup-finanzamt-location"><?= SettingsUiText::e('Nach Standort') ?></button>
        </div>
        <div class="dg-input-with-action">
          <input type="text" id="dg-founder-fa-search" placeholder="<?= SettingsUiText::e('Finanzamtsname oder BuFa-Nr. …') ?>">
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'dg-founder-fa-search';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
          <button type="button" class="dg-button dg-button--secondary dg-founder-lookup__action" id="dg-lookup-finanzamt-search"><?= SettingsUiText::e('Suchen') ?></button>
        </div>
      </div>
      <div class="dg-finanzamt-card" id="dg-finanzamt-content">
        <?php
        $office = is_array($finanzamtResolved['office'] ?? null) ? $finanzamtResolved['office'] : [];
        if (!empty($finanzamtResolved['found']) && !empty($office['name'])) :
            ?>
          <p><strong><?= View::escape((string) $office['name']) ?></strong> (BuFa <?= View::escape((string) ($finanzamtResolved['bufo_nr'] ?? '')) ?>)</p>
          <p><?= View::escape(trim(($office['street'] ?? '') . ', ' . ($office['postal_code'] ?? '') . ' ' . ($office['city'] ?? ''))) ?></p>
          <?php if (!empty($office['phone'])) : ?><p>Telefon: <?= View::escape((string) $office['phone']) ?></p><?php endif; ?>
          <?php
            $hoursRaw = (string) ($office['opening_hours'] ?? '');
            $hoursLines = !empty($office['opening_hours_lines']) && is_array($office['opening_hours_lines'])
                ? $office['opening_hours_lines']
                : FinanzamtOpeningHours::toLines($hoursRaw);
            if ($hoursLines !== []) :
                ?>
            <div class="dg-opening-hours">
              <p class="dg-opening-hours__title"><?= SettingsUiText::e('Öffnungszeiten') ?></p>
              <ul class="dg-opening-hours__list">
                <?php foreach ($hoursLines as $hoursLine) : ?>
                  <?= FinanzamtOpeningHours::lineToHtmlItem((string) $hoursLine) ?>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
        <?php elseif (!empty($finanzamtResolved['error'])) : ?>
          <p class="dg-field-hint"><?= View::escape((string) $finanzamtResolved['error']) ?></p>
        <?php else : ?>
          <p class="dg-field-hint"><?= SettingsUiText::e('Steuernummer eingeben oder Standortsuche nutzen.') ?></p>
        <?php endif; ?>
      </div>
    </div>

    <h4 class="dg-settings-section__subtitle"><?= SettingsUiText::e('Zuständige Finanzämter') ?></h4>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Ein Finanzamt wird immer angezeigt. Weitere (z. B. anderer Standort oder Steuerart) über
      „+ Finanzamt hinzufügen“.') ?>
    </p>
    <div class="dg-company-repeater" id="dg-finanzaemter-repeater" data-repeater="finanzaemter" data-repeater-min="1">
      <?php foreach ($finanzaemter as $i => $fa) : ?>
        <div class="dg-company-repeater__row" data-repeater-row>
          <div class="dg-form-section">
      <label class="dg-field"><span>BuFa-Nr.</span><input type="text" name="finanzaemter[<?= (int) $i ?>][bufo_nr]" value="<?= View::escape((string) ($fa['bufo_nr'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][bufo_nr]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Name') ?></span><input type="text" name="finanzaemter[<?= (int) $i ?>][name]" value="<?= View::escape((string) ($fa['name'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Straße') ?></span><input type="text" name="finanzaemter[<?= (int) $i ?>][street]" value="<?= View::escape((string) ($fa['street'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][street]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span>PLZ</span><input type="text" name="finanzaemter[<?= (int) $i ?>][postal_code]" value="<?= View::escape((string) ($fa['postal_code'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][postal_code]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ort') ?></span><input type="text" name="finanzaemter[<?= (int) $i ?>][city]" value="<?= View::escape((string) ($fa['city'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][city]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="finanzaemter[<?= (int) $i ?>][phone]" value="<?= View::escape((string) ($fa['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <?php
            $faChannels = FinanzamtRegistry::normalize_contact_channels(
                (string) ($fa['email'] ?? ''),
                (string) ($fa['website'] ?? '')
            );
            ?>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="finanzaemter[<?= (int) $i ?>][email]" value="<?= View::escape($faChannels['email']) ?>" autocomplete="off"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="finanzaemter[<?= (int) $i ?>][website]" value="<?= View::escape($faChannels['website']) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="finanzaemter[<?= (int) $i ?>][appointment_url]" value="<?= View::escape((string) ($fa['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Öffnungszeiten') ?></span><textarea name="finanzaemter[<?= (int) $i ?>][opening_hours]" rows="4"><?= View::escape(FinanzamtOpeningHours::toPlainText((string) ($fa['opening_hours'] ?? ''))) ?></textarea></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][opening_hours]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Notiz') ?></span><input type="text" name="finanzaemter[<?= (int) $i ?>][notes]" value="<?= View::escape((string) ($fa['notes'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][notes]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox dg-field--check">
            <input type="checkbox" name="finanzaemter[<?= (int) $i ?>][is_primary]" value="1"<?= !empty($fa['is_primary']) ? ' checked' : '' ?>>
            <span><?= SettingsUiText::e('Haupt-Finanzamt') ?></span>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'firmendaten';
            $helpFieldName = 'finanzaemter[][is_primary]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
          <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="dg-button dg-button--secondary" data-repeater-add="finanzaemter"><?= SettingsUiText::e('+ Finanzamt hinzufügen') ?></button></p>

    <h4 class="dg-settings-section__subtitle"><?= SettingsUiText::e('Steuerliche Sonderfälle (0 % MwSt)') ?></h4>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('Firmenstatus für Regelungen ohne Umsatzsteuerausweis. Kleinunternehmer § 19 gilt belegübergreifend im Zeitraum;
      Photovoltaik, § 13b und § 4 markieren, dass die Firma diese 0 %-Fälle anwenden darf (Klauseln/Steuerschlüssel am Beleg).
      Darstellungstexte der Belegkette bleiben unter') ?>
      <a href="<?= View::escape(SettingsRegistry::tabUrl('belegdarstellung')) ?>"><?= SettingsUiText::e('Belegdarstellung') ?></a>.
    </p>

    <fieldset class="dg-fieldset dg-mb-4">
      <legend><?= SettingsUiText::e('Kleinunternehmer § 19 UStG') ?></legend>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <input type="checkbox" name="tax_special_cases[kleinunternehmer][enabled]" value="1"
          <?= !empty($ku['enabled']) ? ' checked' : '' ?>>
        <span><?= SettingsUiText::e('Kleinunternehmerregelung aktiv') ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_special_cases[kleinunternehmer][enabled]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-grid">
        <label class="dg-field">
          <span><?= SettingsUiText::e('Gültig von') ?></span>
          <?= View::dateInputDe('tax_special_cases[kleinunternehmer][valid_from]', (string) ($ku['valid_from'] ?? '')) ?>
        </label>
        <label class="dg-field">
          <span><?= SettingsUiText::e('Gültig bis (geplant)') ?></span>
          <?= View::dateInputDe('tax_special_cases[kleinunternehmer][valid_to]', (string) ($ku['valid_to'] ?? '')) ?>
        </label>
        <label class="dg-field">
          <span><?= SettingsUiText::e('Vorzeitiger Abbruch ab') ?></span>
          <?= View::dateInputDe('tax_special_cases[kleinunternehmer][ended_early_at]', (string) ($ku['ended_early_at'] ?? '')) ?>
        </label>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Hinweistext auf Belegen') ?></span>
        <textarea name="tax_special_cases[kleinunternehmer][hint_text]" rows="2"><?= View::escape((string) ($ku['hint_text'] ?? '')) ?></textarea>
        <small class="dg-field-hint"><?= SettingsUiText::e('Wird automatisch auf buchbaren Ausgangsbelegen im Gültigkeitszeitraum gedruckt.') ?></small>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_special_cases[kleinunternehmer][hint_text]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </fieldset>

    <fieldset class="dg-fieldset dg-mb-4">
      <legend><?= SettingsUiText::e('Photovoltaik § 12 Abs. 3 UStG') ?></legend>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <input type="checkbox" name="tax_special_cases[photovoltaik][enabled]" value="1"
          <?= !empty($pv['enabled']) ? ' checked' : '' ?>>
        <span><?= SettingsUiText::e('Firma führt PV-Lieferungen/Installationen mit 0 % MwSt aus') ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_special_cases[photovoltaik][enabled]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Standard-Hinweistext (Klausel)') ?></span>
        <textarea name="tax_special_cases[photovoltaik][hint_text]" rows="2"><?= View::escape((string) ($pv['hint_text'] ?? '')) ?></textarea>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_special_cases[photovoltaik][hint_text]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </fieldset>

    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <input type="checkbox" name="tax_special_cases[reverse_charge_13b][enabled]" value="1"
          <?= !empty($rc13b['enabled']) ? ' checked' : '' ?>>
        <span><?= SettingsUiText::e('Reverse Charge § 13b UStG (0 % / Steuerschuldnerschaft Empfänger)') ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_special_cases[reverse_charge_13b][enabled]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox">
        <input type="checkbox" name="tax_special_cases[tax_free_4][enabled]" value="1"
          <?= !empty($taxFree4['enabled']) ? ' checked' : '' ?>>
        <span><?= SettingsUiText::e('Steuerfreie Umsätze § 4 UStG') ?></span>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'tax_special_cases[tax_free_4][enabled]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>

    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="uv">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Unfallversicherung (Berufsgenossenschaft / Unfallkasse)') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($uvSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <p class="dg-field-hint">
      <?= count(UvCarriers::all()) ?> UV-Träger.
      <?php if ($industryUvSuggestion !== '') :
          $suggested = UvCarriers::get($industryUvSuggestion);
          ?>
        Vorschlag aus Branche: <?= View::escape($suggested ? $suggested['short'] . ' – ' . $suggested['name'] : $industryUvSuggestion) ?>.
      <?php endif; ?>
    </p>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('UV-Träger') ?></span>
        <div class="dg-input-with-action">
          <select name="bg_data[carrier_key]" id="dg-uv-carrier">
            <option value=""><?= SettingsUiText::e('— Bitte wählen —') ?></option>
            <?php foreach (['BG' => 'Berufsgenossenschaften', 'UK' => 'Unfallkassen'] as $type => $label) : ?>
              <?php if (!empty($bgCarrierOptions[$type])) : ?>
                <optgroup label="<?= View::escape($label) ?>">
                  <?php foreach ($bgCarrierOptions[$type] as $key => $optLabel) : ?>
                    <option value="<?= View::escape($key) ?>"<?= $bgCarrierKey === $key ? ' selected' : '' ?>><?= View::escape($optLabel) ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
          <button type="button" class="dg-button dg-button--secondary" id="dg-suggest-uv-carrier"><?= SettingsUiText::e('Vorschlag aus Branche') ?></button>
        </div>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'bg_data[carrier_key]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Unternehmensnummer (15-stellig)') ?></span>
        <input type="text" name="bg_data[company_number]" id="dg-uv-company-number" maxlength="15" value="<?= View::escape((string) ($bgData['company_number'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'bg_data[company_number]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Empfänger / UV-Träger') ?></span>
        <input type="text" name="bg_data[recipient_name]" id="dg-uv-recipient" value="<?= View::escape((string) ($bgData['recipient_name'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'bg_data[recipient_name]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Straße') ?></span>
        <input type="text" name="bg_data[street]" id="dg-uv-street" value="<?= View::escape((string) ($bgData['street'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'bg_data[street]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field"><span>PLZ</span><input type="text" name="bg_data[postal_code]" id="dg-uv-postal" value="<?= View::escape((string) ($bgData['postal_code'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'bg_data[postal_code]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ort') ?></span><input type="text" name="bg_data[city]" id="dg-uv-city" value="<?= View::escape((string) ($bgData['city'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'bg_data[city]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="bg_data[phone]" value="<?= View::escape((string) ($bgData['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'bg_data[phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="bg_data[email]" value="<?= View::escape((string) ($bgData['email'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'bg_data[email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="bg_data[website]" value="<?= View::escape((string) ($bgData['website'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'bg_data[website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="bg_data[appointment_url]" value="<?= View::escape((string) ($bgData['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'bg_data[appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    </div>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="employment">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Agentur für Arbeit') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($employmentSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Bezeichnung') ?></span>
        <input type="text" name="employment_agency[name]" value="<?= View::escape((string) ($employmentAgency['name'] ?? 'Agentur für Arbeit')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'employment_agency[name]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Betriebsnummer (8-stellig)') ?></span>
        <input type="text" name="employment_agency[betriebsnummer]" maxlength="8" value="<?= View::escape((string) ($employmentAgency['betriebsnummer'] ?? '')) ?>">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'employment_agency[betriebsnummer]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" name="employment_agency[contact]" value="<?= View::escape((string) ($employmentAgency['contact'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employment_agency[contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="employment_agency[phone]" value="<?= View::escape((string) ($employmentAgency['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employment_agency[phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="employment_agency[email]" value="<?= View::escape((string) ($employmentAgency['email'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employment_agency[email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="employment_agency[website]" value="<?= View::escape((string) ($employmentAgency['website'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employment_agency[website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="employment_agency[appointment_url]" value="<?= View::escape((string) ($employmentAgency['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'employment_agency[appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    </div>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="institutions">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Kammern, Gewerkschaft & Betriebsrat') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($institutionsSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <div class="dg-institutions-grid">
      <?php foreach ($institutionLabels as $instKey => $instTitle) :
          $inst = $institutions[$instKey] ?? [];
          $hasMemberNo = $instKey === 'ihk' || $instKey === 'hwk';
          ?>
        <div class="dg-institution-card">
          <h4><?= View::escape($instTitle) ?></h4>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Name / Organisation') ?></span><input type="text" name="institutions[<?= View::escape($instKey) ?>][name]" value="<?= View::escape((string) ($inst['name'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <?php if ($hasMemberNo) : ?>
            <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" name="institutions[<?= View::escape($instKey) ?>][member_no]" value="<?= View::escape((string) ($inst['member_no'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <?php endif; ?>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" name="institutions[<?= View::escape($instKey) ?>][contact]" value="<?= View::escape((string) ($inst['contact'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="institutions[<?= View::escape($instKey) ?>][phone]" value="<?= View::escape((string) ($inst['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="institutions[<?= View::escape($instKey) ?>][email]" value="<?= View::escape((string) ($inst['email'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="institutions[<?= View::escape($instKey) ?>][website]" value="<?= View::escape((string) ($inst['website'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="institutions[<?= View::escape($instKey) ?>][appointment_url]" value="<?= View::escape((string) ($inst['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'institutions[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
        </div>
      <?php endforeach; ?>
    </div>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="professional_chambers">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Berufsständische Kammern') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($profChambersSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <p class="dg-field-hint"><?= SettingsUiText::e('Z. B. Ärztekammer, Rechtsanwaltskammer, Architektenkammer — branchenabhängig.') ?></p>
    <div class="dg-company-repeater" id="dg-professional-chambers-repeater" data-repeater="professional_chambers">
      <?php foreach ($professionalChambers as $i => $row) : ?>
        <div class="dg-company-repeater__row" data-repeater-row>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Kammer') ?></span><input type="text" name="professional_chambers[<?= (int) $i ?>][name]" value="<?= View::escape((string) ($row['name'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" name="professional_chambers[<?= (int) $i ?>][member_no]" value="<?= View::escape((string) ($row['member_no'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" name="professional_chambers[<?= (int) $i ?>][contact]" value="<?= View::escape((string) ($row['contact'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="professional_chambers[<?= (int) $i ?>][phone]" value="<?= View::escape((string) ($row['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="professional_chambers[<?= (int) $i ?>][email]" value="<?= View::escape((string) ($row['email'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="professional_chambers[<?= (int) $i ?>][website]" value="<?= View::escape((string) ($row['website'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="professional_chambers[<?= (int) $i ?>][appointment_url]" value="<?= View::escape((string) ($row['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="dg-button dg-button--secondary" data-repeater-add="professional_chambers"><?= SettingsUiText::e('+ Kammer hinzufügen') ?></button></p>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="trade_associations">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Berufsverbände / Innungen') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($tradeAssocSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <div class="dg-company-repeater" id="dg-trade-associations-repeater" data-repeater="trade_associations">
      <?php foreach ($tradeAssociations as $i => $row) : ?>
        <div class="dg-company-repeater__row" data-repeater-row>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Verband / Innung') ?></span><input type="text" name="trade_associations[<?= (int) $i ?>][name]" value="<?= View::escape((string) ($row['name'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" name="trade_associations[<?= (int) $i ?>][member_no]" value="<?= View::escape((string) ($row['member_no'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" name="trade_associations[<?= (int) $i ?>][contact]" value="<?= View::escape((string) ($row['contact'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="trade_associations[<?= (int) $i ?>][phone]" value="<?= View::escape((string) ($row['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="trade_associations[<?= (int) $i ?>][email]" value="<?= View::escape((string) ($row['email'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="trade_associations[<?= (int) $i ?>][website]" value="<?= View::escape((string) ($row['website'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="trade_associations[<?= (int) $i ?>][appointment_url]" value="<?= View::escape((string) ($row['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="dg-button dg-button--secondary" data-repeater-add="trade_associations"><?= SettingsUiText::e('+ Verband / Innung hinzufügen') ?></button></p>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="memberships">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Pflicht- und freiwillige Mitgliedschaften') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($membershipsSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <p class="dg-field-hint"><?= SettingsUiText::e('Allgemein für branchenspezifische Organisationen (z. B. VDE, TÜV-Mitgliedschaft, Fachverband).') ?></p>
    <div class="dg-company-repeater" id="dg-memberships-repeater" data-repeater="memberships">
      <?php foreach ($memberships as $i => $row) : ?>
        <div class="dg-company-repeater__row" data-repeater-row>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Organisation') ?></span><input type="text" name="memberships[<?= (int) $i ?>][name]" value="<?= View::escape((string) ($row['name'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('z. B. VDE') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field">
            <span><?= SettingsUiText::e('Art') ?></span>
            <select name="memberships[<?= (int) $i ?>][obligation]">
              <option value="mandatory"<?= ($row['obligation'] ?? '') === 'mandatory' ? ' selected' : '' ?>><?= SettingsUiText::e('Pflichtmitgliedschaft') ?></option>
              <option value="voluntary"<?= ($row['obligation'] ?? 'voluntary') === 'voluntary' ? ' selected' : '' ?>><?= SettingsUiText::e('Freiwillige Mitgliedschaft') ?></option>
            </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'memberships[][obligation]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" name="memberships[<?= (int) $i ?>][member_no]" value="<?= View::escape((string) ($row['member_no'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" name="memberships[<?= (int) $i ?>][contact]" value="<?= View::escape((string) ($row['contact'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" name="memberships[<?= (int) $i ?>][phone]" value="<?= View::escape((string) ($row['phone'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" name="memberships[<?= (int) $i ?>][email]" value="<?= View::escape((string) ($row['email'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="memberships[<?= (int) $i ?>][website]" value="<?= View::escape((string) ($row['website'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" name="memberships[<?= (int) $i ?>][appointment_url]" value="<?= View::escape((string) ($row['appointment_url'] ?? '')) ?>" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Notiz') ?></span><input type="text" name="memberships[<?= (int) $i ?>][notes]" value="<?= View::escape((string) ($row['notes'] ?? '')) ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][notes]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
          <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
        </div>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="dg-button dg-button--secondary" data-repeater-add="memberships"><?= SettingsUiText::e('+ Mitgliedschaft hinzufügen') ?></button></p>
    </div>
  </section>

  <section class="dg-dept-card" data-dept-card data-company-section="bank">
    <header class="dg-dept-accordion__header">
      <button type="button" class="dg-dept-accordion__trigger" data-dept-toggle aria-expanded="false">
        <span class="dg-dept-accordion__icon" aria-hidden="true"></span>
        <span class="dg-dept-accordion__label">
          <strong class="dg-dept-accordion__title"><?= SettingsUiText::e('Bankverbindungen & Zahlungsdienstleister') ?></strong>
          <span class="dg-dept-accordion__meta" data-dept-summary><?= View::escape($bankSummary) ?></span>
        </span>
      </button>
    </header>
    <div class="dg-dept-accordion__panel" data-dept-panel hidden>
    <p class="dg-field-hint">
      <?= SettingsUiText::e('IBAN/BIC/Bank werden vorgeschlagen. Bei') ?> <strong><?= SettingsUiText::e('Kreditkarte') ?></strong><?= SettingsUiText::e(': Nummer nur zur Erkennung eingeben (wird maskiert, Vollnummer nicht gespeichert).
      Viele Karten haben eine') ?> <strong><?= SettingsUiText::e('IBAN') ?></strong> <?= SettingsUiText::e('— die erscheint auf Rechnungen, wenn „Hauptkonto auf Dokumenten“ gesetzt ist.
      Monatliche Kundenzahlungen: SEPA per IBAN oder Token über Stripe/Mollie — nicht die Roh-Kartennummer.') ?>
    </p>
    <div id="dg-company-bank-repeater" class="dg-bank-repeater" data-bank-title="<?= View::escape(UiLocale::text('crm.contacts.bank.card_title', 'Konto / Zahlungsdienst {n}')) ?>">
      <?php foreach ($bankAccounts as $i => $account) : ?>
        <?php View::render('partials/bank-account-card', compact('i', 'account', 'bankTypes')); ?>
      <?php endforeach; ?>
    </div>
    <p><button type="button" class="dg-button dg-button--secondary" data-bank-add data-bank-repeater="dg-company-bank-repeater"><?= SettingsUiText::e('+ Konto / Zahlungsdienst hinzufügen') ?></button></p>
    </div>
  </section>

  </div>

  <div class="dg-form-actions">
    <button type="submit" name="company_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Firmendaten speichern') ?></button>
  </div>
</form>

<?php
$proofCatalog = CompanyProofStorage::catalog();
$proofActive = CompanyProofStorage::activeByKey();
$proofUrl = SettingsRegistry::tabUrl('firmendaten');
$vatHistory = VatTaxationSettings::history();
$vatCurrent = VatTaxationSettings::regimeOn(date('Y-m-d'));
$vatMethod = (string) ($vatCurrent['method'] ?? VatTaxationSettings::METHOD_SOLL);
?>
<div class="dg-stack" id="dg-company-proofs">
<section class="dg-panel">
  <h3 class="dg-settings-section__subtitle"><?= SettingsUiText::e('Nachweise (empfohlen / optional)') ?></h3>
  <p class="dg-field-hint">
    <?= SettingsUiText::e('Ablage von FA-/Behörden-Schreiben und Auszügen zu den Firmendaten oben.
    Pflicht-Bescheid nur bei Ist-Versteuerung (Abschnitt darunter).') ?>
  </p>

  <div class="dg-table-wrap">
    <table class="dg-table">
      <thead>
        <tr>
          <th><?= SettingsUiText::e('Nachweis') ?></th>
          <th><?= SettingsUiText::e('Stufe') ?></th>
          <th><?= SettingsUiText::e('Stand') ?></th>
          <th class="dg-table__actions"><?= SettingsUiText::e('Datei') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($proofCatalog as $proofKey => $meta) : ?>
          <?php
            $cur = $proofActive[$proofKey] ?? null;
            $levelLabel = ($meta['level'] ?? '') === CompanyProofStorage::LEVEL_OPTIONAL ? 'optional' : 'empfohlen';
            $hasFile = is_array($cur) && (int) ($cur['id'] ?? 0) > 0;
          ?>
          <tr>
            <td>
              <strong><?= View::escape((string) ($meta['label'] ?? $proofKey)) ?></strong>
              <br><span class="dg-muted"><?= View::escape((string) ($meta['hint'] ?? '')) ?></span>
            </td>
            <td><?= View::escape($levelLabel) ?></td>
            <td>
              <?php if ($hasFile) : ?>
                <?php $proofDate = trim((string) ($cur['document_date'] ?? '')); ?>
                <?= View::escape($proofDate !== '' ? View::formatDateDeLabel($proofDate) : 'hinterlegt') ?>
              <?php else : ?>
                <span class="dg-muted">fehlt</span>
              <?php endif; ?>
            </td>
            <td class="dg-table__actions">
              <?php if ($hasFile) : ?>
                <div class="dg-table__actions-group">
                  <a class="dg-button dg-button--small" href="<?= View::escape($proofUrl . '&download=company_proof&id=' . (int) $cur['id']) ?>">
                    <?= View::escape((string) ($cur['file_original_name'] ?? 'Herunterladen')) ?>
                  </a>
                </div>
              <?php else : ?>
                <span class="dg-muted">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <form class="dg-form" method="post" action="<?= View::escape($proofUrl) ?>" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <h4 class="dg-settings-section__subtitle"><?= SettingsUiText::e('Nachweis hochladen') ?></h4>
    <div class="dg-form-grid">
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Typ') ?></span>
        <select name="proof_key" required>
          <?php foreach ($proofCatalog as $proofKey => $meta) : ?>
            <option value="<?= View::escape($proofKey) ?>"><?= View::escape((string) ($meta['label'] ?? $proofKey)) ?></option>
          <?php endforeach; ?>
        </select>
            </label>
            <?php
            $helpFieldPage = 'einstellungen';
            $helpFieldTab = 'firmendaten';
            $helpFieldName = 'proof_key';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Datei (PDF/Bild)') ?></span>
        <input type="file" name="proof_file" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'proof_file';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <label class="dg-field">
        <span><?= SettingsUiText::e('Dokumentdatum') ?></span>
        <?= View::dateInputDe('proof[document_date]', '') ?>
      </label>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Aktenzeichen') ?></span>
        <input type="text" name="proof[reference_no]" maxlength="120" autocomplete="off">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'proof[reference_no]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <div class="dg-form-actions">
      <button type="submit" name="company_proof_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Nachweis speichern') ?></button>
    </div>
  </form>
</section>

<section class="dg-panel">
  <h3 class="dg-settings-section__subtitle"><?= SettingsUiText::e('Soll- / Ist-Versteuerung (USt)') ?></h3>
  <p class="dg-field-hint">
    <?= SettingsUiText::e('Standard ist Soll-Versteuerung (nach vereinbarten Entgelten / Belegdatum).
    Umstellung auf Ist-Versteuerung (§ 20 UStG) nur nach Gestattung des Finanzamts —
    der Bescheid muss hier abgelegt werden. Wirkung ab dem Stichtag auf UStVA und USt-Buchung.') ?>
  </p>
  <p class="dg-field-hint">
    <?= SettingsUiText::e('Aktuell:') ?>
    <strong><?= $vatMethod === VatTaxationSettings::METHOD_IST ? 'Ist-Versteuerung' : 'Soll-Versteuerung' ?></strong>
    <?php if (!empty($vatCurrent['valid_from']) && (int) ($vatCurrent['id'] ?? 0) > 0) : ?>
      ab <?= View::escape(View::formatDateDeLabel((string) $vatCurrent['valid_from'])) ?>
    <?php endif; ?>
    <?php if (!empty($vatCurrent['has_bescheid'])) : ?>
      · Bescheid hinterlegt
    <?php endif; ?>
  </p>

  <form class="dg-form" method="post" action="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>" enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <div class="dg-form-grid">
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Versteuerungsart') ?></span>
        <select name="vat_taxation[method]" required>
          <option value="soll"<?= $vatMethod !== VatTaxationSettings::METHOD_IST ? ' selected' : '' ?>><?= SettingsUiText::e('Soll-Versteuerung') ?></option>
          <option value="ist"<?= $vatMethod === VatTaxationSettings::METHOD_IST ? ' selected' : '' ?>><?= SettingsUiText::e('Ist-Versteuerung') ?></option>
        </select>
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'vat_taxation[method]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <label class="dg-field">
        <span><?= SettingsUiText::e('Gültig ab') ?></span>
        <?= View::dateInputDe('vat_taxation[valid_from]', date('Y-m-d'), ['required' => true]) ?>
      </label>
      <label class="dg-field">
        <span><?= SettingsUiText::e('Bescheiddatum') ?></span>
        <?= View::dateInputDe('vat_taxation[bescheid_date]', '') ?>
      </label>
      <div class="dg-form-section">
      <label class="dg-field">
        <span><?= SettingsUiText::e('Aktenzeichen') ?></span>
        <input type="text" name="vat_taxation[aktenzeichen]" maxlength="120" autocomplete="off">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'vat_taxation[aktenzeichen]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Finanzamt') ?></span>
        <input type="text" name="vat_taxation[finanzamt]" maxlength="255" autocomplete="off">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'vat_taxation[finanzamt]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('FA-Bescheid (PDF/Bild) — Pflicht bei Ist') ?></span>
        <input type="file" name="vat_taxation_bescheid" accept=".pdf,.jpg,.jpeg,.png,.webp">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'vat_taxation_bescheid';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
      <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide">
        <span><?= SettingsUiText::e('Notiz') ?></span>
        <input type="text" name="vat_taxation[note]" maxlength="500" autocomplete="off">
        </label>
        <?php
        $helpFieldPage = 'einstellungen';
        $helpFieldTab = 'firmendaten';
        $helpFieldName = 'vat_taxation[note]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      </div>
    </div>
    <div class="dg-form-actions">
      <button type="submit" name="vat_taxation_save" value="1" class="dg-button dg-button--primary"><?= SettingsUiText::e('Versteuerung speichern') ?></button>
    </div>
  </form>

  <?php if ($vatHistory !== []) : ?>
    <div class="dg-table-wrap">
      <table class="dg-table">
        <thead>
          <tr>
            <th><?= SettingsUiText::e('Ab') ?></th>
            <th><?= SettingsUiText::e('Art') ?></th>
            <th><?= SettingsUiText::e('Bescheid') ?></th>
            <th><?= SettingsUiText::e('Aktenzeichen') ?></th>
            <th><?= SettingsUiText::e('Status') ?></th>
            <th class="dg-table__actions"><?= SettingsUiText::e('Datei') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($vatHistory as $vr) : ?>
            <tr>
              <td><?= View::escape(View::formatDateDeLabel((string) ($vr['valid_from'] ?? ''))) ?></td>
              <td><?= ((string) ($vr['method'] ?? '') === VatTaxationSettings::METHOD_IST) ? 'Ist' : 'Soll' ?></td>
              <td><?= View::escape(View::formatDateDeLabel((string) ($vr['bescheid_date'] ?? ''))) ?></td>
              <td><?= View::escape((string) ($vr['aktenzeichen'] ?? '')) ?: '—' ?></td>
              <td><?= !empty($vr['superseded_at']) ? 'ersetzt' : 'aktiv' ?></td>
              <td class="dg-table__actions">
                <?php if (!empty($vr['has_bescheid']) && (int) ($vr['id'] ?? 0) > 0) : ?>
                  <div class="dg-table__actions-group">
                    <a class="dg-button dg-button--small" href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten') . '&download=vat_bescheid&id=' . (int) $vr['id']) ?>">
                      <?= View::escape((string) ($vr['file_original_name'] ?? 'Bescheid')) ?>
                    </a>
                  </div>
                <?php else : ?>
                  <span class="dg-muted">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
</div>

<template id="dg-tpl-owners">
  <div class="dg-company-repeater__row dg-company-repeater__row--owners" data-repeater-row>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Name') ?></span><input type="text" data-name="owners[__INDEX__][name]" data-owner-name></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'owners[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Anteil %') ?></span><input type="number" min="0" max="100" step="0.01" data-name="owners[__INDEX__][share_percent]" data-owner-share></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'owners[][share_percent]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('CRM-Benutzer (optional)') ?></span><select data-name="owners[__INDEX__][user_id]"><option value="0"><?= SettingsUiText::e('— optional —') ?></option></select></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'owners[][user_id]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>
<template id="dg-tpl-addresses">
  <div class="dg-company-repeater__row" data-repeater-row>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Typ') ?></span><select data-name="addresses[__INDEX__][type]"><?php foreach (CompanyAddressTypes::labels() as $typeKey => $typeLabel) : ?><option value="<?= View::escape($typeKey) ?>"><?= View::escape($typeLabel) ?></option><?php endforeach; ?></select></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][type]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Bezeichnung') ?></span><input type="text" data-name="addresses[__INDEX__][label]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][label]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Straße') ?></span><input type="text" data-name="addresses[__INDEX__][street]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][street]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span>PLZ</span><input type="text" data-name="addresses[__INDEX__][postal_code]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][postal_code]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ort') ?></span><input type="text" data-name="addresses[__INDEX__][city]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][city]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Land') ?></span><input type="text" data-name="addresses[__INDEX__][country]" value="DE" maxlength="2"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'addresses[][country]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>
<template id="dg-tpl-finanzaemter">
  <div class="dg-company-repeater__row" data-repeater-row>
    <div class="dg-form-section">
      <label class="dg-field"><span>BuFa-Nr.</span><input type="text" data-name="finanzaemter[__INDEX__][bufo_nr]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][bufo_nr]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Name') ?></span><input type="text" data-name="finanzaemter[__INDEX__][name]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Straße') ?></span><input type="text" data-name="finanzaemter[__INDEX__][street]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][street]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span>PLZ</span><input type="text" data-name="finanzaemter[__INDEX__][postal_code]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][postal_code]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ort') ?></span><input type="text" data-name="finanzaemter[__INDEX__][city]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][city]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" data-name="finanzaemter[__INDEX__][phone]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" data-name="finanzaemter[__INDEX__][email]" autocomplete="off"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="finanzaemter[__INDEX__][website]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="finanzaemter[__INDEX__][appointment_url]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Öffnungszeiten') ?></span><textarea data-name="finanzaemter[__INDEX__][opening_hours]" rows="4"></textarea></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][opening_hours]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Notiz') ?></span><input type="text" data-name="finanzaemter[__INDEX__][notes]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][notes]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field dg-field--checkbox dg-field--check"><input type="checkbox" data-name="finanzaemter[__INDEX__][is_primary]" value="1"><span><?= SettingsUiText::e('Haupt-Finanzamt') ?></span></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'finanzaemter[][is_primary]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>
<template id="dg-tpl-professional_chambers">
  <div class="dg-company-repeater__row" data-repeater-row>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Kammer') ?></span><input type="text" data-name="professional_chambers[__INDEX__][name]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" data-name="professional_chambers[__INDEX__][member_no]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" data-name="professional_chambers[__INDEX__][contact]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" data-name="professional_chambers[__INDEX__][phone]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" data-name="professional_chambers[__INDEX__][email]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="professional_chambers[__INDEX__][website]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="professional_chambers[__INDEX__][appointment_url]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'professional_chambers[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>
<template id="dg-tpl-trade_associations">
  <div class="dg-company-repeater__row" data-repeater-row>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Verband / Innung') ?></span><input type="text" data-name="trade_associations[__INDEX__][name]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" data-name="trade_associations[__INDEX__][member_no]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" data-name="trade_associations[__INDEX__][contact]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" data-name="trade_associations[__INDEX__][phone]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" data-name="trade_associations[__INDEX__][email]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="trade_associations[__INDEX__][website]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="trade_associations[__INDEX__][appointment_url]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'trade_associations[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>
<template id="dg-tpl-memberships">
  <div class="dg-company-repeater__row" data-repeater-row>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Organisation') ?></span><input type="text" data-name="memberships[__INDEX__][name]" placeholder="<?= SettingsUiText::e('z. B. VDE') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][name]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Art') ?></span><select data-name="memberships[__INDEX__][obligation]"><option value="mandatory"><?= SettingsUiText::e('Pflichtmitgliedschaft') ?></option><option value="voluntary" selected><?= SettingsUiText::e('Freiwillige Mitgliedschaft') ?></option></select></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][obligation]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Mitgliedsnummer') ?></span><input type="text" data-name="memberships[__INDEX__][member_no]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][member_no]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Ansprechpartner') ?></span><input type="text" data-name="memberships[__INDEX__][contact]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][contact]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('Telefon') ?></span><input type="text" data-name="memberships[__INDEX__][phone]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][phone]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section">
      <label class="dg-field"><span><?= SettingsUiText::e('E-Mail') ?></span><input type="email" data-name="memberships[__INDEX__][email]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][email]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Website') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="memberships[__INDEX__][website]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][website]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Terminvereinbarung (URL)') ?></span><input type="text" inputmode="url" autocomplete="url" data-website-url="1" data-name="memberships[__INDEX__][appointment_url]" placeholder="<?= SettingsUiText::e('https://…') ?>"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][appointment_url]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <div class="dg-form-section dg-field--wide">
      <label class="dg-field dg-field--wide"><span><?= SettingsUiText::e('Notiz') ?></span><input type="text" data-name="memberships[__INDEX__][notes]"></label>
<?php
  $helpFieldPage = 'einstellungen';
  $helpFieldTab = 'firmendaten';
  $helpFieldName = 'memberships[][notes]';
  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
  require DG_ROOT . '/views/partials/help-field.php';
?>
</div>
    <button type="button" class="dg-button dg-button--ghost dg-repeater-remove"><?= SettingsUiText::e('Entfernen') ?></button>
  </div>
</template>
