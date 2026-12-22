<?php
declare(strict_types=1);

/** Druck/PDF und E-Mail-HTML für Ausgangsbelege. */
final class VoucherDocumentPrintService
{
    public const GIRO_CID = 'dg-beleg-girocode';

    /**
     * @param array<string, mixed> $voucher
     * @param array{show_chain?: bool, for_email?: bool, customer_facing?: bool} $options
     */
    public static function render(array $voucher, array $options = []): string
    {
        $customerFacing = array_key_exists('customer_facing', $options)
            ? !empty($options['customer_facing'])
            : empty($options['show_chain']);
        $context = self::buildContext($voucher, [
            'show_chain' => !empty($options['show_chain']),
            'for_email' => false,
            'customer_facing' => $customerFacing,
        ]);

        return AccountingPrintService::render(
            'voucher-document',
            $context,
            (string) $context['pageTitle'],
            ['document_styles' => true, 'html_lang' => (string) ($context['documentLocale'] ?? 'de')]
        );
    }

    /**
     * Vollständiges HTML-Dokument für E-Mail-Anhang (Druck → PDF).
     *
     * @param array<string, mixed> $voucher
     */
    public static function renderAttachmentHtml(array $voucher): string
    {
        $context = self::buildContext($voucher, [
            'show_chain' => false,
            'for_email' => false,
            'for_pdf' => true,
            'customer_facing' => true,
        ]);

        return AccountingPrintService::render(
            'voucher-document',
            $context,
            (string) $context['pageTitle'],
            [
                'document_styles' => true,
                'hide_print_button' => true,
                'for_pdf' => true,
                'html_lang' => (string) ($context['documentLocale'] ?? 'de'),
            ]
        );
    }

    /**
     * Eingebetteter Dokumentinhalt für E-Mail-Body.
     *
     * @param array<string, mixed> $voucher
     */
    public static function renderEmailBodyFragment(array $voucher): string
    {
        $context = self::buildContext($voucher, [
            'show_chain' => false,
            'for_email' => true,
            'customer_facing' => true,
        ]);

        return AccountingPrintService::renderBody('voucher-document', $context);
    }

    public static function defaultEmailSubject(array $voucher): string
    {
        $locale = DocumentLocale::ofVoucher($voucher);
        $kind = (string) ($voucher['document_kind'] ?? '');
        $label = DocumentLocale::kindLabel($locale, $kind, (string) ($voucher['voucher_type'] ?? ''));
        $number = trim((string) ($voucher['invoice_number'] ?? ''));
        $company = CompanySettings::displayName();
        $prefix = $company !== '' ? $company . ' — ' : '';

        return $prefix . $label . ($number !== '' ? ' ' . $number : '');
    }

    public static function defaultEmailIntro(array $voucher): string
    {
        $locale = DocumentLocale::ofVoucher($voucher);
        $kind = (string) ($voucher['document_kind'] ?? '');
        $label = DocumentLocale::kindLabel($locale, $kind, (string) ($voucher['voucher_type'] ?? ''));
        if (VoucherDocumentKind::sanitize($kind) === '' && VoucherRepository::normalizeVoucherType((string) ($voucher['voucher_type'] ?? '')) !== 'credit') {
            $label = DocumentLocale::text($locale, 'crm.documents.kind.your_document', 'Ihr Beleg');
        }

        $number = trim((string) ($voucher['invoice_number'] ?? ''));
        $numberPart = $number !== ''
            ? DocumentLocale::tf($locale, 'crm.documents.mail_number', ['number' => $number], ' (Nr. ' . $number . ')')
            : '';
        $base = DocumentLocale::text($locale, 'crm.documents.mail_hello', 'Guten Tag,') . "\n\n"
            . DocumentLocale::tf(
                $locale,
                'crm.documents.mail_enclosed',
                ['label' => $label, 'number' => $numberPart],
                'anbei erhalten Sie ' . $label . $numberPart . '.'
            ) . "\n\n";

        if (VoucherDocumentKind::sanitize($kind) === VoucherDocumentKind::OFFER) {
            $base .= DocumentLocale::text(
                $locale,
                'crm.documents.mail_offer_accept',
                'Wenn Sie das Angebot annehmen möchten, antworten Sie bitte einfach auf diese E-Mail '
                . '(Antwort bewirkt die Auftragsbestätigung).'
            ) . "\n\n";
        }

        return $base
            . DocumentLocale::text(
                $locale,
                'crm.documents.mail_questions',
                'Bei Rückfragen stehen wir Ihnen gerne zur Verfügung.'
            ) . "\n\n"
            . DocumentLocale::text($locale, 'crm.documents.mail_regards', 'Mit freundlichen Grüßen');
    }

