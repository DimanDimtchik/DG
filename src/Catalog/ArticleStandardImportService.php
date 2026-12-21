<?php
declare(strict_types=1);

/**
 * Liest eine lokale CSV- oder JSON-Datei und füllt die Prüfliste.
 * Übernahme erst nach Bestätigung. Bestand und Belege bleiben unverändert.
 */
final class ArticleStandardImportService
{
    /** @var list<string> */
    public const COLUMNS = [
        'article_number',
        'gtin',
        'class_system',
        'class_code',
        'class_label',
        'group_code',
        'property_code',
        'property_value',
    ];

    /** @var list<string> */
    public const CLASS_FIELDS = ['class_system', 'class_code', 'class_label'];

    public static function tablesReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            MigrationRunner::runPending();
            $pdo = Database::pdo();
            foreach (['dg_article_standard_imports', 'dg_article_standard_import_rows'] as $table) {
                $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
                if ($stmt === false || $stmt->fetchColumn() === false) {
                    return false;
                }
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $file $_FILES-Eintrag
     * @return array{import_id: int, row_count: int, message: string}
     */
    public static function importUploadedFile(array $file, ?int $userId = null): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Die Datei konnte nicht hochgeladen werden.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $name = self::safeFileName((string) ($file['name'] ?? ''));
        if ($tmp === '' || !is_readable($tmp)) {
            throw new InvalidArgumentException('Die Datei konnte nicht gelesen werden.');
        }
        if (!is_uploaded_file($tmp) && PHP_SAPI !== 'cli') {
            throw new InvalidArgumentException('Die Datei konnte nicht gelesen werden.');
        }

        return self::importReadableFile($tmp, $name, $userId);
    }

    /**
     * Liest eine Datei, die bereits im Speicher dieser Instanz liegt.
     *
     * @return array{import_id: int, row_count: int, message: string}
     */
    public static function importStoredPath(string $path, ?int $userId = null): array
    {
        $path = trim($path);
        if ($path === '' || preg_match('#^https?://#i', $path) === 1) {
            throw new InvalidArgumentException('Es wird nur eine lokale Datei gelesen.');
        }
        $real = realpath($path);
        $root = realpath(DG_STORAGE);
        if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            throw new InvalidArgumentException('Die Datei liegt außerhalb des Instanz-Speichers.');
        }
        if (!is_readable($real) || !is_file($real)) {
            throw new InvalidArgumentException('Die Datei konnte nicht gelesen werden.');
        }

