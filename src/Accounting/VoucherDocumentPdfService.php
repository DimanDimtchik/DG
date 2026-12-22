<?php
declare(strict_types=1);

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\Options;

/** Beleg-HTML → PDF (Dompdf). */
final class VoucherDocumentPdfService
{
    public static function isAvailable(): bool
    {
        return class_exists(Dompdf::class);
    }

    /**
     * @param array<string, mixed> $voucher
     * @throws RuntimeException
     */
    public static function renderPdf(array $voucher): string
    {
        if (!self::isAvailable()) {
            throw new RuntimeException('PDF-Bibliothek (Dompdf) nicht geladen.');
        }
        $html = VoucherDocumentPrintService::renderAttachmentHtml($voucher);
        $rendered = self::renderHtml($html, self::stampFromVoucher($voucher));
        $out = $rendered['pdf'];
        if ($out === '') {
            throw new RuntimeException('PDF-Erzeugung fehlgeschlagen.');
        }

        return $out;
    }

    /**
     * @param array{kindLabel?: string, number?: string, dateLabel?: string, date?: string, deliveryLabel?: string, delivery?: string, locale?: string} $stamp
     * @return array{pdf: string, margin_pt: float}
     */
    public static function renderHtml(string $html, array $stamp = []): array
    {
        if (!self::isAvailable()) {
            throw new RuntimeException('PDF-Bibliothek (Dompdf) nicht geladen.');
        }
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('defaultMediaType', 'print');
        $chroot = [];
        foreach ([DG_ROOT, DG_STORAGE] as $dir) {
            $real = is_string($dir) ? realpath($dir) : false;
            if (is_string($real) && $real !== '') {
                $chroot[] = $real;
            }
        }
        if ($chroot !== []) {
            $options->setChroot($chroot);
        }

        $pageGross = [];
        $dompdf = new Dompdf($options);
        $dompdf->setCallbacks([
            [
                'event' => 'end_page_render',
                'f' => static function (Frame $frame, Canvas $canvas) use (&$pageGross): void {
                    $page = $canvas->get_page_number();
                    $pageGross[$page] = ($pageGross[$page] ?? 0.0) + self::grossOnFrame($frame);
                },
            ],
            [
                'event' => 'end_document',
                'f' => static function (int $pageNumber, int $pageCount, Canvas $canvas, FontMetrics $fontMetrics) use (&$pageGross, $stamp): void {
                    self::stampPage($pageNumber, $pageCount, $canvas, $fontMetrics, $stamp, $pageGross);
                },
            ],
        ]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $pdf = $dompdf->output();
        if (!is_string($pdf) || $pdf === '') {
            throw new RuntimeException('PDF-Erzeugung fehlgeschlagen.');
        }
        $page = $dompdf->getCss()->get_page_styles()['base'] ?? null;
        $margin = is_object($page) ? (float) $page->margin_left : 0.0;

        return ['pdf' => $pdf, 'margin_pt' => $margin];
    }

    /**
     * @param array<string, mixed> $voucher
     * @return array{kindLabel: string, number: string, dateLabel: string, date: string, deliveryLabel: string, delivery: string, locale: string}
     */
    public static function stampFromVoucher(array $voucher): array
    {
        $locale = DocumentLocale::ofVoucher($voucher);
        $kind = VoucherDocumentKind::sanitize((string) ($voucher['document_kind'] ?? ''));
        $kindLabel = DocumentLocale::kindLabel($locale, $kind, (string) ($voucher['voucher_type'] ?? ''));
        if ($kindLabel === '') {
            $kindLabel = DocumentLocale::text($locale, 'crm.documents.kind.document', 'Beleg');
        }
        $invoiceDate = in_array($kind, [
            VoucherDocumentKind::INVOICE,
            VoucherDocumentKind::PARTIAL_INVOICE,
            VoucherDocumentKind::FINAL_INVOICE,
        ], true) || VoucherRepository::normalizeVoucherType((string) ($voucher['voucher_type'] ?? '')) === 'credit';
        $date = trim((string) ($voucher['voucher_date'] ?? ''));
        $delivery = trim((string) ($voucher['delivery_date'] ?? ''));
        if ($kind === VoucherDocumentKind::OFFER) {
            $delivery = '';
        }

        return [
            'kindLabel' => $kindLabel,
            'number' => trim((string) ($voucher['invoice_number'] ?? '')),
            'dateLabel' => $invoiceDate
                ? DocumentLocale::text($locale, 'crm.documents.invoice_date', 'Rechnungsdatum')
                : DocumentLocale::text($locale, 'crm.documents.date', 'Datum'),
            'date' => $date !== '' ? View::formatDateDeLabel($date) : '',
            'deliveryLabel' => DocumentLocale::text($locale, 'crm.documents.delivery_date', 'Lieferdatum'),
            'delivery' => $delivery !== '' ? View::formatDateDeLabel($delivery) : '',
            'locale' => $locale,
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return array{kindLabel: string, number: string, dateLabel: string, date: string, deliveryLabel: string, delivery: string, locale: string}
     */
    public static function stampFromContext(array $context): array
    {
        $voucher = is_array($context['voucher'] ?? null) ? $context['voucher'] : [];
        if (!isset($voucher['document_kind']) && isset($context['kind'])) {
            $voucher['document_kind'] = $context['kind'];
        }
        if (!isset($voucher['document_locale']) && isset($context['documentLocale'])) {
            $voucher['document_locale'] = $context['documentLocale'];
        }

        return self::stampFromVoucher($voucher);
    }

    /**
     * @param array<string, mixed> $voucher
     */
    public static function filename(array $voucher): string
    {
        $base = VoucherDocumentPrintService::attachmentFilename($voucher);
        if (str_ends_with(strtolower($base), '.html')) {
            return substr($base, 0, -5) . '.pdf';
        }
        if (str_ends_with(strtolower($base), '.pdf')) {
            return $base;
        }

        return $base . '.pdf';
    }

    private static function grossOnFrame(Frame $frame): float
    {
        $sum = 0.0;
        $node = $frame->get_node();
        if ($node instanceof DOMElement && $node->hasAttribute('data-vd-gross')) {
            $sum += VoucherRepository::parseMoney($node->getAttribute('data-vd-gross'));
        }
        $child = $frame->get_first_child();
        while ($child !== null) {
            $sum += self::grossOnFrame($child);
            $child = $child->get_next_sibling();
        }

        return $sum;
    }

    /**
     * @param array<string, mixed> $stamp
     * @param array<int, float> $pageGross
     */
    private static function stampPage(
        int $pageNumber,
        int $pageCount,
        Canvas $canvas,
        FontMetrics $fontMetrics,
        array $stamp,
        array $pageGross
    ): void {
        $locale = DocumentLocale::normalize((string) ($stamp['locale'] ?? '')) ?? DocumentLocale::DEFAULT;
        $font = $fontMetrics->getFont('DejaVu Sans');
        $color = [0.36, 0.40, 0.47];
        $left = 40.0;
        $parts = [];
        $kindLabel = trim((string) ($stamp['kindLabel'] ?? ''));
        $number = trim((string) ($stamp['number'] ?? ''));
        if ($kindLabel !== '') {
            $parts[] = $kindLabel;
        }
        if ($number !== '') {
            $parts[] = $number;
        }
        $date = trim((string) ($stamp['date'] ?? ''));
        if ($date !== '') {
            $parts[] = trim((string) ($stamp['dateLabel'] ?? 'Datum')) . ' ' . $date;
        }
        $delivery = trim((string) ($stamp['delivery'] ?? ''));
        if ($delivery !== '') {
            $parts[] = trim((string) ($stamp['deliveryLabel'] ?? 'Lieferdatum')) . ' ' . $delivery;
        }
        $parts[] = DocumentLocale::tf(
            $locale,
            'crm.documents.page_of',
            ['page' => (string) $pageNumber, 'pages' => (string) $pageCount],
            'Seite ' . $pageNumber . ' von ' . $pageCount
        );
        $canvas->text($left, 22.0, implode(' · ', $parts), $font, 8.0, $color);

        if ($pageCount < 2) {
            return;
        }

        $carryLabel = DocumentLocale::text($locale, 'crm.documents.carry_forward', 'Übertrag');
        $before = 0.0;
        for ($page = 1; $page < $pageNumber; $page++) {
            $before += (float) ($pageGross[$page] ?? 0.0);
        }
        $through = $before + (float) ($pageGross[$pageNumber] ?? 0.0);
        if ($pageNumber > 1 && $before > 0.0) {
            $canvas->text($left, 34.0, $carryLabel . ' ' . self::money($before) . ' €', $font, 8.0, $color);
        }
        if ($pageNumber < $pageCount && $through > 0.0) {
            $line = $carryLabel . ' ' . self::money($through) . ' €';
            $width = $fontMetrics->getTextWidth($line, $font, 8.0);
            $canvas->text($canvas->get_width() - 40.0 - $width, $canvas->get_height() - 28.0, $line, $font, 8.0, $color);
        }
    }

    private static function money(float $amount): string
    {
        return number_format(round($amount, 2), 2, ',', '.');
    }
}