    /**
     * @param array<string, mixed> $voucher
     * @param array{show_chain?: bool, for_email?: bool, for_pdf?: bool, customer_facing?: bool} $options
     * @return array<string, mixed>
     */
    public static function buildContext(array $voucher, array $options = []): array
    {
        $voucherId = (int) ($voucher['id'] ?? 0);
        $kind = (string) ($voucher['document_kind'] ?? '');
        $documentLocale = DocumentLocale::ofVoucher($voucher);
        $kindLabel = DocumentLocale::kindLabel($documentLocale, $kind, (string) ($voucher['voucher_type'] ?? ''));
        if ($kindLabel === '') {
            $kindLabel = DocumentLocale::text($documentLocale, 'crm.documents.kind.document', 'Beleg');
        }

        $number = trim((string) ($voucher['invoice_number'] ?? ''));
        $pageTitle = $kindLabel . ($number !== '' ? ' ' . $number : '');

        $showChain = !empty($options['show_chain']);
        $forEmail = !empty($options['for_email']);
        $forPdf = !empty($options['for_pdf']);
        $customerFacing = array_key_exists('customer_facing', $options)
            ? !empty($options['customer_facing'])
            : !$showChain;

        $chain = $showChain && $voucherId > 0
            ? VoucherDocumentChain::chainView($voucherId)
            : ['documents' => []];

        $finalSummary = null;
        if ($kind === VoucherDocumentKind::FINAL_INVOICE) {
            $parentId = (int) ($voucher['parent_voucher_id'] ?? 0);
            if ($parentId > 0) {
                $finalSummary = VoucherDocumentChain::finalInvoiceSummary(
                    $parentId,
                    $voucherId > 0 ? $voucherId : null
                );
            }
        }

        $items = is_array($voucher['items'] ?? null) ? $voucher['items'] : [];
        if ($items === [] && $voucherId > 0) {
            $items = VoucherRepository::itemsForVoucher($voucherId);
        }
        // Mehrzweck-Gutschein-Verkauf als Positionen mit Gültigkeit/Steuer-/Barhinweis
        if ($voucherId > 0 && class_exists('GiftVoucherService') && MenuRegistry::isGutscheinEnabled()) {
            $giftSaleItems = GiftVoucherService::printSaleItemsForVoucher($voucherId, $documentLocale);
            if ($giftSaleItems !== []) {
                $items = array_merge($items, $giftSaleItems);
            }
        }

        $books = VoucherDocumentKind::isBookable($kind, (string) ($voucher['voucher_type'] ?? 'income'));
        $contact = null;
        $contactId = (int) ($voucher['contact_id'] ?? 0);
        if ($contactId > 0) {
            $contact = ContactRepository::findById($contactId);
        }

        $validUntil = self::offerValidUntil($voucher, $kind);
        $introText = trim((string) ($voucher['document_intro_text'] ?? ''));
        $footerText = trim((string) ($voucher['document_footer_text'] ?? ''));
        if (VoucherDocumentKind::usesPositionTexts($kind, (string) ($voucher['voucher_type'] ?? 'income'))) {
            if ($introText === '') {
                $introText = self::localizeFactoryIntro(DocumentPresentationSettings::defaultIntro($kind), $kind, $documentLocale);
            }
            if ($footerText === '') {
                $footerText = self::localizeFactoryFooter(DocumentPresentationSettings::defaultFooter($kind), $kind, $documentLocale);
            }
        }
        $footerText = self::applyDocumentPlaceholders($footerText, $validUntil);
        $introText = self::applyDocumentPlaceholders($introText, $validUntil);

        $legalNotice = self::legalNotice($kind, $books);
        $footerNotice = self::footerNotice($kind, $books);
        // Interne Hinweise (ohne Buchungswirkung) nie an den Kunden.
        if ($customerFacing && !$books) {
            $legalNotice = '';
            $footerNotice = '';
        }

        $totalsBreakdown = self::totalsBreakdown($items, $voucher);
        $giftRedemptions = GiftVoucherRepository::redemptionsForVoucher((int) ($voucher['id'] ?? 0));
        $paymentBlock = self::invoicePaymentBlock(
            $voucher,
            $books,
            $totalsBreakdown,
            $finalSummary,
            $giftRedemptions,
            $forEmail,
            $forPdf
        );
        $primaryBank = $paymentBlock === null ? null : [
            'holder' => (string) $paymentBlock['holder'],
            'iban' => (string) $paymentBlock['iban'],
            'bank' => (string) $paymentBlock['bank'],
            'bic' => (string) $paymentBlock['bic'],
        ];

        $kleinunternehmerHint = '';
        if ($books && $customerFacing) {
            $kleinunternehmerHint = DocumentLocale::factoryText(
                $documentLocale,
                CompanyExtendedSettings::kleinunternehmerHintForDate((string) ($voucher['voucher_date'] ?? '')),
                'Gemäß § 19 Abs. 1 UStG wird keine Umsatzsteuer berechnet und ausgewiesen (Kleinunternehmerregelung).',
                'crm.documents.clause.small_business_19.text'
            );
        }
        $photovoltaikHint = '';
        if (
            $books
            && $customerFacing
            && $kleinunternehmerHint === ''
            && self::hasPhotovoltaikZeroTaxLine($items, $voucher)
        ) {
            $photovoltaikHint = DocumentLocale::factoryText(
                $documentLocale,
                CompanyExtendedSettings::photovoltaikHint(),
                'Umsatzsteuersatz 0 % nach § 12 Abs. 3 UStG für die Lieferung und Installation der Photovoltaikanlage.',
                'crm.documents.clause.photovoltaic_12_3.text'
            );
        }

        $depositBlock = null;
        $depositCfg = DocumentPresentationSettings::depositConfig();
        if (
            ($depositCfg['mode'] ?? DocumentPresentationSettings::DEPOSIT_NONE) !== DocumentPresentationSettings::DEPOSIT_NONE
            && in_array($kind, [
                VoucherDocumentKind::OFFER,
                VoucherDocumentKind::WORK_ORDER,
                VoucherDocumentKind::ORDER_CONFIRMATION,
            ], true)
        ) {
            $depositBlock = self::formatDepositBlock($depositCfg, $voucher, $documentLocale);
        }

        return [
            'voucher' => $voucher,
            'documentLocale' => $documentLocale,
            'kind' => $kind,
            'kindLabel' => $kindLabel,
            'items' => $items,
            'chain' => $chain,
            'finalSummary' => $finalSummary,
            'books' => $books,
            'forEmail' => $forEmail,
            'forPdf' => $forPdf,
            'showChain' => $showChain,
            'customerFacing' => $customerFacing,
            'pageTitle' => $pageTitle,
            'companyBlock' => self::companyBlock($documentLocale),
            'customerBlock' => self::customerBlock($voucher, $contact, $documentLocale),
            'legalNotice' => $legalNotice,
            'footerNotice' => $footerNotice,
            'primaryBank' => $primaryBank,
            'paymentBlock' => $paymentBlock,
            'documentStatusLabel' => $customerFacing
                ? ''
                : VoucherDocumentStatus::label((string) ($voucher['document_status'] ?? '')),
            'legalClauseBlocks' => self::localizeLegalClauses(
                VoucherDocumentLegalClause::blocksForKeys(
                    VoucherDocumentLegalClause::sanitizeSelection($voucher['document_legal_clauses'] ?? [])
                ),
                $documentLocale
            ),
            'paymentTermsText' => self::paymentTermsText($voucher, $documentLocale),
            'logoUrl' => self::documentLogoSrc($forEmail, $forPdf),
            'logoAlt' => self::documentLogoAlt(),
            'logoShapeClass' => AppearanceSettings::logoShapeClass(),
            'mandatoryLines' => self::mandatoryLines($documentLocale),
            'totalsBreakdown' => $totalsBreakdown,
            'giftRedemptions' => $giftRedemptions,
            'introTextResolved' => $introText,
            'footerTextResolved' => $footerText,
            'validUntil' => $validUntil,
            'internalNotes' => $customerFacing ? '' : trim((string) ($voucher['notes'] ?? '')),
            'kleinunternehmerHint' => $kleinunternehmerHint,
            'photovoltaikHint' => $photovoltaikHint,
            'depositBlock' => $depositBlock,
            'provenanceBlock' => self::provenanceBlock($voucher, $kind, $customerFacing, $documentLocale),
            'signatureBlock' => self::signatureBlock($voucher, $kind, $customerFacing),
            'tseBlock' => self::tseBlock($voucherId),
        ];
    }

