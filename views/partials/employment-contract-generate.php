<?php
/** @var int|null $contactId */
/** @var array<string, string> $employeeData */
/** @var array<string, array<string, string>|list<array<string, string>>> $employeeFiles */
/** @var bool $showEmployeeFields */
/** @var bool $canEdit */
$contactId = (int) ($contactId ?? 0);
$employeeData = $employeeData ?? EmployeeData::empty();
$employeeFiles = $employeeFiles ?? ContactFileStorage::emptyFiles();
$showEmployeeFields = !empty($showEmployeeFields);
$canEdit = !empty($canEdit);
$inAccordion = !empty($inAccordion);
if ($contactId <= 0 || !$showEmployeeFields || !$canEdit) {
    return;
}
$contractTypeGuess = EmploymentContractContext::resolveType($employeeData);
$contractTypeLabels = EmploymentContractContext::typeLabels();
$isMinijobGuess = $contractTypeGuess === EmploymentContractContext::TYPE_MINIJOB;
$hasTrainingVideo = trim((string) ($employeeData['training_video_url'] ?? '')) !== '';
$hasIfsgDuty = !empty($employeeData['food_hygiene_duty']);
$contractContact = isset($employmentContractContact) && $employmentContractContact instanceof Contact
    ? $employmentContractContact
    : ContactRepository::findById($contactId);
$missingPreview = [];
if ($contractContact instanceof Contact) {
    $ctxPreview = EmploymentContractContext::build($contractContact, ['contract_type' => $contractTypeGuess]);
    $missingPreview = $ctxPreview['missing'];
}
$existingContract = is_array($employeeFiles['employment_contract'] ?? null)
    ? $employeeFiles['employment_contract']
    : [];
