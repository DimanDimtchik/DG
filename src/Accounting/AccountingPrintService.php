<?php
declare(strict_types=1);

/** Druckoptimierte HTML-Auswertungen (Browser → PDF speichern). */
final class AccountingPrintService
{
    /**
     * @param array<string, mixed> $data
     * @param array{for_email?: bool, for_pdf?: bool, hide_print_button?: bool, document_styles?: bool, html_lang?: string} $wrapOptions
     */
    public static function render(string $template, array $data, string $title, array $wrapOptions = []): string
    {
        $body = self::renderBody($template, $data);

        $company = CompanySettings::displayName();
        if ($company === '') {
            $company = 'DG CRM';
        }

        return self::wrapDocument($title, $company, $body, $wrapOptions);
    }

    /**
     * Nur Template-Inhalt ohne äußeres HTML-Dokument.
     *
     * @param array<string, mixed> $data
     */
    public static function renderBody(string $template, array $data): string
    {
        ob_start();
        $fmt = static fn (mixed $v): string => number_format(VoucherRepository::parseMoney($v), 2, ',', '.');
        extract($data, EXTR_SKIP);
        include __DIR__ . '/../../views/print/' . $template . '.php';

        return (string) ob_get_clean();
    }

    public static function send(string $filename, string $html): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        echo $html;
    }

    /**
     * @param array{for_email?: bool, for_pdf?: bool, hide_print_button?: bool, document_styles?: bool, html_lang?: string} $options
     */
    private static function wrapDocument(string $title, string $company, string $body, array $options = []): string
    {
        $htmlLang = DocumentLocale::normalize(isset($options['html_lang']) ? (string) $options['html_lang'] : null) ?? 'de';
        $escapedTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escapedCompany = '<span translate="no">' . htmlspecialchars($company, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        $date = '<span translate="no">' . htmlspecialchars(date('d.m.Y H:i'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span>';
        $forEmail = !empty($options['for_email']);
        $forPdf = !empty($options['for_pdf']);
        $translateGuard = ($forEmail || $forPdf || !empty($options['hide_print_button']))
            ? ''
            : '<script src="' . htmlspecialchars(Asset::url('/assets/js/ui-translate-guard.js'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" defer></script>';
        $showPrintButton = !$forEmail && !$forPdf && empty($options['hide_print_button']);
        $documentStyles = !empty($options['document_styles']);

        $extraCss = '';
        if ($documentStyles) {
            $extraCss = '
  body.vd-document { background: #d8dce4; }
  .vd-a4 {
    width: 210mm;
    min-height: 297mm;
    margin: 8mm auto;
    padding: 14mm;
    background-color: #fff;
    background-image: repeating-linear-gradient(
      to bottom,
      transparent 0,
      transparent calc(297mm - 1px),
      #c5cad3 calc(297mm - 1px),
      #c5cad3 297mm
    );
    background-size: 100% 297mm;
    background-position: 0 0;
    box-shadow: 0 2px 10px rgba(28, 35, 48, 0.18);
    box-sizing: border-box;
    position: relative;
  }
  .vd-a4__page-mark {
    position: absolute;
    right: 14mm;
    font-size: 8pt;
    color: #8a93a3;
    pointer-events: none;
  }
  /* DIN-Faltmarken (Fensterumschlag / DL): nur 1. Seite, Positionen ab Blattoberkante */
  .vd-fold-marks {
    position: absolute;
    left: 0;
    top: 0;
    width: 10mm;
    height: 297mm;
    overflow: hidden;
    pointer-events: none;
    z-index: 6;
  }
  .vd-fold-marks::before,
  .vd-fold-marks::after {
    content: "";
    position: absolute;
    left: 0;
    width: 7mm;
    height: 0;
    border-top: 0.45pt solid #8a93a3;
  }
  .vd-fold-marks::before { top: 87mm; }
  .vd-fold-marks::after { top: 192mm; }
  .vd-head { display: flex; justify-content: flex-end; margin-bottom: 2mm; min-height: 18mm; }
  .vd-head__brand { text-align: right; max-width: 70%; }
  .vd-head__company { font-weight: 700; font-size: 11pt; color: #1c2330; }
  .vd-address-row { display: table; width: 100%; margin: 0 0 8mm; }
  .vd-window {
    display: table-cell;
    vertical-align: top;
    width: 90mm;
    min-height: 40mm;
    padding: 2mm 0 0 2mm;
  }
  .vd-absender {
    font-size: 7.5pt;
    color: #5c6678;
    margin: 0 0 2.5mm;
    text-decoration: underline;
    text-underline-offset: 1.5pt;
    line-height: 1.25;
  }
  .vd-empfaenger {
    font-size: 10pt;
    line-height: 1.35;
    color: #1c2330;
  }
  .vd-head__side {
    display: table-cell;
    vertical-align: top;
    text-align: right;
    font-size: 8pt;
    color: #5c6678;
    line-height: 1.35;
    padding-left: 6mm;
  }
  .vd-doc-title { font-size: 18pt; font-weight: 700; margin: 0 0 2mm; color: #1c2330; }
  .vd-doc-meta { margin: 0 0 6mm; color: #5c6678; font-size: 9pt; }
  .vd-notice { background: #f4f6f9; border-left: 3px solid #b8942f; padding: 3mm 4mm; margin: 4mm 0 6mm; font-size: 9pt; }
  .vd-notice--warn { background: #fff8e6; border-left-color: #c9a227; color: #8a6410; }
  .vd-notice__hint { font-size: 8pt; color: #8a93a3; }
  .vd-intro { margin: 4mm 0 5mm; font-size: 10pt; line-height: 1.45; white-space: pre-wrap; color: #1c2330; }
  .vd-document-footer { margin-top: 5mm; font-size: 9.5pt; line-height: 1.45; white-space: pre-wrap; color: #1c2330; }
  .vd-payment-terms { margin-top: 4mm; padding: 2.5mm 3mm; background: #fafbfc; border: 1px solid #e5e8ee; font-size: 9pt; line-height: 1.4; white-space: pre-wrap; color: #1c2330; }
  .vd-payment-terms strong { display: block; margin-bottom: 1mm; font-size: 9pt; }
  .vd-legal-clauses { margin-top: 4mm; }
  .vd-legal-clause { margin: 0 0 3mm; padding: 2mm 3mm; background: #f8f9fb; border-left: 3px solid #b8942f; font-size: 9pt; line-height: 1.4; color: #1c2330; }
  .vd-legal-clause:last-child { margin-bottom: 0; }
  .vd-footer { margin-top: 8mm; font-size: 8.5pt; color: #5c6678; border-top: 1px solid #dfe3ea; padding-top: 3mm; }
  .vd-bank { margin-top: 5mm; font-size: 9pt; page-break-inside: avoid; }
  .vd-bank__layout { width: auto; margin: 2mm 0 0; border-collapse: collapse; }
  .vd-bank__layout td { border: none; padding: 0; vertical-align: top; }
  .vd-bank__qr { padding-left: 5mm; width: 32mm; }
  .vd-bank__qr img, .vd-bank__qr svg { width: 28mm; height: 28mm; }
  .vd-bank__hint { margin: 1mm 0 0; font-size: 8pt; color: #5c6678; }
  .vd-logo { margin-bottom: 4mm; max-width: 55mm; }
  .vd-logo__img { max-width: 100%; height: auto; max-height: 22mm; }
  .vd-logo--wide .vd-logo__img { max-height: 16mm; }
  .vd-logo--square .vd-logo__img { max-height: 22mm; }
  .vd-mandatory { margin-top: 6mm; font-size: 8pt; color: #5c6678; border-top: 1px solid #dfe3ea; padding-top: 2mm; }
  .vd-totals { width: 55%; margin-left: auto; margin-top: 4mm; }
  .vd-totals td { border-bottom: 1px solid #dfe3ea; padding: 1.5mm 1.5mm; }
  .vd-totals .total td { border-top: 2px solid #b8942f; border-bottom: none; font-weight: 700; font-size: 11pt; }
  .vd-deposit { margin-top: 4mm; padding: 2.5mm 3mm; background: #fafbfc; border: 1px solid #e5e8ee; font-size: 9pt; line-height: 1.4; }
  .vd-kleinunternehmer { margin-top: 4mm; padding: 2mm 3mm; background: #f8f9fb; border-left: 3px solid #b8942f; font-size: 9pt; line-height: 1.4; }
  .vd-provenance { margin-top: 5mm; font-size: 8.5pt; color: #5c6678; border-top: 1px solid #dfe3ea; padding-top: 2mm; }
  .vd-provenance a { color: #5c6678; }
  .vd-signatures { margin-top: 10mm; font-size: 9.5pt; page-break-inside: avoid; }
  .vd-signatures__place { margin: 0 0 6mm; }
  .vd-signatures__cols { display: table; width: 100%; }
  .vd-signatures__col { display: table-cell; width: 48%; vertical-align: top; padding-right: 4%; }
  .vd-signatures__col:last-child { padding-right: 0; }
  .vd-signatures__name { margin: 1mm 0 8mm; font-size: 9pt; color: #5c6678; }
  .vd-signatures__line { border-bottom: 1px solid #1c2330; height: 14mm; margin-bottom: 1.5mm; }
  .vd-signatures__caption { font-size: 8pt; color: #5c6678; }
  .vd-tse { margin-top: 6mm; padding: 3mm 3mm 2mm; border: 1px solid #dfe3ea; page-break-inside: avoid; }
  .vd-tse__title { font-size: 9pt; font-weight: 700; margin: 0 0 2mm; color: #1c2330; }
  .vd-tse__row { display: table; width: 100%; }
  .vd-tse__qr { display: table-cell; width: 28mm; vertical-align: top; }
  .vd-tse__qr svg { width: 26mm; height: 26mm; display: block; }
  .vd-tse__meta { display: table-cell; vertical-align: top; padding-left: 3mm; font-size: 8pt; line-height: 1.35; color: #1c2330; }
  .vd-tse__meta div { margin: 0 0 0.8mm; }
  .vd-page-footer {
    margin-top: 8mm;
    padding-top: 2mm;
    border-top: 1px solid #dfe3ea;
    font-size: 8pt;
    color: #5c6678;
    display: flex;
    justify-content: space-between;
  }
  @media print {
    body.vd-document { background: #fff; }
    .vd-a4 {
      width: auto;
      min-height: 0;
      margin: 0;
      padding: 0;
      box-shadow: none;
      background: none;
      overflow: visible;
    }
    .vd-a4__page-mark { display: none; }
    /* @page-Rand 14 mm: Marken-Container an die Blattkante zurückschieben */
    .vd-fold-marks {
      left: -14mm;
      top: -14mm;
      height: 297mm;
    }
    .vd-fold-marks::before { top: 87mm; }
    .vd-fold-marks::after { top: 192mm; }
    .vd-page-footer { display: none; }
    .vd-print-id {
      display: block;
      position: fixed;
      top: 0;
      left: 0;
      right: 0;
      font-size: 8pt;
      color: #5c6678;
    }
    .vd-print-id__page::after { content: " · Seite " counter(page) " von " counter(pages); }
    html[lang="en"] .vd-print-id__page::after { content: " · Page " counter(page) " of " counter(pages); }
  }
  .vd-print-id { display: none; }';
        }

        $printButton = $showPrintButton
            ? '<div class="no-print" style="margin:8mm auto;max-width:210mm;"><button type="button" onclick="window.print()">Nur Browser-Druck / PDF</button>'
              . '<p style="margin:.5rem 0 0;font-size:12px;color:#64748b;">Speichert den Beleg nicht. Änderungen zuerst mit „Speichern &amp; PDF“ im Formular sichern.</p></div>'
            : '';

        if ($documentStyles && $forPdf) {
            return self::wrapPdfDocument($escapedTitle, $htmlLang, $body);
        }

        if ($documentStyles) {
            $pageMarkScript = <<<'JS'
<script>
(function () {
  function mmToPx(mm) {
    var probe = document.createElement('div');
    probe.style.cssText = 'position:absolute;left:-9999px;height:' + mm + 'mm;width:1px;';
    document.body.appendChild(probe);
    var px = probe.offsetHeight;
    document.body.removeChild(probe);
    return px || (mm * 96 / 25.4);
  }
  function markPages() {
    var sheet = document.querySelector('.vd-a4');
    if (!sheet) return;
    sheet.querySelectorAll('.vd-a4__page-mark').forEach(function (n) { n.remove(); });
    // Inhaltshöhe ohne min-height: sonst zählt leerer A4-Rest fälschlich als 2. Seite
    var prevMin = sheet.style.minHeight;
    sheet.style.minHeight = '0';
    var contentH = sheet.scrollHeight;
    sheet.style.minHeight = prevMin;
    var pageH = mmToPx(297);
    if (pageH < 1) return;
    // Toleranz ~4 mm: Subpixel/Padding darf keine Extra-Seite erzeugen
    var pages = Math.max(1, Math.ceil((contentH - mmToPx(4)) / pageH));
    for (var i = 1; i <= pages; i++) {
      var mark = document.createElement('div');
      mark.className = 'vd-a4__page-mark no-print';
      mark.style.top = ((i - 1) * pageH + 6) + 'px';
      mark.textContent = 'Seite ' + i + ' / ' + pages;
      sheet.appendChild(mark);
    }
  }
  function run() {
    markPages();
    // Fonts/Bilder nachziehen
    window.setTimeout(markPages, 50);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
  window.addEventListener('resize', markPages);
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(markPages).catch(function () {});
  }
})();
</script>
JS;

            return <<<HTML
<!DOCTYPE html>
<html lang="{$htmlLang}">
<head>
<meta charset="utf-8">
<title>{$escapedTitle}</title>
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: "Segoe UI", Arial, sans-serif; font-size: 10pt; color: #1c2330; margin: 0; }
  h2 { font-size: 12pt; margin: 6mm 0 2mm; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 5mm; }
  th, td { border-bottom: 1px solid #dfe3ea; padding: 2mm 1.5mm; text-align: left; }
  th { font-size: 8.5pt; text-transform: uppercase; color: #5c6678; }
  .num { text-align: right; white-space: nowrap; }
  .total { font-weight: 700; border-top: 2px solid #b8942f; }
  @media print { .no-print { display: none !important; } }
  {$extraCss}
</style>
</head>
<body class="vd-document">
  {$printButton}
  <div class="vd-a4">
    {$body}
  </div>
  <div class="vd-page-footer">
    <span>{$escapedCompany}</span>
    <span>{$escapedTitle}</span>
  </div>
  {$pageMarkScript}
  {$translateGuard}
</body>
</html>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>{$escapedTitle}</title>
<style>
  @page { size: A4; margin: 14mm; }
  body { font-family: "Segoe UI", Arial, sans-serif; font-size: 10pt; color: #1c2330; margin: 0; }
  h1 { font-size: 16pt; margin: 0 0 4mm; }
  h2 { font-size: 12pt; margin: 6mm 0 2mm; }
  .meta { color: #5c6678; font-size: 9pt; margin-bottom: 6mm; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 5mm; }
  th, td { border-bottom: 1px solid #dfe3ea; padding: 2mm 1.5mm; text-align: left; }
  th { font-size: 8.5pt; text-transform: uppercase; color: #5c6678; }
  .num { text-align: right; white-space: nowrap; }
  .total { font-weight: 700; border-top: 2px solid #b8942f; }
  @media print { .no-print { display: none; } }
</style>
</head>
<body>
  {$printButton}
  <h1>{$escapedTitle}</h1>
  <p class="meta">{$escapedCompany} · erstellt {$date}</p>
  {$body}
  {$translateGuard}
</body>
</html>
HTML;
    }

    /**
     * Dompdf-Hülle: Satzspiegel ohne Bildschirm-A4, ohne Faltmarken und ohne Seitenfuß.
     */
    private static function wrapPdfDocument(string $escapedTitle, string $htmlLang, string $body): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="{$htmlLang}">
<head>
<meta charset="utf-8">
<title>{$escapedTitle}</title>
<style>
  @page { size: A4; margin: 20mm 14mm 18mm 14mm; }
  /* html-margin 0 setzt in Dompdf den @page-Rand auf 0. Nur body zurücksetzen. */
  /* Oben und unten bleibt Platz für Belegkopf, Seitenzähler und Übertrag. */
  .vd-positions tr { page-break-inside: avoid; }
  body.vd-document { margin: 0; padding: 0; font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10pt; color: #1c2330; background: #fff; }
  h2 { font-size: 12pt; margin: 6mm 0 2mm; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 3mm; }
  th, td { border-bottom: 1px solid #dfe3ea; padding: 2mm 1.5mm; text-align: left; }
  th { font-size: 8.5pt; text-transform: uppercase; color: #5c6678; }
  .num { text-align: right; white-space: nowrap; }
  .total { font-weight: 700; border-top: 2px solid #b8942f; }
  .vd-fold-marks, .vd-page-footer, .vd-a4__page-mark, .no-print { display: none; }
  .vd-head { display: table; width: 100%; margin-bottom: 2mm; min-height: 18mm; }
  .vd-head__brand { display: table-cell; text-align: right; vertical-align: top; }
  .vd-head__company { font-weight: 700; font-size: 11pt; color: #1c2330; }
  .vd-address-row { display: table; width: 100%; margin: 0 0 6mm; }
  .vd-window { display: table-cell; vertical-align: top; width: 55%; min-height: 40mm; padding: 2mm 0 0 2mm; }
  .vd-absender { font-size: 7.5pt; color: #5c6678; margin: 0 0 2.5mm; text-decoration: underline; line-height: 1.25; }
  .vd-empfaenger { font-size: 10pt; line-height: 1.35; color: #1c2330; }
  .vd-head__side { display: table-cell; vertical-align: top; width: 45%; text-align: right; font-size: 8pt; color: #5c6678; line-height: 1.35; padding-left: 6mm; }
  .vd-doc-title { font-size: 18pt; font-weight: 700; margin: 0 0 2mm; color: #1c2330; }
  .vd-doc-meta { margin: 0 0 6mm; color: #5c6678; font-size: 9pt; }
  .vd-intro { margin: 3mm 0 4mm; font-size: 10pt; line-height: 1.45; color: #1c2330; }
  .vd-document-footer { margin-top: 4mm; font-size: 9.5pt; line-height: 1.45; color: #1c2330; }
  .vd-payment-terms { margin-top: 3mm; padding: 2mm 3mm; background: #fafbfc; border: 1px solid #e5e8ee; font-size: 9pt; line-height: 1.4; color: #1c2330; }
  .vd-legal-clauses { margin-top: 4mm; }
  .vd-legal-clause { margin: 0 0 3mm; padding: 2mm 3mm; background: #f8f9fb; border-left: 3px solid #b8942f; font-size: 9pt; line-height: 1.4; color: #1c2330; }
  .vd-bank { margin-top: 3mm; font-size: 9pt; page-break-inside: avoid; }
  .vd-bank__layout { width: auto; margin: 1.5mm 0 0; border-collapse: collapse; }
  .vd-bank__layout td { border: none; padding: 0; vertical-align: top; text-align: left; }
  .vd-bank__qr { padding-left: 5mm; width: 28mm; }
  .vd-bank__qr img, .vd-bank__qr svg { width: 24mm; height: 24mm; }
  .vd-bank__hint { margin: 1mm 0 0; font-size: 8pt; color: #5c6678; }
  .vd-logo { margin: 0 0 4mm auto; max-width: 55mm; text-align: right; }
  .vd-logo__img { max-width: 55mm; height: auto; max-height: 22mm; }
  .vd-logo--wide .vd-logo__img { max-height: 16mm; }
  .vd-logo--square .vd-logo__img { max-height: 22mm; }
  .vd-mandatory { margin-top: 3mm; font-size: 8pt; color: #5c6678; border-top: 1px solid #dfe3ea; padding-top: 1.5mm; page-break-inside: avoid; }
  .vd-positions { width: 100%; table-layout: fixed; }
  .vd-positions th:first-child, .vd-positions td:first-child { width: 38%; }
  .vd-positions .num { width: 15.5%; }
  .vd-totals { width: 62%; margin-left: auto; margin-top: 3mm; }
  .vd-totals td { border-bottom: 1px solid #dfe3ea; padding: 1.5mm 1.5mm; }
  .vd-totals td.num { width: 32%; }
  .vd-totals .total td { border-top: 2px solid #b8942f; border-bottom: none; font-weight: 700; font-size: 11pt; }
  .vd-deposit { margin-top: 4mm; padding: 2.5mm 3mm; background: #fafbfc; border: 1px solid #e5e8ee; font-size: 9pt; line-height: 1.4; }
  .vd-kleinunternehmer { margin-top: 4mm; padding: 2mm 3mm; background: #f8f9fb; border-left: 3px solid #b8942f; font-size: 9pt; line-height: 1.4; }
  .vd-provenance { margin-top: 5mm; font-size: 8.5pt; color: #5c6678; border-top: 1px solid #dfe3ea; padding-top: 2mm; }
  .vd-signatures { margin-top: 10mm; font-size: 9.5pt; page-break-inside: avoid; }
  .vd-signatures__place { margin: 0 0 6mm; }
  .vd-signatures__cols { display: table; width: 100%; }
  .vd-signatures__col { display: table-cell; width: 48%; vertical-align: top; padding-right: 4%; }
  .vd-signatures__name { margin: 1mm 0 8mm; font-size: 9pt; color: #5c6678; }
  .vd-signatures__line { border-bottom: 1px solid #1c2330; height: 14mm; margin-bottom: 1.5mm; }
  .vd-signatures__caption { font-size: 8pt; color: #5c6678; }
  .vd-tse { margin-top: 6mm; padding: 3mm 3mm 2mm; border: 1px solid #dfe3ea; page-break-inside: avoid; }
  .vd-tse__title { font-size: 9pt; font-weight: 700; margin: 0 0 2mm; color: #1c2330; }
  .vd-tse__row { display: table; width: 100%; }
  .vd-tse__qr { display: table-cell; width: 28mm; vertical-align: top; }
  .vd-tse__qr svg { width: 26mm; height: 26mm; display: block; }
  .vd-tse__meta { display: table-cell; vertical-align: top; padding-left: 3mm; font-size: 8pt; line-height: 1.35; color: #1c2330; }
</style>
</head>
<body class="vd-document">
  {$body}
</body>
</html>
HTML;
    }
}
