<?php
/**
 * @var array<string, mixed> $form
 * @var int|null $voucherId
 * @var string|null $formError
 * @var bool $canEdit
 * @var array{skr_type: string, account_digits: int} $chartOfAccountsConfig
 * @var array{type: string, message: string}|null $flash
 */
$isEdit = ($voucherId ?? 0) > 0;
$readOnly = !($canEdit ?? false);
$typeOptions = VoucherRepository::voucherTypeOptions();
$paymentOptions = VoucherRepository::paymentStatusOptions();
$taxRates = VoucherTaxKeys::allowedTaxRates();
$reverseChargeType = VoucherReverseCharge::sanitizeType((string) ($form['reverse_charge_type'] ?? ''));
$reverseCharge = VoucherReverseCharge::isActive($reverseChargeType);
$reverseChargeOptions = VoucherReverseCharge::typeOptions();
/** @var list<array<string, mixed>> $ustvaPositions */
$ustvaPositions = is_array($form['ustva_positions'] ?? null) ? $form['ustva_positions'] : [];
/** @var list<array<string, mixed>> $systemLines */
$systemLines = is_array($form['system_lines'] ?? null) ? $form['system_lines'] : [];
$skrLabel = ChartOfAccountsSettings::skrTypeOptions()[$chartOfAccountsConfig['skr_type'] ?? 'skr03'] ?? 'SKR03';
$selectedType = VoucherRepository::normalizeVoucherType((string) ($form['voucher_type'] ?? 'expense'));
$typeHint = VoucherRepository::voucherTypeHint($selectedType);
$selectedDocumentKind = VoucherDocumentKind::sanitize((string) ($form['document_kind'] ?? ''));
$showDocumentKindField = VoucherDocumentKind::voucherTypeSupportsDocumentKind($selectedType);
if ($showDocumentKindField && $selectedDocumentKind === '') {
    $selectedDocumentKind = VoucherDocumentKind::defaultForIncome();
}
if (!$showDocumentKindField) {
    $selectedDocumentKind = '';
}
// Neues Angebot: „Gültig bis“ = Belegdatum + Standardtage (nicht gleich Belegdatum).
if (
    !$isEdit
    && $selectedDocumentKind === VoucherDocumentKind::OFFER
) {
    $offerBase = trim((string) ($form['voucher_date'] ?? date('Y-m-d')));
    $offerUntil = trim((string) ($form['delivery_date'] ?? ''));
    if ($offerUntil === '' || $offerUntil === $offerBase) {
        $form['delivery_date'] = DocumentPresentationSettings::defaultOfferValidUntilDate($offerBase);
    }
}
$documentKindSelectValue = $showDocumentKindField ? $selectedDocumentKind : '';
$belegeFormFocus = VoucherBelegeBoard::sanitizeFocus((string) ($belegeFormFocus ?? ($_GET['focus'] ?? '')));
$isDienstleistungenFormFocus = $belegeFormFocus === VoucherBelegeBoard::FOCUS_DIENSTLEISTUNGEN;
$documentKindOptions = $isDienstleistungenFormFocus
    ? VoucherDocumentKind::optionsForDienstleistungen()
    : VoucherDocumentKind::optionsForVoucherType($selectedType);
if ($isDienstleistungenFormFocus) {
    $selectedType = 'income';
    $form['voucher_type'] = 'income';
    $showDocumentKindField = true;
    $typeHint = VoucherRepository::voucherTypeHint('income');
    if ($selectedDocumentKind === '' || !isset($documentKindOptions[$selectedDocumentKind])) {
        $selectedDocumentKind = VoucherDocumentKind::WORK_ORDER;
        $form['document_kind'] = $selectedDocumentKind;
        $documentKindSelectValue = $selectedDocumentKind;
    }
}
/** Auftrag/Angebot: Dateien bei internen Notizen (Zeichnungen), nicht E-Rechnungs-Import oben. */
$useNotesFileUpload = $isDienstleistungenFormFocus
    || in_array($selectedDocumentKind, [VoucherDocumentKind::WORK_ORDER, VoucherDocumentKind::OFFER], true);
/** @var list<array<string, mixed>> $voucherFiles */
$voucherFiles = is_array($form['files'] ?? null) ? $form['files'] : [];
/** @var list<array<string, mixed>> $lineRows */
$lineRows = is_array($form['lines'] ?? null) ? $form['lines'] : [];
/** @var list<array<string, mixed>> $itemRows */
$itemRows = is_array($form['items'] ?? null) ? $form['items'] : [];
$showInvoiceItems = VoucherIncomePositions::usesInvoiceItems($selectedType);
if ($lineRows === [] && (string) ($form['account_number'] ?? '') !== '') {
    $lineRows[] = [
        'account_number' => (string) ($form['account_number'] ?? ''),
        'account_name' => (string) ($form['account_name'] ?? ''),
        'gross_amount' => (string) ($form['gross_amount'] ?? ''),
        'tax_rate' => (string) ($form['tax_rate'] ?? '19'),
    ];
}
if ($lineRows === []) {
    $lineRows[] = [
        'account_number' => '',
        'account_name' => '',
        'gross_amount' => '',
        'tax_rate' => (string) ($form['tax_rate'] ?? '19'),
    ];
}
if ($itemRows === []) {
    $isCreditNoteDefaults = $selectedType === 'credit';
    $itemRows[] = [
        'article_id' => '',
        'catalog_kind' => '',
        'article_number' => '',
        'title' => $isCreditNoteDefaults ? 'Gutschein' : '',
        'area_id' => '',
        'area_name' => '',
        'unit' => 'Stück',
        'quantity' => '1',
        'unit_price_gross' => '',
        'gross_amount' => '',
        'tax_rate' => $isCreditNoteDefaults ? '0' : '19',
        'tax_type' => $isCreditNoteDefaults ? 'ust0' : 'ust19',
    ];
}
/** @var list<array<string, mixed>> $calendarAreas */
$calendarAreas = Database::isConfigured() ? CalendarStaffRepository::getAreas(true) : [];
$taxBreakdown = VoucherTaxKeys::taxBreakdownFromLines($lineRows, $reverseCharge);
$hasBookingAmounts = array_sum($taxBreakdown) > 0
    || (string) ($form['gross_amount'] ?? '') !== ''
    || array_reduce($lineRows, static fn (bool $carry, array $line): bool => $carry || (float) str_replace(',', '.', (string) ($line['gross_amount'] ?? '0')) > 0, false);
$paymentStatus = VoucherPaymentStatus::sanitize((string) ($form['payment_status'] ?? VoucherPaymentStatus::OPEN));
$paymentStatusHint = VoucherPaymentStatus::hint($paymentStatus);
$voucherPayments = is_array($form['payments'] ?? null) ? $form['payments'] : [];
$voucherTotalPaid = (string) ($form['total_paid'] ?? ($form['paid_amount'] ?? '0,00'));
$voucherOpenAmount = (string) ($form['open_amount'] ?? ($form['gross_amount'] ?? '0,00'));
$showPartialPaymentsUi = $isEdit && empty($isDraftVoucher);
$cashRegisterOptions = [];
if (class_exists('CashRegisterRepository') && CashRegisterRepository::tableExists()) {
    $cashRegisterOptions = CashRegisterRepository::listAll(null, true);
}
$cashRegisterLabels = [];
foreach ($cashRegisterOptions as $regOpt) {
    $rid = (int) ($regOpt['id'] ?? 0);
    if ($rid <= 0) {
        continue;
    }
    $lab = trim((string) ($regOpt['code'] ?? ''));
    if (trim((string) ($regOpt['name'] ?? '')) !== '') {
        $lab .= ($lab !== '' ? ' — ' : '') . trim((string) $regOpt['name']);
    }
    $cashRegisterLabels[$rid] = $lab !== '' ? $lab : '#' . $rid;
}
$invoiceNumberRangeType = VoucherRepository::numberRangeTypeForDocument($selectedDocumentKind, $selectedType);
$autoInvoiceNumber = $invoiceNumberRangeType !== null;
$invoiceNumberRangeLabel = $autoInvoiceNumber
    ? (NumberRangeSettings::documentTypes()[$invoiceNumberRangeType] ?? 'Rechnung')
    : '';
$invoiceNumberValue = (string) ($form['invoice_number'] ?? '');
if ($autoInvoiceNumber && !$isEdit) {
    try {
        $invoiceNumberValue = VoucherRepository::peekDocumentNumber($selectedType, $selectedDocumentKind);
    } catch (Throwable) {
        $invoiceNumberValue = '';
    }
}
$invoiceNumberRequired = VoucherRepository::isExpenseType($selectedType) && !$autoInvoiceNumber && !$readOnly;
$newContactUrl = '/app?page=kontakte&action=new&return_to=' . rawurlencode(
    '/app?page=buchhaltung-beleg-form&action=new'
    . ($isDienstleistungenFormFocus
        ? '&voucher_type=income&document_kind=' . rawurlencode($selectedDocumentKind !== '' ? $selectedDocumentKind : VoucherDocumentKind::WORK_ORDER)
            . '&focus=dienstleistungen'
        : '')
);
$arapEnabled = !empty($form['arap_enabled']);
$arapCurrentPercent = max(0, min(100, (int) ($form['arap_current_year_percent'] ?? 100)));
$arapNextPercent = max(0, min(100, (int) ($form['arap_next_year_percent'] ?? (100 - $arapCurrentPercent))));
if ($arapEnabled && $arapCurrentPercent + $arapNextPercent !== 100) {
    $arapNextPercent = max(0, 100 - $arapCurrentPercent);
}
$fiscalYear = (int) date('Y', strtotime((string) ($form['voucher_date'] ?? date('Y-m-d'))));
$nextFiscalYear = $fiscalYear + 1;
$arapTypeLabel = VoucherAccrual::labelForType($selectedType);
$arapTypeHint = VoucherAccrual::hintForType($selectedType);
$showArapSection = VoucherAccrual::showAccrualUi($selectedType, $arapEnabled, $readOnly, $selectedDocumentKind);
$transferSupported = $isEdit
    && $paymentStatus === VoucherPaymentStatus::OPEN
    && in_array($selectedType, ['expense', 'expense_reduction'], true);
$existingTransfer = ($isEdit && Database::isConfigured()) ? BankTransferRepository::findByVoucher((int) $voucherId) : null;
/** @var list<array<string, mixed>> $ledgerPostings */
$ledgerPostings = is_array($ledgerPostings ?? null) ? $ledgerPostings : [];
/** @var array{documents: list<array<string, mixed>>, current_id: int} $voucherChain */
$voucherChain = is_array($voucherChain ?? null) ? $voucherChain : ['documents' => [], 'current_id' => 0];
/** @var list<string> $followUpKinds */
$followUpKinds = is_array($followUpKinds ?? null) ? $followUpKinds : [];
/** @var array<string, mixed>|null $chainSummary */
$chainSummary = is_array($chainSummary ?? null) ? $chainSummary : null;
$documentKindReadOnly = $readOnly || $isEdit;
$selectedDocumentStatus = VoucherDocumentStatus::sanitize((string) ($form['document_status'] ?? ''));
$documentStatusKind = $showDocumentKindField && $selectedDocumentKind !== ''
    ? $selectedDocumentKind
    : $documentKindSelectValue;
if ($showDocumentKindField && $selectedDocumentStatus === '') {
    $selectedDocumentStatus = VoucherDocumentStatus::defaultForKind($documentStatusKind);
}
$documentStatusOptionsForKind = $showDocumentKindField
    ? VoucherDocumentStatus::allowedForKind($documentStatusKind)
    : [];
$statusNextActions = ($selectedDocumentKind !== '' && !$readOnly)
    ? VoucherDocumentStatus::nextStatuses($selectedDocumentStatus, $selectedDocumentKind)
    : [];
$showDocumentPositionTexts = VoucherDocumentKind::usesPositionTexts($selectedDocumentKind, $selectedType);
if (!$isEdit && $showDocumentPositionTexts) {
    if (trim((string) ($form['document_intro_text'] ?? '')) === '') {
        $form['document_intro_text'] = DocumentPresentationSettings::defaultIntro($selectedDocumentKind);
    }
    if (trim((string) ($form['document_footer_text'] ?? '')) === '') {
        $form['document_footer_text'] = DocumentPresentationSettings::defaultFooter($selectedDocumentKind);
    }
}
$documentFooterHint = $selectedDocumentKind === VoucherDocumentKind::OFFER
    ? 'Gültigkeitsdauer und Preisgarantie (editierbar). Platzhalter {valid_until} wird beim Druck durch das Datum „gültig bis“ ersetzt.'
    : 'Zusätzlicher Freitext (Zahlungsziel, Skonto, persönliche Hinweise). Gesetzliche Standardtexte wählen Sie unten aus.';
// Bestehende Angebote: festes Datum im Footer wieder durch Platzhalter ersetzen, damit Speichern greift.
if ($selectedDocumentKind === VoucherDocumentKind::OFFER) {
    $footerRaw = (string) ($form['document_footer_text'] ?? '');
    if ($footerRaw !== '' && !str_contains($footerRaw, '{valid_until}')) {
        $restored = preg_replace(
            '/(gültig\s+bis(?:\s+zum)?\s*)(\d{1,2}\.\d{1,2}\.\d{2,4})/iu',
            '${1}{valid_until}',
            $footerRaw,
            1
        );
        if (is_string($restored) && $restored !== $footerRaw) {
            $form['document_footer_text'] = $restored;
        }
    }
}
$selectedLegalClauses = is_array($form['document_legal_clauses'] ?? null)
    ? VoucherDocumentLegalClause::sanitizeSelection($form['document_legal_clauses'])
    : [];
