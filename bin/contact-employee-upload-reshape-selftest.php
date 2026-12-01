<?php
declare(strict_types=1);

/**
 * Selftest: PHP-$_FILES-Form für employee_files → typ-schlüsselige Struktur.
 */
if (!defined('DG_ROOT')) {
    define('DG_ROOT', dirname(__DIR__));
}
require_once dirname(__DIR__) . '/src/autoload.php';

function assertUploadReshape(bool $ok, string $msg): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLER: {$msg}\n");
        exit(1);
    }
    echo "OK: {$msg}\n";
}

$phpShape = [
    'name' => [
        'id_card' => 'ausweis.pdf',
        'payroll_slip' => ['lohn-01.pdf', 'lohn-02.pdf'],
    ],
    'type' => [
        'id_card' => 'application/pdf',
        'payroll_slip' => ['application/pdf', 'application/pdf'],
    ],
    'tmp_name' => [
        'id_card' => '/tmp/phpA',
        'payroll_slip' => ['/tmp/phpB', '/tmp/phpC'],
    ],
    'error' => [
        'id_card' => UPLOAD_ERR_OK,
        'payroll_slip' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
    ],
    'size' => [
        'id_card' => 100,
        'payroll_slip' => [200, 300],
    ],
];

$reshaped = ContactFileStorage::reshapePhpFilesField($phpShape);
assertUploadReshape(isset($reshaped['id_card']['tmp_name']) && $reshaped['id_card']['tmp_name'] === '/tmp/phpA', 'Single-Upload id_card umgebaut');
assertUploadReshape(isset($reshaped['payroll_slip']['name'][0], $reshaped['payroll_slip']['error'][1]), 'Multi-Upload payroll_slip umgebaut');
assertUploadReshape((int) $reshaped['payroll_slip']['error'][0] === UPLOAD_ERR_OK, 'payroll_slip error OK');

$already = [
    'payroll_slip' => [
        'name' => ['x.pdf'],
        'type' => ['application/pdf'],
        'tmp_name' => ['/tmp/x'],
        'error' => [UPLOAD_ERR_OK],
        'size' => [10],
    ],
];
assertUploadReshape(ContactFileStorage::reshapePhpFilesField($already) === $already, 'Bereits typ-schlüsselige Arrays unverändert');
assertUploadReshape(ContactFileStorage::reshapePhpFilesField([]) === [], 'Leeres Array');

echo "Alles OK.\n";