        return self::importReadableFile($real, self::safeFileName($real), $userId);
    }

    /**
     * @return array{import: array<string, mixed>, rows: list<array<string, mixed>}|null
     */
    public static function latestPreview(): ?array
    {
        if (!self::tablesReady()) {
            return null;
        }
        $stmt = Database::pdo()->query(
            "SELECT id, source_system, file_name, status, created_at, created_by
             FROM dg_article_standard_imports
             WHERE status = 'preview'
             ORDER BY id DESC
             LIMIT 1"
        );
        $import = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if (!is_array($import)) {
            return null;
        }
        $importId = (int) ($import['id'] ?? 0);

        return [
            'import' => $import,
            'rows' => self::rowsForImport($importId),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function rowsForImport(int $importId): array
    {
        if ($importId < 1 || !self::tablesReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, import_id, article_id, match_key, field_key, group_code,
                    old_value, new_value, row_status, reject_reason
             FROM dg_article_standard_import_rows
             WHERE import_id = :id
             ORDER BY id ASC'
        );
        $stmt->execute(['id' => $importId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Übernimmt markierte Zeilen und Konfliktentscheidungen nach Bestätigung.
     *
     * @param list<int|string> $applyRowIds
     * @param array<int|string, string> $conflictChoices row_id => apply|keep
     * @return array{applied: int, kept: int, message: string}
     */
    public static function applyConfirmed(
        int $importId,
        array $applyRowIds,
        array $conflictChoices,
        bool $confirmed,
        ?int $userId = null
    ): array {
        if (!$confirmed) {
            throw new InvalidArgumentException('Bitte die Übernahme bestätigen.');
        }
        $import = self::requirePreview($importId);
        $rows = self::rowsForImport((int) $import['id']);
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) ($row['id'] ?? 0)] = $row;
        }

        $applyIds = [];
        foreach ($applyRowIds as $rawId) {
            $id = (int) $rawId;
            if ($id > 0) {
                $applyIds[$id] = true;
            }
        }
        $keeps = [];
        foreach ($conflictChoices as $rawId => $choice) {
            $id = (int) $rawId;
            $choice = strtolower(trim((string) $choice));
            if ($id < 1 || $choice === '' || $choice === 'open') {
                continue;
            }
            if ($choice !== 'apply' && $choice !== 'keep') {
                throw new InvalidArgumentException('Bitte bei einem Konflikt Übernehmen oder Behalten wählen.');
            }
            if (!isset($byId[$id]) || (string) ($byId[$id]['row_status'] ?? '') !== 'conflict') {
                throw new InvalidArgumentException('Die Konfliktwahl gehört nicht zu dieser Prüfliste.');
            }
            if ($choice === 'keep') {
                $keeps[$id] = true;
                unset($applyIds[$id]);
            } else {
                if (isset($keeps[$id])) {
                    throw new InvalidArgumentException('Ein Konflikt kann nicht zugleich übernommen und behalten werden.');
                }
                $applyIds[$id] = true;
            }
        }

        if ($applyIds === [] && $keeps === []) {
            throw new InvalidArgumentException('Bitte Zeilen markieren oder bei einem Konflikt wählen.');
        }

        $applyRows = [];
        foreach (array_keys($applyIds) as $id) {
            if (!isset($byId[$id])) {
                throw new InvalidArgumentException('Eine markierte Zeile gehört nicht zu dieser Prüfliste.');
            }
            $status = (string) ($byId[$id]['row_status'] ?? '');
            if ($status === 'same' || $status === 'unmatched' || $status === 'rejected' || $status === 'applied' || $status === 'kept') {
                continue;
            }
            if ($status === 'conflict') {
                $choice = strtolower(trim((string) ($conflictChoices[$id] ?? $conflictChoices[(string) $id] ?? '')));
                if ($choice !== 'apply') {
                    throw new InvalidArgumentException('Ein Konflikt braucht die Wahl Übernehmen oder Behalten.');
                }
            } elseif ($status !== 'new') {
                throw new InvalidArgumentException('Diese Zeile kann nicht übernommen werden.');
            }
            $applyRows[] = $byId[$id];
        }
        usort($applyRows, static function (array $left, array $right): int {
            $rank = static function (array $row): int {
                return match ((string) ($row['field_key'] ?? '')) {
                    'class_system' => 0,
                    'class_code', 'class_label' => 1,
                    default => 2,
                };
            };

            return $rank($left) <=> $rank($right) ?: ((int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0));
        });

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        $applied = 0;
        $kept = 0;
        try {
            foreach ($applyRows as $row) {
                self::applyRow($row, $userId);
                $applied++;
            }
            $markKept = $pdo->prepare(
                "UPDATE dg_article_standard_import_rows
                 SET row_status = 'kept'
                 WHERE id = :id AND import_id = :import_id AND row_status = 'conflict'"
            );
            foreach (array_keys($keeps) as $id) {
                $markKept->execute(['id' => $id, 'import_id' => $importId]);
                if ($markKept->rowCount() > 0) {
                    $kept++;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $openConflicts = self::countStatus($importId, 'conflict');
        $message = 'Übernahme gespeichert.';
        if ($applied > 0 || $kept > 0) {
            $message = $applied . ' übernommen, ' . $kept . ' behalten.';
        }
        if ($openConflicts > 0) {
            $message .= ' Offene Konflikte bleiben stehen.';
        } else {
            $message .= ' Der Lauf kann abgeschlossen werden.';
        }

        return [
            'applied' => $applied,
            'kept' => $kept,
            'message' => $message,
        ];
    }

    /**
     * Schließt den Lauf, wenn kein Konflikt mehr offen ist.
     * Nicht markierte neue Zeilen bleiben unübernommen.
     */
    public static function closeRun(int $importId): string
    {
        self::requirePreview($importId);
        if (self::countStatus($importId, 'conflict') > 0) {
            throw new InvalidArgumentException('Ein offener Konflikt muss zuerst übernommen oder behalten werden.');
        }
        Database::pdo()->prepare(
            "UPDATE dg_article_standard_imports SET status = 'applied' WHERE id = :id AND status = 'preview'"
        )->execute(['id' => $importId]);

        return 'Lauf abgeschlossen. Nicht markierte neue Zeilen bleiben unübernommen.';
    }

    /**
     * Verwirft einen Vorschau-Lauf. Artikel bleiben unverändert.
     */
    public static function discardRun(int $importId): string
    {
        self::requirePreview($importId);
        Database::pdo()->prepare(
            "UPDATE dg_article_standard_imports SET status = 'discarded' WHERE id = :id AND status = 'preview'"
        )->execute(['id' => $importId]);

        return 'Lauf verworfen. Die Artikel bleiben unverändert.';
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'new' => 'Neu',
            'same' => 'Gleich',
            'conflict' => 'Konflikt',
            'unmatched' => 'Ohne Treffer',
            'rejected' => 'Abgelehnt',
            'applied' => 'Übernommen',
            'kept' => 'Behalten',
            default => $status,
        };
    }

    /**
     * @return array{import_id: int, row_count: int, message: string}
     */
    private static function importReadableFile(string $path, string $fileName, ?int $userId): array
    {
        if (!self::tablesReady()) {
            throw new RuntimeException('Die Prüfliste ist noch nicht bereit.');
        }
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($extension !== 'csv' && $extension !== 'json') {
            throw new InvalidArgumentException('Erlaubt sind nur CSV und JSON.');
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new InvalidArgumentException('Die Datei konnte nicht gelesen werden.');
        }
        if ($raw !== '' && !mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidArgumentException('Die Datei muss UTF-8 sein.');
        }
        $records = $extension === 'json' ? self::parseJson($raw) : self::parseCsv($raw);
        $sourceSystem = self::commonSourceSystem($records);
        $staged = self::stageRecords($records, $sourceSystem);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO dg_article_standard_imports (source_system, file_name, status, created_by)
                 VALUES (:source_system, :file_name, :status, :created_by)'
            )->execute([
                'source_system' => $sourceSystem,
                'file_name' => $fileName,
                'status' => 'preview',
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
            $importId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                'INSERT INTO dg_article_standard_import_rows
                    (import_id, article_id, match_key, field_key, group_code, old_value, new_value, row_status, reject_reason)
                 VALUES
                    (:import_id, :article_id, :match_key, :field_key, :group_code, :old_value, :new_value, :row_status, :reject_reason)'
            );
            foreach ($staged as $row) {
                $insert->execute([
                    'import_id' => $importId,
                    'article_id' => $row['article_id'],
                    'match_key' => $row['match_key'],
                    'field_key' => $row['field_key'],
                    'group_code' => $row['group_code'],
                    'old_value' => $row['old_value'],
                    'new_value' => $row['new_value'],
                    'row_status' => $row['row_status'],
                    'reject_reason' => $row['reject_reason'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $count = count($staged);

        return [
            'import_id' => $importId,
            'row_count' => $count,
            'message' => $count === 1
                ? 'Prüfliste mit 1 Zeile erstellt. Der Artikel bleibt unverändert.'
                : 'Prüfliste mit ' . $count . ' Zeilen erstellt. Die Artikel bleiben unverändert.',
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private static function parseCsv(string $raw): array
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $lines = preg_split("/\r\n|\n|\r/", $raw) ?: [];
        $headerLine = '';
        $headerIndex = -1;
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $headerLine = $line;
            $headerIndex = $i;
            break;
        }
        if ($headerIndex < 0) {
            throw new InvalidArgumentException('Die CSV-Datei hat keinen Kopf.');
        }
        $delimiter = self::detectDelimiter($headerLine);
        $header = str_getcsv($headerLine, $delimiter);
        $header = array_map(static fn ($col): string => strtolower(trim((string) $col)), $header);
        if ($header === [] || ($header[0] ?? '') === '') {
            throw new InvalidArgumentException('Die CSV-Datei hat keinen Kopf.');
        }
        self::assertMatchColumns($header);

        $records = [];
        $count = count($lines);
        for ($i = $headerIndex + 1; $i < $count; $i++) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            $cells = str_getcsv($lines[$i], $delimiter);
            $record = [];
            foreach ($header as $index => $name) {
                $record[$name] = trim((string) ($cells[$index] ?? ''));
            }
            if (count($cells) > count($header)) {
                $record['__extra__'] = '1';
            }
            $records[] = $record;
        }

        return $records;
    }

    /**
     * @return list<array<string, string>>
     */
    private static function parseJson(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new InvalidArgumentException('JSON muss ein Array von Objekten sein.');
        }
        $records = [];
        $columns = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || array_is_list($item)) {
                throw new InvalidArgumentException('JSON muss ein Array von Objekten sein.');
            }
            $record = [];
            foreach ($item as $key => $value) {
                $name = strtolower(trim((string) $key));
                $columns[$name] = true;
                if (is_array($value) || is_object($value)) {
                    $record[$name] = '';
                    $record['__bad_' . $name] = '1';
                    continue;
                }
                $record[$name] = is_bool($value) ? ($value ? 'ja' : 'nein') : trim((string) $value);
            }
            $records[] = $record;
        }
        self::assertMatchColumns(array_keys($columns));
        if ($decoded === []) {
            throw new InvalidArgumentException('Die Datei enthält keine Zeilen.');
        }

        return $records;
    }

    /**
     * @param list<string> $columns
     */
    private static function assertMatchColumns(array $columns): void
    {
        $hasNumber = in_array('article_number', $columns, true);
        $hasGtin = in_array('gtin', $columns, true);
        if (!$hasNumber && !$hasGtin) {
            throw new InvalidArgumentException('Die Datei braucht die Spalte article_number oder gtin.');
        }
    }

    private static function detectDelimiter(string $headerLine): string
    {
        $comma = substr_count($headerLine, ',');
        $semi = substr_count($headerLine, ';');

        return $semi > $comma ? ';' : ',';
    }

    /**
     * @param list<array<string, string>> $records
     */
    private static function commonSourceSystem(array $records): string
    {
        $systems = [];
        foreach ($records as $record) {
            $system = strtolower(trim((string) ($record['class_system'] ?? '')));
            if ($system !== '' && in_array($system, CalendarArticleRepository::CLASS_SYSTEMS, true)) {
                $systems[$system] = true;
            }
        }
        if (count($systems) === 1) {
            return (string) array_key_first($systems);
        }

        return '';
    }

    /**
     * @param list<array<string, string>> $records
     * @return list<array{article_id: ?int, match_key: string, field_key: string, group_code: string, old_value: ?string, new_value: ?string, row_status: string, reject_reason: string}>
     */
    private static function stageRecords(array $records, string $sourceSystem): array
    {
        $properties = self::propertyIndex();
        $staged = [];
        $seen = [];

        foreach ($records as $record) {
            $number = trim((string) ($record['article_number'] ?? ''));
            $gtin = trim((string) ($record['gtin'] ?? ''));
            $matchKey = mb_substr($number !== '' ? $number : $gtin, 0, 64);

            $unknown = self::unknownColumns($record);
            if ($unknown !== []) {
                $staged[] = self::rejectedRow($matchKey, $unknown[0], 'Unbekannte Spalte ' . $unknown[0]);
                continue;
            }
            if (isset($record['__extra__'])) {
                $staged[] = self::rejectedRow($matchKey, '', 'Die Zeile hat mehr Spalten als der Kopf.');
                continue;
            }
            if ($number === '' && $gtin === '') {
                $staged[] = self::rejectedRow($matchKey, 'article_number', 'Artikelnummer oder GTIN fehlt.');
                continue;
            }

            $proposals = [];
            $reject = self::classificationProposals($record, $sourceSystem, $proposals);
            if ($reject === null) {
                $reject = self::propertyProposal($record, $properties, $proposals);
            }
            if ($reject !== null) {
                $staged[] = self::rejectedRow($matchKey, $reject['field'], $reject['reason']);
                continue;
            }
            if ($proposals === []) {
                $staged[] = self::rejectedRow($matchKey, '', 'Die Zeile enthält kein Feld zum Einlesen.');
                continue;
            }

            $match = self::matchArticle($number, $gtin);
            if ($match['status'] === 'rejected') {
                $staged[] = self::rejectedRow($matchKey, 'gtin', $match['reason']);
                continue;
            }

            foreach ($proposals as $proposal) {
                $articleId = $match['article_id'];
                $dupKey = ($articleId !== null ? 'a' . $articleId : 'm' . $matchKey)
                    . '|' . $proposal['field_key'] . '|' . $proposal['group_code'];
                if (isset($seen[$dupKey])) {
                    if ($seen[$dupKey] === $proposal['new_value']) {
                        continue;
                    }
                    $staged[] = self::rejectedRow($matchKey, $proposal['field_key'], 'Feld doppelt: ' . $proposal['field_key']);
                    continue;
                }
                $seen[$dupKey] = $proposal['new_value'];

                $old = '';
                $status = 'unmatched';
                if ($articleId !== null) {
                    $old = self::currentValue($articleId, $proposal);
                    if ($old === '') {
                        $status = 'new';
                    } elseif ($old === $proposal['new_value']) {
                        $status = 'same';
                    } else {
                        $status = 'conflict';
                    }
                }
                $staged[] = [
                    'article_id' => $articleId,
                    'match_key' => $matchKey,
                    'field_key' => mb_substr($proposal['field_key'], 0, 64),
                    'group_code' => mb_substr($proposal['group_code'], 0, 64),
                    'old_value' => $old === '' ? null : $old,
                    'new_value' => $proposal['new_value'],
                    'row_status' => $status,
                    'reject_reason' => '',
                ];
            }
        }

        return $staged;
    }

    /**
     * @param array<string, string> $record
     * @return list<string>
     */
    private static function unknownColumns(array $record): array
    {
        $unknown = [];
        foreach (array_keys($record) as $key) {
            if (str_starts_with($key, '__')) {
                if (str_starts_with($key, '__bad_')) {
                    $unknown[] = substr($key, 6);
                }
                continue;
            }
            if (!in_array($key, self::COLUMNS, true)) {
                $unknown[] = $key;
            }
        }

        return $unknown;
    }

    /**
     * @param array<string, string> $record
     * @param list<array{field_key: string, group_code: string, new_value: string, property_id: int}> $proposals
     * @return array{field: string, reason: string}|null
     */
    private static function classificationProposals(array $record, string $sourceSystem, array &$proposals): ?array
    {
        $system = strtolower(trim((string) ($record['class_system'] ?? '')));
        $code = trim((string) ($record['class_code'] ?? ''));
        $label = trim((string) ($record['class_label'] ?? ''));
        if ($system === '' && $code === '' && $label === '') {
            return null;
        }
        if ($system !== '' && !in_array($system, CalendarArticleRepository::CLASS_SYSTEMS, true)) {
            return ['field' => 'class_system', 'reason' => 'Ungültiges System in Spalte class_system'];
        }
        if (mb_strlen($code) > 64) {
            return ['field' => 'class_code', 'reason' => 'Zu langer Wert in Spalte class_code'];
        }
        if (mb_strlen($label) > 191) {
            return ['field' => 'class_label', 'reason' => 'Zu langer Wert in Spalte class_label'];
        }
        $effectiveSystem = $system !== '' ? $system : $sourceSystem;
        if (($code !== '' || $label !== '') && $effectiveSystem === '') {
            return ['field' => 'class_system', 'reason' => 'Klassifikation ohne System in Spalte class_system'];
        }
        if ($system !== '') {
            $proposals[] = [
                'field_key' => 'class_system',
                'group_code' => '',
                'new_value' => $system,
                'property_id' => 0,
            ];
        }
        if ($code !== '') {
            $proposals[] = [
                'field_key' => 'class_code',
                'group_code' => '',
                'new_value' => $code,
                'property_id' => 0,
            ];
        }
        if ($label !== '') {
            $proposals[] = [
                'field_key' => 'class_label',
                'group_code' => '',
                'new_value' => $label,
                'property_id' => 0,
            ];
        }

        return null;
    }

    /**
     * @param array<string, string> $record
     * @param array{by_code: array<string, list<array<string, mixed>>>, active_codes: array<string, int>} $properties
     * @param list<array{field_key: string, group_code: string, new_value: string, property_id: int}> $proposals
     * @return array{field: string, reason: string}|null
     */
    private static function propertyProposal(array $record, array $properties, array &$proposals): ?array
    {
        $code = ArticlePropertyRepository::normalizeCode((string) ($record['property_code'] ?? ''));
        $groupCode = ArticlePropertyRepository::normalizeCode((string) ($record['group_code'] ?? ''));
        $value = trim((string) ($record['property_value'] ?? ''));
        if ($code === '' && $value === '' && $groupCode === '') {
            return null;
        }
        if ($code === '') {
            return ['field' => 'property_code', 'reason' => 'Merkmal-Code fehlt in Spalte property_code'];
        }
        if ($value === '') {
            return null;
        }

        $candidates = $properties['by_code'][$code] ?? [];
        if ($candidates === []) {
            return ['field' => 'property_code', 'reason' => 'Unbekannter Merkmal-Code in Spalte property_code'];
        }
        if ($groupCode !== '') {
            $candidates = array_values(array_filter(
                $candidates,
                static fn (array $prop): bool => (string) ($prop['group_code'] ?? '') === $groupCode
            ));
            if ($candidates === []) {
                return ['field' => 'group_code', 'reason' => 'Unbekannte Gruppe in Spalte group_code'];
            }
        }

        $active = array_values(array_filter(
            $candidates,
            static fn (array $prop): bool => !empty($prop['group_instance_active'])
        ));
        if ($active === []) {
            return ['field' => 'property_code', 'reason' => 'Merkmal einer inaktiven Gruppe'];
        }
        if ($groupCode === '' && count($active) > 1) {
            return ['field' => 'group_code', 'reason' => 'Gruppe fehlt in Spalte group_code'];
        }
        $prop = $active[0];
        $type = (string) ($prop['data_type'] ?? ArticlePropertyRepository::TYPE_TEXT);
        try {
            $packed = ArticlePropertyRepository::packValue($type, $value);
        } catch (InvalidArgumentException) {
            return ['field' => 'property_value', 'reason' => 'Wert passt nicht zum Merkmaltyp in Spalte property_value'];
        }
        if (!empty($packed['empty'])) {
            return null;
        }
        $canonical = self::displayPacked($type, $packed);
        $allowed = is_array($prop['allowed_values'] ?? null) ? $prop['allowed_values'] : [];
        if ($allowed !== [] && ($type === ArticlePropertyRepository::TYPE_SELECT || $type === ArticlePropertyRepository::TYPE_MULTI_SELECT)) {
            $selected = $type === ArticlePropertyRepository::TYPE_MULTI_SELECT
                ? array_map('trim', explode(',', $canonical))
                : [$canonical];
            foreach ($selected as $item) {
                if ($item !== '' && !in_array($item, array_map('strval', $allowed), true)) {
                    return ['field' => 'property_value', 'reason' => 'Wert passt nicht zum Merkmaltyp in Spalte property_value'];
                }
            }
        }
        if ($type === ArticlePropertyRepository::TYPE_INTEGER || $type === ArticlePropertyRepository::TYPE_DECIMAL) {
            $num = $type === ArticlePropertyRepository::TYPE_INTEGER
                ? (float) ($packed['value_integer'] ?? 0)
                : (float) ($packed['value_decimal'] ?? 0);
            $min = $prop['min_value'] ?? null;
            $max = $prop['max_value'] ?? null;
            if ($min !== null && $num < (float) $min) {
                return ['field' => 'property_value', 'reason' => 'Wert passt nicht zum Merkmaltyp in Spalte property_value'];
            }
            if ($max !== null && $num > (float) $max) {
                return ['field' => 'property_value', 'reason' => 'Wert passt nicht zum Merkmaltyp in Spalte property_value'];
            }
        }

        $proposals[] = [
            'field_key' => $code,
            'group_code' => (string) ($prop['group_code'] ?? ''),
            'new_value' => $canonical,
            'property_id' => (int) ($prop['id'] ?? 0),
        ];

        return null;
    }

    /**
     * @return array{by_code: array<string, list<array<string, mixed>>>, active_codes: array<string, int>}
     */
    private static function propertyIndex(): array
    {
        $byCode = [];
        if (!ArticlePropertyRepository::tablesReady()) {
            return ['by_code' => [], 'active_codes' => []];
        }
        foreach (ArticlePropertyRepository::listProperties(null, false) as $prop) {
            $code = (string) ($prop['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $byCode[$code][] = $prop;
        }

        return ['by_code' => $byCode, 'active_codes' => []];
    }

    /**
     * @return array{status: string, article_id: ?int, reason: string}
     */
    private static function matchArticle(string $number, string $gtin): array
    {
        if ($number !== '') {
            $articleId = CalendarArticleRepository::findIdByArticleNumber($number);
            if ($gtin !== '') {
                $gtinIds = self::idsByGtin($gtin);
                if (count($gtinIds) > 1) {
                    return ['status' => 'rejected', 'article_id' => null, 'reason' => 'GTIN ' . $gtin . ' trifft mehrere Artikel'];
                }
                if (count($gtinIds) === 1 && $articleId !== null && $gtinIds[0] !== $articleId) {
                    return ['status' => 'rejected', 'article_id' => null, 'reason' => 'Nummer und GTIN zeigen auf verschiedene Artikel'];
                }
            }
            if ($articleId === null) {
                return ['status' => 'unmatched', 'article_id' => null, 'reason' => ''];
            }

            return ['status' => 'matched', 'article_id' => $articleId, 'reason' => ''];
        }

        $gtinIds = self::idsByGtin($gtin);
        if (count($gtinIds) > 1) {
            return ['status' => 'rejected', 'article_id' => null, 'reason' => 'GTIN ' . $gtin . ' trifft mehrere Artikel'];
        }
        if ($gtinIds === []) {
            return ['status' => 'unmatched', 'article_id' => null, 'reason' => ''];
        }

        return ['status' => 'matched', 'article_id' => $gtinIds[0], 'reason' => ''];
    }

    /**
     * @return list<int>
     */
    private static function idsByGtin(string $gtin): array
    {
        $gtin = trim($gtin);
        if ($gtin === '') {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_calendar_articles WHERE gtin = :gtin ORDER BY id ASC'
        );
        $stmt->execute(['gtin' => $gtin]);
        $ids = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $ids[] = (int) ($row['id'] ?? 0);
        }

        return array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
    }

    /**
     * @param array{field_key: string, group_code: string, new_value: string, property_id: int} $proposal
     */
    private static function currentValue(int $articleId, array $proposal): string
    {
        if (in_array($proposal['field_key'], self::CLASS_FIELDS, true)) {
            $article = CalendarArticleRepository::findById($articleId);
            if ($article === null) {
                return '';
            }

            return trim((string) ($article[$proposal['field_key']] ?? ''));
        }
        $propertyId = (int) $proposal['property_id'];
        if ($propertyId < 1) {
            return '';
        }
        foreach (ArticlePropertyRepository::valuesForArticle($articleId, false) as $row) {
            if ((int) ($row['property_id'] ?? 0) !== $propertyId) {
                continue;
            }
            $type = (string) ($row['data_type'] ?? ArticlePropertyRepository::TYPE_TEXT);

            return self::displayStored($type, $row['value'] ?? null);
        }

        return '';
    }

    /**
     * @param array{empty: bool, value_text: ?string, value_integer: ?int, value_decimal: ?string, value_boolean: ?int, value_date: ?string, value_json: ?string} $packed
     */
    private static function displayPacked(string $type, array $packed): string
    {
        return match ($type) {
            ArticlePropertyRepository::TYPE_INTEGER => (string) (int) ($packed['value_integer'] ?? 0),
            ArticlePropertyRepository::TYPE_DECIMAL => self::trimDecimal((string) ($packed['value_decimal'] ?? '')),
            ArticlePropertyRepository::TYPE_BOOLEAN => ((int) ($packed['value_boolean'] ?? 0) === 1) ? 'Ja' : 'Nein',
            ArticlePropertyRepository::TYPE_DATE => (string) ($packed['value_date'] ?? ''),
            ArticlePropertyRepository::TYPE_SELECT => (string) ($packed['value_text'] ?? ''),
            ArticlePropertyRepository::TYPE_MULTI_SELECT => self::displayMulti($packed['value_json'] ?? null),
            default => (string) ($packed['value_text'] ?? ''),
        };
    }

    private static function displayStored(string $type, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($type === ArticlePropertyRepository::TYPE_BOOLEAN) {
            return !empty($value) ? 'Ja' : 'Nein';
        }
        if ($type === ArticlePropertyRepository::TYPE_MULTI_SELECT && is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }
        if ($type === ArticlePropertyRepository::TYPE_DECIMAL) {
            return self::trimDecimal((string) $value);
        }

        return trim((string) $value);
    }

    private static function displayMulti(?string $json): string
    {
        if ($json === null || $json === '') {
            return '';
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return '';
        }

        return implode(', ', array_map('strval', $decoded));
    }

    private static function trimDecimal(string $raw): string
    {
        $normalized = str_replace(',', '.', trim($raw));
        if ($normalized === '' || !is_numeric($normalized)) {
            return trim($raw);
        }
        $trimmed = rtrim(rtrim(number_format((float) $normalized, 6, '.', ''), '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    /**
     * @return array{article_id: ?int, match_key: string, field_key: string, group_code: string, old_value: ?string, new_value: ?string, row_status: string, reject_reason: string}
     */
    private static function rejectedRow(string $matchKey, string $fieldKey, string $reason): array
    {
        return [
            'article_id' => null,
            'match_key' => mb_substr($matchKey, 0, 64),
            'field_key' => mb_substr($fieldKey, 0, 64),
            'group_code' => '',
            'old_value' => null,
            'new_value' => null,
            'row_status' => 'rejected',
            'reject_reason' => mb_substr($reason, 0, 191),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function requirePreview(int $importId): array
    {
        if ($importId < 1 || !self::tablesReady()) {
            throw new InvalidArgumentException('Der Importlauf fehlt.');
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, source_system, file_name, status, created_at, created_by
             FROM dg_article_standard_imports
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $importId]);
        $import = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($import)) {
            throw new InvalidArgumentException('Der Importlauf fehlt.');
        }
        if ((string) ($import['status'] ?? '') !== 'preview') {
            throw new InvalidArgumentException('Dieser Lauf ist nicht mehr offen.');
        }

        return $import;
    }

    private static function countStatus(int $importId, string $status): int
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM dg_article_standard_import_rows
             WHERE import_id = :id AND row_status = :status'
        );
        $stmt->execute(['id' => $importId, 'status' => $status]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function applyRow(array $row, ?int $userId): void
    {
        $rowId = (int) ($row['id'] ?? 0);
        $articleId = (int) ($row['article_id'] ?? 0);
        $fieldKey = trim((string) ($row['field_key'] ?? ''));
        $groupCode = trim((string) ($row['group_code'] ?? ''));
        $newValue = trim((string) ($row['new_value'] ?? ''));
        $oldValue = trim((string) ($row['old_value'] ?? ''));
        if ($rowId < 1 || $articleId < 1 || $fieldKey === '' || $newValue === '') {
            throw new InvalidArgumentException('Die Zeile kann nicht übernommen werden.');
        }

        $current = self::currentStoredValue($articleId, $fieldKey, $groupCode);
        if ($current !== $oldValue && $current !== $newValue) {
            throw new InvalidArgumentException('Der Artikel hat sich seit der Prüfliste geändert. Bitte die Datei erneut einlesen.');
        }

        if ($current !== $newValue) {
            if (in_array($fieldKey, self::CLASS_FIELDS, true)) {
                CalendarArticleRepository::applyClassificationField($articleId, $fieldKey, $newValue, $userId);
            } else {
                $property = ArticlePropertyRepository::findActiveProperty($fieldKey, $groupCode);
                if ($property === null) {
                    throw new InvalidArgumentException('Das Merkmal gehört zu keiner aktiven Gruppe.');
                }
                ArticlePropertyRepository::setValue($articleId, (int) ($property['id'] ?? 0), $newValue);
            }
        }

        Database::pdo()->prepare(
            "UPDATE dg_article_standard_import_rows
             SET row_status = 'applied'
             WHERE id = :id AND row_status IN ('new', 'conflict')"
        )->execute(['id' => $rowId]);
    }

    private static function currentStoredValue(int $articleId, string $fieldKey, string $groupCode): string
    {
        if (in_array($fieldKey, self::CLASS_FIELDS, true)) {
            $article = CalendarArticleRepository::findById($articleId);
            if ($article === null) {
                return '';
            }

            return trim((string) ($article[$fieldKey] ?? ''));
        }
        $property = ArticlePropertyRepository::findActiveProperty($fieldKey, $groupCode);
        if ($property === null) {
            throw new InvalidArgumentException('Das Merkmal gehört zu keiner aktiven Gruppe.');
        }
        $type = (string) ($property['data_type'] ?? ArticlePropertyRepository::TYPE_TEXT);
        foreach (ArticlePropertyRepository::valuesForArticle($articleId, false) as $valueRow) {
            if ((int) ($valueRow['property_id'] ?? 0) !== (int) ($property['id'] ?? 0)) {
                continue;
            }

            return self::displayStored($type, $valueRow['value'] ?? null);
        }

        return '';
    }

    private static function safeFileName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = trim($base);
        if ($base === '' || $base === '.' || $base === '..') {
            throw new InvalidArgumentException('Der Dateiname fehlt.');
        }

        return mb_substr($base, 0, 191);
    }
}
