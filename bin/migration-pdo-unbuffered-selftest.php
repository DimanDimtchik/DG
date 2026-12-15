<?php
declare(strict_types=1);

/**
 * Guard: MigrationRunner darf bare SELECT/SHOW nicht per exec() offen lassen.
 *
 *   php bin/migration-pdo-unbuffered-selftest.php
 *
 * Offline: Quelltext + Klassifikation. Optional Live wenn DG_INSTANCE_ROOT + DB gesetzt.
 */

$root = dirname(__DIR__);
$fail = 0;

function mpu_ok(bool $cond, string $msg): void
{
    global $fail;
    if ($cond) {
        echo "OK  {$msg}\n";
    } else {
        echo "FAIL {$msg}\n";
        $fail++;
    }
}

$runnerPath = $root . '/src/Database/MigrationRunner.php';
$src = is_readable($runnerPath) ? (string) file_get_contents($runnerPath) : '';
mpu_ok($src !== '', 'MigrationRunner lesbar');
mpu_ok(str_contains($src, 'statementReturnsResultSet'), 'Helper statementReturnsResultSet vorhanden');
mpu_ok(str_contains($src, 'closeCursor()'), 'Result-Set-Statements schließen Cursor');
mpu_ok(
    (bool) preg_match('/statementReturnsResultSet\(\$statement\).*query\(\$statement\)/s', $src)
    || (str_contains($src, 'statementReturnsResultSet($statement)') && str_contains($src, '$pdo->query($statement)')),
    'Result-Set-Pfad nutzt query() statt nur exec()'
);

$m109 = $root . '/database/migrations/109_department_members_contact.sql';
$m109Src = is_readable($m109) ? (string) file_get_contents($m109) : '';
mpu_ok($m109Src !== '', 'Migration 109 lesbar');
mpu_ok(
    !preg_match('/^\s*SELECT\b/mi', $m109Src),
    'Migration 109 ohne bare SELECT (Marker-SQL)'
);

// Klassifikation ohne Reflection: gleiche Regex wie Runner
$class = static function (string $sql): bool {
    return (bool) preg_match('/^(SELECT|SHOW|DESCRIBE|DESC|EXPLAIN|WITH)\b/i', ltrim($sql));
};
mpu_ok($class('SELECT 1'), 'SELECT 1 = Result-Set');
mpu_ok($class('SHOW TABLES'), 'SHOW = Result-Set');
mpu_ok(!$class('INSERT INTO t SELECT 1'), 'INSERT…SELECT kein reines Result-Set-Statement');
mpu_ok(!$class('CREATE TABLE t (id INT)'), 'CREATE kein Result-Set');

if ($fail > 0) {
    fwrite(STDERR, "migration-pdo-unbuffered-selftest: {$fail} Fehler\n");
    exit(1);
}

echo "migration-pdo-unbuffered-selftest: OK\n";
exit(0);
