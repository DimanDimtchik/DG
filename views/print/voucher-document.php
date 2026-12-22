<?php
/** @var array<string, mixed> $voucher */
/** @var string $kind */
/** @var string $kindLabel */
/** @var list<array<string, mixed>> $items */
/** @var array{documents: list<array<string, mixed>>} $chain */
/** @var array<string, mixed>|null $finalSummary */
/** @var bool $books */
/** @var bool $forEmail */
/** @var bool $forPdf */
/** @var bool $showChain */
/** @var bool $customerFacing */
/** @var array{name: string, lines: list<string>} $companyBlock */
/** @var array{name: string, lines: list<string>} $customerBlock */
/** @var string $legalNotice */
/** @var string $footerNotice */
/** @var array{holder: string, iban: string, bank: string, bic: string}|null $primaryBank */
/** @var array{holder: string, iban: string, bank: string, bic: string, amount_display?: string, purpose?: string, qr_svg?: string, qr_src?: string}|null $paymentBlock */
/** @var string $documentStatusLabel */
/** @var array{net: float, tax: float, gross: float, by_rate: list<array{rate: int, net: float, tax: float, gross: float}>}|null $totalsBreakdown */
/** @var string $introTextResolved */
/** @var string $footerTextResolved */
/** @var string $validUntil */
/** @var string $internalNotes */
$customer = trim((string) ($voucher['supplier_name'] ?? ''));
$number = trim((string) ($voucher['invoice_number'] ?? ''));
$date = (string) ($voucher['voucher_date'] ?? '');
$delivery = (string) ($voucher['delivery_date'] ?? '');
$description = trim((string) ($voucher['description'] ?? ''));
$customerFacing = !empty($customerFacing);
$forPdf = !empty($forPdf);
$introText = trim((string) ($introTextResolved ?? ($voucher['document_intro_text'] ?? '')));
$footerText = trim((string) ($footerTextResolved ?? ($voucher['document_footer_text'] ?? '')));
$notes = trim((string) ($internalNotes ?? ''));
/** @var list<array{key: string, label: string, text: string}> $legalClauseBlocks */
$legalClauseBlocks = is_array($legalClauseBlocks ?? null) ? $legalClauseBlocks : [];
$company = $companyBlock ?? ['name' => '', 'lines' => [], 'owner' => ''];
$customerBox = $customerBlock ?? ['name' => $customer, 'lines' => []];
$logoUrl = (string) ($logoUrl ?? '');
$logoAlt = (string) ($logoAlt ?? '');
$logoShapeClass = (string) ($logoShapeClass ?? 'wide');
/** @var list<string> $mandatoryLines */
$mandatoryLines = is_array($mandatoryLines ?? null) ? $mandatoryLines : [];
$totals = is_array($totalsBreakdown ?? null) ? $totalsBreakdown : [
    'net' => 0.0,
    'tax' => 0.0,
    'gross' => VoucherRepository::parseMoney($voucher['gross_amount'] ?? 0),
    'by_rate' => [],
];
$isOffer = ($kind ?? '') === VoucherDocumentKind::OFFER;
$validUntilRaw = trim((string) ($validUntil ?? ''));
$companyName = trim((string) ($company['name'] ?? ''));
$companyLines = is_array($company['lines'] ?? null) ? $company['lines'] : [];
// Absenderzeile im Fenster: nur postalische Kurzform (Name · Straße · PLZ Ort)
$senderParts = [];
if ($companyName !== '') {
    $senderParts[] = $companyName;
}
foreach (array_slice($companyLines, 0, 2) as $line) {
    $line = trim((string) $line);
    if ($line !== '') {
        $senderParts[] = $line;
    }
}
$senderLine = implode(' · ', $senderParts);
$customerName = trim((string) ($customerBox['name'] ?? $customer));
$customerLines = is_array($customerBox['lines'] ?? null) ? $customerBox['lines'] : [];
$documentLocale = DocumentLocale::normalize((string) ($documentLocale ?? ($voucher['document_locale'] ?? ''))) ?? DocumentLocale::DEFAULT;
$docText = static function (string $key, string $german) use ($documentLocale): string {
    return DocumentLocale::text($documentLocale, $key, $german);
};
$printDateLabel = in_array((string) ($kind ?? ''), [
    VoucherDocumentKind::INVOICE,
    VoucherDocumentKind::PARTIAL_INVOICE,
    VoucherDocumentKind::FINAL_INVOICE,
], true) || (string) ($voucher['voucher_type'] ?? '') === 'credit'
    ? $docText('crm.documents.invoice_date', 'Rechnungsdatum')
    : $docText('crm.documents.date', 'Datum');
