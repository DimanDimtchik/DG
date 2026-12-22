<?php
/** @var User $user */
/** @var Contact $contact */
$salutationLabels = [
    'Herr' => UiLocale::text('crm.contacts.salutation.herr', 'Herr'),
    'Frau' => UiLocale::text('crm.contacts.salutation.frau', 'Frau'),
    'Divers' => UiLocale::text('crm.contacts.salutation.divers', 'Divers'),
    'Firma' => UiLocale::text('crm.contacts.salutation.firma', 'Firma'),
    'Team' => UiLocale::text('crm.contacts.salutation.team', 'Team'),
];
$salutationShown = $contact->salutation !== ''
    ? ($salutationLabels[$contact->salutation] ?? $contact->salutation)
    : UiLocale::text('crm.contacts.word', 'Kontakt');
$translateRetentionLabel = static function (array $status) use ($contact): string {
    $code = (string) ($status['status'] ?? 'open');
    if ($code === 'expired') {
        return UiLocale::text('crm.contacts.retention.expired_status', 'Löschfrist abgelaufen — Daten sollten gelöscht oder anonymisiert werden');
    }
    if ($code === 'due_soon') {
        return UiLocale::tf('crm.contacts.retention.due_soon', ['days' => (string) (int) ($status['days'] ?? 0)], (string) ($status['label'] ?? ''));
    }
    if ($code === 'active') {
        $until = EmployeeData::retentionUntil($contact->employeeData) ?? '';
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
    $prefix = 'Für Monatslauf fehlt noch: ';
    if (str_starts_with($warning, $prefix)) {
        $raw = substr($warning, strlen($prefix));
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
$employeeFieldLabel = static function (array $field): string {
    $key = (string) ($field['key'] ?? '');
    $german = (string) ($field['label'] ?? '');
    if ($key === 'retention_until') {
        return rtrim(UiLocale::text('crm.contacts.retention_until', 'Löschfrist (10 Jahre nach Austritt):'), ':');
    }
    if ($key === '') {
        return $german;
    }
    return UiLocale::text('crm.contacts.employee.field.' . $key, $german);
};
$bankDetailLabel = static function (string $german): string {
    $map = [
        'Kontoinhaber' => 'crm.contacts.bank.detail.account_holder',
        'IBAN' => 'crm.contacts.bank.detail.iban',
        'BIC' => 'crm.contacts.bank.detail.bic',
        'Bank / Anbieter' => 'crm.contacts.bank.detail.bank_name',
        'Kartennetz / Anbieter' => 'crm.contacts.bank.detail.provider',
        'Kartenart (Code)' => 'crm.contacts.bank.detail.card_brand',
        'Karteninstitut' => 'crm.contacts.bank.detail.card_issuer',
        'BIN' => 'crm.contacts.bank.detail.bin',
        'Kartennummer (maskiert)' => 'crm.contacts.bank.detail.card_number_masked',
        'Letzte 4 Ziffern' => 'crm.contacts.bank.detail.card_last4',
        'Gültig bis' => 'crm.contacts.bank.detail.expiry',
        'E-Mail' => 'crm.contacts.bank.detail.email',
        'Merchant-ID' => 'crm.contacts.bank.detail.merchant_id',
        'Account-ID' => 'crm.contacts.bank.detail.account_id',
        'Profile-ID' => 'crm.contacts.bank.detail.profile_id',
        'Gläubiger-ID' => 'crm.contacts.bank.detail.creditor_id',
        'Hauptkonto (Dokumente)' => 'crm.contacts.bank.primary_docs',
    ];
    $key = $map[$german] ?? '';
    return $key !== '' ? UiLocale::text($key, $german) : $german;
};
$svStepKeys = [
    'SV-Nummer fehlt noch — Mitarbeiter beim Arbeitgeber anmelden (siehe Schritte unten).' => 'crm.contacts.sv.pending',
    'Anmeldung läuft bereits — SV-Nummer abwarten und nach Erhalt unten eintragen.' => 'crm.contacts.sv.requested',
    'Stammdaten vollständig erfassen (Name, Geburtsdatum, Adresse).' => 'crm.contacts.sv.kk.1',
    'Krankenkasse des Mitarbeiters unter Gesundheitsdaten eintragen.' => 'crm.contacts.sv.kk.2',
    'Anmeldung zur Sozialversicherung (DEÜV-Meldung) an die Krankenkasse senden — über Lohnbüro, DATEV oder Ihr SV-Meldeverfahren.' => 'crm.contacts.sv.kk.3',
    'Krankenkasse meldet an die Deutsche Rentenversicherung; die SV-Nummer wird neu vergeben oder eine bestehende zugeordnet.' => 'crm.contacts.sv.kk.4',
    'SV-Nummer aus Rückmeldung der Krankenkasse oder vom Mitarbeiter übernehmen, Status auf „Vorhanden“ setzen.' => 'crm.contacts.sv.kk.5',
    'Minijob beim Arbeitgeber anmelden (geringfügige Beschäftigung).' => 'crm.contacts.sv.kbs_minijob.1',
    'Meldung über die Minijob-Zentrale der Knappschaft-Bahn-See (DEÜV) — oft Pauschalabgabe durch den Arbeitgeber.' => 'crm.contacts.sv.kbs_minijob.2',
    'SV-Nummer wird vergeben oder zugeordnet; nach Erhalt hier eintragen und Status auf „Vorhanden“ setzen.' => 'crm.contacts.sv.kbs_minijob.3',
    'Zuständigkeit Knappschaft-Bahn-See prüfen (Bergbau, Bahn oder See).' => 'crm.contacts.sv.kbs_sector.1',
    'Anmeldung über die zuständige Meldestelle der Knappschaft durchführen.' => 'crm.contacts.sv.kbs_sector.2',
    'SV-Nummer nach Rückmeldung eintragen, Status auf „Vorhanden“ setzen.' => 'crm.contacts.sv.kbs_sector.3',
    'Sonderfall mit Lohnbüro oder DRV-Regionalträger klären.' => 'crm.contacts.sv.drv.1',
    'Anmeldung über den vereinbarten Weg (ohne laufende Krankenkasse des Mitarbeiters).' => 'crm.contacts.sv.drv.2',
    'SV-Nummer nach Erteilung eintragen, Status auf „Vorhanden“ setzen.' => 'crm.contacts.sv.drv.3',
];
?>
<div class="dg-wrap">
  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <?php View::partial('partials/back-nav', [
          'href' => '/app?page=kontakte',
          'label' => UiLocale::text('crm.contacts.back_list', 'Zurück zu Kontakten'),
      ]); ?>
      <h1 class="dg-page-title"><?= View::keep($contact->listLabel()) ?></h1>
      <p class="dg-lead">
        <?= View::escape($salutationShown) ?>
        · <?= View::escape($contact->roleLabel()) ?>
        · <?= View::escape($contact->login) ?>
      </p>
    </div>
    <div class="dg-toolbar">
      <?php if (ContactAccessResolver::canEditContact($user, $contact)) : ?>
        <a class="dg-button" href="/app?page=kontakte&amp;action=edit&amp;id=<?= $contact->id ?>"><?= View::escape(UiLocale::text('crm.action.edit', 'Bearbeiten')) ?></a>
      <?php endif; ?>
    </div>
  </header>

  <div class="dg-detail-grid">
    <section class="dg-panel">
      <h2><?= View::escape(UiLocale::text('crm.contacts.section.master_company', 'Stamm / Firma')) ?></h2>
      <dl class="dg-dl">
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.company', 'Firmenname')) ?></dt>
        <dd><?= View::keep($contact->companyName !== '' ? $contact->companyName : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.salutation', 'Anrede')) ?></dt>
        <dd><?= View::escape($contact->salutation !== '' ? ($salutationLabels[$contact->salutation] ?? $contact->salutation) : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.first_name', 'Vorname')) ?></dt>
        <dd><?= View::keep($contact->firstName !== '' ? $contact->firstName : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.last_name', 'Nachname')) ?></dt>
        <dd><?= View::keep($contact->lastName !== '' ? $contact->lastName : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.tax_number', 'Steuernummer')) ?></dt>
        <dd><?= View::keep($contact->taxNumber !== '' ? $contact->taxNumber : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.vat_id', 'USt-IdNr.')) ?></dt>
        <dd><?= View::keep($contact->vatId !== '' ? $contact->vatId : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.document_locale', 'Dokumentsprache')) ?></dt>
        <dd><?= View::escape($contact->documentLocale !== '' ? DocumentLocale::label($contact->documentLocale) : UiLocale::text('crm.contacts.document_locale.instance', 'Instanzstandard')) ?></dd>
      </dl>
    </section>

    <section class="dg-panel">
      <h2><?= View::escape(UiLocale::text('crm.contacts.section.customer', 'Kunde / Lieferant')) ?></h2>
      <dl class="dg-dl">
        <dt><?= View::escape(UiLocale::text('crm.contacts.col_customer_no', 'Kundennummer')) ?></dt>
        <dd><?= View::escape($contact->customerNumber !== '' ? $contact->customerNumber : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.import.supplier_number', 'Lieferantennummer')) ?></dt>
        <dd><?= View::escape($contact->supplierNumber !== '' ? $contact->supplierNumber : '—') ?></dd>
        <?php if ($contact->isCompany() || $contact->supplierCustomerNumber !== '') : ?>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.supplier_customer_no', 'Kundennummer beim Lieferanten')) ?></dt>
        <dd><?= View::escape($contact->supplierCustomerNumber !== '' ? $contact->supplierCustomerNumber : '—') ?></dd>
        <?php endif; ?>
      </dl>
    </section>

    <section class="dg-panel">
      <h2><?= View::escape(UiLocale::text('crm.contacts.section.communication', 'Kommunikation')) ?></h2>
      <dl class="dg-dl">
        <dt><?= View::escape(UiLocale::text('crm.contacts.col_email', 'E-Mail')) ?></dt>
        <dd><?= ContactChannelLink::emailHtml($contact->email) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.email2', 'E-Mail 2')) ?></dt>
        <dd><?= ContactChannelLink::emailHtml($contact->email2) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.phone1', 'Telefon 1')) ?></dt>
        <dd><?= ContactChannelLink::phoneHtml($contact->phone1) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.phone2', 'Telefon 2')) ?></dt>
        <dd><?= ContactChannelLink::phoneHtml($contact->phone2) ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.website', 'Website')) ?></dt>
        <dd>
          <?php if ($contact->website !== '') : ?>
            <a href="<?= View::escape($contact->website) ?>" target="_blank" rel="noopener"><?= View::escape($contact->website) ?></a>
          <?php else : ?>
            —
          <?php endif; ?>
        </dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.note', 'Bemerkung (intern)')) ?></dt>
        <dd><?= $contact->contactNote !== '' ? nl2br(View::escape($contact->contactNote)) : '—' ?></dd>
      </dl>
    </section>

    <section class="dg-panel">
      <h2><?= View::escape(UiLocale::text('crm.contacts.section.address', 'Adresse')) ?></h2>
      <dl class="dg-dl">
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.address1', 'Adresse 1')) ?></dt>
        <dd><?= View::escape($contact->addressLine1() !== '' ? $contact->addressLine1() : '—') ?></dd>
        <dt><?= View::escape(UiLocale::text('crm.contacts.field.address2', 'Adresse 2')) ?></dt>
        <dd><?= View::escape($contact->addressLine2() !== '' ? $contact->addressLine2() : '—') ?></dd>
      </dl>
    </section>

    <?php if (!empty($showEmployeeFields) && CrmRole::hasEmployeeProfile($contact->contactRole)) : ?>
      <?php
        $employeeDetailFields = EmployeeData::detailFields($contact->employeeData);
        $retentionUntil = EmployeeData::retentionUntil($contact->employeeData);
        $retentionStatus = EmployeeData::retentionStatus($contact->employeeData);
      ?>
      <?php if ($retentionStatus['status'] !== 'open') : ?>
        <div class="dg-retention dg-retention--<?= View::escape($retentionStatus['status']) ?> dg-mb-4">
          <p><strong><?= View::escape(UiLocale::text('crm.contacts.retention', 'Aufbewahrung:')) ?></strong> <?= View::escape($translateRetentionLabel($retentionStatus)) ?></p>
          <?php if ($retentionUntil !== null) : ?>
            <p><strong><?= View::escape(UiLocale::text('crm.contacts.retention_until', 'Löschfrist (10 Jahre nach Austritt):')) ?></strong> <?= View::keep((string) $retentionUntil) ?></p>
          <?php endif; ?>
          <?php if ($retentionStatus['status'] === 'expired') : ?>
            <p class="dg-retention__warn"><?= View::escape(UiLocale::tf('crm.contacts.retention_expired', ['window' => EmployeeRetentionService::purgeWindowLabel()], 'Löschfrist abgelaufen — Bereinigung in den ersten zwei Januarwochen (' . EmployeeRetentionService::purgeWindowLabel() . ') beim CRM-Aufruf.')) ?></p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <?php
        $svNumber = trim($contact->employeeData['social_security_number'] ?? '');
        $svStatus = $contact->employeeData['social_security_status'] ?? 'pending';
        $svOffice = $contact->employeeData['social_filing_office'] ?? '';
        $svApplicationSteps = $svNumber === '' && $svStatus !== 'received'
            ? EmployeeData::socialSecurityApplicationSteps($svOffice, $svStatus)
            : [];
      ?>
      <?php if ($svApplicationSteps !== []) : ?>
        <div class="dg-social-guide dg-social-guide--detail">
          <p class="dg-social-guide__title"><strong><?= View::escape(UiLocale::text('crm.contacts.sv_steps', 'SV-Nummer beantragen — Vorgehen:')) ?></strong></p>
          <ol class="dg-social-guide__steps">
            <?php foreach ($svApplicationSteps as $step) : ?>
              <li><?= View::escape(isset($svStepKeys[$step]) ? UiLocale::text($svStepKeys[$step], (string) $step) : (string) $step) ?></li>
            <?php endforeach; ?>
          </ol>
        </div>
      <?php endif; ?>
      <?php
        $svDraftStatus = trim($contact->employeeData['social_registration_status'] ?? SocialSecurityRegistrationDraft::STATUS_NONE);
        $svDraftAt = trim($contact->employeeData['social_registration_draft_at'] ?? '');
        $hasSvDraft = trim($contact->employeeData['social_registration_draft_json'] ?? '') !== '';
      ?>
      <?php if ($hasSvDraft) : ?>
        <div class="dg-sv-draft dg-sv-draft--detail">
          <p><strong><?= View::escape(UiLocale::text('crm.contacts.sv_draft', 'SV-Anmeldung (Entwurf):')) ?></strong> <?= View::escape(UiLocale::text(match ($svDraftStatus) { SocialSecurityRegistrationDraft::STATUS_NONE => 'crm.contacts.sv.draft.none', SocialSecurityRegistrationDraft::STATUS_DRAFT => 'crm.contacts.sv.draft.draft', SocialSecurityRegistrationDraft::STATUS_READY => 'crm.contacts.sv.draft.ready', default => '' } ?: 'crm.contacts.sv.draft.none', SocialSecurityRegistrationDraft::draftStatusLabel($svDraftStatus))) ?></p>
          <?php if ($svDraftAt !== '') : ?>
            <?php
              $draftLabel = View::formatDateTimeLabel($svDraftAt);
            ?>
            <p><?= View::escape(UiLocale::tf('crm.contacts.sv_prepared', ['when' => $draftLabel], 'Vorbereitet am ' . $draftLabel . ' — nicht versendet.')) ?></p>
          <?php endif; ?>
          <p><a href="/app?page=kontakte&amp;action=sv-draft&amp;id=<?= (int) $contact->id ?>"><?= View::escape(UiLocale::text('crm.contacts.sv_download', 'Entwurf als JSON herunterladen')) ?></a></p>
        </div>
      <?php endif; ?>
      <section class="dg-panel dg-panel--wide">
        <h2><?= View::escape(UiLocale::text('crm.contacts.section.employee', 'Mitarbeiterdaten')) ?></h2>
        <?php
          $healthInsurance = trim($contact->employeeData['health_insurance'] ?? '');
          $healthInsuranceNumber = trim($contact->employeeData['health_insurance_number'] ?? '');
        ?>
        <h3 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.section.health_ins', 'Krankenversicherung')) ?></h3>
        <dl class="dg-dl">
          <dt><?= View::escape(UiLocale::text('crm.contacts.employee.field.health_insurance', 'Krankenkasse / Krankenversicherung')) ?></dt>
          <dd><?= $healthInsurance !== '' ? View::escape($healthInsurance) : '—' ?></dd>
          <dt><?= View::escape(UiLocale::text('crm.contacts.employee.field.health_insurance_number', 'Versichertennummer')) ?></dt>
          <dd><?= $healthInsuranceNumber !== '' ? View::escape($healthInsuranceNumber) : '—' ?></dd>
        </dl>
        <?php
          $payrollLabels = [];
          foreach (EmployeeData::fields() as $fieldMeta) {
              if (($fieldMeta['section'] ?? '') === 'payroll') {
                  $payrollLabels[] = (string) ($fieldMeta['label'] ?? '');
              }
          }
          $healthSkip = [
              'Krankenkasse / Krankenversicherung',
              'Versichertennummer',
              'Krankenversicherungsnummer (Versichertennr.)',
              'Krankenversicherungsnummer',
              'Krankenkasse',
          ];
          $payrollDetailFields = [];
          $otherDetailFields = [];
          foreach ($employeeDetailFields as $field) {
              $label = (string) ($field['label'] ?? '');
              if (in_array($label, $healthSkip, true)) {
                  continue;
              }
              if (in_array($label, $payrollLabels, true)) {
                  $payrollDetailFields[] = $field;
              } else {
                  $otherDetailFields[] = $field;
              }
          }
          $detailUser = class_exists('AuthService') ? AuthService::user() : null;
          $canViewPayrollDetail = $detailUser instanceof User && PayrollEmployeeAccess::canView($detailUser);
          $payrollWarningsDetail = $canViewPayrollDetail
              ? EmployeeData::collectPayrollWarnings($contact->employeeData)
              : [];
        ?>
        <?php if ($otherDetailFields !== []) : ?>
          <h3 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.section.more', 'Weitere Angaben')) ?></h3>
          <dl class="dg-dl">
            <?php foreach ($otherDetailFields as $field) : ?>
              <dt><?= View::escape($employeeFieldLabel($field)) ?></dt>
              <dd><?= nl2br(View::escape($field['value'])) ?></dd>
            <?php endforeach; ?>
          </dl>
        <?php elseif ($healthInsurance === '' && $healthInsuranceNumber === '' && $payrollDetailFields === []) : ?>
          <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.employee_empty', 'Noch keine weiteren Mitarbeiterdaten erfasst.')) ?></p>
        <?php endif; ?>
        <?php if ($canViewPayrollDetail) : ?>
          <h3 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.section.payroll', 'Lohnabrechnung')) ?></h3>
          <?php if ($payrollWarningsDetail !== []) : ?>
            <div class="dg-flash dg-flash--warning">
              <ul>
                <?php foreach ($payrollWarningsDetail as $w) : ?>
                  <li><?= View::escape($translatePayrollWarning((string) $w)) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>
          <?php if ($payrollDetailFields !== []) : ?>
            <dl class="dg-dl">
              <?php foreach ($payrollDetailFields as $field) : ?>
                <dt><?= View::escape($employeeFieldLabel($field)) ?></dt>
                <dd><?= nl2br(View::escape($field['value'])) ?></dd>
              <?php endforeach; ?>
            </dl>
          <?php else : ?>
            <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.payroll_empty', 'Noch keine Lohn-Stammdaten erfasst.')) ?></p>
          <?php endif; ?>
          <p class="dg-lead">
            <a href="/app?page=lohn-lohnkonto&amp;contact_id=<?= (int) $contact->id ?>&amp;year=<?= (int) date('Y') ?>"><?= View::escape(UiLocale::text('crm.contacts.payroll_account', 'Lohnkonto öffnen')) ?></a>
            <?= View::escape(UiLocale::text('crm.contacts.payroll_account_lead', '— Jahresübersicht Brutto/Netto und CRM-Abrechnungs-PDFs.')) ?>
          </p>
          <?php
            $crmDocs = is_array($payrollCrmDocuments ?? null) ? $payrollCrmDocuments : [];
          ?>
          <h4 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.crm_payslips', 'CRM-Abrechnungen')) ?></h4>
          <?php if ($crmDocs === []) : ?>
            <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.crm_payslips_empty', 'Noch keine Final-PDF aus gesperrten Monatsläufen.')) ?></p>
          <?php else : ?>
            <ul class="dg-doc-list__items">
              <?php foreach ($crmDocs as $crmDoc) : ?>
                <?php
                  $crmDocId = (int) ($crmDoc['id'] ?? 0);
                  $crmYm = sprintf(
                      '%02d/%04d',
                      (int) ($crmDoc['period_month'] ?? 0),
                      (int) ($crmDoc['period_year'] ?? 0)
                  );
                ?>
                <li>
                  <?= View::escape($crmYm) ?> · Run #<?= (int) ($crmDoc['run_id'] ?? 0) ?>
                  —
                  <a href="/app?page=lohn-lohnkonto&amp;download=pdf&amp;doc=<?= $crmDocId ?>">PDF</a>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php
            $detailAssignments = $payrollWageAssignments ?? [];
            $unitLabelsDetail = PayrollWageTypeRepository::unitLabels();
          ?>
          <h4 class="dg-subsection-title"><?= View::escape(UiLocale::text('crm.contacts.wage_assign', 'Lohnarten-Zuordnung')) ?></h4>
          <?php if ($detailAssignments === []) : ?>
            <p class="dg-lead"><?= View::escape(UiLocale::text('crm.contacts.wage_empty', 'Keine Lohnarten zugeordnet.')) ?></p>
          <?php else : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-table--compact">
                <thead>
                  <tr>
                    <th><?= View::escape(UiLocale::text('crm.contacts.wage_type', 'Lohnart')) ?></th>
                    <th><?= View::escape(UiLocale::text('crm.contacts.wage_amount', 'Betrag / Satz')) ?></th>
                    <th><?= View::escape(UiLocale::text('crm.contacts.wage_unit', 'Einheit')) ?></th>
                    <th><?= View::escape(UiLocale::text('crm.contacts.wage_valid', 'Gültig')) ?></th>
                    <th><?= View::escape(UiLocale::text('crm.contacts.wage_prio', 'Prio')) ?></th>
                    <th><?= View::escape(UiLocale::text('crm.contacts.wage_note', 'Notiz')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($detailAssignments as $da) : ?>
                    <?php
                      $from = trim((string) ($da['valid_from'] ?? ''));
                      $to = trim((string) ($da['valid_to'] ?? ''));
                      if ($from !== '' && $to !== '') {
                          $validity = View::formatDateLabel($from) . ' – ' . View::formatDateLabel($to);
                      } elseif ($from !== '') {
                          $validity = UiLocale::tf('crm.contacts.wage_from', ['date' => View::formatDateLabel($from)], 'ab ' . View::formatDateLabel($from));
                      } elseif ($to !== '') {
                          $validity = UiLocale::tf('crm.contacts.wage_to', ['date' => View::formatDateLabel($to)], 'bis ' . View::formatDateLabel($to));
                      } else {
                          $validity = UiLocale::text('crm.contacts.wage_open', 'unbefristet');
                      }
                      $unitKey = (string) ($da['wage_unit'] ?? '');
                    ?>
                    <tr>
                      <td><?= View::escape(trim((string) ($da['wage_label'] ?? '')) !== '' ? (string) $da['wage_label'] : UiLocale::text('crm.contacts.wage_type', 'Lohnart')) ?></td>
                      <td><?= View::escape((string) ($da['amount_display'] ?? $da['amount'] ?? '')) ?></td>
                      <td><?= View::escape(UiLocale::text('crm.contacts.wage.unit.' . $unitKey, (string) ($unitLabelsDetail[$unitKey] ?? $unitKey))) ?></td>
                      <td><?= View::escape($validity) ?></td>
                      <td><?= (int) ($da['priority'] ?? 0) ?></td>
                      <td><?= View::escape((string) ($da['notes'] ?? '')) ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <?php if (EmployeeDocuments::hasUploaded($contact->employeeFiles)) : ?>
        <section class="dg-panel">
          <h2><?= View::escape(UiLocale::text('crm.contacts.section.documents', 'Dokumente')) ?></h2>
          <?php View::partial('partials/employee-document-list', [
              'employeeFiles' => $contact->employeeFiles,
              'contactId' => $contact->id,
              'compact' => false,
          ]); ?>
        </section>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($contact->bankAccounts !== []) : ?>
      <section class="dg-panel dg-panel--wide">
        <h2><?= View::escape(UiLocale::text('crm.contacts.section.bank', 'Bankverbindung')) ?></h2>
        <?php foreach ($contact->bankAccounts as $i => $account) : ?>
          <?php
            $typeKey = (string) ($account['type'] ?? 'giro');
            $typeLabel = UiLocale::text('crm.contacts.bank.type.' . $typeKey, BankAccountTypes::label($typeKey));
            $title = trim((string) ($account['label'] ?? ''));
            if ($title === '') {
                $title = UiLocale::tf('crm.contacts.bank.card_title', ['n' => (string) ((int) $i + 1)], $typeLabel . ' #' . ((int) $i + 1));
            }
            $detailFields = BankAccountTypes::detailFields($account);
          ?>
          <div class="dg-bank-card dg-mb-3">
            <p class="dg-bank-card__title"><?= View::escape($title) ?></p>
            <dl class="dg-dl">
              <dt><?= View::escape(UiLocale::text('crm.contacts.bank.type', 'Typ')) ?></dt>
              <dd><?= View::escape($typeLabel) ?></dd>
              <?php foreach ($detailFields as $field) : ?>
                <dt><?= View::escape($bankDetailLabel((string) $field['label'])) ?></dt>
                <dd>
                  <?php if ($field['kind'] === 'email') : ?>
                    <?= ContactChannelLink::emailHtml((string) $field['value']) ?>
                  <?php elseif ($field['kind'] === 'phone') : ?>
                    <?= ContactChannelLink::phoneHtml((string) $field['value']) ?>
                  <?php else : ?>
                    <?= ($field['value'] ?? '') === 'ja' ? View::escape(UiLocale::text('crm.contacts.bank.yes', 'ja')) : View::escape($field['value']) ?>
                  <?php endif; ?>
                </dd>
              <?php endforeach; ?>
            </dl>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endif; ?>

    <?php if ($contact->socialLinks() !== []) : ?>
      <section class="dg-panel">
        <h2><?= View::escape(UiLocale::text('crm.contacts.section.social', 'Soziale Medien')) ?></h2>
        <dl class="dg-dl">
          <?php foreach ($contact->socialLinks() as $link) : ?>
            <dt><?= View::escape($link['label']) ?></dt>
            <dd><a href="<?= View::escape($link['url']) ?>" target="_blank" rel="noopener"><?= View::escape($link['url']) ?></a></dd>
          <?php endforeach; ?>
        </dl>
      </section>
    <?php endif; ?>

    <?php if ($contact->isCompany() && $contact->contactPersons !== []) : ?>
      <section class="dg-panel dg-panel--wide dg-panel--muted">
        <h2><?= View::escape(UiLocale::text('crm.contacts.legacy_people', 'Veraltete Ansprechpartner (nur Demo-Daten)')) ?></h2>
        <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.legacy_hint', 'Diese eingebetteten Einträge stammen aus älteren Demo-Daten. Bitte Personen unter „Mitarbeiter der Firma“ verknüpfen.')) ?></p>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th><?= View::escape(UiLocale::text('crm.contacts.col.full_name', 'Name')) ?></th>
                <th><?= View::escape(UiLocale::text('crm.contacts.col.department', 'Abteilung')) ?></th>
                <th><?= View::escape(UiLocale::text('crm.contacts.col.responsibility', 'Zuständigkeit')) ?></th>
                <th><?= View::escape(UiLocale::text('crm.contacts.col_email', 'E-Mail')) ?></th>
                <th><?= View::escape(UiLocale::text('crm.contacts.col.phone', 'Telefon')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($contact->contactPersons as $person) : ?>
                <tr>
                  <td>
                    <?= View::escape(trim(
                        ($person['salutation'] ?? '') . ' ' . ($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? '')
                    )) ?>
                  </td>
                  <td><?= View::escape((string) ($person['department'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($person['responsibility'] ?? '')) ?></td>
                  <td><?= ContactChannelLink::emailHtml((string) ($person['email'] ?? '')) ?></td>
                  <td><?= ContactChannelLink::phoneHtml((string) ($person['phone'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>

    <?php
      View::partial('partials/contact-signature-history', [
          'contactId' => (int) $contact->id,
          'contactSignatures' => $contactSignatures ?? [],
          'canUploadContactSignature' => false,
          'signatureOwnerMissing' => false,
      ]);
    ?>

    <?php
      $companyEmployees = $companyEmployees ?? ($contact->isCompany()
          ? ContactCompanyLinkRepository::employeesForCompany($contact->id)
          : []);
      $employerLink = $employerLink ?? ($contact->isCompany()
          ? null
          : ContactCompanyLinkRepository::employerForPerson($contact->id));
    ?>
    <?php if ($contact->isCompany()) : ?>
      <section class="dg-panel dg-panel--wide">
        <h2><?= View::escape(UiLocale::text('crm.contacts.company_staff', 'Mitarbeiter der Firma')) ?></h2>
        <?php if ($companyEmployees === []) : ?>
          <p class="dg-field-hint"><?= View::escape(UiLocale::text('crm.contacts.company_staff_empty', 'Noch keine verknüpften Personen. Bearbeiten Sie den Kontakt, um Mitarbeiter zuzuordnen.')) ?></p>
        <?php else : ?>
          <div class="dg-table-wrap">
            <table class="dg-table">
              <thead>
                <tr>
                  <th><?= View::escape(UiLocale::text('crm.contacts.col.person', 'Person')) ?></th>
                  <th><?= View::escape(UiLocale::text('crm.contacts.col.responsibility', 'Zuständigkeit')) ?></th>
                  <th><?= View::escape(UiLocale::text('crm.contacts.field.work_email', 'E-Mail (dienstlich)')) ?></th>
                  <th><?= View::escape(UiLocale::text('crm.contacts.field.work_phone', 'Telefon (dienstlich)')) ?></th>
                  <th><?= View::escape(UiLocale::text('crm.contacts.col.availability', 'Erreichbarkeit')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($companyEmployees as $employee) : ?>
                  <tr>
                    <td>
                      <a href="/app?page=kontakte&amp;id=<?= (int) $employee['person_contact_id'] ?>">
                        <?= View::escape((string) $employee['person_label']) ?>
                      </a>
                    </td>
                    <td><?= View::escape((string) ($employee['responsibility'] !== '' ? $employee['responsibility'] : '—')) ?></td>
                    <td><?= ContactChannelLink::emailHtml((string) ($employee['work_email'] ?? '')) ?></td>
                    <td><?= ContactChannelLink::phoneHtml((string) ($employee['work_phone'] ?? '')) ?></td>
                    <td><?= View::escape((string) ($employee['availability'] !== '' ? $employee['availability'] : '—')) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    <?php elseif ($employerLink !== null) : ?>
      <section class="dg-panel">
        <h2><?= View::escape(UiLocale::text('crm.contacts.section.employer', 'Arbeitgeber / Firma')) ?></h2>
        <dl class="dg-dl">
          <dt><?= View::escape(UiLocale::text('crm.contacts.field.company_short', 'Firma')) ?></dt>
          <dd>
            <a href="/app?page=kontakte&amp;id=<?= (int) $employerLink['company_contact_id'] ?>">
              <?= View::escape((string) $employerLink['company_label']) ?>
            </a>
          </dd>
          <dt><?= View::escape(UiLocale::text('crm.contacts.field.responsibility', 'Zuständigkeitsbereich')) ?></dt>
          <dd><?= View::escape((string) ($employerLink['responsibility'] !== '' ? $employerLink['responsibility'] : '—')) ?></dd>
          <dt><?= View::escape(UiLocale::text('crm.contacts.field.work_email', 'E-Mail (dienstlich)')) ?></dt>
          <dd><?= ContactChannelLink::emailHtml((string) ($employerLink['work_email'] ?? '')) ?></dd>
          <dt><?= View::escape(UiLocale::text('crm.contacts.field.work_phone', 'Telefon (dienstlich)')) ?></dt>
          <dd><?= ContactChannelLink::phoneHtml((string) ($employerLink['work_phone'] ?? '')) ?></dd>
          <dt><?= View::escape(UiLocale::text('crm.contacts.field.availability', 'Erreichbarkeit / Öffnungszeiten')) ?></dt>
          <dd><?= View::escape((string) ($employerLink['availability'] !== '' ? $employerLink['availability'] : '—')) ?></dd>
        </dl>
      </section>
    <?php endif; ?>
  </div>

  <?php View::partial('partials/contact-akte', ['contactAkte' => $contactAkte ?? null]); ?>
</div>