    /**
     * Unterschriftsblock für manuelle Auftragsbestätigung (Ort, Datum, Auftraggeber/-nehmer).
     *
     * @param array<string, mixed> $voucher
     * @return array{
     *   place: string,
     *   date_label: string,
     *   client_name: string,
     *   contractor_name: string
     * }|null
     */
    /**
     * TSE-Prüfblock (QR + Pflichtangaben) für Barzahlungen.
     *
     * @return array<string, mixed>|null
     */
    public static function tseBlock(int $voucherId): ?array
    {
        if ($voucherId < 1 || !class_exists('TseTransactionRepository') || !class_exists('TseSignService')) {
            return null;
        }
        $tx = TseTransactionRepository::latestFinishedForVoucher($voucherId);
        if ($tx === null) {
            return null;
        }

        return TseSignService::printBlock($tx);
    }

    public static function signatureBlock(array $voucher, string $kind, bool $customerFacing): ?array
    {
        if (VoucherDocumentKind::sanitize($kind) !== VoucherDocumentKind::ORDER_CONFIRMATION) {
            return null;
        }
        // Mail-Annahme: kein handschriftlicher Unterschriftsblock nötig.
        if (self::parseAcceptanceMeta($voucher) !== null) {
            return null;
        }

        $company = CompanySettings::config();
        $place = trim((string) ($company['city'] ?? ''));
        $dateRaw = trim((string) ($voucher['voucher_date'] ?? ''));
        $dateLabel = $dateRaw !== ''
            ? DateDisplay::formatDateDeLabel($dateRaw)
            : DateDisplay::formatDateDe(date('Y-m-d'));

        $client = trim((string) ($voucher['supplier_name'] ?? ''));
        if ($client === '') {
            $contactId = (int) ($voucher['contact_id'] ?? 0);
            if ($contactId > 0) {
                $contact = ContactRepository::findById($contactId);
                if ($contact !== null) {
                    $client = trim($contact->companyName);
                    if ($client === '') {
                        $client = trim($contact->displayName);
                    }
                }
            }
        }

        $contractor = trim((string) (CompanyExtendedSettings::config()['legal_name'] ?? ''));
        if ($contractor === '') {
            $contractor = CompanySettings::displayName();
        }

        return [
            'place' => $place,
            'date_label' => $dateLabel,
            'client_name' => $client,
            'contractor_name' => $contractor,
        ];
    }

    /**
     * Herkunft / Annahme — Kunden-PDF und intern.
     *
     * @param array<string, mixed> $voucher
     * @return array{lines: list<string>, link_url: string, link_label: string}|null
     */
    public static function provenanceBlock(array $voucher, string $kind, bool $customerFacing, string $locale = 'de'): ?array
    {
        $locale = DocumentLocale::normalize($locale) ?? DocumentLocale::DEFAULT;
        $kind = VoucherDocumentKind::sanitize($kind);
        $lines = [];
        $linkUrl = '';
        $linkLabel = '';

        $createdAt = trim((string) ($voucher['created_at'] ?? ''));
        $createdById = (int) ($voucher['created_by'] ?? 0);
        $createdByName = '';
        if ($createdById > 0) {
            $user = UserRepository::findById($createdById);
            if ($user !== null) {
                $createdByName = trim($user->displayName);
                if ($createdByName === '') {
                    $createdByName = trim($user->username);
                }
            }
        }
        $createdAtLabel = $createdAt !== ''
            ? DateDisplay::formatDateTimeDe($createdAt, DateDisplay::DEFAULT_TIMEZONE)
            : '';

        $acceptance = self::parseAcceptanceMeta($voucher);
        if ($acceptance !== null) {
            $when = (string) ($acceptance['at_label'] ?? '');
            $how = (string) ($acceptance['channel_label'] ?? 'E-Mail');
            if ($how === 'E-Mail') {
                $how = DocumentLocale::text($locale, 'crm.documents.provenance.mail', 'E-Mail');
            } elseif ($how === 'manuelle Erfassung') {
                $how = DocumentLocale::text($locale, 'crm.documents.provenance.manual', 'manuelle Erfassung');
            }
            $who = (string) ($acceptance['by_label'] ?? '');
            $line = DocumentLocale::text($locale, 'crm.documents.provenance.accepted', 'Angebot angenommen');
            if ($when !== '') {
                $line .= DocumentLocale::tf($locale, 'crm.documents.provenance.accepted_on', ['when' => $when], ' am ' . $when);
            }
            if ($how !== '') {
                $line .= DocumentLocale::tf($locale, 'crm.documents.provenance.accepted_via', ['how' => $how], ' per ' . $how);
            }
            if ($who !== '') {
                $line .= DocumentLocale::tf($locale, 'crm.documents.provenance.accepted_by', ['who' => $who], ' von ' . $who);
            }
            $lines[] = $line . '.';
            $linkUrl = (string) ($acceptance['link_url'] ?? '');
            $linkLabel = (string) ($acceptance['link_label'] ?? 'Zur E-Mail');
        } elseif (in_array($kind, [
            VoucherDocumentKind::ORDER_CONFIRMATION,
            VoucherDocumentKind::WORK_ORDER,
            VoucherDocumentKind::OFFER,
        ], true)) {
            $line = match ($kind) {
                VoucherDocumentKind::ORDER_CONFIRMATION => DocumentLocale::text($locale, 'crm.documents.provenance.confirmation_created', 'Auftragsbestätigung manuell erstellt'),
                VoucherDocumentKind::WORK_ORDER => DocumentLocale::text($locale, 'crm.documents.provenance.order_created', 'Auftrag erstellt'),
                default => DocumentLocale::text($locale, 'crm.documents.provenance.offer_created', 'Angebot erstellt'),
            };
            if ($createdAtLabel !== '') {
                $line .= DocumentLocale::tf($locale, 'crm.documents.provenance.created_on', ['when' => $createdAtLabel], ' am ' . $createdAtLabel);
            }
            if ($createdByName !== '') {
                $line .= DocumentLocale::tf($locale, 'crm.documents.provenance.created_by', ['who' => $createdByName], ' von ' . $createdByName);
            }
            $lines[] = $line . '.';
        }

        $parentId = (int) ($voucher['parent_voucher_id'] ?? 0);
        if ($kind === VoucherDocumentKind::ORDER_CONFIRMATION && $parentId > 0 && $linkUrl === '') {
            $linkUrl = '/app?page=buchhaltung-beleg-form&action=edit&id=' . $parentId;
            $linkLabel = 'Zum Angebot';
        }

        // Kunden-PDF: Annahme-Vermerk ja; interne CRM-Links nur wenn nicht kundenorientiert
        // bzw. Link zur Annahme-Mail wenn öffentlich/erreichbar — Mail-Log bleibt intern.
        if ($customerFacing && $acceptance !== null && ($acceptance['channel'] ?? '') === 'mail') {
            // Link zur Mail nur intern; Kunde sieht Text ohne CRM-URL
            $linkUrl = '';
            $linkLabel = '';
        } elseif ($customerFacing && str_starts_with($linkUrl, '/app')) {
            $linkUrl = '';
            $linkLabel = '';
        }

        if ($lines === []) {
            return null;
        }

        return [
            'lines' => $lines,
            'link_url' => $linkUrl,
            'link_label' => $linkLabel,
        ];
    }

