<?php
/** @var array<string, string> $employeeData */
/** @var array<string, array<string, string>> $employeeFiles */
/** @var int|null $contactId */
/** @var bool $showEmployeeFields */
/** @var bool $canEdit */
/** @var list<array<string, string>> $bankAccounts */
/** @var list<array<string, mixed>> $payrollWageAssignments */
/** @var list<array<string, mixed>> $payrollWageTypeOptions */
/** @var string $employeeRenderMode personal|rest|all */
$employeeData = $employeeData ?? EmployeeData::empty();
$employeeFiles = $employeeFiles ?? ContactFileStorage::emptyFiles();
$showEmployeeFields = $showEmployeeFields ?? false;
$canEdit = $canEdit ?? false;
$bankAccounts = $bankAccounts ?? [];
$payrollWageAssignments = $payrollWageAssignments ?? [];
$payrollWageTypeOptions = $payrollWageTypeOptions ?? [];
$employeeRenderMode = (string) ($employeeRenderMode ?? 'all');
if (!in_array($employeeRenderMode, ['personal', 'rest', 'all'], true)) {
    $employeeRenderMode = 'all';
}
$authUser = class_exists('AuthService') ? AuthService::user() : null;
$canViewPayroll = $authUser instanceof User && PayrollEmployeeAccess::canView($authUser);
$canEditPayroll = $canEdit && $authUser instanceof User && PayrollEmployeeAccess::canEdit($authUser);
$payrollWarnings = $canViewPayroll ? EmployeeData::collectPayrollWarnings($employeeData) : [];
$svDraftStatus = trim($employeeData['social_registration_status'] ?? SocialSecurityRegistrationDraft::STATUS_NONE);
$svDraftAt = trim($employeeData['social_registration_draft_at'] ?? '');
$hasSvDraft = trim($employeeData['social_registration_draft_json'] ?? '') !== '';
$sections = EmployeeData::sectionLabels();
$fields = EmployeeData::fields();
$grouped = [];
foreach ($fields as $key => $meta) {
    $grouped[$meta['section']][$key] = $meta;
}
$retentionUntil = EmployeeData::retentionUntil($employeeData);
$retentionStatus = EmployeeData::retentionStatus($employeeData);

