<?php
declare(strict_types=1);

/**
 * Kundengutschrift bleibt über parent_voucher_id an der Belegkette.
 *
 * Usage: php bin/gutschrift-kettenbezug-selftest.php
 */

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

function assertCreditChain(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$bookedInvoice = [
    'id' => 10,
    'voucher_type' => 'income',
    'document_kind' => 'invoice',
    'document_status' => 'sent',
    'is_draft' => 0,
    'voided_at' => null,
];
assertCreditChain(
    VoucherDocumentChain::creditNoteParentAllowed($bookedInvoice),
    'Gebuchte Rechnung darf Vorgänger einer Kundengutschrift sein'
);
assertCreditChain(
    VoucherDocumentChain::creditNoteParentAllowed([
        'voucher_type' => 'income',
        'document_kind' => 'partial_invoice',
        'document_status' => 'sent',
        'is_draft' => 0,
    ]),
    'Gebuchter Abschlag darf Vorgänger sein'
);
assertCreditChain(
    VoucherDocumentChain::creditNoteParentAllowed([
        'voucher_type' => 'income',
        'document_kind' => 'final_invoice',
        'document_status' => 'billed',
        'is_draft' => 0,
    ]),
    'Gebuchte Schlussrechnung darf Vorgänger sein'
);
assertCreditChain(
    !VoucherDocumentChain::creditNoteParentAllowed([
        'voucher_type' => 'income',
        'document_kind' => 'invoice',
        'document_status' => 'draft',
        'is_draft' => 1,
    ]),
    'Rechnungsentwurf ist kein Vorgänger'
);
assertCreditChain(
    !VoucherDocumentChain::creditNoteParentAllowed([
        'voucher_type' => 'income',
        'document_kind' => 'delivery_note',
        'document_status' => 'sent',
        'is_draft' => 0,
    ]),
    'Lieferschein ist kein Vorgänger'
);
assertCreditChain(
    !VoucherDocumentChain::creditNoteParentAllowed([
        'voucher_type' => 'income',
        'document_kind' => 'invoice',
        'document_status' => 'cancelled',
        'is_draft' => 0,
        'voided_at' => '2026-12-19 10:00:00',
    ]),
    'Stornierte Rechnung ist kein Vorgänger'
);
assertCreditChain(
    !VoucherDocumentChain::creditNoteParentAllowed([
        'voucher_type' => 'credit',
        'document_kind' => '',
        'document_status' => '',
        'is_draft' => 0,
    ]),
    'Gutschrift selbst ist kein Vorgänger'
);

assertCreditChain(
    VoucherRepository::resolveChainParentId('income', 10) === 10,
    'Einnahme behält den Kettenbezug'
);
assertCreditChain(
    VoucherRepository::resolveChainParentId('expense', 10) === 0,
    'Ausgabe bleibt ohne Kettenbezug'
);
assertCreditChain(
    VoucherRepository::resolveChainParentId('income_reduction', 10) === 0,
    'Einnahmenminderung bleibt ohne Kettenbezug'
);
assertCreditChain(
    VoucherRepository::resolveChainParentId('credit', 0) === 0,
    'Gutschrift ohne Vorgänger bleibt frei'
);

$save = (string) file_get_contents($root . '/src/Accounting/VoucherRepository.php');
assertCreditChain(
    str_contains($save, 'resolveChainParentId'),
    'Speichern nutzt die Kettenregel'
);
assertCreditChain(
    !preg_match('/if \(\$voucherType !== \'income\'\) \{\s*\$parentVoucherId = 0;/', $save),
    'Speichern löscht den Bezug der Kundengutschrift nicht mehr pauschal'
);

$index = (string) file_get_contents($root . '/index.php');
assertCreditChain(
    str_contains($index, 'prefillCreditNote'),
    'Neuer Beleg kann die Gutschrift aus dem Verkaufsbeleg vorbereiten'
);
assertCreditChain(
    str_contains($index, 'canCreateCreditNote'),
    'Belegseite kennt die Gutschrift-Aktion'
);

$chain = (string) file_get_contents($root . '/views/partials/voucher-document-chain.php');
assertCreditChain(str_contains($chain, 'Kundengutschrift'), 'Kette bietet die Kundengutschrift an');
assertCreditChain(str_contains($chain, 'voucher_type=credit'), 'Gutschrift-Link setzt die Belegart');
assertCreditChain(str_contains($chain, 'dg-button'), 'Gutschrift-Aktion nutzt den Katalog-Button');

/**
 * @param array<string, mixed> $vars
 */
function renderCreditChain(array $vars): string
{
    extract($vars, EXTR_SKIP);
    ob_start();
    require dirname(__DIR__) . '/views/partials/voucher-document-chain.php';

    return (string) ob_get_clean();
}

$htmlInvoice = renderCreditChain([
    'voucherChain' => ['documents' => [], 'current_id' => 10],
    'followUpKinds' => [],
    'chainSummary' => null,
    'voucherId' => 10,
    'canEdit' => true,
    'voucherMailCanSend' => false,
    'canReanimateOffer' => false,
    'canCreateCreditNote' => true,
]);
assertCreditChain(str_contains($htmlInvoice, 'Kundengutschrift'), 'Rechnung zeigt die Aktion Kundengutschrift');
assertCreditChain(
    str_contains($htmlInvoice, 'follow_from=10') && str_contains($htmlInvoice, 'voucher_type=credit'),
    'Aktion öffnet die Gutschrift zum selben Beleg'
);

$htmlHidden = renderCreditChain([
    'voucherChain' => ['documents' => [], 'current_id' => 10],
    'followUpKinds' => [],
    'chainSummary' => null,
    'voucherId' => 10,
    'canEdit' => true,
    'voucherMailCanSend' => false,
    'canReanimateOffer' => false,
    'canCreateCreditNote' => false,
]);
assertCreditChain(
    !str_contains($htmlHidden, 'voucher_type=credit'),
    'Ohne gebuchten Verkaufsbeleg fehlt die Gutschrift-Aktion'
);

$service = (string) file_get_contents($root . '/src/Order/OrderJobService.php');
assertCreditChain(
    str_contains($service, 'Kundengutschrift'),
    'Auftragsakte benennt die Gutschrift in der Kette'
);

echo "Gutschrift-Kettenbezug Selftest bestanden.\n";
exit(0);