$docFill = static function (string $key, array $vars, string $german) use ($documentLocale): string {
    return DocumentLocale::tf($documentLocale, $key, $vars, $german);
};
$keepDocLine = static function (string $line) use ($docText): string {
    return View::keepAfter($line, [
        $docText('crm.documents.vat_id_colon', 'USt-IdNr.:') . ' ',
        $docText('crm.documents.vat_id', 'USt-IdNr.') . ' ',
        'USt-IdNr.: ',
        'USt-IdNr. ',
        $docText('crm.documents.tax_number_colon', 'Steuernummer:') . ' ',
        $docText('crm.documents.tax_number', 'Steuernummer') . ' ',
        'Steuernummer: ',
        'Steuernummer ',
        $docText('crm.documents.business_id', 'Wirtschafts-ID') . ' ',
        'Wirtschafts-ID: ',
        'Wirtschafts-ID ',
        $docText('crm.documents.management', 'Geschäftsführung / Inhaber:') . ' ',
        'Geschäftsführung / Inhaber: ',
        $docText('crm.documents.trade_register', 'Handelsregister:') . ' ',
        'Handelsregister: ',
    ]);
};
?>
<?php if (empty($forEmail) && empty($forPdf)) : ?>
  <?php
    $printIdParts = [trim((string) $kindLabel)];
    if ($number !== '') {
        $printIdParts[] = $number;
    }
    if ($date !== '') {
        $printIdParts[] = $printDateLabel . ' ' . View::formatDateDeLabel($date);
    }
    if ($delivery !== '' && !$isOffer) {
        $printIdParts[] = $docText('crm.documents.delivery_date', 'Lieferdatum') . ' ' . View::formatDateDeLabel($delivery);
    }
  ?>
  <div class="vd-print-id"><?= View::escape(implode(' · ', $printIdParts)) ?><span class="vd-print-id__page"></span></div>
  <div class="vd-fold-marks" aria-hidden="true"></div>
<?php endif; ?>

<div class="vd-head"<?= !empty($forEmail) ? ' style="display:table;width:100%;margin-bottom:12px;"' : '' ?>>
  <div class="vd-head__brand"<?= !empty($forEmail) ? ' style="display:table-cell;vertical-align:top;text-align:right;"' : '' ?>>
    <?php if ($logoUrl !== '') : ?>
      <div class="vd-logo vd-logo--<?= View::escape($logoShapeClass) ?>"<?= !empty($forEmail) ? ' style="margin:0 0 8px;text-align:right;"' : '' ?>>
        <img src="<?= View::escape($logoUrl) ?>" alt="<?= View::escape($logoAlt) ?>" class="vd-logo__img"<?= !empty($forEmail) ? ' style="display:inline-block;max-height:64px;max-width:220px;width:auto;height:auto;border:0;"' : '' ?>>
      </div>
    <?php endif; ?>
    <?php if ($companyName !== '') : ?>
      <div class="vd-head__company"><?= View::keep($companyName) ?></div>
    <?php endif; ?>
  </div>
</div>

<?php /* DIN-Fensterumschlag: Empfänger (Käufer) links im Fenster, Absenderzeile darüber */ ?>
<div class="vd-address-row"<?= !empty($forEmail) ? ' style="display:table;width:100%;margin:12px 0 16px;"' : '' ?>>
  <div class="vd-window"<?= !empty($forEmail) ? ' style="display:table-cell;vertical-align:top;width:55%;"' : '' ?>>
    <?php if ($senderLine !== '') : ?>
      <div class="vd-absender"<?= !empty($forEmail) ? ' style="font-size:10px;color:#5c6678;margin-bottom:6px;text-decoration:underline;"' : '' ?>>
        <?= View::keep($senderLine) ?>
      </div>
    <?php endif; ?>
    <div class="vd-empfaenger">
      <?php if ($customerName !== '') : ?>
        <strong><?= View::keep($customerName) ?></strong><br>
      <?php endif; ?>
      <?php foreach ($customerLines as $line) : ?>
        <?= $keepDocLine((string) $line) ?><br>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="vd-head__side"<?= !empty($forEmail) ? ' style="display:table-cell;vertical-align:top;width:45%;text-align:right;font-size:12px;color:#5c6678;"' : '' ?>>
    <?php foreach (array_slice($companyLines, 2) as $line) : ?>
      <?= $keepDocLine((string) $line) ?><br>
    <?php endforeach; ?>
  </div>
</div>