    /**
     * @param array<string, mixed> $voucher
     * @return array<string, mixed>|null
     */
    public static function parseAcceptanceMeta(array $voucher): ?array
    {
        $raw = $voucher['document_acceptance'] ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (!is_array($raw) || $raw === []) {
            return null;
        }
        $channel = strtolower(trim((string) ($raw['channel'] ?? 'mail')));
        $at = trim((string) ($raw['at'] ?? ''));
        $by = trim((string) ($raw['by_name'] ?? $raw['by_email'] ?? ''));
        $mailId = (int) ($raw['mail_log_id'] ?? 0);

        return [
            'channel' => $channel,
            'channel_label' => $channel === 'mail' ? 'E-Mail' : ($channel === 'manual' ? 'manuelle Erfassung' : $channel),
            'at_label' => $at !== '' ? DateDisplay::formatDateTimeDe($at, DateDisplay::DEFAULT_TIMEZONE) : '',
            'by_label' => $by,
            'link_url' => $mailId > 0 ? '/app?page=post&mail_id=' . $mailId : '',
            'link_label' => $mailId > 0 ? 'Zur Annahme-E-Mail' : '',
        ];
    }

    /**
     * @param array<string, mixed> $voucher
     */
    public static function offerValidUntil(array $voucher, string $kind = ''): string
    {
        if ($kind === '') {
            $kind = (string) ($voucher['document_kind'] ?? '');
        }
        if (VoucherDocumentKind::sanitize($kind) !== VoucherDocumentKind::OFFER) {
            return '';
        }
        $raw = trim((string) ($voucher['delivery_date'] ?? ''));
        if ($raw === '') {
            $base = trim((string) ($voucher['voucher_date'] ?? ''));
            if ($base !== '') {
                return DocumentPresentationSettings::defaultOfferValidUntilDate($base);
            }

            return '';
        }

        return $raw;
    }

    public static function applyDocumentPlaceholders(string $text, string $validUntilYmd): string
    {
        if ($text === '') {
            return '';
        }
        $formatted = $validUntilYmd !== ''
            ? DateDisplay::formatDateDeLabel($validUntilYmd)
            : '—';

        $text = str_replace('{valid_until}', $formatted, $text);
        // Alte Angebote: festes Datum hinter „gültig bis …“ an aktuelles Feld anpassen
        if ($formatted !== '—') {
            $replaced = preg_replace(
                '/(gültig\s+bis(?:\s+zum)?\s*)(\d{1,2}\.\d{1,2}\.\d{2,4})/iu',
                '${1}' . $formatted,
                $text,
                1
            );
            if (is_string($replaced)) {
                $text = $replaced;
            }
        }

        return $text;
    }

    /**
     * Transparente Summen: Netto + USt je Satz = Brutto.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $voucher
     * @return array{
     *   net: float,
     *   tax: float,
     *   gross: float,
     *   by_rate: list<array{rate: int, net: float, tax: float, gross: float}>
     * }
     */
    public static function totalsBreakdown(array $items, array $voucher): array
    {
        $reverseCharge = VoucherReverseCharge::sanitizeType((string) ($voucher['reverse_charge_type'] ?? '')) !== '';
        /** @var array<int, array{rate: int, net: float, tax: float, gross: float}> $byRate */
        $byRate = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (trim((string) ($item['title'] ?? '')) === '') {
                continue;
            }
            $gross = VoucherRepository::parseMoney($item['gross_amount'] ?? 0);
            if ($gross == 0.0) {
                continue;
            }
            $rate = VoucherTaxKeys::sanitizeTaxRate((int) ($item['tax_rate'] ?? 19));
            $amounts = VoucherTaxKeys::calcLineAmounts(abs($gross), $rate, $reverseCharge);
            $sign = $gross < 0 ? -1.0 : 1.0;
            if (!isset($byRate[$rate])) {
                $byRate[$rate] = ['rate' => $rate, 'net' => 0.0, 'tax' => 0.0, 'gross' => 0.0];
            }
            $byRate[$rate]['net'] = round($byRate[$rate]['net'] + $sign * (float) $amounts['net_amount'], 2);
            $byRate[$rate]['tax'] = round($byRate[$rate]['tax'] + $sign * (float) $amounts['tax_amount'], 2);
            $byRate[$rate]['gross'] = round($byRate[$rate]['gross'] + $sign * (float) $amounts['gross_amount'], 2);
        }

        ksort($byRate);
        $rows = array_values($byRate);
        $net = 0.0;
        $tax = 0.0;
        $gross = 0.0;
        foreach ($rows as $row) {
            $net += $row['net'];
            $tax += $row['tax'];
            $gross += $row['gross'];
        }