$hasExistingContract = !empty($existingContract['path']);
$defaultContractName = UiLocale::text('crm.contacts.contract.default_name', 'Arbeitsvertrag.pdf');
$existingContractName = trim((string) ($existingContract['original_name'] ?? $defaultContractName));
$contractTypeCatalog = [
    EmploymentContractContext::TYPE_MINIJOB => 'crm.contacts.contract.type.minijob',
    EmploymentContractContext::TYPE_PARTTIME => 'crm.contacts.contract.type.parttime',
    EmploymentContractContext::TYPE_FULLTIME => 'crm.contacts.contract.type.fulltime',
];
?>
<form class="dg-form<?= $inAccordion ? '' : ' dg-panel' ?>" method="post" action="/app?page=kontakte&amp;action=edit&amp;id=<?= $contactId ?>">
  <?php if (!$inAccordion) : ?>
    <h2><?= View::escape(UiLocale::text('crm.contacts.section.contract', 'Arbeitsvertrag erzeugen')) ?></h2>
  <?php endif; ?>
  <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.contract.lead', 'Erzeugt ein PDF aus Stammdaten und Firmenangaben und legt es als Dokument „Arbeitsvertrag“ ab (auch unter Mitarbeiterdaten → Dokumente). Ein vorhandener Vertrag wird ersetzt. Bitte vor Unterzeichnung prüfen.')) ?></p>
  <?php if ($hasExistingContract) : ?>
    <div class="dg-flash dg-flash--info" role="status">
      <p><strong><?= View::escape(UiLocale::text('crm.contacts.contract.current', 'Aktueller Arbeitsvertrag:')) ?></strong> <?= View::escape($existingContractName !== '' ? $existingContractName : $defaultContractName) ?></p>
      <p class="dg-table__actions">
        <span class="dg-table__actions-group">
          <a class="dg-button dg-button--small" href="<?= View::escape(EmployeeDocuments::viewUrl($contactId, 'employment_contract')) ?>" target="_blank" rel="noopener"><?= View::escape(UiLocale::text('crm.action.view', 'Anzeigen')) ?></a>
          <a class="dg-button dg-button--small" href="<?= View::escape(EmployeeDocuments::downloadUrl($contactId, 'employment_contract')) ?>"><?= View::escape(UiLocale::text('crm.contacts.contract.download', 'Herunterladen')) ?></a>
        </span>
      </p>
    </div>
  <?php endif; ?>
  <?php if ($missingPreview !== []) : ?>
    <div class="dg-flash dg-flash--warning" role="status">
      <?= View::escape(UiLocale::text('crm.contacts.contract.incomplete', 'Noch unvollständig für den Nachweis (bitte in den Mitarbeiterdaten ergänzen oder „Trotzdem erzeugen“ nutzen):')) ?>
      <?= View::escape(implode('; ', array_map(static fn(array $m): string => ContactUiText::message((string) ($m['label'] ?? '')), $missingPreview))) ?>.
    </div>
  <?php endif; ?>
  <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
  <input type="hidden" name="id" value="<?= $contactId ?>">
  <input type="hidden" name="contact_generate_employment_contract" value="1">
  <div class="dg-form-grid">
    <div class="dg-form-section">
      <label class="dg-field">
      <span><?= View::escape(UiLocale::text('crm.contacts.contract.type', 'Vertragsart')) ?></span>
      <select name="contract_type">
        <?php foreach ($contractTypeLabels as $typeKey => $typeLabel) : ?>
          <option value="<?= View::escape($typeKey) ?>"<?= $contractTypeGuess === $typeKey ? ' selected' : '' ?>><?= View::escape(UiLocale::text($contractTypeCatalog[$typeKey] ?? '', (string) $typeLabel)) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
      <?php
        $helpFieldPage = 'kontakte';
        $helpFieldTab = '';
        $helpFieldName = 'contract_type';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
      ?>
    </div>
  </div>
  <div class="dg-form-section dg-field--wide">
    <label class="dg-field dg-field--checkbox dg-field--wide">
    <span><input type="checkbox" name="annex_training" value="1" checked> <?= View::escape(UiLocale::text('crm.contacts.contract.annex_training', 'Anlage Kurzschulung')) ?></span>
  </label>
    <?php
      $helpFieldPage = 'kontakte';
      $helpFieldTab = '';
      $helpFieldName = 'annex_training';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>
  <div class="dg-form-section dg-field--wide">
    <label class="dg-field dg-field--checkbox dg-field--wide">
    <span><input type="checkbox" name="annex_pension" value="1"<?= $isMinijobGuess ? ' checked' : '' ?>> <?= View::escape(UiLocale::text('crm.contacts.contract.annex_pension', 'Anlage Rentenversicherungsbefreiung (Minijob)')) ?></span>
  </label>
    <?php
      $helpFieldPage = 'kontakte';
      $helpFieldTab = '';
      $helpFieldName = 'annex_pension';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>
  <div class="dg-form-section dg-field--wide">
    <label class="dg-field dg-field--checkbox dg-field--wide">
    <span><input type="checkbox" name="annex_ifsg" value="1"<?= $hasIfsgDuty ? ' checked' : '' ?>> <?= View::escape(UiLocale::text('crm.contacts.contract.annex_ifsg', 'Anlage Infektionsschutz / Lebensmittelkontakt')) ?></span>
  </label>
    <?php
      $helpFieldPage = 'kontakte';
      $helpFieldTab = '';
      $helpFieldName = 'annex_ifsg';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>
  <div class="dg-form-section dg-field--wide">
    <label class="dg-field dg-field--checkbox dg-field--wide">
    <span><input type="checkbox" name="annex_video" value="1"<?= $hasTrainingVideo ? ' checked' : '' ?>> <?= View::escape(UiLocale::text('crm.contacts.contract.annex_video', 'Schulungsvideo-Link in Kurzschulung aufnehmen')) ?></span>
  </label>
    <?php
      $helpFieldPage = 'kontakte';
      $helpFieldTab = '';
      $helpFieldName = 'annex_video';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>
  <div class="dg-form-section dg-field--wide">
    <label class="dg-field dg-field--checkbox dg-field--wide">
    <span><input type="checkbox" name="force" value="1"> <?= View::escape(UiLocale::text('crm.contacts.contract.force', 'Trotzdem erzeugen (auch bei fehlenden Pflichtfeldern)')) ?></span>
  </label>
    <?php
      $helpFieldPage = 'kontakte';
      $helpFieldTab = '';
      $helpFieldName = 'force';
      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
      require DG_ROOT . '/views/partials/help-field.php';
    ?>
  </div>
  <div class="dg-form-actions">
    <button type="submit" class="dg-button dg-button--primary"><?= View::escape(UiLocale::text('crm.contacts.contract.submit', 'Vertrag als PDF erzeugen')) ?></button>
  </div>
</form>
