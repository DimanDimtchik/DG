<?php
declare(strict_types=1);

require_once __DIR__ . '/OrderJobAcceptanceFileStorage.php';
require_once __DIR__ . '/OrderJobPhotoStorage.php';

/**
 * Abnahme je Durchgang am Bearbeitungskopf.
 * Eintritt schreibt die Pflichtvorlage ab. Zusatz kommt am Vorgang dazu.
 * Foto am Kriterium, Foto als Nachweis und Datei sind getrennt einstellbar.
 * Ohne diese Einstellung verlangt das Kriterium kein Foto.
 * Fehlen die neuen Spalten noch, bleibt die bisherige Fotopflicht.
 * Offene Pflicht sperrt den Standwechsel, außer zum Abbruch.
 * Die Abnahme bucht nicht und ändert keinen Belegstatus.
 */
final class OrderJobAcceptanceService
{
    public const LABEL_MAX = 120;
    public const ORIGIN_TEMPLATE = 'template';
    public const ORIGIN_MANUAL = 'manual';
    public const PROOF_CONFIRM = 'confirm';
    public const PROOF_PHOTO = 'photo';
    public const PROOF_FILE = 'file';

    private static ?bool $proofColumnsReady = null;

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('checklist');
        } catch (Throwable) {
            return false;
        }
    }

    public static function tablesReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_passages LIMIT 1');
            Database::pdo()->query('SELECT 1 FROM dg_order_job_acceptance_items LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function proofColumnsReady(): bool
    {
        if (self::$proofColumnsReady !== null) {
            return self::$proofColumnsReady;
        }
        if (!self::tablesReady()) {
            self::$proofColumnsReady = false;

            return false;
        }
        try {
            Database::pdo()->query(
                'SELECT proof_kind, requires_photo, requires_file FROM dg_order_job_acceptance_items LIMIT 1'
            );
            self::$proofColumnsReady = true;
        } catch (Throwable) {
            self::$proofColumnsReady = false;
        }

        return self::$proofColumnsReady;
    }

    /**
     * Neuer Eintritt in einen Stand. Der bisherige Durchgang endet und bleibt lesbar.
     * Fehlen die Tabellen noch, bleibt der Kopf ohne Durchgang.
     */
    public static function beginPassage(int $jobId, string $status, ?int $userId = null): void
    {
        if ($jobId < 1 || !self::tablesReady()) {
            return;
        }

        $status = self::normalizeStatus($status);
        if ($status === '') {
            return;
        }

        $pdo = Database::pdo();
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            self::endOpenPassages($jobId);
            $passageId = self::insertPassage($jobId, $status, $userId);
            self::copyTemplates($passageId, $status, $userId);
            if ($ownTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bestehender Kopf ohne Durchgang beginnt ihn beim ersten Öffnen der Abnahme.
     * Nur für den aktuellen Stand. Kein Nachtrag früherer Stände.
     */
    public static function ensureCurrentPassage(int $jobId, ?int $userId = null): void
    {
        if ($jobId < 1 || !self::moduleOn() || !self::tablesReady()) {
            return;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return;
        }
        if (self::openPassage($jobId) !== null) {
            return;
        }

        self::beginPassage($jobId, (string) ($job['fulfillment_status'] ?? ''), $userId);
    }

    /**
     * Akte: aktueller Durchgang und frühere Durchgänge. Legt den fehlenden aktuellen Durchgang an.
     *
     * @return array{current: array<string, mixed>|null, earlier: list<array<string, mixed>>, job_photos: list<array<string, mixed>>}
     */
    public static function fileForJob(int $jobId, ?int $userId = null): array
    {
        $empty = ['current' => null, 'earlier' => [], 'job_photos' => []];
        if ($jobId < 1 || !self::moduleOn() || !self::tablesReady()) {
            return $empty;
        }

        self::ensureCurrentPassage($jobId, $userId);

        $current = null;
        $earlier = [];
        foreach (self::listPassages($jobId) as $passage) {
            if (!empty($passage['current'])) {
                $current = $passage;
                continue;
            }
            $earlier[] = $passage;
        }

        return [
            'current' => $current,
            'earlier' => $earlier,
            'job_photos' => OrderJobPhotoStorage::listForJob($jobId),
        ];
    }

    /**
     * Offene Pflicht des aktuellen Durchgangs. Zusatz sperrt nicht.
     * Liest nur. Legt keinen Durchgang an. Baustein aus: keine Sperre.
     */
    public static function blocksStatusChange(int $jobId): bool
    {
        if ($jobId < 1 || !self::moduleOn() || !self::tablesReady()) {
            return false;
        }

        $passage = self::openPassage($jobId);
        if ($passage === null) {
            $job = OrderJobRepository::findById($jobId);
            if ($job === null) {
                return false;
            }

            return self::statusHasRequiredTemplate((string) ($job['fulfillment_status'] ?? ''));
        }

        foreach (self::listItems((int) ($passage['id'] ?? 0)) as $item) {
            if (empty($item['is_required'])) {
                continue;
            }
            if (self::itemBlocksChange($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Zusatzkriterium am aktuellen Durchgang. Pflichtzeilen bleiben unangetastet.
     *
     * @return array<string, mixed>
     */
    public static function addManual(int $jobId, string $label, ?int $userId = null): array
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Die Abnahme ist ausgeschaltet.');
        }
        if (!self::tablesReady()) {
            throw new RuntimeException('Die Abnahme ist noch nicht angelegt.');
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $label = self::normalizeLabel($label);
        if ($label === '') {
            throw new InvalidArgumentException('Bitte eine Bezeichnung eintragen.');
        }

        self::ensureCurrentPassage($jobId, $userId);
        $passage = self::openPassage($jobId);
        if ($passage === null) {
            throw new RuntimeException('Für diesen Auftrag gibt es keinen aktuellen Durchgang.');
        }

        $itemId = self::insertItem(
            (int) $passage['id'],
            $label,
            false,
            self::ORIGIN_MANUAL,
            $userId,
            [
                'proof_kind' => self::PROOF_CONFIRM,
                'requires_photo' => false,
                'requires_file' => false,
            ]
        );

        $item = self::findItem($itemId);
        if ($item === null) {
            throw new RuntimeException('Zusatzkriterium nach dem Speichern nicht lesbar.');
        }

        return $item;
    }

    /**
     * Freies Foto am Auftrag. Hängt an keinem Kriterium und erfüllt keines.
     *
     * @param array<string, mixed> $fileField $_FILES['job_photo']
     * @return array<string, mixed>
     */
    public static function attachJobPhoto(int $jobId, array $fileField, ?int $userId = null): array
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Die Abnahme ist ausgeschaltet.');
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        return OrderJobPhotoStorage::storeUpload($jobId, $fileField, $userId);
    }

    /**
     * Foto am Kriterium des aktuellen Durchgangs anhängen. Erfüllt nicht selbst.
     *
     * @param array<string, mixed> $fileField $_FILES['acceptance_photo']
     * @return array<string, mixed>
     */
    public static function attachPhoto(int $jobId, int $itemId, array $fileField, ?int $userId = null): array
    {
        $item = self::requireOpenItem($jobId, $itemId, $userId);

        return OrderJobAcceptancePhotoStorage::storeUpload(
            $jobId,
            (int) $item['id'],
            $fileField,
            $userId
        );
    }

    /**
     * Datei am Kriterium. Nur wenn das Kriterium die Datei verlangt.
     *
     * @param array<string, mixed> $fileField $_FILES['acceptance_file']
     * @return array<string, mixed>
     */
    public static function attachFile(int $jobId, int $itemId, array $fileField, ?int $userId = null): array
    {
        $item = self::requireOpenItem($jobId, $itemId, $userId);
        if (empty($item['requires_file'])) {
            throw new InvalidArgumentException('Dieses Kriterium verlangt keine Datei.');
        }

        return OrderJobAcceptanceFileStorage::storeUpload(
            $jobId,
            (int) $item['id'],
            $fileField,
            $userId
        );
    }

    /**
     * Kriterium erfüllen. Foto oder Datei nur, wenn das Kriterium sie verlangt.
     * Optionales Upload speichert zuerst und zählt mit.
     *
     * @param array<string, mixed> $fileField $_FILES['acceptance_photo'] oder leer
     * @param array<string, mixed> $documentField $_FILES['acceptance_file'] oder leer
     * @return array<string, mixed>
     */
    public static function fulfill(
        int $jobId,
        int $itemId,
        array $fileField = [],
        ?int $userId = null,
        array $documentField = []
    ): array {
        $item = self::requireOpenItem($jobId, $itemId, $userId);
        $itemId = (int) $item['id'];

        if (self::hasUpload($fileField)) {
            OrderJobAcceptancePhotoStorage::storeUpload($jobId, $itemId, $fileField, $userId);
        }
        if (self::hasUpload($documentField)) {
            if (empty($item['requires_file'])) {
                throw new InvalidArgumentException('Dieses Kriterium verlangt keine Datei.');
            }
            OrderJobAcceptanceFileStorage::storeUpload($jobId, $itemId, $documentField, $userId);
        }

        if (self::itemNeedsFile($item) && OrderJobAcceptanceFileStorage::countForItem($itemId) < 1) {
            throw new InvalidArgumentException('Erfüllung braucht die Datei.');
        }
        if (self::itemNeedsPhoto($item) && OrderJobAcceptancePhotoStorage::countForItem($itemId) < 1) {
            throw new InvalidArgumentException('Erfüllung braucht mindestens ein Foto.');
        }

        if (!empty($item['is_fulfilled'])) {
            $fresh = self::findItem($itemId);
            if ($fresh === null) {
                throw new RuntimeException('Kriterium nach dem Speichern nicht lesbar.');
            }

            return $fresh;
        }

        $stmt = Database::pdo()->prepare(
            'UPDATE dg_order_job_acceptance_items
             SET is_fulfilled = 1,
                 fulfilled_by = :fulfilled_by,
                 fulfilled_at = CURRENT_TIMESTAMP
             WHERE id = :id AND is_fulfilled = 0'
        );
        if ($userId !== null && $userId > 0) {
            $stmt->bindValue('fulfilled_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('fulfilled_by', null, PDO::PARAM_NULL);
        }
        $stmt->bindValue('id', $itemId, PDO::PARAM_INT);
        $stmt->execute();

        $fresh = self::findItem($itemId);
        if ($fresh === null || empty($fresh['is_fulfilled'])) {
            throw new RuntimeException('Erfüllung konnte nicht gespeichert werden.');
        }

        return $fresh;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listPassages(int $jobId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, fulfillment_status, started_at, ended_at, created_at, created_by
             FROM dg_order_job_passages
             WHERE job_id = :job
             ORDER BY id ASC'
        );
        $stmt->execute(['job' => $jobId]);

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $passageId = (int) ($row['id'] ?? 0);
            $status = (string) ($row['fulfillment_status'] ?? '');
            $ended = self::nullableText($row['ended_at'] ?? null);
            $rows[] = [
                'id' => $passageId,
                'job_id' => (int) ($row['job_id'] ?? 0),
                'fulfillment_status' => $status,
                'status_label' => OrderJobService::catalogStatusLabel($status),
                'started_at' => (string) ($row['started_at'] ?? ''),
                'ended_at' => $ended ?? '',
                'current' => $ended === null,
                'items' => self::listItems($passageId),
            ];
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listItems(int $passageId): array
    {
        if ($passageId < 1) {
            return [];
        }

        $columns = self::proofColumnsReady()
            ? 'id, passage_id, label, is_required, origin, proof_kind, requires_photo, requires_file, is_fulfilled,
                    fulfilled_by, fulfilled_at, created_at, created_by'
            : 'id, passage_id, label, is_required, origin, is_fulfilled,
                    fulfilled_by, fulfilled_at, created_at, created_by';
        $stmt = Database::pdo()->prepare(
            "SELECT {$columns}
             FROM dg_order_job_acceptance_items
             WHERE passage_id = :passage
             ORDER BY id ASC"
        );
        $stmt->execute(['passage' => $passageId]);

        $raw = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $raw[] = $row;
        }

        $itemIds = array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            $raw
        );
        $photoMap = OrderJobAcceptancePhotoStorage::mapForItems($itemIds);
        $fileMap = OrderJobAcceptanceFileStorage::mapForItems($itemIds);

        $rows = [];
        foreach ($raw as $row) {
            $rows[] = self::normalizeItem($row, $photoMap, $fileMap);
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findItem(int $itemId): ?array
    {
        if ($itemId < 1) {
            return null;
        }

        $columns = self::proofColumnsReady()
            ? 'id, passage_id, label, is_required, origin, proof_kind, requires_photo, requires_file, is_fulfilled,
                    fulfilled_by, fulfilled_at, created_at, created_by'
            : 'id, passage_id, label, is_required, origin, is_fulfilled,
                    fulfilled_by, fulfilled_at, created_at, created_by';
        $stmt = Database::pdo()->prepare(
            "SELECT {$columns}
             FROM dg_order_job_acceptance_items
             WHERE id = :id
             LIMIT 1"
        );
        $stmt->execute(['id' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $itemId = (int) ($row['id'] ?? 0);
        $photoMap = OrderJobAcceptancePhotoStorage::mapForItems([$itemId]);
        $fileMap = OrderJobAcceptanceFileStorage::mapForItems([$itemId]);

        return self::normalizeItem($row, $photoMap, $fileMap);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, list<array<string, mixed>>> $photoMap
     * @param array<int, list<array<string, mixed>>> $fileMap
     * @return array<string, mixed>
     */
    private static function normalizeItem(array $row, array $photoMap = [], array $fileMap = []): array
    {
        $required = (int) ($row['is_required'] ?? 0) === 1;
        $origin = (string) ($row['origin'] ?? '');
        $fulfilled = (int) ($row['is_fulfilled'] ?? 0) === 1;
        $itemId = (int) ($row['id'] ?? 0);
        $photos = $photoMap[$itemId] ?? [];
        $files = $fileMap[$itemId] ?? [];
        $legacy = !self::proofColumnsReady();
        $proof = $legacy
            ? [
                'proof_kind' => self::PROOF_PHOTO,
                'requires_photo' => true,
                'requires_file' => false,
            ]
            : OrderFulfillmentSettings::normalizeAcceptanceProof($row);
        $kindLabels = OrderFulfillmentSettings::acceptanceProofKindLabels();

        return [
            'id' => $itemId,
            'passage_id' => (int) ($row['passage_id'] ?? 0),
            'label' => (string) ($row['label'] ?? ''),
            'is_required' => $required,
            'kind_label' => $required ? 'Pflicht' : 'Zusatz',
            'origin' => $origin,
            'proof_kind' => $proof['proof_kind'],
            'proof_kind_label' => $kindLabels[$proof['proof_kind']] ?? 'Bestätigung',
            'requires_photo' => $proof['requires_photo'],
            'requires_file' => $proof['requires_file'],
            'is_fulfilled' => $fulfilled,
            'status_label' => $fulfilled ? 'Erfüllt' : 'Offen',
            'fulfilled_by' => (int) ($row['fulfilled_by'] ?? 0),
            'fulfilled_at' => (string) ($row['fulfilled_at'] ?? ''),
            'photos' => $photos,
            'photo_count' => count($photos),
            'files' => $files,
            'file_count' => count($files),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function itemNeedsPhoto(array $item): bool
    {
        if (!self::proofColumnsReady()) {
            return true;
        }

        return !empty($item['requires_photo']) || (string) ($item['proof_kind'] ?? '') === self::PROOF_PHOTO;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function itemNeedsFile(array $item): bool
    {
        if (!self::proofColumnsReady()) {
            return false;
        }

        return !empty($item['requires_file']) || (string) ($item['proof_kind'] ?? '') === self::PROOF_FILE;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function itemBlocksChange(array $item): bool
    {
        if (empty($item['is_fulfilled'])) {
            return true;
        }
        if (self::itemNeedsPhoto($item) && (int) ($item['photo_count'] ?? 0) < 1) {
            return true;
        }
        if (self::itemNeedsFile($item) && (int) ($item['file_count'] ?? 0) < 1) {
            return true;
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private static function requireOpenItem(int $jobId, int $itemId, ?int $userId): array
    {
        if (!self::moduleOn()) {
            throw new InvalidArgumentException('Die Abnahme ist ausgeschaltet.');
        }
        if (!self::tablesReady()) {
            throw new RuntimeException('Die Abnahme ist noch nicht angelegt.');
        }
        if ($itemId < 1) {
            throw new InvalidArgumentException('Kriterium fehlt.');
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        self::ensureCurrentPassage($jobId, $userId);
        $passage = self::openPassage($jobId);
        if ($passage === null) {
            throw new RuntimeException('Für diesen Auftrag gibt es keinen aktuellen Durchgang.');
        }

        $item = self::findItem($itemId);
        if ($item === null || (int) ($item['passage_id'] ?? 0) !== (int) ($passage['id'] ?? 0)) {
            throw new InvalidArgumentException('Kriterium gehört nicht zum aktuellen Durchgang.');
        }

        return $item;
    }

    /**
     * @param array<string, mixed> $fileField
     */
    private static function hasUpload(array $fileField): bool
    {
        if (!isset($fileField['name'])) {
            return false;
        }
        $err = (int) ($fileField['error'] ?? UPLOAD_ERR_NO_FILE);

        return $err !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function openPassage(int $jobId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, job_id, fulfillment_status, started_at, ended_at
             FROM dg_order_job_passages
             WHERE job_id = :job AND ended_at IS NULL
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute(['job' => $jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private static function endOpenPassages(int $jobId): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE dg_order_job_passages
             SET ended_at = CURRENT_TIMESTAMP
             WHERE job_id = :job AND ended_at IS NULL'
        );
        $stmt->execute(['job' => $jobId]);
    }

    private static function insertPassage(int $jobId, string $status, ?int $userId): int
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_passages (job_id, fulfillment_status, created_by)
             VALUES (:job_id, :fulfillment_status, :created_by)'
        );
        $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
        $stmt->bindValue('fulfillment_status', $status);
        if ($userId !== null && $userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        return (int) Database::pdo()->lastInsertId();
    }

    private static function copyTemplates(int $passageId, string $status, ?int $userId): void
    {
        foreach (self::requiredTemplateRows($status) as $row) {
            self::insertItem(
                $passageId,
                (string) ($row['label'] ?? ''),
                true,
                self::ORIGIN_TEMPLATE,
                $userId,
                $row
            );
        }
    }

    private static function statusHasRequiredTemplate(string $status): bool
    {
        return self::requiredTemplateRows($status) !== [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function requiredTemplateRows(string $status): array
    {
        $status = self::normalizeStatus($status);
        if ($status === '') {
            return [];
        }

        $config = OrderFulfillmentSettings::config();
        $templates = is_array($config['acceptance_templates'] ?? null)
            ? $config['acceptance_templates']
            : [];

        $rows = [];
        foreach ($templates as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (self::normalizeStatus((string) ($row['status_key'] ?? '')) !== $status) {
                continue;
            }
            $label = self::normalizeLabel((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $proof = OrderFulfillmentSettings::normalizeAcceptanceProof($row);
            $rows[] = [
                'label' => $label,
                'proof_kind' => $proof['proof_kind'],
                'requires_photo' => $proof['requires_photo'],
                'requires_file' => $proof['requires_file'],
            ];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $proof
     */
    private static function insertItem(
        int $passageId,
        string $label,
        bool $required,
        string $origin,
        ?int $userId,
        array $proof = []
    ): int {
        $normalized = OrderFulfillmentSettings::normalizeAcceptanceProof($proof);
        if (self::proofColumnsReady()) {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO dg_order_job_acceptance_items (
                    passage_id, label, is_required, origin, proof_kind, requires_photo, requires_file, created_by
                ) VALUES (
                    :passage_id, :label, :is_required, :origin, :proof_kind, :requires_photo, :requires_file, :created_by
                )'
            );
            $stmt->bindValue('proof_kind', $normalized['proof_kind']);
            $stmt->bindValue('requires_photo', $normalized['requires_photo'] ? 1 : 0, PDO::PARAM_INT);
            $stmt->bindValue('requires_file', $normalized['requires_file'] ? 1 : 0, PDO::PARAM_INT);
        } else {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO dg_order_job_acceptance_items (
                    passage_id, label, is_required, origin, created_by
                ) VALUES (
                    :passage_id, :label, :is_required, :origin, :created_by
                )'
            );
        }
        $stmt->bindValue('passage_id', $passageId, PDO::PARAM_INT);
        $stmt->bindValue('label', $label);
        $stmt->bindValue('is_required', $required ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue('origin', $origin);
        if ($userId !== null && $userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();

        return (int) Database::pdo()->lastInsertId();
    }

    private static function normalizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === '' || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $status)) {
            return '';
        }

        return $status;
    }

    private static function normalizeLabel(string $label): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', $label) ?? '');
        if ($label === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($label, 0, self::LABEL_MAX);
        }

        return substr($label, 0, self::LABEL_MAX);
    }

    private static function nullableText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