$translateRetentionLabel = static function (array $status) use ($employeeData): string {
    $code = (string) ($status['status'] ?? 'open');
    if ($code === 'expired') {
        return UiLocale::text('crm.contacts.retention.expired_status', 'Löschfrist abgelaufen — Daten sollten gelöscht oder anonymisiert werden');
    }
    if ($code === 'due_soon') {
        return UiLocale::tf('crm.contacts.retention.due_soon', ['days' => (string) (int) ($status['days'] ?? 0)], (string) ($status['label'] ?? ''));
    }
    if ($code === 'active') {
        $until = EmployeeData::retentionUntil($employeeData) ?? '';
        return UiLocale::tf('crm.contacts.retention.active', ['date' => $until], (string) ($status['label'] ?? ''));
    }
    $label = (string) ($status['label'] ?? '');
    if ($label === 'Löschfrist konnte nicht berechnet werden') {
        return UiLocale::text('crm.contacts.retention.unknown', $label);
    }
    return UiLocale::text('crm.contacts.retention.open', 'Austritt noch nicht erfasst — Löschfrist offen');
};
$translatePayrollWarning = static function (string $warning): string {
    if (preg_match('/^Steuer-ID sollte 11 Ziffern haben \(aktuell: (\d+)\)\.$/u', $warning, $m) === 1) {
        return UiLocale::tf('crm.contacts.payroll.warn.tax_len', ['count' => $m[1]], $warning);
    }
    $exact = [
        'Steuer-ID fehlt — Monatslauf später blockiert.' => 'crm.contacts.payroll.warn.tax_missing',
        'Betriebsnummer Krankenkasse sollte 8 Ziffern haben.' => 'crm.contacts.payroll.warn.kk_bn',
        'Begründung beherrschender GF zu kurz (mind. 10 Zeichen, Prüfung dokumentieren).' => 'crm.contacts.payroll.warn.gf_short',
        'Midi-Job: Jahresentgelt-Schätzer fehlt.' => 'crm.contacts.payroll.warn.midijob',
        'GF ohne Flag „beherrschend“ — SV-Status manuell prüfen.' => 'crm.contacts.payroll.warn.gf_flag',
    ];
    if (isset($exact[$warning])) {
        return UiLocale::text($exact[$warning], $warning);
    }
    if (str_starts_with($warning, 'Für Monatslauf fehlt noch: ')) {
        $raw = substr($warning, strlen('Für Monatslauf fehlt noch: '));
        $labels = [
            'Beschäftigungsart (Lohn)' => UiLocale::text('crm.contacts.employee.field.payroll_employment_type', $raw),
            'Steuer-ID' => UiLocale::text('crm.contacts.payroll.missing.tax_id', $raw),
            'Steuerklasse' => UiLocale::text('crm.contacts.employee.field.tax_class', $raw),
            'Kinderfreibeträge (0 eintragen wenn keine)' => UiLocale::text('crm.contacts.payroll.missing.children', $raw),
            'Konfession / KiSt' => UiLocale::text('crm.contacts.employee.field.religion_code', $raw),
            'Eintritt' => UiLocale::text('crm.contacts.employee.field.entry_date', $raw),
            'SV-Nummer' => UiLocale::text('crm.contacts.payroll.missing.sv', $raw),
            'Krankenkasse' => UiLocale::text('crm.contacts.payroll.missing.health', $raw),
            'Beitragsgruppenschlüssel' => UiLocale::text('crm.contacts.employee.field.contribution_group_key', $raw),
            'Personengruppenschlüssel' => UiLocale::text('crm.contacts.employee.field.person_group_key', $raw),
            'Jahresentgelt-Schätzer' => UiLocale::text('crm.contacts.employee.field.annual_earnings_estimate_eur', $raw),
            'GF-Begründung' => UiLocale::text('crm.contacts.payroll.missing.gf_reason', $raw),
        ];
        return UiLocale::tf('crm.contacts.payroll.warn.missing', ['label' => $labels[$raw] ?? $raw], $warning);
    }
    return $warning;
};
$draftStatusCatalog = [
    SocialSecurityRegistrationDraft::STATUS_NONE => ['crm.contacts.sv.draft.none', 'Noch nicht vorbereitet'],
    SocialSecurityRegistrationDraft::STATUS_DRAFT => ['crm.contacts.sv.draft.draft', 'Entwurf unvollständig'],
    SocialSecurityRegistrationDraft::STATUS_READY => ['crm.contacts.sv.draft.ready', 'Entwurf bereit (nicht versendet)'],
];
$filingOfficeHints = [];
foreach (['kk_employee', 'kbs_minijob', 'kbs_sector', 'drv_regional'] as $officeKey) {
    $filingOfficeHints[$officeKey] = UiLocale::text('crm.contacts.employee.filing.' . $officeKey, EmployeeData::filingOfficeHint($officeKey));
}
$disabilitySupplementaryOptions = EmployeeData::disabilitySupplementaryOptions();
$socialApplicationSteps = [];
$socialStepKeys = [
    'kk_employee' => ['crm.contacts.sv.kk.1', 'crm.contacts.sv.kk.2', 'crm.contacts.sv.kk.3', 'crm.contacts.sv.kk.4', 'crm.contacts.sv.kk.5'],
    'kbs_minijob' => ['crm.contacts.sv.kbs_minijob.1', 'crm.contacts.sv.kbs_minijob.2', 'crm.contacts.sv.kbs_minijob.3'],
    'kbs_sector' => ['crm.contacts.sv.kbs_sector.1', 'crm.contacts.sv.kbs_sector.2', 'crm.contacts.sv.kbs_sector.3'],
    'drv_regional' => ['crm.contacts.sv.drv.1', 'crm.contacts.sv.drv.2', 'crm.contacts.sv.drv.3'],
];
foreach (EmployeeData::socialSecurityApplicationStepsByOffice() as $officeKey => $steps) {
    $translated = [];
    foreach ($steps as $stepIndex => $step) {
        $stepKey = $socialStepKeys[$officeKey][$stepIndex] ?? '';
        $translated[] = $stepKey !== '' ? UiLocale::text($stepKey, (string) $step) : (string) $step;
    }
    $socialApplicationSteps[$officeKey] = $translated;
}
$kkFieldKeys = [
    'health_insurance',
    'health_insurance_number',
    'health_insurance_website',
    'health_insurance_appointment_url',
];