<p class="vd-doc-title"<?= !empty($forEmail) ? ' style="font-size:20px;font-weight:700;margin:0 0 8px;"' : '' ?>><?= View::escape($kindLabel) ?></p>
<p class="vd-doc-meta"<?= !empty($forEmail) ? ' style="color:#5c6678;font-size:12px;margin:0 0 16px;"' : '' ?>>
  <?php if ($number !== '') : ?><?= View::escape($docText('crm.documents.nr', 'Nr.')) ?> <?= View::keep($number) ?> · <?php endif; ?>
  <?php if ($date !== '') : ?><?= View::escape($printDateLabel ?? $docText('crm.documents.date', 'Datum')) ?> <?= View::keep(View::formatDateDeLabel($date)) ?><?php endif; ?>
  <?php if ($isOffer && $validUntilRaw !== '') : ?>
    · <?= View::escape($docText('crm.documents.valid_until', 'gültig bis')) ?> <?= View::keep(View::formatDateDeLabel($validUntilRaw)) ?>
  <?php elseif ($delivery !== '' && $delivery !== $date && !$isOffer) : ?>
    · <?= View::escape($docText('crm.documents.delivery_date', 'Lieferdatum')) ?> <?= View::keep(View::formatDateDeLabel($delivery)) ?>
  <?php endif; ?>
  <?php if (!$customerFacing && (string) ($documentStatusLabel ?? '') !== '') : ?>
    · Status <?= View::escape((string) $documentStatusLabel) ?>
  <?php endif; ?>
</p>

<?php if ($description !== '') : ?>
  <p><strong><?= View::escape($docText('crm.documents.subject', 'Betreff:')) ?></strong> <?= View::escape($description) ?></p>
<?php endif; ?>

<?php if (!$customerFacing && ($legalNotice ?? '') !== '') : ?>
  <div class="vd-notice no-print<?= !$books ? ' vd-notice--warn' : '' ?>"<?= !empty($forEmail) ? ' style="background:#f4f6f9;padding:8px 12px;margin:12px 0;font-size:12px;"' : '' ?>>
    <?= View::escape((string) $legalNotice) ?>
    <span class="vd-notice__hint"> (nur intern, nicht druckbar)</span>
  </div>
<?php endif; ?>

<?php if (!empty($showChain) && ($chain['documents'] ?? []) !== []) : ?>
  <div class="vd-chain no-print">
    <h2>Belegkette (intern)</h2>
    <table>
      <thead>
        <tr>
          <th>Dokument</th>
          <th>Status</th>
          <th>Nr.</th>
          <th>Datum</th>
          <th class="num">Betrag</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($chain['documents'] as $doc) : ?>
          <tr<?= !empty($doc['is_current']) ? ' style="font-weight:700;"' : '' ?>>
            <td><?= View::escape((string) ($doc['document_label'] ?? '')) ?><?= !empty($doc['is_current']) ? ' (dieses Dokument)' : '' ?></td>
            <td><?= View::escape((string) ($doc['document_status_label'] ?? '—')) ?></td>
            <td><?= View::keep((string) ($doc['invoice_number'] ?? '')) ?></td>
            <td><?= View::keep(View::formatDateDeLabel((string) ($doc['voucher_date'] ?? ''))) ?></td>
            <td class="num"><?= View::keep(trim((string) ($doc['gross_display'] ?? '')) . ' €') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php if ($introText !== '') : ?>
  <div class="vd-intro"<?= !empty($forEmail) ? ' style="margin:12px 0;font-size:14px;"' : '' ?>>
    <?= nl2br(View::escape($introText)) ?>
  </div>
<?php endif; ?>

<?php
$mailOn = !empty($forEmail);
$mailPosTableAttr = $mailOn
    ? ' cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;width:100%;border:1px solid #dfe3ea;margin:8px 0 12px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#1c2330;"'
    : '';
$mailThStyle = $mailOn
    ? ' style="padding:8px 10px;background-color:#f4f6f9;border-bottom:1px solid #dfe3ea;font-family:Arial,Helvetica,sans-serif;font-size:12px;font-weight:600;color:#5c6678;text-align:left;vertical-align:bottom;"'
    : '';
$mailThNumStyle = $mailOn
    ? ' style="padding:8px 10px;background-color:#f4f6f9;border-bottom:1px solid #dfe3ea;font-family:Arial,Helvetica,sans-serif;font-size:12px;font-weight:600;color:#5c6678;text-align:right;white-space:nowrap;vertical-align:bottom;"'
    : '';
$mailTdBase = 'padding:8px 10px;border-bottom:1px solid #dfe3ea;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#1c2330;text-align:left;vertical-align:top;';
$mailTdStyle = $mailOn ? ' style="' . $mailTdBase . '"' : '';
$mailTdNumStyle = $mailOn
    ? ' style="padding:8px 10px;border-bottom:1px solid #dfe3ea;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#1c2330;text-align:right;white-space:nowrap;vertical-align:top;"'
    : '';