        if ($rows === []) {
            $headerGross = VoucherRepository::parseMoney($voucher['gross_amount'] ?? 0);
            $headerNet = VoucherRepository::parseMoney($voucher['net_amount'] ?? 0);
            $headerTax = VoucherRepository::parseMoney($voucher['tax_amount'] ?? 0);
            $headerRate = VoucherTaxKeys::sanitizeTaxRate((int) ($voucher['tax_rate'] ?? 19));
            if ($headerGross != 0.0 || $headerNet != 0.0) {
                $rows[] = [
                    'rate' => $headerRate,
                    'net' => $headerNet,
                    'tax' => $headerTax,
                    'gross' => $headerGross,
                ];
                $net = $headerNet;
                $tax = $headerTax;
                $gross = $headerGross;
            }
        }

        return [
            'net' => round($net, 2),
            'tax' => round($tax, 2),
            'gross' => round($gross, 2),
            'by_rate' => $rows,
        ];
    }

    /**
     * PV-Hinweis nur bei echten 0-%-Ausgangszeilen, nicht bei Reverse Charge.
     *
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed> $voucher
     */
    public static function hasPhotovoltaikZeroTaxLine(array $items, array $voucher): bool
    {
        if (VoucherReverseCharge::sanitizeType((string) ($voucher['reverse_charge_type'] ?? '')) !== '') {
            return false;
        }

        $breakdown = self::totalsBreakdown($items, $voucher);
        foreach ($breakdown['by_rate'] as $row) {
            if ((int) ($row['rate'] ?? -1) === 0 && abs((float) ($row['gross'] ?? 0)) > 0.009) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{mode: string, percent: float, fixed_amount: float, label: string, text: string} $cfg
     * @param array<string, mixed> $voucher
     * @return array{label: string, amount_label: string, text: string}|null
     */
    public static function formatDepositBlock(array $cfg, array $voucher, string $locale = 'de'): ?array
    {
        $locale = DocumentLocale::normalize($locale) ?? DocumentLocale::DEFAULT;
        $computed = DocumentPresentationSettings::depositAmountForVoucher($voucher);
        if ($computed === null) {
            return null;
        }

        $mode = (string) ($computed['mode'] ?? DocumentPresentationSettings::DEPOSIT_NONE);
        $amount = (float) ($computed['amount'] ?? 0);
        $hint = self::localizeDepositHint((string) ($computed['hint'] ?? ''), $locale);
        $amountLabel = '';

        if ($mode === DocumentPresentationSettings::DEPOSIT_PERCENT) {
            $pct = (float) (DocumentPresentationSettings::depositConfig()['percent'] ?? 0);
            $amountLabel = number_format($pct, $pct == floor($pct) ? 0 : 2, ',', '.') . ' %'
                . ($amount > 0 ? ' (= ' . number_format($amount, 2, ',', '.') . ' €)' : '');
        } elseif ($mode === DocumentPresentationSettings::DEPOSIT_FIXED) {
            $amountLabel = number_format($amount, 2, ',', '.') . ' €';
        } elseif ($mode === DocumentPresentationSettings::DEPOSIT_MATERIAL) {
            $amountLabel = $amount > 0
                ? DocumentLocale::tf(
                    $locale,
                    'crm.documents.deposit_material_amount',
                    ['amount' => number_format($amount, 2, ',', '.')],
                    number_format($amount, 2, ',', '.') . ' € (Material / EK)'
                )
                : ($hint !== '' ? $hint : DocumentLocale::text($locale, 'crm.documents.deposit_material_unknown', 'Materialkosten nicht berechenbar'));
            if ($amount > 0 && $hint !== '' && (str_contains($hint, 'ohne Einkaufspreis') || str_contains($hint, 'without purchase price'))) {
                $amountLabel .= ' — ' . DocumentLocale::tf($locale, 'crm.documents.deposit_hint', ['hint' => $hint], 'Hinweis: ' . $hint);
            }
        }

        $label = (string) ($computed['label'] ?? 'Anzahlung');
        $label = DocumentLocale::factoryText($locale, $label, 'Anzahlung / Abschlag', 'crm.documents.deposit_label');
        $label = DocumentLocale::factoryText($locale, $label, 'Anzahlung', 'crm.documents.deposit_fallback');
        $text = DocumentLocale::factoryText(
            $locale,
            (string) ($cfg['text'] ?? ''),
            'Nach Auftragsbestätigung ist eine Anzahlung fällig. Der Restbetrag wird nach Leistungserbringung berechnet.',
            'crm.documents.deposit_text'
        );

        return [
            'label' => $label,
            'amount_label' => $amountLabel,
            'text' => $text,
        ];
    }

    /**
     * @param array<string, mixed> $voucher
     */
    public static function paymentTermsText(array $voucher, string $locale = 'de'): string
    {
        $tiers = PaymentTermsService::sanitizeTiers($voucher['payment_term_tiers'] ?? []);
        if ($tiers === []) {
            return '';
        }
        $voucherDate = (string) ($voucher['voucher_date'] ?? '');
        $dueDate = (string) ($voucher['payment_due_date'] ?? '');
        if ($dueDate === '' && $voucherDate !== '') {
            $dueDate = PaymentTermsService::dueDateFromTiers($voucherDate, $tiers);
        }

        return PaymentTermsService::composeText($tiers, $voucherDate, $dueDate, $locale);
    }

    /**
     * @return array{name: string, lines: list<string>}
     */
    public static function companyBlock(string $locale = 'de'): array
    {
        $locale = DocumentLocale::normalize($locale) ?? DocumentLocale::DEFAULT;
        $basic = CompanySettings::config();
        $extended = CompanyExtendedSettings::config();
        $name = trim((string) ($extended['legal_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($basic['name'] ?? ''));
        }
        if ($name === '') {
            $name = 'DG CRM';
        }

        $lines = [];
        $street = trim((string) ($basic['street'] ?? ''));
        $postal = trim((string) ($basic['postal'] ?? ''));
        $city = trim((string) ($basic['city'] ?? ''));
        if ($street !== '') {
            $lines[] = $street;
        }
        if ($postal !== '' || $city !== '') {
            $lines[] = trim($postal . ' ' . $city);
        }
        if (trim((string) ($basic['phone'] ?? '')) !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.tel', 'Tel.') . ' ' . trim((string) $basic['phone']);
        }
        if (trim((string) ($basic['email'] ?? '')) !== '') {
            $lines[] = trim((string) $basic['email']);
        }
        $vat = trim((string) ($extended['tax_numbers']['ust'] ?? $basic['vat_id'] ?? ''));
        if ($vat !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.vat_id', 'USt-IdNr.') . ' ' . $vat;
        }
        $est = trim((string) ($extended['tax_numbers']['est'] ?? $basic['tax_number'] ?? ''));
        if ($est !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.tax_number', 'Steuernummer') . ' ' . $est;
        }
        $wId = trim((string) ($extended['tax_numbers']['wirtschafts_id'] ?? ''));
        if ($wId !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.business_id', 'Wirtschafts-ID') . ' ' . $wId;
        }
        $tradeCourt = trim((string) ($extended['trade_register']['court'] ?? ''));
        $tradeNumber = trim((string) ($extended['trade_register']['number'] ?? ''));
        if ($tradeCourt !== '' || $tradeNumber !== '') {
            $lines[] = trim($tradeCourt . ' ' . $tradeNumber);
        }
        $owner = self::primaryOwnerName($extended);

        return ['name' => $name, 'lines' => $lines, 'owner' => $owner];
    }

    /**
     * Pflichtangaben für Rechnungsfuß (§ 14 UStG ergänzend).
     *
     * @return list<string>
     */
    public static function mandatoryLines(string $locale = 'de'): array
    {
        $locale = DocumentLocale::normalize($locale) ?? DocumentLocale::DEFAULT;
        $extended = CompanyExtendedSettings::config();
        $basic = CompanySettings::config();
        $lines = [];

        $owner = self::primaryOwnerName($extended);
        if ($owner !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.management', 'Geschäftsführung / Inhaber:') . ' ' . $owner;
        }

        $est = trim((string) ($extended['tax_numbers']['est'] ?? $basic['tax_number'] ?? ''));
        if ($est !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.tax_number_colon', 'Steuernummer:') . ' ' . $est;
        }

        $ust = trim((string) ($extended['tax_numbers']['ust'] ?? $basic['vat_id'] ?? ''));
        if ($ust !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.vat_id_colon', 'USt-IdNr.:') . ' ' . $ust;
        }

        $court = trim((string) ($extended['trade_register']['court'] ?? ''));
        $number = trim((string) ($extended['trade_register']['number'] ?? ''));
        if ($court !== '' || $number !== '') {
            $lines[] = DocumentLocale::text($locale, 'crm.documents.trade_register', 'Handelsregister:') . ' ' . trim($court . ' ' . $number);
        }

        return $lines;
    }

    /**
     * @param array<string, mixed> $extended
     */
    private static function primaryOwnerName(array $extended): string
    {
        $owners = is_array($extended['owners'] ?? null) ? $extended['owners'] : [];
        foreach ($owners as $owner) {
            if (!is_array($owner)) {
                continue;
            }
            $name = trim((string) ($owner['name'] ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    /**
     * @param array<string, mixed> $voucher
     */
    public static function customerBlock(array $voucher, ?Contact $contact, string $locale = 'de'): array
    {
        $locale = DocumentLocale::normalize($locale) ?? DocumentLocale::DEFAULT;
        $name = trim((string) ($voucher['supplier_name'] ?? ''));
        if ($name === '' && $contact !== null) {
            $name = trim($contact->companyName);
            if ($name === '') {
                $name = trim($contact->displayName);
            }
        }

        $lines = [];
        if ($contact !== null) {
            if ($contact->address1Street !== '') {
                $lines[] = $contact->address1Street;
            }
            $cityLine = trim($contact->address1Postal . ' ' . $contact->address1City);
            if ($cityLine !== '') {
                $lines[] = $cityLine;
            }
            if ($contact->vatId !== '') {
                $lines[] = DocumentLocale::text($locale, 'crm.documents.vat_id', 'USt-IdNr.') . ' ' . $contact->vatId;
            }
        }

        return ['name' => $name, 'lines' => $lines];
    }

  /**
     * @return array{holder: string, iban: string, bank: string, bic: string}|null
     */
    public static function primaryBankAccount(): ?array
    {
        $accounts = CompanyExtendedSettings::config()['bank_accounts'] ?? [];
        if (!is_array($accounts)) {
            return null;
        }

        $withIban = [];
        foreach ($accounts as $row) {
            if (!is_array($row)) {
                continue;
            }
            $iban = strtoupper(str_replace(' ', '', trim((string) ($row['iban'] ?? ''))));
            if ($iban === '' || !EpcQrCode::isValidIban($iban)) {
                continue;
            }
            $withIban[] = $row;
        }
        if ($withIban === []) {
            return null;
        }

        $chosen = null;
        foreach ($withIban as $row) {
            if (!empty($row['is_primary'])) {
                $chosen = $row;
                break;
            }
        }
        if ($chosen === null) {
            // Erstes gültiges Giro, sonst erste gültige IBAN.
            foreach ($withIban as $row) {
                if (($row['type'] ?? '') === 'giro') {
                    $chosen = $row;
                    break;
                }
            }
            $chosen = $chosen ?? $withIban[0];
        }

        return [
            'holder' => trim((string) ($chosen['account_holder'] ?? $chosen['holder'] ?? '')),
            'iban' => strtoupper(str_replace(' ', '', trim((string) ($chosen['iban'] ?? '')))),
            'bank' => trim((string) ($chosen['bank_name'] ?? '')),
            'bic' => trim((string) ($chosen['bic'] ?? '')),
        ];
    }

    /**
     * Zahlungsbetrag wie auf dem Beleg: Restbetrag der Schlussrechnung, sonst Zahlbetrag.
     *
     * @param array<string, mixed> $voucher
     * @param array{gross?: float|int|string} $totals
     * @param array<string, mixed>|null $finalSummary
     * @param list<array<string, mixed>> $giftRedemptions
     */
    public static function payableAmount(
        array $voucher,
        array $totals,
        ?array $finalSummary,
        array $giftRedemptions
    ): float {
        if (is_array($finalSummary) && ($finalSummary['partials'] ?? []) !== []) {
            return round(max(0.0, (float) ($finalSummary['remaining'] ?? 0)), 2);
        }

        $gross = VoucherRepository::parseMoney($totals['gross'] ?? ($voucher['gross_amount'] ?? 0));
        $discount = VoucherRepository::parseMoney($voucher['discount_amount'] ?? 0);
        $gift = VoucherRepository::parseMoney($voucher['gift_redeemed_amount'] ?? 0);
        if ($gift <= 0.0 && $giftRedemptions !== []) {
            foreach ($giftRedemptions as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $gift += VoucherRepository::parseMoney($row['amount_gross'] ?? 0);
            }
            $gift = round($gift, 2);
        }

        return round(max(0.0, $gross - $discount - $gift), 2);
    }

    /**
     * Zahlungsblock nur für buchbare Ausgangsrechnung mit gültiger IBAN und Betrag.
     *
     * @param array<string, mixed> $voucher
     * @param array{gross?: float|int|string} $totals
     * @param array<string, mixed>|null $finalSummary
     * @param list<array<string, mixed>> $giftRedemptions
     * @param array{holder?: string, iban?: string, bank?: string, bic?: string}|null $bank
     * @return array{
     *   holder: string,
     *   iban: string,
     *   bank: string,
     *   bic: string,
     *   amount: float,
     *   amount_display: string,
     *   purpose: string,
     *   qr_payload: string,
     *   qr_svg: string,
     *   qr_png: string,
     *   qr_src: string,
     *   qr_cid: string
     * }|null
     */
    public static function invoicePaymentBlock(
        array $voucher,
        bool $books,
        array $totals,
        ?array $finalSummary,
        array $giftRedemptions,
        bool $forEmail,
        bool $forPdf,
        ?array $bank = null
    ): ?array {
        $voucherType = VoucherRepository::normalizeVoucherType((string) ($voucher['voucher_type'] ?? 'income'));
        if (!$books || $voucherType !== 'income') {
            return null;
        }

        $bank = $bank ?? self::primaryBankAccount();
        if ($bank === null) {
            return null;
        }

        $iban = strtoupper(str_replace(' ', '', trim((string) ($bank['iban'] ?? ''))));
        if ($iban === '' || !EpcQrCode::isValidIban($iban)) {
            return null;
        }

        $amount = self::payableAmount($voucher, $totals, $finalSummary, $giftRedemptions);
        if ($amount <= 0.0) {
            return null;
        }

        $holder = trim((string) ($bank['holder'] ?? ''));
        if ($holder === '') {
            $holder = CompanySettings::displayName();
        }
        $bic = strtoupper(str_replace(' ', '', trim((string) ($bank['bic'] ?? ''))));
        $purpose = trim((string) ($voucher['invoice_number'] ?? ''));

        $transfer = [
            'recipient_name' => $holder,
            'recipient_iban' => $iban,
            'recipient_bic' => $bic,
            'amount' => $amount,
            'currency' => 'EUR',
            'purpose' => $purpose,
        ];
        $payload = '';
        $svg = '';
        $png = '';
        $src = '';
        if (EpcQrCode::isPayable($transfer)) {
            $payload = EpcQrCode::payload($transfer);
            $svg = QrCodeSvg::render($payload, 3, 2, 'GiroCode');
            $png = self::giroQrPng($payload);
            if ($forEmail) {
                $src = $png !== ''
                    ? 'cid:' . self::GIRO_CID
                    : ($svg !== '' ? 'data:image/svg+xml;base64,' . base64_encode($svg) : '');
            } elseif ($forPdf) {
                $src = $svg !== '' ? 'data:image/svg+xml;base64,' . base64_encode($svg) : '';
            }
        }

        return [
            'holder' => $holder,
            'iban' => $iban,
            'bank' => trim((string) ($bank['bank'] ?? '')),
            'bic' => $bic,
            'amount' => $amount,
            'amount_display' => number_format($amount, 2, ',', '.') . ' €',
            'purpose' => $purpose,
            'qr_payload' => $payload,
            'qr_svg' => $svg,
            'qr_png' => $png,
            'qr_src' => $src,
            'qr_cid' => self::GIRO_CID,
        ];
    }

    /**
     * PNG desselben GiroCodes für Mailprogramme, die SVG nicht anzeigen.
     */
    public static function giroQrPng(string $payload): string
    {
        $payload = trim($payload);
        if ($payload === '' || !extension_loaded('gd') || !function_exists('imagepng')) {
            return '';
        }
        $file = DG_ROOT . '/vendor/phpqrcode/phpqrcode.php';
        if (!is_readable($file)) {
            return '';
        }
        require_once $file;
        if (!class_exists('QRcode')) {
            return '';
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dgqr');
        if (!is_string($tmp) || $tmp === '') {
            return '';
        }
        try {
            $level = defined('QR_ECLEVEL_M') ? QR_ECLEVEL_M : 1;
            QRcode::png($payload, $tmp, $level, 4, 2);
            $png = (string) file_get_contents($tmp);
        } catch (Throwable) {
            $png = '';
        } finally {
            @unlink($tmp);
        }

        return str_starts_with($png, "\x89PNG") ? $png : '';
    }

    /**
     * Eingebetteter GiroCode für die Belegmail.
     *
     * @param array<string, mixed> $voucher
     * @return list<array{filename: string, content: string, mime: string, disposition: string, cid: string}>
     */
    public static function emailGiroAttachments(array $voucher): array
    {
        $context = self::buildContext($voucher, [
            'show_chain' => false,
            'for_email' => true,
            'customer_facing' => true,
        ]);
        $block = $context['paymentBlock'] ?? null;
        if (!is_array($block)) {
            return [];
        }
        $png = (string) ($block['qr_png'] ?? '');
        $src = (string) ($block['qr_src'] ?? '');
        if ($png === '' || $src !== 'cid:' . self::GIRO_CID) {
            return [];
        }

        return [[
            'filename' => 'girocode.png',
            'content' => $png,
            'mime' => 'image/png',
            'disposition' => 'inline',
            'cid' => self::GIRO_CID,
        ]];
    }

    public static function legalNotice(string $kind, bool $books): string
    {
        $kind = VoucherDocumentKind::sanitize($kind);

        if (!$books) {
            return match ($kind) {
                VoucherDocumentKind::OFFER => 'Unverbindliches Angebot — ohne Buchungs- und Umsatzsteuerwirkung.',
                VoucherDocumentKind::WORK_ORDER => 'Auftrag — ohne Buchungs- und Umsatzsteuerwirkung (noch keine Rechnung).',
                VoucherDocumentKind::ORDER_CONFIRMATION => 'Auftragsbestätigung — noch keine Rechnung, keine Umsatzsteuer.',
                VoucherDocumentKind::DELIVERY_NOTE => 'Lieferschein — kein Rechnungs- oder Buchungsbeleg.',
                default => 'Unverbindlich — keine Buchung / keine UStVA-Meldung.',
            };
        }

        return match ($kind) {
            VoucherDocumentKind::PARTIAL_INVOICE => 'Abschlagsrechnung — Teilbetrag des Auftrags.',
            VoucherDocumentKind::FINAL_INVOICE => 'Schlussrechnung — Positionen wie Auftrag, abzüglich bereits geleisteter Anzahlungen.',
            VoucherDocumentKind::INVOICE => 'Rechnung — Zahlbar ohne Abzug gemäß vereinbarten Zahlungsbedingungen.',
            default => '',
        };
    }

    public static function footerNotice(string $kind, bool $books): string
    {
        if (!$books) {
            return 'Dieses Dokument dient der Information und stellt keine Rechnung dar.';
        }

        $kind = VoucherDocumentKind::sanitize($kind);
        if (in_array($kind, [VoucherDocumentKind::INVOICE, VoucherDocumentKind::PARTIAL_INVOICE, VoucherDocumentKind::FINAL_INVOICE], true)) {
            return 'Es gilt das vereinbarte Zahlungsziel. Bei Zahlung innerhalb der Skontofrist gewähren wir den vereinbarten Skontoabzug.';
        }

        return '';
    }

    public static function attachmentFilename(array $voucher): string
    {
        $locale = DocumentLocale::ofVoucher($voucher);
        $kindLabel = DocumentLocale::kindLabel(
            $locale,
            (string) ($voucher['document_kind'] ?? ''),
            (string) ($voucher['voucher_type'] ?? '')
        );
        if ($kindLabel === '') {
            $kindLabel = DocumentLocale::text($locale, 'crm.documents.kind.document', 'Beleg');
        }
        $number = trim((string) ($voucher['invoice_number'] ?? ''));
        $base = $kindLabel . ($number !== '' ? '_' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $number) : '');

        return $base . '.pdf';
    }

    private static function localizeFactoryIntro(string $text, string $kind, string $locale): string
    {
        $kind = VoucherDocumentKind::sanitize($kind);
        $factory = VoucherDocumentKind::defaultPositionIntroText($kind !== '' ? $kind : VoucherDocumentKind::INVOICE);
        $keyKind = $kind !== '' ? $kind : VoucherDocumentKind::INVOICE;

        return DocumentLocale::factoryText($locale, $text, $factory, 'crm.documents.intro.' . $keyKind);
    }

    private static function localizeFactoryFooter(string $text, string $kind, string $locale): string
    {
        $kind = VoucherDocumentKind::sanitize($kind);
        $factory = VoucherDocumentKind::defaultPositionFooterText($kind);
        if ($factory === '') {
            return $text;
        }

        return DocumentLocale::factoryText($locale, $text, $factory, 'crm.documents.footer.' . $kind);
    }

    /**
     * @param list<array{key: string, label: string, text: string}> $blocks
     * @return list<array{key: string, label: string, text: string}>
     */
    private static function localizeLegalClauses(array $blocks, string $locale): array
    {
        $catalog = VoucherDocumentLegalClause::catalog();
        foreach ($blocks as $i => $block) {
            $key = (string) ($block['key'] ?? '');
            if ($key === '' || !isset($catalog[$key])) {
                continue;
            }
            $blocks[$i]['label'] = DocumentLocale::factoryText(
                $locale,
                (string) ($block['label'] ?? ''),
                (string) ($catalog[$key]['label'] ?? ''),
                'crm.documents.clause.' . $key . '.label'
            );
            $blocks[$i]['text'] = DocumentLocale::factoryText(
                $locale,
                (string) ($block['text'] ?? ''),
                (string) ($catalog[$key]['text'] ?? ''),
                'crm.documents.clause.' . $key . '.text'
            );
        }

        return $blocks;
    }

    private static function localizeDepositHint(string $hint, string $locale): string
    {
        if ($hint === '') {
            return '';
        }
        if (preg_match('/^(.+) % vom Auftrag$/u', $hint, $m) === 1) {
            return DocumentLocale::tf($locale, 'crm.documents.deposit_of_order', ['percent' => $m[1]], $hint);
        }
        if ($hint === 'fester Betrag') {
            return DocumentLocale::text($locale, 'crm.documents.deposit_fixed', $hint);
        }
        if ($hint === 'Materialkosten nicht berechenbar (keine EK-Preise)') {
            return DocumentLocale::text($locale, 'crm.documents.deposit_material_unknown_full', $hint);
        }
        if ($hint === 'Anzahlung 0 €') {
            return DocumentLocale::text($locale, 'crm.documents.deposit_zero', $hint);
        }
        if (str_starts_with($hint, 'Material / EK')) {
            $localized = DocumentLocale::text($locale, 'crm.documents.deposit_material', 'Material / EK');
            $rest = substr($hint, strlen('Material / EK'));
            if (preg_match('/^ — (\d+) Position\(en\) ohne Einkaufspreis$/u', $rest, $m) === 1) {
                $rest = ' — ' . DocumentLocale::tf(
                    $locale,
                    'crm.documents.deposit_material_missing',
                    ['count' => $m[1]],
                    $m[1] . ' Position(en) ohne Einkaufspreis'
                );
            }

            return $localized . $rest;
        }

        return $hint;
    }

    /**
     * Beleglogo: Bildschirm relativ, Mail absolut wie der Mailkopf, PDF als lokale Datei.
     * Ohne Instanzlogo leer — dann bleibt nur der Firmenname.
     */
    public static function documentLogoSrc(bool $forEmail, bool $forPdf): string
    {
        $local = AppearanceSettings::logoAbsolutePath();
        if ($local === null) {
            return '';
        }

        if ($forPdf) {
            return $local;
        }

        $url = AppearanceSettings::instanceLogoUrl();
        if ($url === '') {
            return '';
        }

        if ($forEmail) {
            return EmailLayoutSettings::absoluteUrl($url);
        }

        return $url;
    }

    /**
     * Alternativtext nur, wenn ein Instanzlogo wirklich geladen wird.
     */
    public static function documentLogoAlt(): string
    {
        if (AppearanceSettings::logoAbsolutePath() === null) {
            return '';
        }

        return AppearanceSettings::logoAlt();
    }
}