$renderSectionFields = static function (string $sectionKey, array $sectionFields) use (
    $employeeData,
    $showEmployeeFields,
    $canEditPayroll,
    $bankAccounts,
    $disabilitySupplementaryOptions
): void {
    if ($sectionFields === []) {
        return;
    }
    echo '<div class="dg-form-grid">';
    View::partial('partials/employee-data-field-inputs', compact(
        'sectionKey',
        'sectionFields',
        'employeeData',
        'showEmployeeFields',
        'canEditPayroll',
        'bankAccounts',
        'disabilitySupplementaryOptions'
    ));
    echo '</div>';
};

if ($employeeRenderMode === 'personal') {
    $personalFields = $grouped['personal'] ?? [];
    ?>
<div
  class="dg-employee-section"
  data-employee-section<?= $showEmployeeFields ? '' : ' hidden' ?>
>
  <?php if ($personalFields !== []) : ?>
    <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.personal_lead', 'Persönliche Angaben für Mitarbeiterrollen.')) ?></p>
    <?php $renderSectionFields('personal', $personalFields); ?>
  <?php endif; ?>
</div>
    <?php
    return;
}
?>
<div
  class="dg-employee-section"
  data-employee-section<?= $showEmployeeFields ? '' : ' hidden' ?>
  data-filing-hints="<?= View::escape(json_encode($filingOfficeHints, JSON_UNESCAPED_UNICODE)) ?>"
  data-social-steps="<?= View::escape(json_encode($socialApplicationSteps, JSON_UNESCAPED_UNICODE)) ?>"
  data-sv-group-suggestions="<?= View::escape(json_encode(EmployeeData::svGroupKeySuggestionsByEmploymentType(), JSON_UNESCAPED_UNICODE)) ?>"
  data-sv-known-person="<?= View::escape(json_encode(EmployeeData::knownDefaultPersonGroupKeys(), JSON_UNESCAPED_UNICODE)) ?>"
  data-sv-known-contrib="<?= View::escape(json_encode(EmployeeData::knownDefaultContributionGroupKeys(), JSON_UNESCAPED_UNICODE)) ?>"
  data-sv-pending="<?= View::escape(UiLocale::text('crm.contacts.sv.pending_short', 'SV-Nummer fehlt noch — Mitarbeiter beim Arbeitgeber anmelden (siehe Schritte).')) ?>"
  data-sv-requested="<?= View::escape(UiLocale::text('crm.contacts.sv.requested', 'Anmeldung läuft bereits — SV-Nummer abwarten und nach Erhalt unten eintragen.')) ?>"
