<?php
/**
 * Früheres OPOS-CSV Preview/Commit-Panel — abgelöst durch Staging-Weg (Belege aus Tabelle).
 * Behält die Datei als Alias, falls alte Links/Includes noch den Partial-Namen erwarten.
 *
 * @var bool $canEdit
 * @var bool $dbConnected
 * @var bool $isDienstleistungenFocus
 * @var array<string, mixed>|null $voucherTableImportStaging
 * @var bool $voucherTableImportNeedsTreatAll
 * @var array<string, mixed>|null $oposCsvPreview unused (Kompatibilität)
 * @var bool $oposCsvNeedsTreatAll unused
 * @var bool $oposCsvHasPending unused
 */
View::partial('partials/belege-table-import', [
    'canEdit' => $canEdit ?? false,
    'dbConnected' => $dbConnected ?? false,
    'isDienstleistungenFocus' => $isDienstleistungenFocus ?? false,
    'voucherTableImportStaging' => $voucherTableImportStaging ?? null,
    'voucherTableImportNeedsTreatAll' => !empty($voucherTableImportNeedsTreatAll)
        || !empty($oposCsvNeedsTreatAll),
]);