$mailTotalsAttr = $mailOn
    ? ' cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;width:100%;margin:0 0 12px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#1c2330;"'
    : '';
$mailSumTdStyle = $mailOn
    ? ' style="padding:8px 10px;border-top:2px solid #b8942f;border-bottom:none;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#1c2330;text-align:left;vertical-align:top;"'
    : '';
$mailSumTdNumStyle = $mailOn
    ? ' style="padding:8px 10px;border-top:2px solid #b8942f;border-bottom:none;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#1c2330;text-align:right;white-space:nowrap;vertical-align:top;"'
    : '';
?>
<h2<?= $mailOn ? ' style="font-size:16px;font-weight:700;margin:16px 0 8px;color:#1c2330;font-family:Arial,Helvetica,sans-serif;"' : '' ?>><?= View::escape($docText('crm.documents.positions', 'Positionen')) ?></h2>
<?php if ($items === []) : ?>
  <p><?= View::escape($docText('crm.documents.no_positions', 'Keine Positionen erfasst.')) ?></p>
<?php else : ?>
  <table class="vd-positions"<?= $mailPosTableAttr ?>>
    <thead>
      <tr>
        <th<?= $mailThStyle ?>><?= View::escape($docText('crm.documents.col.description', 'Bezeichnung')) ?></th>
        <th class="num"<?= $mailThNumStyle ?>><?= View::escape($docText('crm.documents.col.quantity', 'Menge')) ?></th>
        <th class="num"<?= $mailThNumStyle ?>><?= View::escape($docText('crm.documents.col.unit_price', 'Einzelpreis')) ?></th>
        <th class="num"<?= $mailThNumStyle ?>><?= View::escape($docText('crm.documents.col.vat', 'USt %')) ?></th>
        <th class="num"<?= $mailThNumStyle ?>><?= View::escape($docText('crm.documents.col.gross', 'Brutto')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $item) : ?>
        <?php
          $title = trim((string) ($item['title'] ?? ''));
          if ($title === '') {
              continue;
          }
          $titleStyle = '';
          if ($mailOn) {
              $titleStyle = ' style="' . $mailTdBase
                  . (!empty($item['is_gift_sale']) ? 'font-size:12px;line-height:1.35;' : '')
                  . '"';
          } elseif (!empty($item['is_gift_sale'])) {
              $titleStyle = ' style="font-size:12px;line-height:1.35;"';
          }
        ?>
        <tr data-vd-gross="<?= View::escape(number_format(VoucherRepository::parseMoney($item['gross_amount'] ?? 0), 2, '.', '')) ?>">
          <td<?= $titleStyle ?>><?= nl2br(View::escape($title)) ?></td>
          <td class="num"<?= $mailTdNumStyle ?>><?= View::escape((string) ($item['quantity'] ?? '1')) ?> <?= View::escape((string) ($item['unit'] ?? '')) ?></td>
          <td class="num"<?= $mailTdNumStyle ?>><?= View::keep($fmt($item['unit_price_gross'] ?? 0) . ' €') ?></td>
          <td class="num"<?= $mailTdNumStyle ?>><?= (int) ($item['tax_rate'] ?? 19) ?> %</td>
          <td class="num"<?= $mailTdNumStyle ?>><?= View::keep($fmt($item['gross_amount'] ?? 0) . ' €') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