>
  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.section.employee', 'Mitarbeiterdaten')) ?></summary>
    <div class="dg-form-accordion__body">
      <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.confidential', 'Vertrauliche Personalinformationen — nur für Rolle Mitarbeiter oder Administrator. Speicherdauer: 10 Jahre nach Austritt.')) ?></p>
      <?php if (($contactId ?? 0) > 0) : ?>
        <?php View::partial('partials/employee-document-list', compact('employeeFiles', 'contactId')); ?>
      <?php endif; ?>
    </div>
  </details>

  <?php
    $svDone = false;
    $contractDone = false;
    foreach ($grouped as $sectionKey => $sectionFields) :
        if ($sectionKey === 'personal' && $employeeRenderMode === 'rest') {
            continue;
        }
        if ($sectionKey === 'payroll' && !$canViewPayroll) {
            continue;
        }
        if (in_array($sectionKey, ['social', 'health', 'disability'], true)) {
            if ($svDone) {
                continue;
            }
            $svDone = true;
            $socialFields = $grouped['social'] ?? [];
            $healthFields = $grouped['health'] ?? [];
            $disabilityFields = $grouped['disability'] ?? [];
            $kkFields = [];
            $healthOnlyFields = [];
            foreach ($healthFields as $hk => $hm) {
                if (in_array($hk, $kkFieldKeys, true)) {
                    $kkFields[$hk] = $hm;
                } else {
                    $healthOnlyFields[$hk] = $hm;
                }
            }
            ?>
  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.social', 'Sozialversicherung')) ?></summary>
    <div class="dg-form-accordion__body">
      <details class="dg-form-accordion dg-form-accordion--nested">
        <summary><?= View::escape(UiLocale::text('crm.contacts.section.health_fund', 'Krankenkasse')) ?></summary>
        <div class="dg-form-accordion__body">
          <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.health_lead', 'Krankenkasse / Krankenversicherung (GKV oder PKV) und die Versichertennummer von der Versichertenkarte — mit Vorschlägen beim Tippen des Versicherernamens.')) ?></p>
          <?php $renderSectionFields('health', $kkFields); ?>
        </div>
      </details>

      <details class="dg-form-accordion dg-form-accordion--nested">
        <summary><?= View::escape(UiLocale::text('crm.contacts.section.pension', 'Deutsche Rentenversicherung')) ?></summary>
        <div class="dg-form-accordion__body">
          <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.sv_lead', 'Die Sozialversicherungsnummer ist eine einheitliche Nummer für alle Zweige. Fehlt sie, Status „Noch nicht vorhanden“ oder „Beantragt“ wählen, Meldestelle festlegen — die Anmeldung läuft dort (nicht direkt bei der DRV). Den Namen der Krankenkasse erfassen Sie unter Krankenkasse.')) ?></p>
          <p class="dg-lead dg-filing-hint" data-filing-hint hidden></p>
          <div class="dg-social-guide" data-social-guide hidden>
            <p class="dg-social-guide__title"><strong><?= View::escape(UiLocale::text('crm.contacts.sv_steps', 'SV-Nummer beantragen — Vorgehen:')) ?></strong></p>
            <ol class="dg-social-guide__steps" data-social-guide-steps></ol>
          </div>
          <?php if (($contactId ?? 0) > 0 && $hasSvDraft) : ?>
            <div class="dg-sv-draft">
              <p><strong><?= View::escape(UiLocale::text('crm.contacts.employee.draft', 'Anmeldungs-Entwurf:')) ?></strong> <?= View::escape(isset($draftStatusCatalog[$svDraftStatus]) ? UiLocale::text($draftStatusCatalog[$svDraftStatus][0], $draftStatusCatalog[$svDraftStatus][1]) : SocialSecurityRegistrationDraft::draftStatusLabel($svDraftStatus)) ?></p>
              <?php if ($svDraftAt !== '') : ?>
                <?php
                  $draftLabel = View::formatDateTimeLabel($svDraftAt);
                ?>
                <p class="dg-lead"><?= View::escape(UiLocale::tf('crm.contacts.employee.draft_prepared', ['when' => $draftLabel], 'Zuletzt vorbereitet: ' . $draftLabel . ' — nur im CRM, nicht versendet.')) ?></p>
              <?php endif; ?>
              <p class="dg-lead">
                <a class="dg-button dg-button--small" href="/app?page=kontakte&amp;action=sv-draft&amp;id=<?= (int) $contactId ?>"><?= View::escape(UiLocale::text('crm.contacts.sv_download', 'Entwurf als JSON herunterladen')) ?></a>
              </p>
            </div>
          <?php endif; ?>
          <?php if ($canEdit && ($contactId ?? 0) > 0) : ?>
            <div class="dg-sv-draft-actions">
              <button type="submit" name="prepare_sv_registration" value="1" class="dg-button">
                <?= View::escape(UiLocale::text('crm.contacts.employee.prepare', 'Anmeldung vorbereiten (nicht absenden)')) ?>
              </button>
              <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.prepare_lead', 'Speichert die aktuellen Angaben und erstellt einen DEÜV-Anmeldungs-Entwurf im CRM. Es erfolgt keine Übermittlung an Krankenkasse oder Knappschaft.')) ?></p>
            </div>
          <?php endif; ?>
          <?php $renderSectionFields('social', $socialFields); ?>
        </div>
      </details>

      <details class="dg-form-accordion dg-form-accordion--nested">
        <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.disability', 'Behinderung')) ?></summary>
        <div class="dg-form-accordion__body">
          <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.disability_lead', 'Grad der Behinderung und Zusatzbuchstaben wie auf dem Schwerbehindertenausweis. Bei chronischen Krankheiten, Arbeitsunfällen o. Ä. können zusätzlich ärztliche Atteste hochgeladen werden.')) ?></p>
          <?php $renderSectionFields('disability', $disabilityFields); ?>
          <div class="dg-form-grid">
            <?php foreach (EmployeeData::disabilityDocumentTypes() as $docType => $docLabel) : ?>
              <div class="dg-form-section dg-field--wide">
                <label class="dg-field dg-field--wide">
                <span><?= View::escape(UiLocale::text('crm.contacts.employee.doc.' . $docType, (string) $docLabel) . UiLocale::text('crm.contacts.employee.upload_suffix', ' (Upload)')) ?></span>
                <input type="file" name="employee_files[<?= View::escape($docType) ?>]" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*">
              </label>
                <?php
                  $helpFieldPage = 'kontakte';
                  $helpFieldTab = '';
                  $helpFieldName = 'employee_files[]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </div>
            <?php endforeach; ?>
            <div class="dg-form-section dg-field--wide">
              <label class="dg-field dg-field--wide">
              <span><?= View::escape(UiLocale::text('crm.contacts.employee.medical', 'Ärztliche Atteste (Upload)')) ?></span>
              <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.medical_lead', 'Chronische Krankheiten, Arbeitsunfall, Arbeitsunfähigkeit u. Ä. — mehrere Dateien möglich.')) ?></p>
              <input type="file" name="employee_files[medical_certificates][]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*">
            </label>
              <?php
                $helpFieldPage = 'kontakte';
                $helpFieldTab = '';
                $helpFieldName = 'employee_files[medical_certificates][]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
              ?>
            </div>
          </div>
        </div>
      </details>

      <details class="dg-form-accordion dg-form-accordion--nested">
        <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.health', 'Gesundheitsdaten')) ?></summary>
        <div class="dg-form-accordion__body">
          <?php $renderSectionFields('health', $healthOnlyFields); ?>
        </div>
      </details>
    </div>
  </details>
            <?php
            continue;
        }

        if ($sectionKey === 'employment' || $sectionKey === 'contract') {
            if ($contractDone) {
                continue;
            }
            $contractDone = true;
            $employmentFields = $grouped['employment'] ?? [];
            $contractFields = $grouped['contract'] ?? [];
            ?>
  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.employment', 'Beschäftigungsdaten')) ?></summary>
    <div class="dg-form-accordion__body">
      <?php if ($employmentFields !== []) : ?>
        <h3 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.employee.employment', 'Beschäftigung')) ?></h3>
        <?php $renderSectionFields('employment', $employmentFields); ?>
      <?php endif; ?>
      <?php if ($contractFields !== []) : ?>
        <h3 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.employee.contract_data', 'Arbeitsvertragsdaten')) ?></h3>
        <?php $renderSectionFields('contract', $contractFields); ?>
      <?php endif; ?>
    </div>
  </details>
            <?php
            continue;
        }

        if ($sectionKey === 'payroll') {
            ?>
  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.payroll', 'Lohnabrechnung')) ?></summary>
    <div class="dg-form-accordion__body">
      <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.payroll_lead', 'Stammdaten für die eigene Lohnabrechnung. Steuerklasse manuell — ELStAM folgt später. SV-Meldestelle und Krankenkassenname bleiben unter Sozialversicherung. Lohnarten-Zuordnung im eigenen Abschnitt; Freitext „Lohn / Gehalt“ unter Beschäftigungsdaten ist nur Hinweis. Kein Monatslauf in diesem Block.')) ?></p>
      <?php if (!$canEditPayroll) : ?>
        <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.employee.payroll_readonly', 'Nur Lesen — zum Speichern der Lohnfelder Admin-Recht bzw. Modul „Lohn & Gehalt“ nötig.')) ?></p>
      <?php endif; ?>
      <?php if ($payrollWarnings !== []) : ?>
        <div class="dg-flash dg-flash--warning">
          <p><strong><?= View::escape(UiLocale::text('crm.contacts.employee.payroll_hints', 'Hinweise (Speichern bleibt möglich; Monatslauf später):')) ?></strong></p>
          <ul>
            <?php foreach ($payrollWarnings as $w) : ?>
              <li><?= View::escape($translatePayrollWarning((string) $w)) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <?php $renderSectionFields('payroll', $sectionFields); ?>
    </div>
  </details>
  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.wage_assign', 'Lohnarten-Zuordnung')) ?></summary>
    <div class="dg-form-accordion__body">
      <?php View::partial('partials/employee-data-wage-assignments', compact(
          'canEditPayroll',
          'payrollWageAssignments',
          'payrollWageTypeOptions'
      )); ?>
    </div>
  </details>
            <?php
            continue;
        }

        if ($employeeRenderMode === 'all' && $sectionKey === 'personal') {
            $title = $sections[$sectionKey] ?? $sectionKey;
        } else {
            $title = $sections[$sectionKey] ?? $sectionKey;
        }
        ?>
  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.' . $sectionKey, (string) $title)) ?></summary>
    <div class="dg-form-accordion__body">
      <?php $renderSectionFields($sectionKey, $sectionFields); ?>
    </div>
  </details>
    <?php endforeach; ?>

  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.documents', (string) ($sections['documents'] ?? 'Dokumente'))) ?></summary>
    <div class="dg-form-accordion__body">
      <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.docs_hint', 'PDF, JPG, PNG oder WEBP — max. 10 MB pro Datei.')) ?></p>
      <div class="dg-form-grid">
        <?php foreach (EmployeeData::documentTypes() as $docType => $docLabel) : ?>
          <div class="dg-form-section dg-field--wide">
            <label class="dg-field dg-field--wide">
            <span><?= View::escape(UiLocale::text('crm.contacts.employee.doc.' . $docType, (string) $docLabel)) ?></span>
            <input type="file" name="employee_files[<?= View::escape($docType) ?>]" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*">
          </label>
            <?php
              $helpFieldPage = 'kontakte';
              $helpFieldTab = '';
              $helpFieldName = 'employee_files[]';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
            ?>
          </div>
        <?php endforeach; ?>
        <div class="dg-form-section dg-field--wide">
          <label class="dg-field dg-field--wide">
          <span><?= View::escape(UiLocale::text('crm.contacts.employee.payslip_upload', 'Externe Lohn-PDFs / payroll_slip (Upload)')) ?></span>
          <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee.payslip_lead', 'Vom Steuerberater/Lohnbüro erhaltene PDF ablegen (Monat im Dateinamen empfohlen). Parallel erzeugt das CRM eigene Final-PDFs nach Sperre des Monatslaufs — siehe Lohnkonto und Kontaktansicht „CRM-Abrechnungen“. Mehrere Dateien möglich; fremde Uploads werden nicht automatisch gelöscht.')) ?> <a href="/app?page=lohn-lohnkonto"><?= View::escape(UiLocale::text('crm.contacts.employee.payroll_account', 'Lohnkonto')) ?></a></p>
          <input type="file" name="employee_files[payroll_slip][]" multiple accept=".pdf,application/pdf">
        </label>
          <?php
            $helpFieldPage = 'kontakte';
            $helpFieldTab = '';
            $helpFieldName = 'employee_files[payroll_slip][]';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
          ?>
        </div>
      </div>
    </div>
  </details>

  <details class="dg-form-accordion">
    <summary><?= View::escape(UiLocale::text('crm.contacts.employee.section.retention', (string) ($sections['retention'] ?? 'Speicherdauer'))) ?></summary>
    <div class="dg-form-accordion__body">
      <div class="dg-retention dg-retention--<?= View::escape($retentionStatus['status']) ?>">
        <p class="dg-lead"><?= View::escape(UiLocale::tf('crm.contacts.employee.retention_lead', ['window' => EmployeeRetentionService::purgeWindowLabel()], 'Nach dem Austritt werden Mitarbeiterdaten noch 10 Jahre aufbewahrt. Danach werden nur die Mitarbeiter-spezifischen Felder und Dokumente automatisch entfernt; Name, Adresse, Kontakt und Kundendaten bleiben erhalten. Die Rolle wird dann auf Kunde gesetzt. Die Bereinigung erfolgt automatisch in den ersten zwei Januarwochen (' . EmployeeRetentionService::purgeWindowLabel() . '), sobald ein Administrator oder Mitarbeiter das CRM nutzt (einmal pro Login-Sitzung).')) ?></p>
        <p><strong><?= View::escape(UiLocale::text('crm.contacts.employee.status', 'Status:')) ?></strong> <?= View::escape($translateRetentionLabel($retentionStatus)) ?></p>
        <?php if ($retentionUntil !== null) : ?>
          <p><strong><?= View::escape(UiLocale::text('crm.contacts.employee.deletion', 'Löschfrist:')) ?></strong> <?= View::keep((string) $retentionUntil) ?></p>
        <?php elseif (trim($employeeData['exit_date'] ?? '') === '') : ?>
          <p><?= View::escape(UiLocale::text('crm.contacts.employee.need_exit', 'Bitte Austritt erfassen, sobald die Beschäftigung endet.')) ?></p>
        <?php endif; ?>
        <?php if ($retentionStatus['status'] === 'expired') : ?>
          <p class="dg-retention__warn"><?= View::escape(UiLocale::tf('crm.contacts.employee.expired', ['window' => EmployeeRetentionService::purgeWindowLabel()], 'Löschfrist abgelaufen — in den ersten zwei Januarwochen (' . EmployeeRetentionService::purgeWindowLabel() . ') werden Mitarbeiterdaten beim CRM-Aufruf entfernt und die Rolle auf Kunde gesetzt.')) ?></p>
        <?php endif; ?>
      </div>
    </div>
  </details>
</div>