$suggestedLegalClauses = VoucherDocumentLegalClause::suggestedKeys([
    'id' => (int) ($voucherId ?? 0),
    'reverse_charge_type' => (string) ($form['reverse_charge_type'] ?? ''),
    'items' => is_array($form['items'] ?? null) ? $form['items'] : [],
]);
$legalClauseCatalog = VoucherDocumentLegalClause::catalogForForm();
$legalClauseGroups = [];
foreach ($legalClauseCatalog as $key => $meta) {
    $group = (string) ($meta['group'] ?? 'Sonstiges');
    $legalClauseGroups[$group][$key] = $meta;
}
$paymentTermTiers = PaymentTermsService::sanitizeTiers($form['payment_term_tiers'] ?? AccountingPaymentSettings::defaultTiers());
$showPaymentTerms = $selectedType === 'income' && VoucherDocumentKind::isBookable($selectedDocumentKind, $selectedType);
$isBookableDocument = VoucherDocumentKind::isBookable($selectedDocumentKind, $selectedType);
if ($showPaymentTerms && trim((string) ($form['payment_due_date'] ?? '')) === '' && $paymentTermTiers !== []) {
    $form['payment_due_date'] = PaymentTermsService::dueDateFromTiers((string) ($form['voucher_date'] ?? date('Y-m-d')), $paymentTermTiers);
}
$paymentTermsPreview = PaymentTermsService::composeText(
    $paymentTermTiers,
    (string) ($form['voucher_date'] ?? ''),
    (string) ($form['payment_due_date'] ?? '')
);
?>
<div class="dg-wrap dg-buchhaltung-beleg-form">
  <header class="dg-page-header dg-page-header--toolbar">
    <div>
      <?php
        $backHref = $isDienstleistungenFormFocus
            ? '/app?page=buchhaltung-belege&focus=dienstleistungen'
            : '/app?page=buchhaltung-belege';
        View::partial('partials/back-nav', [
            'href' => $backHref,
            'label' => $isDienstleistungenFormFocus ? 'Zurück zu Auftrag/Angebot' : 'Zurück zur Belegliste',
        ]);
      ?>
      <h1 class="dg-page-title"><?php
        if ($isEdit) {
            echo $readOnly ? 'Beleg anzeigen' : 'Beleg bearbeiten';
        } elseif ($isDienstleistungenFormFocus) {
            echo 'Neues Auftrag/Angebot';
        } else {
            echo 'Neuer Beleg';
        }
      ?></h1>
      <p class="dg-lead"><?= $isDienstleistungenFormFocus
        ? 'Auftrag oder Angebot — Kontenrahmen ' . View::escape($skrLabel)
        : 'Belegerfassung — Kontenrahmen ' . View::escape($skrLabel) ?></p>
    </div>
    <?php if ($transferSupported && !$readOnly) : ?>
      <div class="dg-page-header__actions">
        <?php if ($existingTransfer !== null) : ?>
          <a class="dg-button" href="/app?page=buchhaltung-ueberweisungen&open=<?= (int) $existingTransfer['id'] ?>#transfer-<?= (int) $existingTransfer['id'] ?>"><?= AccountingUiText::e('Überweisung ansehen') ?></a>
        <?php else : ?>
          <form method="post" action="/app?page=buchhaltung-beleg-form" class="dg-inline-form">
            <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
            <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
            <button type="submit" name="voucher_transfer_prepare" value="1" class="dg-button dg-button--primary"><?= AccountingUiText::e('Überweisung vorbereiten') ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </header>

  <?php View::render('partials/flash', compact('flash')); ?>

  <?php if ($formError ?? '') : ?>
    <div class="dg-flash dg-flash--error"><?= View::escape($formError) ?></div>
  <?php endif; ?>

  <?php
    View::partial('partials/voucher-document-chain', [
        'voucherChain' => $voucherChain,
        'followUpKinds' => $followUpKinds,
        'chainSummary' => $chainSummary,
        'voucherId' => (int) ($voucherId ?? 0),
        'canEdit' => !($readOnly ?? false),
        'voucherMailCanSend' => (bool) ($voucherMailCanSend ?? false),
        'canReanimateOffer' => (bool) ($canReanimateOffer ?? false),
        'canCreateCreditNote' => (bool) ($canCreateCreditNote ?? false),
    ]);
  ?>

  <?php
    $provenanceHint = '';
    if ($isEdit) {
        $createdAtRaw = trim((string) ($form['created_at'] ?? ''));
        $createdById = (int) ($form['created_by'] ?? 0);
        $createdByLabel = '';
        if ($createdById > 0) {
            $creator = UserRepository::findById($createdById);
            if ($creator !== null) {
                $createdByLabel = trim($creator->displayName) !== '' ? trim($creator->displayName) : trim($creator->username);
            }
        }
        if ($createdAtRaw !== '' || $createdByLabel !== '') {
            $provenanceHint = 'Erstellt'
                . ($createdAtRaw !== '' ? ' am ' . View::formatDateTimeDeLabel($createdAtRaw) : '')
                . ($createdByLabel !== '' ? ' von ' . $createdByLabel : '')
                . '.';
        }
    }
  ?>
  <?php if ($provenanceHint !== '') : ?>
    <p class="dg-field-hint dg-mb-4" style="margin-top:-8px"><?= View::escape($provenanceHint) ?></p>
  <?php endif; ?>

  <?php
    $voucherLinkedMails = $voucherLinkedMails ?? [];
  ?>
  <?php if ($isEdit && $voucherLinkedMails !== []) : ?>
    <section class="dg-panel dg-voucher-linked-mails dg-mb-5">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Verknüpfte E-Mails') ?></h2>
      <p class="dg-field-hint"><?= AccountingUiText::e('Ein-/Ausgänge aus dem Postfach, die an diesen Beleg gehängt sind (Belegkette / Prüfnachweis).') ?></p>
      <div class="dg-table-wrap">
        <table class="dg-table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Richtung') ?></th>
              <th><?= AccountingUiText::e('Betreff') ?></th>
              <th><?= AccountingUiText::e('Gegenstelle') ?></th>
              <th><?= AccountingUiText::e('Datum') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($voucherLinkedMails as $mailRow) : ?>
              <?php
                $mailId = (int) ($mailRow['id'] ?? 0);
                $dir = (string) ($mailRow['direction'] ?? '');
                $dirLabel = $dir === 'out' ? 'Ausgang' : 'Eingang';
                $party = MailPartyLabel::forMessageRow($mailRow);
                $addr = (string) ($mailRow['from_address'] ?? '');
              ?>
              <tr>
                <td><?= View::escape($dirLabel) ?></td>
                <td>
                  <?php if ($mailId > 0) : ?>
                    <a href="/app?page=post&amp;id=<?= $mailId ?>"><?= View::escape((string) ($mailRow['subject'] ?? '(Ohne Betreff)')) ?></a>
                  <?php else : ?>
                    <?= View::escape((string) ($mailRow['subject'] ?? '')) ?>
                  <?php endif; ?>
                </td>
                <td><?= View::escape($party !== '' ? $party : $addr) ?></td>
                <td><?= View::escape(View::formatDateTimeDeLabel((string) ($mailRow['activity_at'] ?? $mailRow['received_at'] ?? $mailRow['sent_at'] ?? $mailRow['created_at'] ?? ''))) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($isEdit && !$readOnly && ($voucherMailCanSend ?? false)) : ?>
    <section class="dg-panel dg-voucher-email dg-mb-5" id="dg-voucher-email-section">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Per E-Mail senden') ?></h2>
      <p class="dg-field-hint"><?= AccountingUiText::e('Versendet das Dokument an den Kunden — als PDF-Anhang; bei Rechnungen zusätzlich XRechnung-XML (eRechnung).') ?></p>
      <form method="post" action="/app?page=buchhaltung-beleg-form" class="dg-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="voucher_email_send" value="1">
        <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
        <div class="dg-form-grid">
          <label class="dg-field dg-field--wide">
            <span><?= AccountingUiText::e('Empfänger *') ?></span>
            <input type="email" name="email_to" required value="<?= View::escape((string) ($voucherMailTo ?? '')) ?>" placeholder="kunde@example.com">
          </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'email_to';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          <label class="dg-field dg-field--wide">
            <span><?= AccountingUiText::e('Betreff') ?></span>
            <input type="text" name="email_subject" maxlength="191" value="<?= View::escape((string) ($voucherMailSubject ?? '')) ?>">
          </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'email_subject';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          <label class="dg-field dg-field--wide">
            <span><?= AccountingUiText::e('Anschreiben') ?></span>
            <textarea name="email_intro" rows="5"><?= View::escape((string) ($voucherMailIntro ?? '')) ?></textarea>
          </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'email_intro';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        </div>
        <p class="dg-form-actions">
          <label class="dg-checkbox">
            <input type="checkbox" name="email_attach_document" value="1" checked>
            Dokument als HTML-Datei anhängen (Druck → PDF im Browser)
          </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'email_attach_document';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          <label class="dg-checkbox">
            <input type="checkbox" name="email_mark_sent" value="1" checked>
            Nach Versand als „Versendet“ markieren
          </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'email_mark_sent';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
          <button type="submit" class="dg-button dg-button--primary"><?= AccountingUiText::e('E-Mail senden') ?></button>
          <a class="dg-button" href="/app?page=buchhaltung-beleg-form&amp;action=edit&amp;id=<?= (int) $voucherId ?>&amp;download=print" target="_blank" rel="noopener"><?= AccountingUiText::e('Vorschau Druck/PDF') ?></a>
        </p>
      </form>
    </section>
  <?php elseif ($isEdit && !$readOnly && !($voucherMailConfigured ?? false) && $showDocumentKindField) : ?>
    <div class="dg-flash dg-flash--info dg-mb-5">
      E-Mail-Versand: SMTP unter
      <a href="<?= View::escape(SettingsRegistry::tabUrl('email')) ?>"><?= AccountingUiText::e('Einstellungen → E-Mail') ?></a>
      konfigurieren, um Angebote und Rechnungen direkt zu versenden.
    </div>
  <?php endif; ?>

  <?php if ($isEdit && !$readOnly && ($voucherDunningCanSend ?? false)) : ?>
    <section class="dg-form-section dg-voucher-dunning dg-mb-5">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Mahnung') ?></h2>
      <p class="dg-field-hint">
        Nächste Stufe: <strong><?= View::escape((string) ($voucherDunningNextLabel ?? '')) ?></strong>
        <?php if ((float) ($voucherDunningFee ?? 0) > 0) : ?>
          — Mahngebühr <?= View::escape(VoucherRepository::formatMoney((float) $voucherDunningFee)) ?> € wird dem Beleg hinzugefügt.
        <?php endif; ?>
      </p>
      <form method="post" action="/app?page=buchhaltung-beleg-form" class="dg-inline-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="voucher_dunning_send" value="1">
        <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
        <input type="hidden" name="dunning_level" value="<?= (int) ($voucherDunningNextLevel ?? 0) ?>">
        <button type="submit" class="dg-button dg-button--warning"><?= View::escape((string) ($voucherDunningNextLabel ?? 'Mahnung')) ?> senden</button>
      </form>
    </section>
  <?php endif; ?>

  <form class="dg-form dg-panel dg-buchhaltung-beleg-form__form" method="post" action="/app?page=buchhaltung-beleg-form" id="dg-voucher-form" enctype="multipart/form-data"<?= $readOnly ? ' data-readonly="1"' : '' ?>>
    <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
    <input type="hidden" name="voucher_save" value="1">
    <?php if ($isDienstleistungenFormFocus) : ?>
      <input type="hidden" name="focus" value="dienstleistungen">
    <?php endif; ?>
    <input type="hidden" name="contact_id" id="dg-voucher-contact-id" value="<?= View::escape($form['contact_id'] ?? '') ?>">
    <input type="hidden" name="draft_voucher_id" id="dg-voucher-draft-id" value="<?= (int) ($voucherId ?? 0) ?>">
    <input type="hidden" name="parent_voucher_id" id="dg-voucher-parent-id" value="<?= View::escape((string) ($form['parent_voucher_id'] ?? '')) ?>">
    <input type="hidden" name="absorb_payment_id" id="dg-voucher-absorb-payment-id" value="<?= View::escape((string) ($form['absorb_payment_id'] ?? '')) ?>">
    <?php
      $revisionLocked = VoucherDocumentRevisionService::isImmutable([
          'voucher_type' => (string) ($form['voucher_type'] ?? ''),
          'document_kind' => (string) ($form['document_kind'] ?? ''),
          'document_status' => (string) ($form['document_status'] ?? ''),
      ]);
    ?>
    <?php if ($revisionLocked && !$readOnly) : ?>
      <div class="dg-flash dg-flash--warning dg-mb-4">
        Dieser Beleg wurde bereits gedruckt oder versendet.
        Beim Speichern wird er <strong>automatisch storniert</strong> und Ihre Korrektur als
        <strong><?= AccountingUiText::e('neuer Entwurf') ?></strong> angelegt (GoBD / §&nbsp;14 UStG). Zahlungen bleiben am stornierten Beleg.
      </div>
    <?php endif; ?>
    <?php if ($isEdit) : ?><input type="hidden" name="id" value="<?= (int) $voucherId ?>"><?php endif; ?>

    <?php if (!$readOnly && !$useNotesFileUpload) : ?>
    <section class="dg-form-section dg-voucher-files">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Belegdatei (PDF / Bild / E-Rechnung)') ?></h2>
      <div class="dg-voucher-files__dropzone" id="dg-voucher-file-dropzone">
        <input type="file" name="voucher_files[]" id="dg-voucher-file-input"
               accept="<?= View::escape(VoucherFileStorage::acceptAttribute()) ?>" multiple>
        <?php
        $helpFieldPage = 'buchhaltung-beleg-form';
        $helpFieldTab = '';
        $helpFieldName = 'voucher_files[]';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
        <p class="dg-field-hint">
          PDF, JPG, PNG, WEBP oder E-Rechnung (ZUGFeRD/XRechnung). Die Datei wird beim Hochladen sofort am Beleg gespeichert.
          Bei E-Rechnungen und digitalen PDFs werden die Felder automatisch vorgeschlagen.
        </p>
      </div>
      <div class="dg-voucher-attachments" id="dg-voucher-attachments-live" hidden></div>
      <div class="dg-mt-3" id="dg-voucher-extract-reread-wrap" hidden>
        <div class="dg-btn-row">
          <button type="button" class="dg-button" id="dg-voucher-extract-reread"><?= AccountingUiText::e('Erneut auslesen') ?></button>
        </div>
        <p class="dg-field-hint" id="dg-voucher-extract-reread-hint"><?= AccountingUiText::e('Gespeicherte Datei noch einmal analysieren (z.&nbsp;B. nach Install-Import).') ?></p>
      </div>
      <div class="dg-voucher-extract" id="dg-voucher-extract" hidden>
        <div class="dg-voucher-extract__status" id="dg-voucher-extract-status"></div>
        <div class="dg-voucher-extract__layout">
          <div class="dg-voucher-extract__preview-wrap">
            <div class="dg-voucher-extract__preview" id="dg-voucher-extract-preview" hidden></div>
          </div>
          <div class="dg-voucher-extract__data">
            <div class="dg-voucher-extract__fields" id="dg-voucher-extract-fields"></div>
            <div class="dg-voucher-extract__matches" id="dg-voucher-extract-matches" hidden>
              <h3 class="dg-subsection-title"><?= AccountingUiText::e('Katalog-Vorschläge') ?></h3>
              <p class="dg-field-hint" id="dg-voucher-extract-matches-hint">
                Bestehende Artikel/Leistungen zuordnen oder neu anlegen — erst nach Ihrer Bestätigung.
                Neuanlage ohne Lagerbuchung. Einkaufspreis vom Beleg optional am Artikel speichern.
              </p>
              <div id="dg-voucher-extract-matches-body"></div>
              <div class="dg-voucher-extract__receipt dg-mt-2" id="dg-voucher-extract-receipt" hidden>
                <h3 class="dg-subsection-title">Wareneingang-Vorschlag</h3>
                <p class="dg-field-hint">
                  Nur lagergeführte Artikel — erst nach Speichern des Belegs und Ihrem Klick.
                  Keine automatische Lagerbuchung.
                </p>
                <div id="dg-voucher-extract-receipt-body"></div>
              </div>
            </div>
            <div class="dg-voucher-extract__actions" id="dg-voucher-extract-actions" hidden>
              <label class="dg-voucher-extract__contact-sync" id="dg-voucher-extract-contact-sync-wrap" hidden>
                <input type="checkbox" id="dg-voucher-extract-contact-sync" checked>
                Erkannte Stammdaten auch beim Kontakt speichern (nur leere Felder)
              </label>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'dg-voucher-extract-contact-sync';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              <button type="button" class="dg-button dg-button--primary" id="dg-voucher-extract-apply"><?= AccountingUiText::e('Vorschläge übernehmen') ?></button>
              <button type="button" class="dg-button dg-button--ghost" id="dg-voucher-extract-dismiss"><?= AccountingUiText::e('Verwerfen') ?></button>
            </div>
          </div>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <section class="dg-form-section">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Beleg') ?></h2>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Belegart *') ?></span>
          <?php if ($isDienstleistungenFormFocus) : ?>
            <input type="hidden" name="voucher_type" id="dg-voucher-type" value="income">
            <input type="text" value="<?= View::escape($typeOptions['income'] ?? 'Einnahmen') ?>" readonly class="dg-input--computed">
            <small class="dg-field-hint" id="dg-voucher-type-hint"><?= AccountingUiText::e('Dienstleistungen — nur Einnahmen (Auftrag/Angebot).') ?></small>
          <?php else : ?>
            <select name="voucher_type" id="dg-voucher-type" required<?= $readOnly ? ' disabled' : '' ?>>
              <?php foreach ($typeOptions as $value => $label) : ?>
                <option value="<?= View::escape($value) ?>"<?= $selectedType === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="dg-field-hint" id="dg-voucher-type-hint"><?= View::escape($typeHint) ?></small>
          <?php endif; ?>
        </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'voucher_type';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'dg-input--computed';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        <label class="dg-field" id="dg-voucher-document-kind-field"<?= $showDocumentKindField ? '' : ' hidden' ?>>
          <span><?= AccountingUiText::e('Dokumentart') ?></span>
          <?php if ($documentKindReadOnly) : ?>
            <input type="hidden" name="document_kind" id="dg-voucher-document-kind" value="<?= View::escape($selectedDocumentKind) ?>">
            <input type="text" value="<?= View::escape(VoucherDocumentKind::label($selectedDocumentKind)) ?>" readonly class="dg-input--computed">
            <small class="dg-field-hint"><?= AccountingUiText::e('Angebot, Auftrag, Lieferschein, Abschlags- und Schlussrechnung — nach dem Speichern nicht mehr änderbar.') ?></small>
          <?php else : ?>
            <select name="document_kind" id="dg-voucher-document-kind"<?= ($readOnly || !$showDocumentKindField) ? ' disabled' : '' ?>>
              <?php if ($documentKindOptions === []) : ?>
                <option value=""></option>
              <?php else : ?>
                <?php foreach ($documentKindOptions as $value => $label) : ?>
                  <option value="<?= View::escape($value) ?>"<?= $documentKindSelectValue === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
            <small class="dg-field-hint"><?= $isDienstleistungenFormFocus
              ? 'Nur <strong>Auftrag</strong> oder <strong>Angebot</strong> in diesem Einstieg.'
              : 'Nur bei Belegart <strong>Einnahmen</strong> — steuert Nummernkreis und Buchung (Angebot/Auftrag/AB/Lieferschein ohne Buchung).' ?></small>
          <?php endif; ?>
        </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'document_kind';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        <label class="dg-field" id="dg-voucher-document-status-field"<?= $showDocumentKindField && $documentStatusOptionsForKind !== [] ? '' : ' hidden' ?>>
          <span><?= AccountingUiText::e('Dokumentstatus') ?></span>
          <?php
            $statusIsClosed = VoucherDocumentStatus::isClosed($selectedDocumentStatus);
          ?>
          <?php if ($readOnly || ($isEdit && $statusIsClosed)) : ?>
            <input type="hidden" name="document_status" value="<?= View::escape($selectedDocumentStatus) ?>">
            <input type="text" value="<?= View::escape(VoucherDocumentStatus::label($selectedDocumentStatus)) ?>" readonly class="dg-input--computed">
            <?php if ($statusIsClosed && !$readOnly) : ?>
              <small class="dg-field-hint"><?= AccountingUiText::e('Abgelaufen/storniert — bitte „Neu anbieten“ für ein neues Angebot mit aktuellen Preisen.') ?></small>
            <?php endif; ?>
          <?php else : ?>
            <select name="document_status" id="dg-voucher-document-status"<?= !$showDocumentKindField ? ' disabled' : '' ?>>
              <?php foreach ($documentStatusOptionsForKind as $statusValue) : ?>
                <?php
                  // Abgelaufen nur anzeigen wenn bereits gesetzt (sonst Auto-Markierung)
                  if (
                      $statusValue === VoucherDocumentStatus::EXPIRED
                      && $selectedDocumentStatus !== VoucherDocumentStatus::EXPIRED
                  ) {
                      continue;
                  }
                ?>
                <option value="<?= View::escape($statusValue) ?>"<?= $selectedDocumentStatus === $statusValue ? ' selected' : '' ?>>
                  <?= View::escape(VoucherDocumentStatus::label($statusValue)) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <small class="dg-field-hint"><?= AccountingUiText::e('Workflow: z. B. Angebot versendet → angenommen. Abgelaufen wird automatisch nach „gültig bis“.') ?></small>
          <?php endif; ?>
        </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'document_status';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        <?php
          $showDocumentLocale = in_array($selectedType, ['income', 'credit'], true);
          $documentLocaleLocked = $readOnly
            || !empty($form['document_locale_locked'])
            || $revisionLocked;
          $documentLocaleValue = DocumentLocale::normalize((string) ($form['document_locale'] ?? ''));
          if ($documentLocaleValue === null) {
              $documentLocaleValue = DocumentLocale::forContact(
                  DocumentLocale::contactLocaleFromId((int) ($form['contact_id'] ?? 0))
              );
          }
        ?>
        <label class="dg-field" id="dg-voucher-document-locale-field"<?= $showDocumentLocale ? '' : ' hidden' ?>>
          <span><?= AccountingUiText::e('Dokumentsprache') ?></span>
          <?php if ($documentLocaleLocked) : ?>
            <input type="hidden" name="document_locale" value="<?= View::escape($documentLocaleValue) ?>">
            <input type="text" value="<?= View::escape(DocumentLocale::label($documentLocaleValue)) ?>" readonly class="dg-input--computed">
            <small class="dg-field-hint"><?= AccountingUiText::e('Ausgegeben — die Dokumentsprache bleibt.') ?></small>
          <?php else : ?>
            <select name="document_locale" id="dg-voucher-document-locale" data-manual="<?= ($isEdit || (int) ($form['parent_voucher_id'] ?? 0) > 0) ? '1' : '0' ?>"<?= $showDocumentLocale ? '' : ' disabled' ?>>
              <?php foreach (DocumentLocale::choices() as $localeCode => $localeLabel) : ?>
                <option value="<?= View::escape($localeCode) ?>"<?= $documentLocaleValue === $localeCode ? ' selected' : '' ?>><?= View::escape($localeLabel) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="dg-field-hint"><?= AccountingUiText::e('Gilt für Druck, PDF und Begleitmail. Nach der Ausgabe nicht mehr änderbar.') ?></small>
          <?php endif; ?>
        </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'document_locale';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Belegdatum *') ?></span>
          <?= View::dateInputDe('voucher_date', (string) ($form['voucher_date'] ?? ''), [
              'id' => 'dg-voucher-date',
              'required' => true,
              'readonly' => $readOnly,
          ]) ?>
        </label>
        <label class="dg-field">
          <span><?= $selectedDocumentKind === VoucherDocumentKind::OFFER ? 'Gültig bis' : 'Lieferdatum' ?></span>
          <?= View::dateInputDe('delivery_date', (string) ($form['delivery_date'] ?? ''), [
              'id' => 'dg-voucher-delivery-date',
              'readonly' => $readOnly,
          ]) ?>
          <input type="hidden" id="dg-voucher-delivery-date-meta"
            data-offer-valid-days="<?= (int) DocumentPresentationSettings::offerValidDays() ?>"
            <?= !$isEdit && $selectedDocumentKind === VoucherDocumentKind::OFFER ? ' data-offer-valid-auto="1"' : '' ?>>
          <small class="dg-field-hint"><?= $selectedDocumentKind === VoucherDocumentKind::OFFER
            ? 'Standard: Belegdatum + ' . (int) DocumentPresentationSettings::offerValidDays() . ' Tage (Belegdarstellung). Auch im Footer als {valid_until}.'
            : 'Leistungs- oder Lieferdatum — z. B. auf der Ausgangsrechnung.' ?></small>
        </label>
        <label class="dg-field" id="dg-voucher-invoice-field">
          <span id="dg-voucher-invoice-label">Rechnungsnummer<?= $invoiceNumberRequired ? ' *' : '' ?></span>
          <input
            type="text"
            <?= $autoInvoiceNumber ? '' : 'name="invoice_number"' ?>
            id="dg-voucher-invoice-number"
            value="<?= View::escape($invoiceNumberValue) ?>"
            translate="no"
            maxlength="100"
            <?= $invoiceNumberRequired ? ' required' : '' ?>
            <?= ($readOnly || $autoInvoiceNumber) ? ' readonly' : '' ?>
            class="<?= $autoInvoiceNumber ? 'dg-input--computed' : '' ?>"
            <?= $isEdit && $autoInvoiceNumber ? ' data-saved-invoice="1"' : '' ?>
          >
          <?php if (!$readOnly) : ?>
            <small class="dg-field-hint" id="dg-voucher-invoice-hint"<?= $autoInvoiceNumber ? '' : ' hidden' ?>>
              <?php if ($autoInvoiceNumber) : ?>
                <?= $isEdit
                    ? 'Aus dem Nummernkreis „' . View::escape($invoiceNumberRangeLabel) . '“, nachträglich nicht änderbar.'
                    : 'Wird beim Speichern automatisch aus dem Nummernkreis „' . View::escape($invoiceNumberRangeLabel) . '“ vergeben (Vorschau).' ?>
                <a href="<?= View::escape(SettingsRegistry::tabUrl('nummernkreise') . '&ntype=' . rawurlencode((string) $invoiceNumberRangeType)) ?>"><?= AccountingUiText::e('Nummernkreis einrichten') ?></a>
              <?php endif; ?>
            </small>
          <?php endif; ?>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'invoice_number';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Zahlungsstatus') ?></span>
          <select name="payment_status" id="dg-voucher-payment-status"<?= $readOnly ? ' disabled' : '' ?>>
            <?php foreach ($paymentOptions as $value => $label) : ?>
              <?php if ($value === VoucherPaymentStatus::TIP && !VoucherRepository::isExpenseType($selectedType)) {
                  continue;
              } ?>
              <option value="<?= View::escape($value) ?>"<?= $paymentStatus === $value ? ' selected' : '' ?>><?= View::escape($label) ?></option>
            <?php endforeach; ?>
          </select>
          <small class="dg-field-hint" id="dg-voucher-payment-status-hint"><?= View::escape($paymentStatusHint) ?></small>
          <?php
            $partialPaidAmount = (float) str_replace(',', '.', $voucherTotalPaid);
            $partialOpenAmount = (float) str_replace(',', '.', $voucherOpenAmount);
          ?>
          <?php if ($paymentStatus === VoucherPaymentStatus::PARTIAL && ($partialPaidAmount > 0 || $partialOpenAmount > 0)) : ?>
            <p class="dg-field-hint dg-voucher-partial-summary">
              Teilzahlung: <strong><?= View::escape($voucherTotalPaid) ?> €</strong>
              · Offen: <strong><?= View::escape($voucherOpenAmount) ?> €</strong>
              <?php if ($showPartialPaymentsUi && $voucherPayments === []) : ?>
                · <a href="#dg-voucher-payments-section"><?= AccountingUiText::e('Zahlungshistorie unten') ?></a>
              <?php endif; ?>
            </p>
          <?php endif; ?>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'payment_status';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      </div>
      <?php if ($isEdit && !$readOnly && $statusNextActions !== []) : ?>
        <div class="dg-form-actions dg-voucher-status-actions dg-mt-3">
          <?php foreach ($statusNextActions as $nextStatus) : ?>
            <button
              type="submit"
              class="dg-button dg-button--small"
              form="dg-voucher-status-<?= View::escape($nextStatus) ?>"
            ><?= View::escape(VoucherDocumentStatus::actionLabel($nextStatus)) ?></button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="dg-form-grid" id="dg-voucher-settlement-fields">
        <label class="dg-field">
          <span><?= AccountingUiText::e('Skonto %') ?></span>
          <input type="number" name="discount_percent" min="0" max="100" step="1"
                 value="<?= View::escape((string) ($form['discount_percent'] ?? '0')) ?>"<?= $readOnly ? ' readonly' : '' ?>>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'discount_percent';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Skontobetrag') ?></span>
          <input type="text" name="discount_amount" inputmode="decimal"
                 value="<?= View::escape((string) ($form['discount_amount'] ?? '')) ?>" placeholder="0,00"<?= $readOnly ? ' readonly' : '' ?>>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'discount_amount';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= $voucherPayments !== [] ? 'Gezahlt gesamt' : 'Gezahlt (Brutto − Skonto)' ?></span>
          <input type="text" name="paid_amount" id="dg-voucher-paid-amount" inputmode="decimal"
                 value="<?= View::escape($voucherPayments !== [] ? $voucherTotalPaid : (string) ($form['paid_amount'] ?? '')) ?>" placeholder="0,00"<?= ($readOnly || $voucherPayments !== []) ? ' readonly' : '' ?><?= $voucherPayments !== [] ? ' class="dg-input--readonly"' : '' ?>>
          <?php if ($voucherPayments !== []) : ?>
            <small class="dg-field-hint"><?= AccountingUiText::e('Summe aus Zahlungshistorie — neue Zahlungen unten erfassen.') ?></small>
          <?php endif; ?>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'paid_amount';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Zahlungsdatum') ?></span>
          <?= View::dateInputDe('paid_at', (string) ($form['paid_at'] ?? ''), [
              'id' => 'dg-voucher-paid-at',
              'readonly' => $readOnly,
          ]) ?>
        </label>
      </div>
      <input type="hidden" name="discount_manual" id="dg-voucher-discount-manual" value="0">

      <?php if ($showPartialPaymentsUi) : ?>
        <div class="dg-voucher-payments dg-mt-4" id="dg-voucher-payments-section">
          <h3 class="dg-subsection-title"><?= AccountingUiText::e('Zahlungen / Teilzahlungen') ?></h3>
          <p class="dg-field-hint">
            Brutto: <strong><?= View::escape((string) ($form['gross_amount'] ?? '0,00')) ?> €</strong>
            · Gezahlt: <strong id="dg-voucher-total-paid"><?= View::escape($voucherTotalPaid) ?> €</strong>
            · Offen: <strong id="dg-voucher-open-amount"><?= View::escape($voucherOpenAmount) ?> €</strong>
          </p>
          <?php if (class_exists('TseSettings') && TseSettings::isEnabled()) : ?>
            <p class="dg-field-hint">
              Barzahlungen auf Rechnungen werden TSE-signiert. Der Prüf-QR-Code steht auf dem Belegdruck.
              <?php if ($cashRegisterOptions !== []) : ?>
                Bitte die Kasse wählen — TSS/Client kommen aus der TSE-Zuordnung der Kasse, Zugangsdaten aus den Einstellungen.
              <?php endif; ?>
            </p>
          <?php endif; ?>
          <?php if ($voucherPayments !== []) : ?>
            <div class="dg-table-wrap">
              <table class="dg-table">
                <thead>
                  <tr>
                    <th><?= AccountingUiText::e('Datum') ?></th>
                    <th><?= AccountingUiText::e('Art') ?></th>
                    <th><?= AccountingUiText::e('Kasse') ?></th>
                    <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
                    <th><?= AccountingUiText::e('Verwendungszweck') ?></th>
                    <th>TSE</th>
                    <?php if (!$readOnly) : ?><th></th><?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($voucherPayments as $payment) : ?>
                    <?php
                      $tseSigned = !empty($payment['tse_signed']);
                      $payRegId = (int) ($payment['cash_register_id'] ?? 0);
                      $payRegLabel = $payRegId > 0 ? ($cashRegisterLabels[$payRegId] ?? ('#' . $payRegId)) : '—';
                    ?>
                    <tr>
                      <td><?= View::escape(View::formatDateDeLabel((string) ($payment['payment_date'] ?? ''))) ?></td>
                      <td><?= View::escape((string) ($payment['payment_method_label'] ?? '')) ?></td>
                      <td><?= View::escape($payRegLabel) ?></td>
                      <td class="dg-table__num"><?= View::escape((string) ($payment['amount_display'] ?? '')) ?> €</td>
                      <td><?= View::escape((string) ($payment['reference_text'] ?? '')) ?></td>
                      <td>
                        <?php if ($tseSigned) : ?>
                          <span class="dg-badge dg-badge--ok"><?= AccountingUiText::e('Signiert') ?></span>
                        <?php else : ?>
                          <span class="dg-muted">—</span>
                        <?php endif; ?>
                      </td>
                      <?php if (!$readOnly) : ?>
                        <td>
                          <?php if ($tseSigned) : ?>
                            <span class="dg-muted" title="<?= AccountingUiText::e('TSE-signierte Barzahlung kann nicht gelöscht werden.') ?>">—</span>
                          <?php else : ?>
                            <span class="dg-table__actions-group">
                              <button
                                type="submit"
                                class="dg-button dg-button--ghost dg-button--small"
                                form="dg-voucher-payment-delete-<?= (int) ($payment['id'] ?? 0) ?>"
                                aria-label="<?= AccountingUiText::e('Zahlung löschen') ?>"
                                onclick="return confirm('Zahlung wirklich entfernen?');"
                              >×</button>
                            </span>
                          <?php endif; ?>
                        </td>
                      <?php endif; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php else : ?>
            <p class="dg-muted"><?= AccountingUiText::e('Noch keine Zahlungen erfasst.') ?></p>
          <?php endif; ?>

          <?php if (!$readOnly) : ?>
            <div id="dg-voucher-payment-add-form" class="dg-voucher-payments__add dg-mt-3">
              <fieldset class="dg-form-section dg-fieldset">
                <legend><?= AccountingUiText::e('Neue Zahlung erfassen') ?></legend>
                <div class="dg-form-grid">
                  <label class="dg-field">
                    <span><?= AccountingUiText::e('Betrag') ?></span>
                    <input type="text" name="payment_new_amount" form="dg-voucher-payment-add" inputmode="decimal" placeholder="0,00" required>
                  </label>
                    <?php
                    $helpFieldPage = 'buchhaltung-beleg-form';
                    $helpFieldTab = '';
                    $helpFieldName = 'payment_new_amount';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  <label class="dg-field">
                    <span><?= AccountingUiText::e('Datum') ?></span>
                    <?= View::dateInputDe('payment_new_date', date('Y-m-d'), [
                        'form' => 'dg-voucher-payment-add',
                        'required' => true,
                    ]) ?>
                  </label>
                  <label class="dg-field">
                    <span><?= AccountingUiText::e('Zahlungsart') ?></span>
                    <select name="payment_new_method" id="dg-voucher-payment-new-method" form="dg-voucher-payment-add">
                      <?php foreach (VoucherPaymentRepository::methodOptions() as $methodKey => $methodLabel) : ?>
                        <option value="<?= View::escape($methodKey) ?>"><?= View::escape($methodLabel) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                    <?php
                    $helpFieldPage = 'buchhaltung-beleg-form';
                    $helpFieldTab = '';
                    $helpFieldName = 'payment_new_method';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                  <?php if ($cashRegisterOptions !== []) : ?>
                    <label class="dg-field" id="dg-voucher-payment-register-field">
                      <span><?= AccountingUiText::e('Kasse (bei Bar)') ?></span>
                      <select name="payment_new_cash_register_id" form="dg-voucher-payment-add">
                        <option value=""><?= AccountingUiText::e('— bitte wählen —') ?></option>
                        <?php foreach ($cashRegisterOptions as $regOpt) : ?>
                          <?php $rid = (int) ($regOpt['id'] ?? 0); ?>
                          <option value="<?= $rid ?>"<?= count($cashRegisterOptions) === 1 ? ' selected' : '' ?>>
                            <?= View::escape($cashRegisterLabels[$rid] ?? ('#' . $rid)) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                      <small class="dg-field-hint"><?= AccountingUiText::e('Pflicht bei Barzahlung.') ?></small>
                    </label>
                      <?php
                      $helpFieldPage = 'buchhaltung-beleg-form';
                      $helpFieldTab = '';
                      $helpFieldName = 'payment_new_cash_register_id';
                      $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                      require DG_ROOT . '/views/partials/help-field.php';
                      ?>
                  <?php endif; ?>
                  <label class="dg-field dg-field--wide">
                    <span><?= AccountingUiText::e('Verwendungszweck / Notiz') ?></span>
                    <input type="text" name="payment_new_reference" form="dg-voucher-payment-add" maxlength="255" placeholder="optional">
                  </label>
                    <?php
                    $helpFieldPage = 'buchhaltung-beleg-form';
                    $helpFieldTab = '';
                    $helpFieldName = 'payment_new_reference';
                    $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                    require DG_ROOT . '/views/partials/help-field.php';
                    ?>
                </div>
                <div class="dg-form-actions">
                  <button type="submit" class="dg-button dg-button--primary dg-button--small" form="dg-voucher-payment-add"><?= AccountingUiText::e('Zahlung buchen') ?></button>
                </div>
              </fieldset>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <div id="dg-voucher-payment-terms-section" class="dg-voucher-payment-terms dg-mt-4"<?= $showPaymentTerms ? '' : ' hidden' ?>>
        <h3 class="dg-subsection-title"><?= AccountingUiText::e('Zahlungsbedingungen (Skonto-Stufen)') ?></h3>
        <p class="dg-field-hint"><?= AccountingUiText::e('Voreinstellungen aus') ?> <a href="<?= View::escape(SettingsRegistry::tabUrl('payment-terms')) ?>"><?= AccountingUiText::e('Einstellungen → Zahlungsbedingungen') ?></a><?= AccountingUiText::e('. Negative % = Skonto, positive % = Verzugszinsen.') ?></p>
        <div class="dg-table-wrap">
          <table class="dg-table" id="dg-voucher-payment-tiers-table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Tage') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'payment_term_tiers[][days]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th><?= AccountingUiText::e('Änderung %') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'payment_term_tiers[][adjustment_percent]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th><?= AccountingUiText::e('Bezeichnung') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'payment_term_tiers[][label]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
              </tr>
            </thead>
            <tbody id="dg-voucher-payment-tiers-body">
              <?php foreach ($paymentTermTiers as $index => $tier) : ?>
                <tr>
                  <td>
                    <input type="number" name="payment_term_tiers[<?= (int) $index ?>][days]" min="1" max="365"
                           value="<?= (int) ($tier['days'] ?? 1) ?>" class="dg-voucher-payment-tier-days"<?= $readOnly ? ' readonly' : '' ?>>
                  </td>
                  <td>
                    <input type="text" name="payment_term_tiers[<?= (int) $index ?>][adjustment_percent]" inputmode="decimal"
                           value="<?= View::escape(number_format((float) ($tier['adjustment_percent'] ?? 0), 2, '.', '')) ?>" class="dg-voucher-payment-tier-percent"<?= $readOnly ? ' readonly' : '' ?>>
                  </td>
                  <td>
                    <input type="text" name="payment_term_tiers[<?= (int) $index ?>][label]" maxlength="80"
                           value="<?= View::escape((string) ($tier['label'] ?? '')) ?>"<?= $readOnly ? ' readonly' : '' ?>>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="dg-form-grid dg-mt-3">
          <label class="dg-field">
            <span><?= AccountingUiText::e('Fälligkeitsdatum') ?></span>
            <?= View::dateInputDe('payment_due_date', (string) ($form['payment_due_date'] ?? ''), [
                'id' => 'dg-voucher-payment-due-date',
                'readonly' => $readOnly,
            ]) ?>
          </label>
          <?php if ($isEdit && (int) ($form['dunning_level'] ?? 0) > 0) : ?>
            <label class="dg-field">
              <span><?= AccountingUiText::e('Mahnstufe') ?></span>
              <input type="text" value="<?= (int) ($form['dunning_level'] ?? 0) ?>" readonly class="dg-input--readonly">
              <small class="dg-field-hint">Mahngebühren gesamt: <?= View::escape(VoucherRepository::formatMoney((float) ($form['dunning_fee_total'] ?? 0))) ?> €</small>
            </label>
              <?php
              $helpFieldPage = 'buchhaltung-beleg-form';
              $helpFieldTab = '';
              $helpFieldName = 'dg-input--readonly';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
          <?php endif; ?>
        </div>
        <pre class="dg-voucher-payment-terms-preview" id="dg-voucher-payment-terms-preview"><?= View::escape($paymentTermsPreview) ?></pre>
      </div>
    </section>

    <section class="dg-form-section">
      <div class="dg-form-section__head">
        <h2 class="dg-subsection-title"><?= AccountingUiText::e('Lieferant / Kontakt') ?></h2>
        <?php if (!$readOnly && MenuRegistry::canAccess($user ?? null, 'kontakte')) : ?>
          <a class="dg-button dg-button--small" id="dg-voucher-new-contact-link" href="<?= View::escape($newContactUrl) ?>"><?= AccountingUiText::e('Neuen Kunden / Lieferanten anlegen') ?></a>
        <?php endif; ?>
      </div>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Kontakt suchen') ?></span>
          <input
            type="search"
            id="dg-voucher-contact-search"
            value="<?= View::escape($form['contact_label'] ?? '') ?>"
            placeholder="<?= AccountingUiText::e('Name, Firma oder E-Mail …') ?>"
            autocomplete="off"
            <?= $readOnly ? ' disabled' : '' ?>
          >
          <small class="dg-field-hint" id="dg-voucher-contact-hint"><?= AccountingUiText::e('Pflicht: einen gespeicherten Kontakt aus der Liste wählen.') ?></small>
          <div id="dg-voucher-contact-results" class="dg-voucher-contact-results" hidden></div>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'dg-voucher-contact-search';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Lieferantenname (Freitext)') ?></span>
          <input type="text" name="supplier_name" id="dg-voucher-supplier-name" value="<?= View::escape($form['supplier_name'] ?? '') ?>" maxlength="191" translate="no"<?= $readOnly ? ' readonly' : '' ?>>
          <small class="dg-field-hint"><?= AccountingUiText::e('Wird vom gewählten Kontakt übernommen, kann bei Bedarf angepasst werden.') ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'supplier_name';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <?php if (!$readOnly) : ?>
        <input type="hidden" id="dg-voucher-match-vat-id" value="" autocomplete="off">
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('CRM-Lieferantennummer (optional, nur für Vorschlag)') ?></span>
          <input type="text" id="dg-voucher-match-supplier-number" value="" maxlength="50" autocomplete="off">
          <small class="dg-field-hint"><?= AccountingUiText::e('Nicht die Kundennummer beim Lieferanten — nur Ihre interne Lieferantennummer im CRM.') ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'dg-voucher-match-supplier-number';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <div class="dg-field dg-field--wide dg-field--actions">
          <button type="button" class="dg-button dg-button--small" id="dg-voucher-contact-match-run"><?= AccountingUiText::e('Kontaktvorschlag prüfen') ?></button>
        </div>
        <div class="dg-field dg-field--wide dg-voucher-contact-match" id="dg-voucher-contact-match">
          <p class="dg-field-hint" id="dg-voucher-contact-match-hint" hidden></p>
          <div id="dg-voucher-contact-match-list" class="dg-voucher-contact-results" hidden></div>
        </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="dg-form-section" id="dg-voucher-invoice-items-section"<?= $showInvoiceItems ? '' : ' hidden' ?>>
      <div class="dg-form-section__head">
        <h2 class="dg-subsection-title"><?= AccountingUiText::e('Rechnungspositionen') ?></h2>
      </div>
      <div id="dg-voucher-document-texts-intro"<?= $showDocumentPositionTexts ? '' : ' hidden' ?>>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Text vor den Positionen') ?></span>
          <textarea
            name="document_intro_text"
            id="dg-voucher-document-intro"
            rows="3"
            maxlength="4000"
            placeholder="<?= View::escape(DocumentPresentationSettings::defaultIntro($selectedDocumentKind)) ?>"
            <?= $readOnly ? ' readonly' : '' ?>
          ><?= View::escape((string) ($form['document_intro_text'] ?? '')) ?></textarea>
          <small class="dg-field-hint"><?= AccountingUiText::e('Erscheint auf Rechnung, PDF und in der E-Mail vor der Positionstabelle.') ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'document_intro_text';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      </div>
      <p class="dg-field-hint" id="dg-voucher-invoice-items-hint">
        <?php if ($selectedType === 'credit') : ?>
          Kundengutschrift: Position ist mit <strong><?= AccountingUiText::e('Gutschein') ?></strong> vorbelegt (Menge 1, Stück, USt 0&nbsp;%).
          Bitte nur den <strong><?= AccountingUiText::e('Einzelpreis') ?></strong> (oder die Summe) eintragen.
        <?php else : ?>
          Artikel und Leistungen aus dem Katalog — Buchungszeilen werden daraus automatisch erzeugt.
          Betrag unter <strong><?= AccountingUiText::e('Einzelpreis') ?></strong> oder direkt unter <strong><?= AccountingUiText::e('Summe') ?></strong> eintragen.
          <span class="dg-muted"><?= AccountingUiText::e('Leistungen mit') ?> <strong>IMP-*</strong> <?= AccountingUiText::e('haben oft keinen Festpreis (0,00 €) — Summe oder Einzelpreis manuell setzen.') ?></span>
        <?php endif; ?>
      </p>
      <div class="dg-table-wrap">
        <table class="dg-table dg-voucher-items__table">
          <thead>
            <tr>
              <th><?= AccountingUiText::e('Artikel / Leistung') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'dg-voucher-items-article-query';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Charge / Serie') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][lot_code]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Leistungsbereich') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][area_id]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Menge') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][quantity]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Einheit') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][unit]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Einzelpreis brutto') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][unit_price_gross]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('USt %') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][tax_rate]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <th><?= AccountingUiText::e('Summe') ?>
                <?php
                $helpFieldPage = 'buchhaltung-beleg-form';
                $helpFieldTab = '';
                $helpFieldName = 'items[][gross_amount]';
                $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                require DG_ROOT . '/views/partials/help-field.php';
                ?>
              </th>
              <?php if (!$readOnly) : ?><th></th><?php endif; ?>
            </tr>
          </thead>
          <tbody id="dg-voucher-invoice-items-body">
            <?php foreach ($itemRows as $index => $item) : ?>
              <?php
              $itemTitle = (string) ($item['title'] ?? '');
              $itemNumber = (string) ($item['article_number'] ?? '');
              $itemQuery = $itemTitle !== ''
                  ? ($itemNumber !== '' ? $itemNumber . ' — ' . $itemTitle : $itemTitle)
                  : '';
              $itemAreaId = (int) ($item['area_id'] ?? 0);
              ?>
              <tr class="dg-voucher-items__row" data-item-index="<?= (int) $index ?>">
                <td class="dg-voucher-items-article-cell" data-label="<?= AccountingUiText::e('Artikel / Leistung') ?>">
                  <?php if ($readOnly) : ?>
                    <?= View::escape($itemQuery !== '' ? $itemQuery : '—') ?>
                  <?php else : ?>
                    <div class="dg-voucher-items-article-wrap">
                      <input
                        type="search"
                        class="dg-voucher-items-article-query"
                        placeholder="<?= AccountingUiText::e('Artikel oder Leistung suchen …') ?>"
                        autocomplete="off"
                        value="<?= View::escape($itemQuery) ?>"
                      >
                      <input type="hidden" class="dg-voucher-items-article-id" name="items[<?= (int) $index ?>][article_id]" value="<?= View::escape((string) ($item['article_id'] ?? '')) ?>">
                      <input type="hidden" class="dg-voucher-items-catalog-kind" name="items[<?= (int) $index ?>][catalog_kind]" value="<?= View::escape((string) ($item['catalog_kind'] ?? '')) ?>">
                      <input type="hidden" class="dg-voucher-items-article-number" name="items[<?= (int) $index ?>][article_number]" value="<?= View::escape($itemNumber) ?>">
                      <input type="hidden" class="dg-voucher-items-title" name="items[<?= (int) $index ?>][title]" value="<?= View::escape($itemTitle) ?>">
                      <input type="hidden" class="dg-voucher-items-tax-type" name="items[<?= (int) $index ?>][tax_type]" value="<?= View::escape((string) ($item['tax_type'] ?? 'ust19')) ?>">
                      <div class="dg-article-search-results dg-voucher-items-search-results" hidden></div>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="dg-voucher-items-lot-cell" data-label="<?= AccountingUiText::e('Charge / Serie') ?>">
                  <?php if ($readOnly) : ?>
                    <?= View::escape((string) (($item['lot_code'] ?? '') !== '' ? $item['lot_code'] : '—')) ?>
                    <?php if (!empty($item['expiry_date'])) : ?>
                      <small class="dg-muted">MHD <?= View::escape(View::formatDateDeLabel((string) $item['expiry_date'])) ?></small>
                    <?php endif; ?>
                  <?php else : ?>
                    <input type="hidden" class="dg-voucher-items-lot-id" name="items[<?= (int) $index ?>][lot_id]" value="<?= View::escape((string) ($item['lot_id'] ?? '')) ?>">
                    <input type="text" class="dg-voucher-items-lot-code" name="items[<?= (int) $index ?>][lot_code]" value="<?= View::escape((string) ($item['lot_code'] ?? '')) ?>" placeholder="Charge/Serie" maxlength="64">
                    <?= View::dateInputDe('items[' . (int) $index . '][expiry_date]', (string) ($item['expiry_date'] ?? ''), [
                        'class' => 'dg-voucher-items-expiry',
                        'title' => 'MHD',
                    ]) ?>
                  <?php endif; ?>
                </td>
                <td class="dg-voucher-items-area-cell" data-label="<?= AccountingUiText::e('Leistungsbereich') ?>">
                  <?php if ($readOnly) : ?>
                    <?= View::escape((string) ($item['area_name'] ?? '—')) ?>
                  <?php else : ?>
                    <select class="dg-voucher-items-area" name="items[<?= (int) $index ?>][area_id]">
                      <option value="">—</option>
                      <?php foreach ($calendarAreas as $area) : ?>
                        <option
                          value="<?= (int) ($area['id'] ?? 0) ?>"
                          data-area-name="<?= View::escape((string) ($area['name'] ?? '')) ?>"
                          <?= $itemAreaId === (int) ($area['id'] ?? 0) ? ' selected' : '' ?>
                        ><?= View::escape((string) ($area['name'] ?? '')) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <input type="hidden" class="dg-voucher-items-area-name" name="items[<?= (int) $index ?>][area_name]" value="<?= View::escape((string) ($item['area_name'] ?? '')) ?>">
                  <?php endif; ?>
                </td>
                <td data-label="<?= AccountingUiText::e('Menge') ?>">
                  <input
                    type="text"
                    class="dg-voucher-items-quantity"
                    name="items[<?= (int) $index ?>][quantity]"
                    inputmode="decimal"
                    value="<?= View::escape((string) ($item['quantity'] ?? '1')) ?>"
                    <?= $readOnly ? ' readonly' : '' ?>
                  >
                </td>
                <td data-label="<?= AccountingUiText::e('Einheit') ?>">
                  <input
                    type="text"
                    class="dg-voucher-items-unit"
                    name="items[<?= (int) $index ?>][unit]"
                    value="<?= View::escape((string) ($item['unit'] ?? 'Stück')) ?>"
                    maxlength="64"
                    <?= $readOnly ? ' readonly' : '' ?>
                  >
                </td>
                <td data-label="<?= AccountingUiText::e('Einzelpreis brutto') ?>">
                  <input
                    type="text"
                    class="dg-voucher-items-unit-price"
                    name="items[<?= (int) $index ?>][unit_price_gross]"
                    inputmode="decimal"
                    value="<?= View::escape((string) ($item['unit_price_gross'] ?? '')) ?>"
                    <?= $readOnly ? ' readonly' : '' ?>
                  >
                </td>
                <td data-label="<?= AccountingUiText::e('USt %') ?>">
                  <select class="dg-voucher-items-tax" name="items[<?= (int) $index ?>][tax_rate]"<?= $readOnly ? ' disabled' : '' ?>>
                    <?php foreach ($taxRates as $rate) : ?>
                      <option value="<?= (int) $rate ?>"<?= (int) ($item['tax_rate'] ?? 19) === $rate ? ' selected' : '' ?>><?= (int) $rate ?> %</option>
                    <?php endforeach; ?>
                  </select>
                </td>
                <td data-label="<?= AccountingUiText::e('Summe') ?>">
                  <input
                    type="text"
                    class="dg-voucher-items-gross"
                    name="items[<?= (int) $index ?>][gross_amount]"
                    inputmode="decimal"
                    value="<?= View::escape((string) ($item['gross_amount'] ?? '')) ?>"
                    placeholder="0,00"
                    <?= $readOnly ? ' readonly' : '' ?>
                  >
                </td>
                <?php if (!$readOnly) : ?>
                  <td class="dg-voucher-items-remove-cell">
                    <button type="button" class="dg-button dg-button--ghost dg-voucher-items-remove" aria-label="<?= AccountingUiText::e('Position entfernen') ?>">×</button>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="dg-field-hint"><?= AccountingUiText::e('Summe Positionen:') ?> <strong id="dg-voucher-invoice-items-sum">0,00</strong> €</p>

      <?php if (MenuRegistry::isGutscheinEnabled()) : ?>
      <?php
        // Gutschein-Zeilen (Verkauf / Einlösung) — GiftVoucherService; Abzug mindert den Zahlbetrag.
        $giftLineRows = is_array($form['gift_lines'] ?? null) ? array_values($form['gift_lines']) : [];
        if ($giftLineRows === []) {
            $giftLineRows[] = [
                'line_kind' => 'redeem',
                'gift_voucher_id' => '',
                'gift_code' => '',
                'title' => '',
                'amount' => '',
            ];
        }
        $showGiftRedemptions = $showInvoiceItems
            && VoucherDocumentKind::isBookable($selectedDocumentKind, $selectedType);
      ?>
      <div id="dg-voucher-gift-section" class="dg-voucher-gift-section dg-mt-5"<?= $showGiftRedemptions ? '' : ' hidden' ?>>
        <h3 class="dg-subsection-title"><?= AccountingUiText::e('Gutscheine') ?></h3>
        <p class="dg-field-hint">
          <strong>Verkauf:</strong> Mehrzweck-Gutschein verkaufen (ohne USt, Verbindlichkeit) — der Code wird beim Speichern erzeugt.
          <strong><?= AccountingUiText::e('Einlösung:') ?></strong> vorhandenen Gutschein wählen — der Betrag wird vom Zahlbetrag abgezogen.
          Übersicht: <a href="/app?page=gutscheine"><?= AccountingUiText::e('Gutscheine') ?></a>.
        </p>
        <div class="dg-table-wrap">
          <table class="dg-table dg-voucher-gift__table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Art') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'gift_lines[][line_kind]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th><?= AccountingUiText::e('Gutschein / Bezeichnung') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'gift_lines[][title]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'dg-voucher-gift-query';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th><?= AccountingUiText::e('Restwert') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'dg-voucher-gift-remaining';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th><?= AccountingUiText::e('Betrag brutto') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'gift_lines[][amount]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <?php if (!$readOnly) : ?><th></th><?php endif; ?>
              </tr>
            </thead>
            <tbody id="dg-voucher-gift-body">
              <?php foreach ($giftLineRows as $gIndex => $gRow) : ?>
                <?php
                  $gKind = (string) ($gRow['line_kind'] ?? 'redeem') === 'sale' ? 'sale' : 'redeem';
                  $gId = (int) ($gRow['gift_voucher_id'] ?? 0);
                  $gCode = (string) ($gRow['gift_code'] ?? '');
                  $gTitle = (string) ($gRow['title'] ?? '');
                  $gLabel = $gCode !== ''
                      ? ($gTitle !== '' ? $gCode . ' — ' . $gTitle : $gCode)
                      : '';
                ?>
                <tr class="dg-voucher-gift__row" data-gift-index="<?= (int) $gIndex ?>" data-gift-kind="<?= View::escape($gKind) ?>">
                  <td data-label="<?= AccountingUiText::e('Art') ?>">
                    <?php if ($readOnly) : ?>
                      <?= $gKind === 'sale' ? 'Verkauf' : 'Einlösung' ?>
                      <input type="hidden" class="dg-voucher-gift-kind" name="gift_lines[<?= (int) $gIndex ?>][line_kind]" value="<?= View::escape($gKind) ?>">
                    <?php else : ?>
                      <select class="dg-voucher-gift-kind" name="gift_lines[<?= (int) $gIndex ?>][line_kind]">
                        <option value="redeem"<?= $gKind === 'redeem' ? ' selected' : '' ?>><?= AccountingUiText::e('Einlösung') ?></option>
                        <option value="sale"<?= $gKind === 'sale' ? ' selected' : '' ?>><?= AccountingUiText::e('Verkauf') ?></option>
                      </select>
                    <?php endif; ?>
                  </td>
                  <td data-label="<?= AccountingUiText::e('Gutschein / Bezeichnung') ?>">
                    <?php if ($readOnly) : ?>
                      <?= View::escape($gLabel !== '' ? $gLabel : ($gTitle !== '' ? $gTitle : '—')) ?>
                      <input type="hidden" class="dg-voucher-gift-id" name="gift_lines[<?= (int) $gIndex ?>][gift_voucher_id]" value="<?= $gId > 0 ? (int) $gId : '' ?>">
                      <input type="hidden" class="dg-voucher-gift-code" name="gift_lines[<?= (int) $gIndex ?>][gift_code]" value="<?= View::escape($gCode) ?>">
                      <input type="hidden" class="dg-voucher-gift-title" name="gift_lines[<?= (int) $gIndex ?>][title]" value="<?= View::escape($gTitle) ?>">
                    <?php else : ?>
                      <div class="dg-voucher-gift-search-wrap"<?= $gKind === 'sale' ? ' hidden' : '' ?>>
                        <input
                          type="search"
                          class="dg-voucher-gift-query"
                          placeholder="<?= AccountingUiText::e('Code oder Titel suchen …') ?>"
                          autocomplete="off"
                          value="<?= View::escape($gLabel) ?>"
                        >
                        <div class="dg-article-search-results dg-voucher-gift-search-results" hidden></div>
                      </div>
                      <input type="hidden" class="dg-voucher-gift-id" name="gift_lines[<?= (int) $gIndex ?>][gift_voucher_id]" value="<?= $gId > 0 ? (int) $gId : '' ?>">
                      <input type="hidden" class="dg-voucher-gift-code" name="gift_lines[<?= (int) $gIndex ?>][gift_code]" value="<?= View::escape($gCode) ?>">
                      <input
                        type="text"
                        class="dg-voucher-gift-title"
                        name="gift_lines[<?= (int) $gIndex ?>][title]"
                        maxlength="255"
                        placeholder="<?= AccountingUiText::e('Bezeichnung (z. B. Mehrzweck-Gutschein)') ?>"
                        value="<?= View::escape($gTitle) ?>"
                        <?= $gKind === 'sale' ? '' : ' hidden' ?>
                      >
                    <?php endif; ?>
                  </td>
                  <td data-label="<?= AccountingUiText::e('Restwert') ?>">
                    <input type="text" class="dg-voucher-gift-remaining dg-input--computed" value="" readonly tabindex="-1">
                  </td>
                  <td data-label="<?= AccountingUiText::e('Betrag brutto') ?>">
                    <input
                      type="text"
                      class="dg-voucher-gift-amount"
                      name="gift_lines[<?= (int) $gIndex ?>][amount]"
                      inputmode="decimal"
                      value="<?= View::escape((string) ($gRow['amount'] ?? '')) ?>"
                      placeholder="0,00"
                      <?= $readOnly ? ' readonly' : '' ?>
                    >
                  </td>
                  <?php if (!$readOnly) : ?>
                    <td>
                      <button type="button" class="dg-button dg-button--ghost dg-voucher-gift-remove" aria-label="<?= AccountingUiText::e('Zeile entfernen') ?>">×</button>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (!$readOnly) : ?>
          <p class="dg-form-actions dg-mt-2">
            <button type="button" class="dg-button dg-button--small" id="dg-voucher-gift-add"><?= AccountingUiText::e('Gutschein-Zeile hinzufügen') ?></button>
          </p>
        <?php endif; ?>
        <p class="dg-field-hint">
          Gutschein-Verkauf gesamt: <strong id="dg-voucher-gift-sale-sum">0,00</strong> € ·
          Gutschein-Abzug gesamt: <strong id="dg-voucher-gift-sum">0,00</strong> €
        </p>
      </div>
      <?php else : ?>
      <?php
        $giftRedemptionRows = is_array($form['gift_redemptions'] ?? null) ? $form['gift_redemptions'] : [];
        if ($giftRedemptionRows === []) {
            $giftRedemptionRows[] = [
                'gift_voucher_id' => '',
                'code' => '',
                'title' => '',
                'amount_gross' => '',
                'remaining_gross' => '',
            ];
        }
        $showGiftRedemptions = $showInvoiceItems
            && VoucherDocumentKind::isBookable($selectedDocumentKind, $selectedType);
      ?>
      <div id="dg-voucher-gift-section" class="dg-voucher-gift-section dg-mt-5"<?= $showGiftRedemptions ? '' : ' hidden' ?>>
        <h3 class="dg-subsection-title"><?= AccountingUiText::e('Gutscheine einlösen') ?></h3>
        <p class="dg-field-hint">
          Geschenkgutscheine aus der Liste wählen — der Betrag wird vom Rechnungsbetrag abgezogen (Zahlbetrag).
          Pflege: <a href="/app?page=buchhaltung-gutscheine"><?= AccountingUiText::e('Buchhaltung → Gutscheine') ?></a>.
        </p>
        <div class="dg-table-wrap">
          <table class="dg-table dg-voucher-gift__table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Gutschein') ?></th>
                <th><?= AccountingUiText::e('Restwert') ?></th>
                <th><?= AccountingUiText::e('Abzug brutto') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'gift_redemptions[][amount_gross]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <?php if (!$readOnly) : ?><th></th><?php endif; ?>
              </tr>
            </thead>
            <tbody id="dg-voucher-gift-body">
              <?php foreach ($giftRedemptionRows as $gIndex => $gRow) : ?>
                <?php
                  $gId = (int) ($gRow['gift_voucher_id'] ?? 0);
                  $gCode = (string) ($gRow['code'] ?? '');
                  $gTitle = (string) ($gRow['title'] ?? '');
                  $gLabel = $gCode !== ''
                      ? ($gTitle !== '' ? $gCode . ' — ' . $gTitle : $gCode)
                      : '';
                  $gRemaining = (string) ($gRow['remaining_gross'] ?? '');
                ?>
                <tr class="dg-voucher-gift__row" data-gift-index="<?= (int) $gIndex ?>">
                  <td data-label="<?= AccountingUiText::e('Gutschein') ?>">
                    <?php if ($readOnly) : ?>
                      <?= View::escape($gLabel !== '' ? $gLabel : '—') ?>
                    <?php else : ?>
                      <div class="dg-voucher-gift-search-wrap">
                        <input
                          type="search"
                          class="dg-voucher-gift-query"
                          placeholder="<?= AccountingUiText::e('Code oder Titel suchen …') ?>"
                          autocomplete="off"
                          value="<?= View::escape($gLabel) ?>"
                        >
                        <input type="hidden" class="dg-voucher-gift-id" name="gift_redemptions[<?= (int) $gIndex ?>][gift_voucher_id]" value="<?= $gId > 0 ? (int) $gId : '' ?>">
                        <input type="hidden" class="dg-voucher-gift-code" name="gift_redemptions[<?= (int) $gIndex ?>][code]" value="<?= View::escape($gCode) ?>">
                        <input type="hidden" class="dg-voucher-gift-title" name="gift_redemptions[<?= (int) $gIndex ?>][title]" value="<?= View::escape($gTitle) ?>">
                        <div class="dg-article-search-results dg-voucher-gift-search-results" hidden></div>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td data-label="<?= AccountingUiText::e('Restwert') ?>">
                    <input type="text" class="dg-voucher-gift-remaining dg-input--computed" value="<?= View::escape($gRemaining) ?>" readonly tabindex="-1">
                  </td>
                  <td data-label="<?= AccountingUiText::e('Abzug brutto') ?>">
                    <input
                      type="text"
                      class="dg-voucher-gift-amount"
                      name="gift_redemptions[<?= (int) $gIndex ?>][amount_gross]"
                      inputmode="decimal"
                      value="<?= View::escape((string) ($gRow['amount_gross'] ?? '')) ?>"
                      placeholder="0,00"
                      <?= $readOnly ? ' readonly' : '' ?>
                    >
                  </td>
                  <?php if (!$readOnly) : ?>
                    <td>
                      <button type="button" class="dg-button dg-button--ghost dg-voucher-gift-remove" aria-label="<?= AccountingUiText::e('Zeile entfernen') ?>">×</button>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if (!$readOnly) : ?>
          <p class="dg-form-actions dg-mt-2">
            <button type="button" class="dg-button dg-button--small" id="dg-voucher-gift-add"><?= AccountingUiText::e('Gutschein hinzufügen') ?></button>
          </p>
        <?php endif; ?>
        <p class="dg-field-hint"><?= AccountingUiText::e('Gutschein-Abzug gesamt:') ?> <strong id="dg-voucher-gift-sum">0,00</strong> €</p>
      </div>
      <?php endif; ?>

      <div id="dg-voucher-document-texts-footer" class="dg-mt-3"<?= $showDocumentPositionTexts ? '' : ' hidden' ?>>
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Zusätzlicher Freitext (nach den Positionen)') ?></span>
          <textarea
            name="document_footer_text"
            id="dg-voucher-document-footer"
            rows="3"
            maxlength="4000"
            placeholder="<?= AccountingUiText::e('z. B. Zahlungsziel 14 Tage, 2 % Skonto bei Zahlung innerhalb von 7 Tagen …') ?>"
            <?= $readOnly ? ' readonly' : '' ?>
          ><?= View::escape((string) ($form['document_footer_text'] ?? '')) ?></textarea>
          <small class="dg-field-hint"><?= View::escape($documentFooterHint) ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'document_footer_text';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>

        <fieldset class="dg-form-section dg-field dg-field--wide dg-voucher-legal-clauses">
          <legend><?= AccountingUiText::e('Gesetzliche Hinweise (Vorlagen)') ?></legend>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'document_legal_clauses[]';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
          <p class="dg-field-hint">
            Standardformulierungen nach UStG — auf Rechnung, PDF und E-Mail unter dem Freitext.
            <strong><?= AccountingUiText::e('Kleinunternehmer §&nbsp;19') ?></strong> und <strong><?= AccountingUiText::e('Photovoltaik §&nbsp;12 Abs.&nbsp;3') ?></strong>
            stehen unter
            <a href="<?= View::escape(SettingsRegistry::tabUrl('firmendaten')) ?>"><?= AccountingUiText::e('Firmendaten → Steuerliche Sonderfälle') ?></a>
            (Firmenstatus, nicht pro Beleg).
          </p>
          <?php if ($legalClauseGroups === []) : ?>
            <p class="dg-muted"><?= AccountingUiText::e('Keine weiteren Vorlagen. Steuerliche Firmen-Sonderfälle siehe Firmendaten.') ?></p>
          <?php endif; ?>
          <?php foreach ($legalClauseGroups as $groupLabel => $clauses) : ?>
            <div class="dg-voucher-legal-clauses__group">
              <h3 class="dg-voucher-legal-clauses__group-title"><?= View::escape($groupLabel) ?></h3>
              <ul class="dg-voucher-legal-clauses__list">
                <?php foreach ($clauses as $clauseKey => $clauseMeta) : ?>
                  <?php
                    $isChecked = in_array($clauseKey, $selectedLegalClauses, true);
                    $isSuggested = in_array($clauseKey, $suggestedLegalClauses, true) && !$isChecked;
                  ?>
                  <li class="dg-voucher-legal-clauses__item">
                    <label class="dg-checkbox dg-voucher-legal-clause">
                      <input
                        type="checkbox"
                        name="document_legal_clauses[]"
                        value="<?= View::escape($clauseKey) ?>"
                        class="dg-voucher-legal-clause-input"
                        data-clause-text="<?= View::escape((string) ($clauseMeta['text'] ?? '')) ?>"
                        <?= $isChecked ? ' checked' : '' ?>
                        <?= $readOnly ? ' disabled' : '' ?>
                      >
                      <span class="dg-voucher-legal-clause__label"><?= View::escape((string) ($clauseMeta['label'] ?? '')) ?></span>
                      <?php if ($isSuggested) : ?>
                        <span class="dg-badge dg-badge--pending"><?= AccountingUiText::e('Vorschlag') ?></span>
                      <?php endif; ?>
                    </label>
                    <small class="dg-field-hint"><?= View::escape((string) ($clauseMeta['hint'] ?? '')) ?></small>
                    <details class="dg-voucher-legal-clause__preview">
                      <summary><?= AccountingUiText::e('Textvorschau') ?></summary>
                      <p><?= View::escape((string) ($clauseMeta['text'] ?? '')) ?></p>
                    </details>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endforeach; ?>
          <div class="dg-voucher-legal-clauses__combined" id="dg-voucher-legal-clauses-preview-wrap" hidden>
            <strong><?= AccountingUiText::e('Vorschau Fußtext gesamt') ?></strong>
            <pre class="dg-voucher-legal-clauses__preview-text" id="dg-voucher-legal-clauses-preview"></pre>
          </div>
        </fieldset>
      </div>
    </section>

    <section class="dg-form-section" id="dg-voucher-booking-section">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Buchung') ?></h2>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide">
          <span><?= AccountingUiText::e('Buchungstext') ?></span>
          <input type="text" name="description" value="<?= View::escape($form['description'] ?? '') ?>" maxlength="500" placeholder="<?= AccountingUiText::e('z. B. Büromaterial, Tankbeleg …') ?>"<?= $readOnly ? ' readonly' : '' ?>>
          <small class="dg-field-hint"><?= AccountingUiText::e('Freier Buchungstext für den konkreten Vorgang auf dem Beleg, nicht die Kontenbezeichnung. Beispiel: „Tankbeleg 03/2026“ oder „Büromaterial Müller“.') ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'description';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
      </div>

      <div id="dg-voucher-booking-panel" class="dg-voucher-booking<?= $showInvoiceItems ? ' dg-voucher-booking--derived' : '' ?>">
        <?php if ($showInvoiceItems) : ?>
          <p class="dg-field-hint dg-voucher-booking-derived-hint"><?= AccountingUiText::e('Wird aus den Rechnungspositionen berechnet (Erlöskonten je Steuersatz).') ?></p>
        <?php endif; ?>
        <div class="dg-table-wrap">
          <table class="dg-table dg-voucher-split__table">
            <thead>
              <tr>
                <th><?= AccountingUiText::e('Konto') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'dg-voucher-split-account-query';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th id="dg-voucher-booking-amount-header"><?= AccountingUiText::e('Brutto') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'lines[][gross_amount]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <th><?= AccountingUiText::e('USt %') ?>
                  <?php
                  $helpFieldPage = 'buchhaltung-beleg-form';
                  $helpFieldTab = '';
                  $helpFieldName = 'lines[][tax_rate]';
                  $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
                  require DG_ROOT . '/views/partials/help-field.php';
                  ?>
                </th>
                <?php if (!$readOnly) : ?><th></th><?php endif; ?>
              </tr>
            </thead>
            <tbody id="dg-voucher-booking-body">
              <?php foreach ($lineRows as $index => $line) : ?>
                <?php
                $accountNumber = (string) ($line['account_number'] ?? '');
                $accountName = (string) ($line['account_name'] ?? '');
                $accountDisplay = $accountNumber !== ''
                    ? ($accountName !== '' ? $accountNumber . ' — ' . $accountName : $accountNumber)
                    : '';
                ?>
                <tr class="dg-voucher-split__row" data-line-index="<?= (int) $index ?>">
                  <td class="dg-voucher-split-account-cell">
                    <?php if ($readOnly) : ?>
                      <?= View::escape($accountDisplay !== '' ? $accountDisplay : '—') ?>
                    <?php else : ?>
                      <div class="dg-voucher-split-account-wrap">
                        <input
                          type="search"
                          class="dg-voucher-split-account-query"
                          placeholder="<?= AccountingUiText::e('Konto suchen oder Nummer …') ?>"
                          autocomplete="off"
                          value="<?= View::escape($accountDisplay) ?>"
                        >
                        <input
                          type="hidden"
                          class="dg-voucher-split-account"
                          name="lines[<?= (int) $index ?>][account_number]"
                          value="<?= View::escape($accountNumber) ?>"
                        >
                        <div class="dg-account-search-results dg-voucher-split-search-results" hidden></div>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <input
                      type="text"
                      name="lines[<?= (int) $index ?>][gross_amount]"
                      class="dg-voucher-split-gross"
                      inputmode="decimal"
                      value="<?= View::escape((string) ($line['gross_amount'] ?? '')) ?>"
                      <?= $readOnly ? ' readonly' : '' ?>
                    >
                  </td>
                  <td>
                    <select name="lines[<?= (int) $index ?>][tax_rate]"<?= $readOnly ? ' disabled' : '' ?>>
                      <?php foreach ($taxRates as $rate) : ?>
                        <option value="<?= (int) $rate ?>"<?= (int) ($line['tax_rate'] ?? $form['tax_rate'] ?? 19) === $rate ? ' selected' : '' ?>><?= (int) $rate ?> %</option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <?php if (!$readOnly) : ?>
                    <td>
                      <button type="button" class="dg-button dg-button--ghost dg-voucher-split-remove" aria-label="<?= AccountingUiText::e('Zeile entfernen') ?>">×</button>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <p class="dg-field-hint" id="dg-voucher-account-tax-hint" hidden></p>
        <p class="dg-field-hint" id="dg-voucher-booking-sum-hint"><?= AccountingUiText::e('Summe Buchungszeilen:') ?> <strong id="dg-voucher-booking-sum">0,00</strong> €</p>
      </div>
    </section>

    <section class="dg-form-section" id="dg-voucher-arap-section"<?= $showArapSection ? '' : ' hidden' ?>>
      <h2 class="dg-subsection-title" id="dg-voucher-arap-section-title">Rechnungsabgrenzung<?= VoucherAccrual::isIncomeType($selectedType) ? '' : ' (ARAP)' ?></h2>
      <?php if ($readOnly) : ?>
        <p class="dg-field-static">
          <?= $arapEnabled
              ? View::escape($arapTypeLabel) . ' — ' . (int) $arapCurrentPercent . ' % ' . $fiscalYear . ', ' . (int) $arapNextPercent . ' % ' . $nextFiscalYear
              : 'Keine Rechnungsabgrenzung' ?>
        </p>
        <?php if ($arapEnabled) : ?>
          <?php
          $accrualDisplayLines = array_values(array_filter(
              $systemLines,
              static fn (array $line): bool => (string) ($line['line_kind'] ?? '') === VoucherAccrual::LINE_ACCRUAL
          ));
          ?>
          <?php if ($accrualDisplayLines !== []) : ?>
            <div class="dg-table-wrap">
              <table class="dg-table dg-voucher-arap__table">
                <thead>
                  <tr>
                    <th><?= AccountingUiText::e('Konto') ?></th>
                    <th><?= AccountingUiText::e('Bezeichnung') ?></th>
                    <th><?= AccountingUiText::e('Betrag (brutto)') ?></th>
                    <th><?= AccountingUiText::e('USt %') ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($accrualDisplayLines as $posting) : ?>
                    <tr>
                      <td><?= View::escape((string) ($posting['account_number'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($posting['account_name'] ?? $posting['description'] ?? '')) ?></td>
                      <td class="dg-table__num"><?= View::escape((string) ($posting['gross_amount'] ?? '')) ?> €</td>
                      <td><?= View::escape((string) ($posting['tax_rate'] ?? '')) ?> %</td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      <?php else : ?>
        <label class="dg-field dg-field--checkbox dg-field--wide dg-voucher-arap-toggle">
          <span class="dg-checkbox">
            <input type="checkbox" name="arap_enabled" id="dg-voucher-arap-enabled" value="1"<?= $arapEnabled ? ' checked' : '' ?>>
            <span><?= View::escape($arapTypeLabel) ?> aktivieren</span>
          </span>
          <small class="dg-field-hint" id="dg-voucher-arap-hint"><?= View::escape($arapTypeHint) ?></small>
        </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'arap_enabled';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        <div id="dg-voucher-arap-fields" class="dg-voucher-arap-fields"<?= $arapEnabled ? '' : ' hidden' ?>>
          <div class="dg-form-grid">
            <label class="dg-field">
              <span id="dg-voucher-arap-current-label"><?= View::escape((string) $fiscalYear) ?> *</span>
              <input
                type="number"
                name="arap_current_year_percent"
                id="dg-voucher-arap-current-percent"
                min="0"
                max="100"
                step="1"
                value="<?= (int) $arapCurrentPercent ?>"
              >
              <small class="dg-field-hint"><?= AccountingUiText::e('Anteil in % für das Geschäftsjahr des Belegdatums.') ?></small>
            </label>
              <?php
              $helpFieldPage = 'buchhaltung-beleg-form';
              $helpFieldTab = '';
              $helpFieldName = 'arap_current_year_percent';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
            <label class="dg-field">
              <span id="dg-voucher-arap-next-label"><?= View::escape((string) $nextFiscalYear) ?></span>
              <input
                type="number"
                name="arap_next_year_percent"
                id="dg-voucher-arap-next-percent"
                min="0"
                max="100"
                step="1"
                value="<?= (int) $arapNextPercent ?>"
                readonly
                class="dg-input--computed"
                tabindex="-1"
              >
              <small class="dg-field-hint"><?= AccountingUiText::e('Wird automatisch als Rest auf 100 % berechnet.') ?></small>
            </label>
              <?php
              $helpFieldPage = 'buchhaltung-beleg-form';
              $helpFieldTab = '';
              $helpFieldName = 'arap_next_year_percent';
              $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
              require DG_ROOT . '/views/partials/help-field.php';
              ?>
          </div>
          <div class="dg-voucher-arap-panel">
            <h3 class="dg-voucher-arap-panel__title"><?= AccountingUiText::e('Vorschau Verteilung') ?></h3>
            <div class="dg-table-wrap">
              <table class="dg-table dg-voucher-arap__table">
                <thead>
                  <tr>
                    <th><?= AccountingUiText::e('Anteil') ?></th>
                    <th><?= AccountingUiText::e('Konto') ?></th>
                    <th><?= AccountingUiText::e('Bezeichnung') ?></th>
                    <th><?= AccountingUiText::e('Betrag (brutto)') ?></th>
                  </tr>
                </thead>
                <tbody id="dg-voucher-arap-preview-body">
                  <tr><td colspan="4" class="dg-muted"><?= AccountingUiText::e('Buchungszeilen erfassen, dann erscheint die Verteilung.') ?></td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      <?php endif; ?>
    </section>

    <section class="dg-form-section" id="dg-voucher-tax-section">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Steuer &amp; Beträge') ?></h2>
      <?php if (!$isBookableDocument) : ?>
        <p class="dg-field-hint" id="dg-voucher-nonbookable-tax-hint">
          Angebot / Auftragsbestätigung / Lieferschein: keine Buchung und keine USt-Voranmeldung.
          MwSt.-Darstellung dient nur der Kundenkalkulation.
        </p>
      <?php endif; ?>
      <div class="dg-form-grid">
        <label class="dg-field dg-field--wide" id="dg-voucher-reverse-charge-field"<?= !$isBookableDocument ? ' hidden' : '' ?>>
          <span><?= AccountingUiText::e('Reverse Charge (§13b UStG)') ?></span>
          <?php if ($readOnly) : ?>
            <p class="dg-field-static">
              <?= $reverseCharge
                  ? View::escape($reverseChargeOptions[$reverseChargeType] ?? $reverseChargeType) . ' — DATEV-Schlüssel 94'
                  : 'Kein Reverse Charge' ?>
            </p>
          <?php else : ?>
            <select name="reverse_charge_type" id="dg-voucher-reverse-charge-type"<?= !$isBookableDocument ? ' disabled' : '' ?>>
              <option value=""><?= AccountingUiText::e('Kein Reverse Charge (normale USt.)') ?></option>
              <?php foreach ($reverseChargeOptions as $rcValue => $rcLabel) : ?>
                <option value="<?= View::escape($rcValue) ?>"<?= $reverseChargeType === $rcValue ? ' selected' : '' ?>><?= View::escape($rcLabel) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
          <input type="hidden" name="tax_key" id="dg-voucher-tax-key" value="<?= View::escape(($isBookableDocument && $reverseCharge) ? VoucherTaxKeys::KEY_REVERSE_CHARGE : '') ?>">
          <small class="dg-field-hint" id="dg-voucher-reverse-charge-hint">
            <?= View::escape($reverseCharge ? VoucherReverseCharge::typeHint($reverseChargeType) : 'Bei EU-/Drittlandsleistungen oder Bauleistungen mit Steuerschuldnerschaft des Leistungsempfängers wählen.') ?>
          </small>
        </label>
            <?php
            $helpFieldPage = 'buchhaltung-beleg-form';
            $helpFieldTab = '';
            $helpFieldName = 'reverse_charge_type';
            $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
            require DG_ROOT . '/views/partials/help-field.php';
            ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Bruttobetrag *') ?></span>
          <input type="text" name="gross_amount" id="dg-voucher-gross" inputmode="decimal" value="<?= View::escape($form['gross_amount'] ?? '') ?>" placeholder="0,00" readonly tabindex="-1" class="dg-input--computed"<?= $readOnly ? ' readonly' : '' ?>>
          <small class="dg-field-hint" id="dg-voucher-gross-hint"><?= AccountingUiText::e('Wird aus den Buchungszeilen berechnet.') ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'gross_amount';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <label class="dg-field">
          <span><?= AccountingUiText::e('Nettobetrag') ?></span>
          <input type="text" name="net_amount" id="dg-voucher-net" inputmode="decimal" value="<?= View::escape($form['net_amount'] ?? '') ?>" readonly tabindex="-1" class="dg-input--computed">
          <small class="dg-field-hint" id="dg-voucher-net-hint"><?= AccountingUiText::e('Wird aus den Buchungszeilen berechnet.') ?></small>
        </label>
          <?php
          $helpFieldPage = 'buchhaltung-beleg-form';
          $helpFieldTab = '';
          $helpFieldName = 'net_amount';
          $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
          require DG_ROOT . '/views/partials/help-field.php';
          ?>
        <div class="dg-field dg-field--wide dg-voucher-tax-breakdown">
          <span><?= AccountingUiText::e('MwSt.-Aufschlüsselung') ?></span>
          <div class="dg-voucher-tax-breakdown__grid" role="list">
            <?php foreach ($taxRates as $rate) : ?>
              <?php
                $rateTax = (float) ($taxBreakdown[$rate] ?? 0);
                $rateDisplay = !$hasBookingAmounts
                    ? '—'
                    : VoucherRepository::formatMoney($rateTax) . ' €';
              ?>
              <div class="dg-voucher-tax-breakdown__item" role="listitem">
                <span class="dg-voucher-tax-breakdown__rate"><?= (int) $rate ?> %</span>
                <span class="dg-voucher-tax-breakdown__amount dg-input--computed" id="dg-voucher-tax-rate-<?= (int) $rate ?>"><?= View::escape($rateDisplay) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <p class="dg-voucher-tax-breakdown__total">
            Summe MwSt.:
            <strong id="dg-voucher-tax-total"><?= $hasBookingAmounts ? View::escape(VoucherRepository::formatMoney((float) ($form['tax_amount'] ?? 0))) . ' €' : '—' ?></strong>
          </p>
          <small class="dg-field-hint" id="dg-voucher-tax-hint"><?= $reverseCharge ? 'Bei §13b: geschuldete Umsatzsteuer je Satz (Vorsteuer verrechnet sich).' : 'Enthaltene Umsatzsteuer je Steuersatz aus den Buchungszeilen.' ?></small>
        </div>
      </div>

      <div id="dg-voucher-rc-panels" class="dg-voucher-rc-panels"<?= ($reverseCharge && $isBookableDocument) ? '' : ' hidden' ?>>
        <div class="dg-voucher-rc-panel">
          <h3 class="dg-voucher-rc-panel__title"><?= AccountingUiText::e('Automatische Nebenbuchungen (§13b)') ?></h3>
          <p class="dg-field-hint"><?= AccountingUiText::e('Bei §13b werden Vorsteuer und Umsatzsteuer zusätzlich auf die Steuerkonten gebucht (Soll/Haben).') ?></p>
          <div class="dg-table-wrap">
            <table class="dg-table dg-voucher-rc-postings__table">
              <thead>
                <tr>
                  <th>S/H</th>
                  <th><?= AccountingUiText::e('Konto') ?></th>
                  <th><?= AccountingUiText::e('Bezeichnung') ?></th>
                  <th><?= AccountingUiText::e('Betrag') ?></th>
                  <th><?= AccountingUiText::e('UStVA') ?></th>
                </tr>
              </thead>
              <tbody id="dg-voucher-rc-postings-body">
                <?php if ($readOnly && $systemLines !== []) : ?>
                  <?php foreach ($systemLines as $posting) : ?>
                    <tr>
                      <td><?= ($posting['posting_side'] ?? '') === 'credit' ? 'H' : 'S' ?></td>
                      <td><?= View::escape((string) ($posting['account_number'] ?? '')) ?></td>
                      <td><?= View::escape((string) ($posting['account_name'] ?? $posting['description'] ?? '')) ?></td>
                      <td class="dg-table__num"><?= View::escape((string) ($posting['gross_amount'] ?? '')) ?> €</td>
                      <td><?= View::escape((string) ($posting['ustva_kz'] ?? '')) ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
        <div class="dg-voucher-rc-panel">
          <h3 class="dg-voucher-rc-panel__title"><?= AccountingUiText::e('USt-Voranmeldung (Kennziffern)') ?></h3>
          <div class="dg-table-wrap">
            <table class="dg-table dg-voucher-rc-ustva__table">
              <thead>
                <tr>
                  <th>Kz</th>
                  <th><?= AccountingUiText::e('Bemessungsgrundlage') ?></th>
                  <th><?= AccountingUiText::e('Steuer') ?></th>
                </tr>
              </thead>
              <tbody id="dg-voucher-rc-ustva-body">
                <?php if ($readOnly && $ustvaPositions !== []) : ?>
                  <?php foreach ($ustvaPositions as $pos) : ?>
                    <tr>
                      <td><?= View::escape((string) ($pos['kz'] ?? '')) ?></td>
                      <td class="dg-table__num"><?= (float) ($pos['net'] ?? 0) > 0 ? View::escape(VoucherRepository::formatMoney((float) $pos['net'])) . ' €' : '—' ?></td>
                      <td class="dg-table__num"><?= (float) ($pos['tax'] ?? 0) > 0 ? View::escape(VoucherRepository::formatMoney((float) $pos['tax'])) . ' €' : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </section>

    <?php if ($isEdit && empty($isDraftVoucher) && $isBookableDocument) : ?>
    <section class="dg-form-section dg-voucher-ledger-postings" id="dg-voucher-ledger-section">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Buchungssätze (Journal)') ?></h2>
      <p class="dg-field-hint"><?= AccountingUiText::e('Automatisch erzeugt beim Speichern — Soll = Haben, mit DATEV-Steuerschlüssel und Belegfeldern.') ?></p>
      <?php if ($ledgerPostings === []) : ?>
        <p class="dg-muted"><?= AccountingUiText::e('Noch keine Buchungen — Beleg speichern oder Beträge prüfen.') ?></p>
      <?php else : ?>
        <div class="dg-table-wrap">
          <table class="dg-table">
            <thead>
              <tr>
                <th>S/H</th>
                <th><?= AccountingUiText::e('Konto') ?></th>
                <th><?= AccountingUiText::e('Gegenkonto') ?></th>
                <th>BU</th>
                <th><?= AccountingUiText::e('Belegfeld 1') ?></th>
                <th><?= AccountingUiText::e('Belegfeld 2') ?></th>
                <th class="dg-table__num"><?= AccountingUiText::e('Betrag') ?></th>
                <th><?= AccountingUiText::e('Text') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ledgerPostings as $posting) : ?>
                <tr>
                  <td><?= View::escape((string) ($posting['side_label'] ?? '')) ?></td>
                  <td>
                    <?= View::escape((string) ($posting['account_number'] ?? '')) ?>
                    <?php if (($posting['account_name'] ?? '') !== '') : ?>
                      <span class="dg-muted"><?= View::escape((string) $posting['account_name']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?= View::escape((string) ($posting['contra_account'] ?? '')) ?>
                    <?php if (($posting['contra_name'] ?? '') !== '') : ?>
                      <span class="dg-muted"><?= View::escape((string) $posting['contra_name']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?= View::escape((string) ($posting['tax_key'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($posting['document_field1'] ?? '')) ?></td>
                  <td><?= View::escape((string) ($posting['document_field2'] ?? '')) ?></td>
                  <td class="dg-table__num"><?= View::escape(VoucherRepository::formatMoney((float) ($posting['amount'] ?? 0))) ?> €</td>
                  <td><?= View::escape((string) ($posting['description'] ?? '')) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="dg-form-section">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Notizen') ?></h2>
      <label class="dg-field dg-field--wide">
        <span><?= AccountingUiText::e('Interne Notizen') ?></span>
        <textarea name="notes" rows="3"<?= $readOnly ? ' readonly' : '' ?>><?= View::escape($form['notes'] ?? '') ?></textarea>
        <small class="dg-field-hint"><?= AccountingUiText::e('Nur intern — erscheint nicht auf dem Kunden-PDF.') ?></small>
      </label>
        <?php
        $helpFieldPage = 'buchhaltung-beleg-form';
        $helpFieldTab = '';
        $helpFieldName = 'notes';
        $helpFieldUser = ($user ?? null) instanceof User ? $user : (class_exists('AuthService') ? AuthService::user() : null);
        require DG_ROOT . '/views/partials/help-field.php';
        ?>
      <?php if ($useNotesFileUpload) : ?>
        <div class="dg-voucher-files dg-voucher-files--notes dg-mt-3">
          <h3 class="dg-subsection-title"><?= AccountingUiText::e('Dokumente / Zeichnungen') ?></h3>
          <?php if (!$readOnly) : ?>
            <div class="dg-voucher-files__dropzone" id="dg-voucher-file-dropzone">
              <input type="file" name="voucher_files[]" id="dg-voucher-file-input"
                     accept="<?= View::escape(VoucherFileStorage::acceptAttributeNotes()) ?>" multiple>
              <p class="dg-field-hint">
                PDF oder Bild (JPG, PNG, WEBP, GIF) — Skizzen, Pläne, Vorgaben. Dateien werden sofort am Beleg gespeichert und bleiben intern.
              </p>
            </div>
            <p class="dg-field-hint" id="dg-voucher-notes-upload-status" hidden></p>
          <?php endif; ?>
          <div class="dg-voucher-attachments" id="dg-voucher-attachments-live"<?= $voucherFiles === [] ? ' hidden' : '' ?>>
            <?php if ($voucherFiles !== []) : ?>
              <h3 class="dg-subsection-title"><?= AccountingUiText::e('Gespeicherte Dateien') ?></h3>
              <ul class="dg-voucher-attachments__list">
                <?php foreach ($voucherFiles as $file) : ?>
                  <li class="dg-voucher-attachments__item">
                    <?php if (!empty($file['is_image'])) : ?>
                      <a href="<?= View::escape((string) $file['view_url']) ?>" target="_blank" rel="noopener" class="dg-voucher-attachments__thumb">
                        <img src="<?= View::escape((string) $file['view_url']) ?>" alt="<?= View::escape((string) $file['original_name']) ?>" loading="lazy">
                      </a>
                    <?php else : ?>
                      <a href="<?= View::escape((string) $file['view_url']) ?>" target="_blank" rel="noopener" class="dg-voucher-attachments__thumb dg-voucher-attachments__thumb--file">
                        <?php View::render('partials/icon', ['name' => 'document']); ?>
                      </a>
                    <?php endif; ?>
                    <div class="dg-voucher-attachments__meta">
                      <a href="<?= View::escape((string) $file['view_url']) ?>" target="_blank" rel="noopener" class="dg-voucher-attachments__name"><?= View::escape((string) $file['original_name']) ?></a>
                      <span class="dg-muted"><?= View::escape((string) ($file['size_label'] ?? '')) ?></span>
                      <span class="dg-voucher-attachments__links">
                        <a href="<?= View::escape((string) $file['download_url']) ?>"><?= AccountingUiText::e('Herunterladen') ?></a>
                        <?php if (!$readOnly && (int) ($voucherId ?? 0) > 0) : ?>
                          &middot;
                          <button type="submit" form="dg-voucher-file-delete-<?= (int) $file['id'] ?>" class="dg-linklike dg-linklike--danger" onclick="return confirm('Diese Datei wirklich löschen?');"><?= AccountingUiText::e('Löschen') ?></button>
                        <?php endif; ?>
                      </span>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    </section>

    <?php if (!$readOnly) : ?>
      <div class="dg-form-actions">
        <p class="dg-field-hint dg-field-hint--error" id="dg-voucher-save-hint"<?= (int) ($form['contact_id'] ?? 0) > 0 ? ' hidden' : '' ?>>
          Speichern erst möglich, wenn unter „Lieferant / Kontakt“ ein Kontakt aus der Liste gewählt wurde.
        </p>
        <button type="submit" class="dg-button dg-button--primary" id="dg-voucher-save-btn" name="voucher_save_btn" value="1" form="dg-voucher-form"><?= AccountingUiText::e('Beleg speichern') ?></button>
        <button type="submit" class="dg-button" id="dg-voucher-save-print-btn" name="voucher_save_and_print" value="1" form="dg-voucher-form"><?= AccountingUiText::e('Speichern &amp; PDF') ?></button>
        <a class="dg-button" href="<?= View::escape($backHref) ?>"><?= AccountingUiText::e('Abbrechen') ?></a>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($isEdit && !$readOnly && $statusNextActions !== []) : ?>
    <?php foreach ($statusNextActions as $nextStatus) : ?>
      <form method="post" action="/app?page=buchhaltung-beleg-form" id="dg-voucher-status-<?= View::escape($nextStatus) ?>" class="dg-hidden-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="voucher_status_change" value="1">
        <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
        <input type="hidden" name="document_status" value="<?= View::escape($nextStatus) ?>">
      </form>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($showPartialPaymentsUi && !$readOnly) : ?>
    <form method="post" action="/app?page=buchhaltung-beleg-form" id="dg-voucher-payment-add" class="dg-hidden-form">
      <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
      <input type="hidden" name="voucher_payment_add" value="1">
      <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
    </form>
    <?php foreach ($voucherPayments as $payment) : ?>
      <form method="post" action="/app?page=buchhaltung-beleg-form" id="dg-voucher-payment-delete-<?= (int) ($payment['id'] ?? 0) ?>" class="dg-hidden-form">
        <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
        <input type="hidden" name="voucher_payment_delete" value="1">
        <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
        <input type="hidden" name="payment_id" value="<?= (int) ($payment['id'] ?? 0) ?>">
      </form>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php
  /** @var list<array<string, mixed>> $voucherFiles */
  $voucherFiles = is_array($form['files'] ?? null) ? $form['files'] : [];
  ?>
  <?php if (!$useNotesFileUpload && $voucherFiles !== []) : ?>
    <section class="dg-panel dg-voucher-attachments">
      <h2 class="dg-subsection-title"><?= AccountingUiText::e('Angehängte Dateien') ?></h2>
      <ul class="dg-voucher-attachments__list">
        <?php foreach ($voucherFiles as $file) : ?>
          <li class="dg-voucher-attachments__item">
            <?php if (!empty($file['is_image'])) : ?>
              <a href="<?= View::escape((string) $file['view_url']) ?>" target="_blank" rel="noopener" class="dg-voucher-attachments__thumb">
                <img src="<?= View::escape((string) $file['view_url']) ?>" alt="<?= View::escape((string) $file['original_name']) ?>" loading="lazy">
              </a>
            <?php else : ?>
              <a href="<?= View::escape((string) $file['view_url']) ?>" target="_blank" rel="noopener" class="dg-voucher-attachments__thumb dg-voucher-attachments__thumb--file">
                <?php View::render('partials/icon', ['name' => 'document']); ?>
              </a>
            <?php endif; ?>
            <div class="dg-voucher-attachments__meta">
              <a href="<?= View::escape((string) $file['view_url']) ?>" target="_blank" rel="noopener" class="dg-voucher-attachments__name"><?= View::escape((string) $file['original_name']) ?></a>
              <span class="dg-muted"><?= View::escape((string) ($file['size_label'] ?? '')) ?></span>
              <span class="dg-voucher-attachments__links">
                <a href="<?= View::escape((string) $file['download_url']) ?>"><?= AccountingUiText::e('Herunterladen') ?></a>
                <?php if (!$readOnly) : ?>
                  &middot;
                  <button type="submit" form="dg-voucher-file-delete-<?= (int) $file['id'] ?>" class="dg-linklike dg-linklike--danger" onclick="return confirm('Diese Datei wirklich löschen?');"><?= AccountingUiText::e('Löschen') ?></button>
                <?php endif; ?>
              </span>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>
  <?php if ($voucherFiles !== [] && !$readOnly) : ?>
      <?php foreach ($voucherFiles as $file) : ?>
        <form method="post" action="/app?page=buchhaltung-beleg-form" id="dg-voucher-file-delete-<?= (int) $file['id'] ?>" class="dg-hidden-form">
          <input type="hidden" name="_csrf" value="<?= View::escape(Csrf::token()) ?>">
          <input type="hidden" name="voucher_file_delete" value="1">
          <input type="hidden" name="file_id" value="<?= (int) $file['id'] ?>">
          <input type="hidden" name="id" value="<?= (int) $voucherId ?>">
        </form>
      <?php endforeach; ?>
  <?php endif; ?>

  <template id="dg-voucher-invoice-item-row-template">
    <tr class="dg-voucher-items__row">
      <td class="dg-voucher-items-article-cell" data-label="<?= AccountingUiText::e('Artikel / Leistung') ?>">
        <div class="dg-voucher-items-article-wrap">
          <input type="search" class="dg-voucher-items-article-query" placeholder="<?= AccountingUiText::e('Artikel oder Leistung suchen …') ?>" autocomplete="off">
          <input type="hidden" class="dg-voucher-items-article-id">
          <input type="hidden" class="dg-voucher-items-catalog-kind">
          <input type="hidden" class="dg-voucher-items-article-number">
          <input type="hidden" class="dg-voucher-items-title">
          <input type="hidden" class="dg-voucher-items-tax-type">
          <div class="dg-article-search-results dg-voucher-items-search-results" hidden></div>
        </div>
      </td>
      <td class="dg-voucher-items-lot-cell" data-label="<?= AccountingUiText::e('Charge / Serie') ?>">
        <input type="hidden" class="dg-voucher-items-lot-id">
        <input type="text" class="dg-voucher-items-lot-code" placeholder="Charge/Serie" maxlength="64">
        <?= View::dateInputDe('', '', ['class' => 'dg-voucher-items-expiry', 'title' => 'MHD']) ?>
      </td>
      <td class="dg-voucher-items-area-cell" data-label="<?= AccountingUiText::e('Leistungsbereich') ?>">
        <select class="dg-voucher-items-area">
          <option value="">—</option>
          <?php foreach ($calendarAreas as $area) : ?>
            <option value="<?= (int) ($area['id'] ?? 0) ?>" data-area-name="<?= View::escape((string) ($area['name'] ?? '')) ?>"><?= View::escape((string) ($area['name'] ?? '')) ?></option>
          <?php endforeach; ?>
        </select>
        <input type="hidden" class="dg-voucher-items-area-name">
      </td>
      <td data-label="<?= AccountingUiText::e('Menge') ?>"><input type="text" class="dg-voucher-items-quantity" inputmode="decimal" value="1"></td>
      <td data-label="<?= AccountingUiText::e('Einheit') ?>"><input type="text" class="dg-voucher-items-unit" value="Stück" maxlength="64"></td>
      <td data-label="<?= AccountingUiText::e('Einzelpreis brutto') ?>"><input type="text" class="dg-voucher-items-unit-price" inputmode="decimal" placeholder="0,00"></td>
      <td data-label="<?= AccountingUiText::e('USt %') ?>">
        <select class="dg-voucher-items-tax">
          <?php foreach ($taxRates as $rate) : ?>
            <option value="<?= (int) $rate ?>"><?= (int) $rate ?> %</option>
          <?php endforeach; ?>
        </select>
      </td>
      <td data-label="<?= AccountingUiText::e('Summe') ?>"><input type="text" class="dg-voucher-items-gross" inputmode="decimal" placeholder="0,00"></td>
      <td class="dg-voucher-items-remove-cell"><button type="button" class="dg-button dg-button--ghost dg-voucher-items-remove" aria-label="<?= AccountingUiText::e('Position entfernen') ?>">×</button></td>
    </tr>
  </template>

  <template id="dg-voucher-booking-row-template">
    <tr class="dg-voucher-split__row">
      <td class="dg-voucher-split-account-cell">
        <div class="dg-voucher-split-account-wrap">
          <input type="search" class="dg-voucher-split-account-query" placeholder="<?= AccountingUiText::e('Konto suchen oder Nummer …') ?>" autocomplete="off">
          <input type="hidden" class="dg-voucher-split-account">
          <div class="dg-account-search-results dg-voucher-split-search-results" hidden></div>
        </div>
      </td>
      <td><input type="text" class="dg-voucher-split-gross" inputmode="decimal" placeholder="0,00"></td>
      <td>
        <select class="dg-voucher-split-tax">
          <?php foreach ($taxRates as $rate) : ?>
            <option value="<?= (int) $rate ?>"><?= (int) $rate ?> %</option>
          <?php endforeach; ?>
        </select>
      </td>
      <td><button type="button" class="dg-button dg-button--ghost dg-voucher-split-remove" aria-label="<?= AccountingUiText::e('Zeile entfernen') ?>">×</button></td>
    </tr>
  </template>

  <?php if (MenuRegistry::isGutscheinEnabled()) : ?>
  <template id="dg-voucher-gift-row-template">
    <tr class="dg-voucher-gift__row" data-gift-kind="redeem">
      <td data-label="<?= AccountingUiText::e('Art') ?>">
        <select class="dg-voucher-gift-kind">
          <option value="redeem" selected><?= AccountingUiText::e('Einlösung') ?></option>
          <option value="sale"><?= AccountingUiText::e('Verkauf') ?></option>
        </select>
      </td>
      <td data-label="<?= AccountingUiText::e('Gutschein / Bezeichnung') ?>">
        <div class="dg-voucher-gift-search-wrap">
          <input type="search" class="dg-voucher-gift-query" placeholder="<?= AccountingUiText::e('Code oder Titel suchen …') ?>" autocomplete="off">
          <div class="dg-article-search-results dg-voucher-gift-search-results" hidden></div>
        </div>
        <input type="hidden" class="dg-voucher-gift-id">
        <input type="hidden" class="dg-voucher-gift-code">
        <input type="text" class="dg-voucher-gift-title" maxlength="255" placeholder="<?= AccountingUiText::e('Bezeichnung (z. B. Mehrzweck-Gutschein)') ?>" hidden>
      </td>
      <td data-label="<?= AccountingUiText::e('Restwert') ?>">
        <input type="text" class="dg-voucher-gift-remaining dg-input--computed" readonly tabindex="-1">
      </td>
      <td data-label="<?= AccountingUiText::e('Betrag brutto') ?>">
        <input type="text" class="dg-voucher-gift-amount" inputmode="decimal" placeholder="0,00">
      </td>
      <td>
        <button type="button" class="dg-button dg-button--ghost dg-voucher-gift-remove" aria-label="<?= AccountingUiText::e('Zeile entfernen') ?>">×</button>
      </td>
    </tr>
  </template>
  <?php else : ?>
  <template id="dg-voucher-gift-row-template">
    <tr class="dg-voucher-gift__row">
      <td data-label="<?= AccountingUiText::e('Gutschein') ?>">
        <div class="dg-voucher-gift-search-wrap">
          <input type="search" class="dg-voucher-gift-query" placeholder="<?= AccountingUiText::e('Code oder Titel suchen …') ?>" autocomplete="off">
          <input type="hidden" class="dg-voucher-gift-id">
          <input type="hidden" class="dg-voucher-gift-code">
          <input type="hidden" class="dg-voucher-gift-title">
          <div class="dg-article-search-results dg-voucher-gift-search-results" hidden></div>
        </div>
      </td>
      <td data-label="<?= AccountingUiText::e('Restwert') ?>">
        <input type="text" class="dg-voucher-gift-remaining dg-input--computed" readonly tabindex="-1">
      </td>
      <td data-label="<?= AccountingUiText::e('Abzug brutto') ?>">
        <input type="text" class="dg-voucher-gift-amount" inputmode="decimal" placeholder="0,00">
      </td>
      <td>
        <button type="button" class="dg-button dg-button--ghost dg-voucher-gift-remove" aria-label="<?= AccountingUiText::e('Zeile entfernen') ?>">×</button>
      </td>
    </tr>
  </template>
  <?php endif; ?>
</div>