<table class="vd-totals"<?= $mailTotalsAttr ?>>
  <tbody>
    <tr>
      <td<?= $mailTdStyle ?>><?= View::escape($docText('crm.documents.subtotal_net', 'Zwischensumme (netto)')) ?></td>
      <td class="num"<?= $mailTdNumStyle ?>><?= View::keep($fmt($totals['net'] ?? 0) . ' €') ?></td>
    </tr>
    <?php foreach (($totals['by_rate'] ?? []) as $taxRow) : ?>
      <?php
        $rate = (int) ($taxRow['rate'] ?? 0);
        $taxAmt = VoucherRepository::parseMoney($taxRow['tax'] ?? 0);
        $label = $rate === 0
          ? $docText('crm.documents.vat_zero', 'Umsatzsteuer 0 %')
          : $docFill('crm.documents.vat_plus', ['rate' => (string) $rate], 'zzgl. ' . $rate . ' % USt.');
      ?>
      <tr>
        <td<?= $mailTdStyle ?>><?= View::escape($label) ?></td>
        <td class="num"<?= $mailTdNumStyle ?>><?= $taxAmt == 0.0 && $rate === 0 ? '—' : View::keep($fmt($taxAmt) . ' €') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (($totals['by_rate'] ?? []) === [] && VoucherRepository::parseMoney($totals['tax'] ?? 0) > 0) : ?>
      <tr>
        <td<?= $mailTdStyle ?>><?= View::escape($docText('crm.documents.vat_plus_generic', 'zzgl. Umsatzsteuer')) ?></td>
        <td class="num"<?= $mailTdNumStyle ?>><?= View::keep($fmt($totals['tax'] ?? 0) . ' €') ?></td>
      </tr>
    <?php endif; ?>
    <tr class="total">
      <td<?= $mailSumTdStyle ?>><?= View::escape($docText('crm.documents.total', 'Gesamtbetrag')) ?></td>
      <td class="num"<?= $mailSumTdNumStyle ?>><?= View::keep($fmt($totals['gross'] ?? 0) . ' €') ?></td>
    </tr>
    <?php
      $discountAmountPrint = VoucherRepository::parseMoney($voucher['discount_amount'] ?? 0);
      $giftRedemptionRows = is_array($giftRedemptions ?? null) ? $giftRedemptions : [];
      $giftRedeemedPrint = VoucherRepository::parseMoney($voucher['gift_redeemed_amount'] ?? 0);
      if ($giftRedeemedPrint <= 0.0 && $giftRedemptionRows !== []) {
          foreach ($giftRedemptionRows as $gPrintRow) {
              $giftRedeemedPrint += VoucherRepository::parseMoney($gPrintRow['amount_gross'] ?? 0);
          }
          $giftRedeemedPrint = round($giftRedeemedPrint, 2);
      }
    ?>
    <?php if ($discountAmountPrint > 0.0) : ?>
      <tr>
        <td<?= $mailTdStyle ?>><?= View::escape($docText('crm.documents.discount', 'Abzgl. Rabatt / Skonto')) ?></td>
        <td class="num"<?= $mailTdNumStyle ?>>− <?= View::keep($fmt($discountAmountPrint) . ' €') ?></td>
      </tr>
    <?php endif; ?>
    <?php foreach ($giftRedemptionRows as $gPrintRow) : ?>
      <?php
        $gAmt = VoucherRepository::parseMoney($gPrintRow['amount_gross'] ?? 0);
        if ($gAmt <= 0.0) {
            continue;
        }
        $gCode = trim((string) ($gPrintRow['code'] ?? ''));
        $gTitle = trim((string) ($gPrintRow['title'] ?? ''));
        $gLabel = $gCode !== '' ? $gCode : $docText('crm.documents.voucher', 'Gutschein');
        if ($gTitle !== '') {
            $gLabel .= ' — ' . $gTitle;
        }
      ?>
      <tr>
        <td<?= $mailTdStyle ?>><?= View::escape($docFill('crm.documents.voucher_deduct_named', ['label' => $gLabel], 'Abzgl. Gutschein ' . $gLabel)) ?></td>
        <td class="num"<?= $mailTdNumStyle ?>>− <?= View::keep($fmt($gAmt) . ' €') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if ($giftRedeemedPrint > 0.0 && $giftRedemptionRows === []) : ?>
      <tr>
        <td<?= $mailTdStyle ?>><?= View::escape($docText('crm.documents.voucher_deduct', 'Abzgl. Gutschein')) ?></td>
        <td class="num"<?= $mailTdNumStyle ?>>− <?= View::keep($fmt($giftRedeemedPrint) . ' €') ?></td>
      </tr>
    <?php endif; ?>
    <?php
      $amountDuePrint = round(
          max(0.0, VoucherRepository::parseMoney($totals['gross'] ?? 0) - $discountAmountPrint - $giftRedeemedPrint),
          2
      );
      $showGiftDue = ($discountAmountPrint > 0.0 || $giftRedeemedPrint > 0.0)
          && !(is_array($finalSummary) && ($finalSummary['partials'] ?? []) !== []);
    ?>
    <?php if ($showGiftDue) : ?>
      <tr class="total">
        <td<?= $mailSumTdStyle ?>><strong><?= View::escape($docText('crm.documents.amount_due', 'Zahlbetrag')) ?></strong></td>
        <td class="num"<?= $mailSumTdNumStyle ?>><strong><?= View::keep($fmt($amountDuePrint) . ' €') ?></strong></td>
      </tr>
    <?php endif; ?>
    <?php if (is_array($finalSummary) && ($finalSummary['partials'] ?? []) !== []) : ?>
      <?php foreach ($finalSummary['partials'] as $partial) : ?>
        <tr>
          <td<?= $mailTdStyle ?>>
            <?= View::escape($docText('crm.documents.deposit_deduct', 'Abzgl. Anzahlung')) ?>
            <?= View::keep((string) (($partial['invoice_number'] ?? '') !== '' ? $partial['invoice_number'] : ('#' . (int) ($partial['id'] ?? 0)))) ?>
            <?php if (($partial['voucher_date'] ?? '') !== '') : ?>
              (<?= View::keep(View::formatDateDeLabel((string) $partial['voucher_date'])) ?>)
            <?php endif; ?>
          </td>
          <td class="num"<?= $mailTdNumStyle ?>>− <?= View::keep(trim((string) ($partial['gross_display'] ?? '')) . ' €') ?></td>
        </tr>
      <?php endforeach; ?>
      <tr class="total">
        <td<?= $mailSumTdStyle ?>><strong><?= View::escape($docText('crm.documents.remaining', 'Restbetrag')) ?></strong></td>
        <td class="num"<?= $mailSumTdNumStyle ?>><strong><?= View::keep(trim((string) ($finalSummary['remaining_display'] ?? '0,00')) . ' €') ?></strong></td>
      </tr>
    <?php endif; ?>
  </tbody>
