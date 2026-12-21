<?php
declare(strict_types=1);

/**
 * Abnahme je Durchgang am Bearbeitungskopf.
 * Eintritt schreibt die Pflichtvorlage ab. Zusatz kommt am Vorgang dazu.
 * Erfüllung braucht mindestens ein Foto. Offene Pflicht sperrt den Standwechsel, außer zum Abbruch.
 * Die Abnahme bucht nicht und ändert keinen Belegstatus.
 */
final class OrderJobAcceptanceService
{
    public const LABEL_MAX = 120;
    public const ORIGIN_TEMPLATE = 'template';
    public const ORIGIN_MANUAL = 'manual';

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
     * @return array{current: array<string, mixed>|null, earlier: list<array<string, mixed>>}
     */
    public static function fileForJob(int $jobId, ?int $userId = null): array
    {
        $empty = ['current' => null, 'earlier' => []];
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

        return ['current' => $current, 'earlier' => $earlier];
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
            if (empty($item['is_fulfilled']) || (int) ($item['photo_count'] ?? 0) < 1) {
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
            $userId
        );

        $item = self::findItem($itemId);
        if ($item === null) {
            throw new RuntimeException('Zusatzkriterium nach dem Speichern nicht lesbar.');
        }

        return $item;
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
     * Kriterium erfüllen. Mindestens ein Foto muss am Kriterium hängen.
     * Optionales Upload speichert zuerst und zählt mit.
     *
     * @param array<string, mixed> $fileField $_FILES['acceptance_photo'] oder leer
     * @return array<string, mixed>
     */
    public static function fulfill(
        int $jobId,
        int $itemId,
        array $fileField = [],
        ?int $userId = null
    ): array {
        $item = self::requireOpenItem($jobId, $itemId, $userId);
        $itemId = (int) $item['id'];

        if (self::hasUpload($fileField)) {
            OrderJobAcceptancePhotoStorage::storeUpload($jobId, $itemId, $fileField, $userId);
        }

        if (OrderJobAcceptancePhotoStorage::countForItem($itemId) < 1) {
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

        $stmt = Database::pdo()->prepare(
            'SELECT id, passage_id, label, is_required, origin, is_fulfilled,
                    fulfilled_by, fulfilled_at, created_at, created_by
             FROM dg_order_job_acceptance_items
             WHERE passage_id = :passage
             ORDER BY id ASC'
        );
        $stmt->execute(['passage' => $passageId]);

        $raw = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $raw[] = $row;
        }

        $photoMap = OrderJobAcceptancePhotoStorage::mapForItems(array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            $raw
        ));

        $rows = [];
        foreach ($raw as $row) {
            $rows[] = self::normalizeItem($row, $photoMap);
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

        $stmt = Database::pdo()->prepare(
            'SELECT id, passage_id, label, is_required, origin, is_fulfilled,
                    fulfilled_by, fulfilled_at, created_at, created_by
             FROM dg_order_job_acceptance_items
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $photoMap = OrderJobAcceptancePhotoStorage::mapForItems([(int) ($row['id'] ?? 0)]);

        return self::normalizeItem($row, $photoMap);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, list<array<string, mixed>>> $photoMap
     * @return array<string, mixed>
     */
    private static function normalizeItem(array $row, array $photoMap = []): array
    {
        $required = (int) ($row['is_required'] ?? 0) === 1;
        $origin = (string) ($row['origin'] ?? '');
        $fulfilled = (int) ($row['is_fulfilled'] ?? 0) === 1;
        $itemId = (int) ($row['id'] ?? 0);
        $photos = $photoMap[$itemId] ?? [];

        return [
            'id' => $itemId,
            'passage_id' => (int) ($row['passage_id'] ?? 0),
            'label' => (string) ($row['label'] ?? ''),
            'is_required' => $required,
            'kind_label' => $required ? 'Pflicht' : 'Zusatz',
            'origin' => $origin,
            'is_fulfilled' => $fulfilled,
            'status_label' => $fulfilled ? 'Erfüllt' : 'Offen',
            'fulfilled_by' => (int) ($row['fulfilled_by'] ?? 0),
            'fulfilled_at' => (string) ($row['fulfilled_at'] ?? ''),
            'photos' => $photos,
            'photo_count' => count($photos),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'created_by' => (int) ($row['created_by'] ?? 0),
        ];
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
        foreach (self::requiredTemplateLabels($status) as $label) {
            self::insertItem($passageId, $label, true, self::ORIGIN_TEMPLATE, $userId);
        }
    }

    private static function statusHasRequiredTemplate(string $status): bool
    {
        return self::requiredTemplateLabels($status) !== [];
    }

    /**
     * @return list<string>
     */
    private static function requiredTemplateLabels(string $status): array
    {
        $status = self::normalizeStatus($status);
        if ($status === '') {
            return [];
        }

        $config = OrderFulfillmentSettings::config();
        $templates = is_array($config['acceptance_templates'] ?? null)
            ? $config['acceptance_templates']
            : [];

        $labels = [];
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
            $labels[] = $label;
        }

        return $labels;
    }

    private static function insertItem(
        int $passageId,
        string $label,
        bool $required,
        string $origin,
        ?int $userId
    ): int {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_acceptance_items (
                passage_id, label, is_required, origin, created_by
            ) VALUES (
                :passage_id, :label, :is_required, :origin, :created_by
            )'
        );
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