</table>

<?php if (is_array($depositBlock ?? null) && ($depositBlock['label'] ?? '') !== '') : ?>
  <div class="vd-deposit"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:12px;padding:8px 12px;background:#fafbfc;border:1px solid #e5e8ee;"' : '' ?>>
    <strong><?= View::escape((string) $depositBlock['label']) ?></strong>
    <?php if (($depositBlock['amount_label'] ?? '') !== '') : ?>
      — <?= View::escape((string) $depositBlock['amount_label']) ?>
    <?php endif; ?>
    <?php if (($depositBlock['text'] ?? '') !== '') : ?>
      <div style="margin-top:2mm;"><?= nl2br(View::escape((string) $depositBlock['text'])) ?></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (trim((string) ($kleinunternehmerHint ?? '')) !== '') : ?>
  <div class="vd-kleinunternehmer"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:12px;padding:8px 12px;background:#f8f9fb;border-left:3px solid #b8942f;"' : '' ?>>
    <?= nl2br(View::escape(trim((string) $kleinunternehmerHint))) ?>
  </div>
<?php endif; ?>

<?php if (trim((string) ($photovoltaikHint ?? '')) !== '') : ?>
  <div class="vd-kleinunternehmer"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:12px;padding:8px 12px;background:#f8f9fb;border-left:3px solid #b8942f;"' : '' ?>>
    <?= nl2br(View::escape(trim((string) $photovoltaikHint))) ?>
  </div>
<?php endif; ?>

<?php
$paymentBlock = is_array($paymentBlock ?? null) ? $paymentBlock : null;
$showPayment = $paymentBlock !== null || ($books && is_array($primaryBank ?? null));
$pay = $paymentBlock ?? (is_array($primaryBank ?? null) ? $primaryBank : []);
$qrSrc = trim((string) ($paymentBlock['qr_src'] ?? ''));
$qrSvg = (string) ($paymentBlock['qr_svg'] ?? '');
$mailBankTable = !empty($forEmail)
    ? ' style="margin-top:8px;border-collapse:collapse;"'
    : '';
$mailBankTd = !empty($forEmail)
    ? ' style="border:none;padding:0;vertical-align:top;"'
    : '';
$mailBankQrTd = !empty($forEmail)
    ? ' style="border:none;padding:0 0 0 12px;vertical-align:top;"'
    : '';
?>
<?php if ($showPayment) : ?>
  <div class="vd-bank"<?= !empty($forEmail) ? ' style="margin-top:16px;font-size:12px;"' : '' ?>>
    <strong><?= View::escape($docText('crm.documents.payment_info', 'Zahlungsinformationen')) ?></strong>
    <table class="vd-bank__layout"<?= $mailBankTable ?>>
      <tr>
        <td<?= $mailBankTd ?>>
          <?php if (($pay['holder'] ?? '') !== '') : ?>
            <?= View::escape($docText('crm.documents.account_holder', 'Kontoinhaber')) ?>:
            <?= View::keep((string) $pay['holder']) ?><br>
          <?php endif; ?>
          IBAN <?= View::keep((string) ($primaryBank['iban'] ?? ($pay['iban'] ?? ''))) ?><br>
          <?php if (($pay['bank'] ?? '') !== '') : ?>
            <?= View::escape((string) $pay['bank']) ?><br>
          <?php endif; ?>
          <?php if (($pay['bic'] ?? '') !== '') : ?>
            BIC <?= View::keep((string) $pay['bic']) ?><br>
          <?php endif; ?>
          <?php if ($paymentBlock !== null && ($paymentBlock['amount_display'] ?? '') !== '') : ?>
            <?= View::escape($docText('crm.documents.payment_amount', 'Betrag')) ?>:
            <?= View::keep((string) $paymentBlock['amount_display']) ?><br>
          <?php endif; ?>
          <?php if ($paymentBlock !== null && ($paymentBlock['purpose'] ?? '') !== '') : ?>
            <?= View::escape($docText('crm.documents.payment_reference', 'Verwendungszweck')) ?>:
            <?= View::keep((string) $paymentBlock['purpose']) ?>
          <?php endif; ?>
        </td>
        <?php if ($qrSrc !== '' || $qrSvg !== '') : ?>
          <td class="vd-bank__qr"<?= $mailBankQrTd ?>>
            <?php if ($qrSrc !== '') : ?>
              <?php $qrPx = !empty($forPdf) ? 90 : 120; ?>
              <img src="<?= View::escape($qrSrc) ?>" width="<?= (int) $qrPx ?>" height="<?= (int) $qrPx ?>" alt="GiroCode"<?= !empty($forEmail) ? ' style="display:block;width:120px;height:120px;"' : '' ?>>
            <?php else : ?>
              <?= $qrSvg ?>
            <?php endif; ?>
            <div class="vd-bank__hint"<?= !empty($forEmail) ? ' style="margin-top:4px;font-size:11px;color:#5c6678;"' : '' ?>>
              <?= View::escape($docText('crm.documents.girocode_hint', 'GiroCode — in der Banking-App scannen.')) ?>
            </div>
          </td>
        <?php endif; ?>
      </tr>
    </table>
  </div>
<?php endif; ?>

<?php if ($footerText !== '') : ?>
  <div class="vd-document-footer"<?= !empty($forEmail) ? ' style="margin-top:16px;font-size:12px;"' : ' style="margin-top:6mm;"' ?>>
    <?= nl2br(View::escape($footerText)) ?>
  </div>
<?php endif; ?>

<?php
$paymentTermsText = trim((string) ($paymentTermsText ?? ''));
?>
<?php if ($paymentTermsText !== '') : ?>
  <div class="vd-payment-terms"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:12px;"' : (!empty($forPdf) ? ' style="margin-top:3mm;font-size:9pt;"' : ' style="margin-top:4mm;font-size:12px;"') ?>>
    <?= nl2br(View::escape($paymentTermsText)) ?>
  </div>
<?php endif; ?>

<?php if ($legalClauseBlocks !== []) : ?>
  <div class="vd-legal-clauses"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:12px;"' : ' style="margin-top:4mm;"' ?>>
    <?php foreach ($legalClauseBlocks as $clause) : ?>
      <p class="vd-legal-clause" style="margin:0 0 3mm;padding:2mm 3mm;background:#f8f9fb;border-left:3px solid #b8942f;">
        <strong><?= View::escape((string) ($clause['label'] ?? '')) ?>:</strong>
        <?= View::escape((string) ($clause['text'] ?? '')) ?>
      </p>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (!$customerFacing && $notes !== '') : ?>
  <p class="no-print"><strong>Interne Notizen:</strong><br><?= nl2br(View::escape($notes)) ?></p>
<?php endif; ?>

<?php if (!$customerFacing && ($footerNotice ?? '') !== '') : ?>
  <div class="vd-footer no-print"<?= !empty($forEmail) ? ' style="margin-top:16px;font-size:11px;color:#5c6678;"' : '' ?>>
    <?= View::escape((string) $footerNotice) ?>
  </div>
<?php endif; ?>

<?php if ($mandatoryLines !== []) : ?>
  <div class="vd-mandatory"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:10px;color:#5c6678;"' : '' ?>>
    <?php foreach ($mandatoryLines as $line) : ?>
      <div><?= $keepDocLine((string) $line) ?></div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (is_array($provenanceBlock ?? null) && ($provenanceBlock['lines'] ?? []) !== []) : ?>
  <div class="vd-provenance"<?= !empty($forEmail) ? ' style="margin-top:12px;font-size:10px;color:#5c6678;"' : '' ?>>
    <?php foreach ($provenanceBlock['lines'] as $pline) : ?>
      <div><?= View::escape((string) $pline) ?></div>
    <?php endforeach; ?>
    <?php if (($provenanceBlock['link_url'] ?? '') !== '' && ($provenanceBlock['link_label'] ?? '') !== '') : ?>
      <div><a href="<?= View::escape((string) $provenanceBlock['link_url']) ?>"><?= View::escape((string) $provenanceBlock['link_label']) ?></a></div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php
$tseBlock = is_array($tseBlock ?? null) ? $tseBlock : null;
?>
<?php if ($tseBlock !== null && ($tseBlock['qr_svg'] ?? '') !== '') : ?>
  <div class="vd-tse"<?= !empty($forEmail) ? ' style="margin-top:16px;padding:8px 12px;border:1px solid #dfe3ea;font-size:11px;"' : '' ?>>
    <div class="vd-tse__title"><?= View::escape($docText('crm.documents.tse_title', 'TSE-Absicherung (KassenSichV)')) ?></div>
    <div class="vd-tse__row"<?= !empty($forEmail) ? ' style="display:table;width:100%;"' : '' ?>>
      <div class="vd-tse__qr"<?= !empty($forEmail) ? ' style="display:table-cell;width:90px;vertical-align:top;"' : '' ?>>
        <?= $tseBlock['qr_svg'] ?>
      </div>
      <div class="vd-tse__meta"<?= !empty($forEmail) ? ' style="display:table-cell;vertical-align:top;padding-left:12px;"' : '' ?>>
        <?php if (($tseBlock['client_serial'] ?? '') !== '') : ?>
          <div><?= View::escape($docText('crm.documents.tse_register', 'Kasse:')) ?> <?= View::escape((string) $tseBlock['client_serial']) ?></div>
        <?php endif; ?>
        <?php if (($tseBlock['signature_counter'] ?? '') !== '') : ?>
          <div><?= View::escape($docText('crm.documents.tse_counter', 'Signaturzähler:')) ?> <?= View::escape((string) $tseBlock['signature_counter']) ?></div>
        <?php endif; ?>
        <?php if (($tseBlock['tx_number'] ?? '') !== '') : ?>
          <div><?= View::escape($docText('crm.documents.tse_tx', 'Transaktion:')) ?> <?= View::escape((string) $tseBlock['tx_number']) ?></div>
        <?php endif; ?>
        <?php if (($tseBlock['time_label'] ?? '') !== '') : ?>
          <div><?= View::escape($docText('crm.documents.tse_time', 'Zeit:')) ?> <?= View::escape((string) $tseBlock['time_label']) ?></div>
        <?php endif; ?>
        <?php if (($tseBlock['algorithm'] ?? '') !== '') : ?>
          <div><?= View::escape($docText('crm.documents.tse_algorithm', 'Algorithmus:')) ?> <?= View::escape((string) $tseBlock['algorithm']) ?></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if (is_array($signatureBlock ?? null)) : ?>
  <?php
    $sigPlace = trim((string) ($signatureBlock['place'] ?? ''));
    $sigDate = trim((string) ($signatureBlock['date_label'] ?? ''));
    $sigPlaceDate = $docFill(
        'crm.documents.place_date',
        [
            'place' => $sigPlace !== '' ? $sigPlace : $docText('crm.documents.place_fallback', 'Ort'),
            'date' => $sigDate !== '' ? $sigDate : $docText('crm.documents.date_blank', '…………'),
        ],
        ($sigPlace !== '' ? $sigPlace : 'Ort') . ', den ' . ($sigDate !== '' ? $sigDate : '…………')
    );
    $sigClient = trim((string) ($signatureBlock['client_name'] ?? ''));
    $sigContractor = trim((string) ($signatureBlock['contractor_name'] ?? ''));
  ?>
  <div class="vd-signatures"<?= !empty($forEmail) ? ' style="margin-top:24px;font-size:12px;"' : '' ?>>
    <p class="vd-signatures__place"><?= View::escape($sigPlaceDate) ?></p>
    <div class="vd-signatures__cols"<?= !empty($forEmail) ? ' style="display:table;width:100%;margin-top:16px;"' : '' ?>>
      <div class="vd-signatures__col"<?= !empty($forEmail) ? ' style="display:table-cell;width:48%;vertical-align:top;padding-right:4%;"' : '' ?>>
        <strong><?= View::escape($docText('crm.documents.client', 'Auftraggeber')) ?></strong>
        <?php if ($sigClient !== '') : ?>
          <div class="vd-signatures__name"><?= View::escape($sigClient) ?></div>
        <?php endif; ?>
        <div class="vd-signatures__line"></div>
        <div class="vd-signatures__caption"><?= View::escape($docText('crm.documents.signature', 'Unterschrift')) ?></div>
      </div>
      <div class="vd-signatures__col"<?= !empty($forEmail) ? ' style="display:table-cell;width:48%;vertical-align:top;"' : '' ?>>
        <strong><?= View::escape($docText('crm.documents.contractor', 'Auftragnehmer')) ?></strong>
        <?php if ($sigContractor !== '') : ?>
          <div class="vd-signatures__name"><?= View::escape($sigContractor) ?></div>
        <?php endif; ?>
        <div class="vd-signatures__line"></div>
        <div class="vd-signatures__caption"><?= View::escape($docText('crm.documents.signature', 'Unterschrift')) ?></div>
      </div>
    </div>
  </div>
<?php endif; ?>
