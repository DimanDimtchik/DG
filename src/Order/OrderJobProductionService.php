<?php
declare(strict_types=1);

/**
 * Arbeitsplatz, Belegung, Rezeptur-Snapshot und Linienstatus am Bearbeitungskopf.
 * Liest Maschinenplanung, vorhandene Snapshots und den Status der Fließlinie.
 * Schreibt kein Fenster, legt keinen Snapshot an, ändert keine Linienregeln
 * und rechnet keine Kapazität.
 */
final class OrderJobProductionService
{
    /** @var array<string, string> */
    private const TYPE_LABELS = [
        'production' => 'Produktion',
        'maintenance' => 'Wartung',
        'blocked' => 'Gesperrt',
        'other' => 'Sonstiges',
    ];

    /** @var array<string, string> */
    private const STATUS_LABELS = [
        'planned' => 'Geplant',
        'done' => 'Erledigt',
    ];

    public static function moduleOn(): bool
    {
        try {
            return OrderFulfillmentSettings::moduleEnabled('production');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Maschinen sind nutzbar, wenn die Rezeptur an ist und die Stammtabellen lesbar sind.
     */
    public static function machinesUsable(): bool
    {
        try {
            if (!class_exists('MenuRegistry') || !MenuRegistry::isRezepturEnabled()) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        return self::tableReady('dg_work_centers')
            && self::tableReady('dg_machine_booking_windows');
    }

    public static function visible(): bool
    {
        return self::moduleOn() && self::machinesUsable();
    }

    /**
     * Rezeptur-Snapshots sind lesbar, wenn die Rezeptur an ist und die Snapshot-Tabelle da ist.
     * Maschinenfenster sind dafür nicht nötig.
     */
    public static function snapshotsVisible(): bool
    {
        if (!self::moduleOn()) {
            return false;
        }
        try {
            if (!class_exists('MenuRegistry') || !MenuRegistry::isRezepturEnabled()) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        return self::tableReady('dg_recipes')
            && self::tableReady('dg_recipe_run_snapshots');
    }

    /**
     * Linienstatus ist lesbar, wenn die Rezeptur an ist und die Linientabellen da sind.
     * Maschinenfenster sind dafür nicht nötig.
     */
    public static function linesVisible(): bool
    {
        if (!self::moduleOn()) {
            return false;
        }
        try {
            if (!class_exists('MenuRegistry') || !MenuRegistry::isRezepturEnabled()) {
                return false;
            }
        } catch (Throwable) {
            return false;
        }

        return self::tableReady('dg_production_lines')
            && self::tableReady('dg_production_line_stations')
            && self::tableReady('dg_production_line_buffers');
    }

    /**
     * Arbeitsplätze der Artikel am Vorgang. Ohne Artikel keine Zeile.
     *
     * @return list<array{
     *   id: int,
     *   name: string,
     *   active_label: string,
     *   step_label: string
     * }>
     */
    public static function listWorkplacesForJob(int $jobId): array
    {
        if ($jobId < 1 || !self::visible()) {
            return [];
        }

        $links = self::workplaceLinks($jobId);
        if ($links === []) {
            return [];
        }

        $centers = self::workCentersById();
        $out = [];
        foreach ($links as $workCenterId => $steps) {
            $center = $centers[$workCenterId] ?? null;
            $name = is_array($center) ? trim((string) ($center['name'] ?? '')) : '';
            $active = is_array($center) && (int) ($center['is_active'] ?? 0) === 1;
            $stepLabel = implode(', ', $steps);
            $out[] = [
                'id' => $workCenterId,
                'name' => $name !== '' ? $name : 'Arbeitsplatz',
                'active_label' => $active ? 'aktiv' : 'nicht aktiv',
                'step_label' => $stepLabel !== '' ? $stepLabel : '—',
            ];
        }

        usort(
            $out,
            static function (array $left, array $right): int {
                $byName = strcasecmp((string) $left['name'], (string) $right['name']);
                if ($byName !== 0) {
                    return $byName;
                }

                return ((int) $left['id']) <=> ((int) $right['id']);
            }
        );

        return $out;
    }

    /**
     * Belegungsfenster der Arbeitsplätze dieses Vorgangs. Stornierte Fenster fehlen.
     *
     * @return list<array{
     *   id: int,
     *   work_center_id: int,
     *   workplace: string,
     *   type_label: string,
     *   title: string,
     *   period_label: string,
     *   status_label: string
     * }>
     */
    public static function listBookingsForJob(int $jobId): array
    {
        if ($jobId < 1 || !self::visible()) {
            return [];
        }

        $links = self::workplaceLinks($jobId);
        if ($links === []) {
            return [];
        }

        $centers = self::workCentersById();
        $windows = MachinePlanningRepository::listBookingWindows(null, null, null, true);
        $out = [];
        foreach ($windows as $window) {
            if (!is_array($window)) {
                continue;
            }
            $workCenterId = (int) ($window['work_center_id'] ?? 0);
            if ($workCenterId < 1 || !isset($links[$workCenterId])) {
                continue;
            }
            $status = (string) ($window['booking_status'] ?? '');
            if ($status === 'cancelled') {
                continue;
            }
            $center = $centers[$workCenterId] ?? null;
            $name = is_array($center) ? trim((string) ($center['name'] ?? '')) : '';
            $type = (string) ($window['booking_type'] ?? 'other');
            $title = trim((string) ($window['title'] ?? ''));
            $out[] = [
                'id' => (int) ($window['id'] ?? 0),
                'work_center_id' => $workCenterId,
                'workplace' => $name !== '' ? $name : 'Arbeitsplatz',
                'type_label' => self::TYPE_LABELS[$type] ?? 'Sonstiges',
                'title' => $title !== '' ? $title : '—',
                'period_label' => self::periodLabel(
                    (string) ($window['starts_at'] ?? ''),
                    (string) ($window['ends_at'] ?? '')
                ),
                'status_label' => self::STATUS_LABELS[$status] ?? '—',
            ];
        }

        return $out;
    }

    /**
     * Vorhandene Rezeptur-Snapshots der Artikel am Vorgang. Legt keinen Snapshot an.
     *
     * @return list<array{
     *   id: int,
     *   recipe_id: int,
     *   recipe_title: string,
     *   kind_label: string,
     *   when_label: string
     * }>
     */
    public static function listSnapshotsForJob(int $jobId): array
    {
        if ($jobId < 1 || !self::snapshotsVisible()) {
            return [];
        }

        $articleIds = self::articleIdsForJob($jobId);
        $recipeIds = self::recipeIdsForArticles($articleIds);
        if ($recipeIds === []) {
            return [];
        }

        $titles = self::recipeTitles($recipeIds);
        $out = [];
        foreach ($recipeIds as $recipeId) {
            try {
                $rows = RecipeSnapshotRepository::listForRecipe($recipeId, 15);
            } catch (Throwable) {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $snapshotId = (int) ($row['id'] ?? 0);
                if ($snapshotId < 1) {
                    continue;
                }
                $kind = (string) ($row['kind'] ?? RecipeSnapshotRepository::KIND_SAVE);
                $title = trim((string) ($titles[$recipeId] ?? ''));
                $out[] = [
                    'id' => $snapshotId,
                    'recipe_id' => $recipeId,
                    'recipe_title' => $title !== '' ? $title : 'Rezept',
                    'kind_label' => $kind === RecipeSnapshotRepository::KIND_RUN ? 'Lauf' : 'Speichern',
                    'when_label' => self::stampLabel((string) ($row['created_at'] ?? '')),
                    'created_at' => (string) ($row['created_at'] ?? ''),
                ];
            }
        }

        usort(
            $out,
            static function (array $left, array $right): int {
                $byTime = strcmp((string) ($right['created_at'] ?? ''), (string) ($left['created_at'] ?? ''));
                if ($byTime !== 0) {
                    return $byTime;
                }

                return ((int) $right['id']) <=> ((int) $left['id']);
            }
        );

        $trimmed = [];
        foreach ($out as $row) {
            unset($row['created_at']);
            $trimmed[] = $row;
            if (count($trimmed) >= 30) {
                break;
            }
        }

        return $trimmed;
    }

    /**
     * Linien mit Bezug zu den Artikeln am Vorgang. Liest den vorhandenen Status.
     * Ändert keine Linienregel und schreibt keinen Puffer.
     *
     * @return list<array{
     *   id: int,
     *   name: string,
     *   active_label: string,
     *   relation_label: string,
     *   status_code: string,
     *   status_label: string
     * }>
     */
    public static function listLinesForJob(int $jobId): array
    {
        if ($jobId < 1 || !self::linesVisible()) {
            return [];
        }

        $articleIds = self::articleIdsForJob($jobId);
        if ($articleIds === []) {
            return [];
        }

        $recipeIds = self::recipeIdsForArticles($articleIds);
        $workplaceIds = array_map('intval', array_keys(self::workplaceLinks($jobId)));

        try {
            $lines = ProductionLineStore::listLines(false);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lineId = (int) ($line['id'] ?? 0);
            if ($lineId < 1) {
                continue;
            }

            try {
                $bundle = ProductionLineStore::getLineWithStations($lineId);
            } catch (Throwable) {
                continue;
            }
            if ($bundle === null) {
                continue;
            }

            $recipeId = (int) ($line['recipe_id'] ?? 0);
            $recipeHit = $recipeId > 0 && in_array($recipeId, $recipeIds, true);
            $stationHit = false;
            $stations = is_array($bundle['stations'] ?? null) ? $bundle['stations'] : [];
            foreach ($stations as $station) {
                if (!is_array($station)) {
                    continue;
                }
                $workCenterId = (int) ($station['work_center_id'] ?? 0);
                if ($workCenterId > 0 && in_array($workCenterId, $workplaceIds, true)) {
                    $stationHit = true;
                    break;
                }
            }
            if (!$recipeHit && !$stationHit) {
                continue;
            }

            $statusCode = '';
            try {
                $options = [];
                if (class_exists('ProductionLineStationDownGate')) {
                    $merged = ProductionLineStationDownGate::mergeIntoEvaluateOptions($stations, []);
                    $options = is_array($merged['options'] ?? null) ? $merged['options'] : [];
                }
                $eval = ProductionLineStatusService::evaluate($lineId, $options);
                if (is_array($eval)) {
                    $statusCode = (string) ($eval['line_status'] ?? '');
                }
            } catch (Throwable) {
                $statusCode = '';
            }

            $name = trim((string) ($line['name'] ?? ''));
            $active = (int) ($line['is_active'] ?? 0) === 1;
            $relation = 'Arbeitsplatz';
            if ($recipeHit && $stationHit) {
                $relation = 'Rezept und Arbeitsplatz';
            } elseif ($recipeHit) {
                $relation = 'Rezept';
            }

            $out[] = [
                'id' => $lineId,
                'name' => $name !== '' ? $name : 'Linie',
                'active_label' => $active ? 'aktiv' : 'nicht aktiv',
                'relation_label' => $relation,
                'status_code' => $statusCode,
                'status_label' => ProductionLineStatusService::lineStatusLabel($statusCode),
            ];
        }

        usort(
            $out,
            static function (array $left, array $right): int {
                $byName = strcasecmp((string) $left['name'], (string) $right['name']);
                if ($byName !== 0) {
                    return $byName;
                }

                return ((int) $left['id']) <=> ((int) $right['id']);
            }
        );

        return $out;
    }

    /**
     * @param list<int> $recipeIds
     * @return array<int, string>
     */
    private static function recipeTitles(array $recipeIds): array
    {
        if ($recipeIds === [] || !self::tableReady('dg_recipes')) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($recipeIds), '?'));
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, title FROM dg_recipes WHERE id IN (' . $placeholders . ')'
            );
            $stmt->execute($recipeIds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }

        $titles = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $titles[$id] = (string) ($row['title'] ?? '');
            }
        }

        return $titles;
    }

    /**
     * @return array<int, list<string>>
     */
    private static function workplaceLinks(int $jobId): array
    {
        $articleIds = self::articleIdsForJob($jobId);
        if ($articleIds === []) {
            return [];
        }

        $recipeIds = self::recipeIdsForArticles($articleIds);
        $links = [];

        foreach (self::routingRows($recipeIds) as $row) {
            $workCenterId = (int) ($row['work_center_id'] ?? 0);
            if ($workCenterId < 1) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            if (!isset($links[$workCenterId])) {
                $links[$workCenterId] = [];
            }
            if ($label !== '' && !in_array($label, $links[$workCenterId], true)) {
                $links[$workCenterId][] = $label;
            }
        }

        foreach (self::capacityWorkCenters($articleIds, $recipeIds) as $workCenterId) {
            if ($workCenterId < 1) {
                continue;
            }
            if (!isset($links[$workCenterId])) {
                $links[$workCenterId] = [];
            }
        }

        return $links;
    }

    /**
     * @return list<int>
     */
    private static function articleIdsForJob(int $jobId): array
    {
        $ids = [];
        foreach (self::voucherArticleIds($jobId) as $articleId) {
            $ids[$articleId] = $articleId;
        }
        foreach (self::materialArticleIds($jobId) as $articleId) {
            $ids[$articleId] = $articleId;
        }

        return array_values($ids);
    }

    /**
     * @return list<int>
     */
    private static function voucherArticleIds(int $jobId): array
    {
        if (!self::tableReady('dg_voucher_items') || !self::tableReady('dg_order_jobs')) {
            return [];
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT root_voucher_id FROM dg_order_jobs WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $jobId]);
            $rootId = (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return [];
        }
        if ($rootId < 1) {
            return [];
        }

        $voucherIds = [];
        try {
            foreach (OrderJobService::chainVouchers($rootId) as $voucher) {
                $voucherId = (int) ($voucher['id'] ?? 0);
                if ($voucherId > 0) {
                    $voucherIds[] = $voucherId;
                }
            }
        } catch (Throwable) {
            $voucherIds = [$rootId];
        }
        if ($voucherIds === []) {
            $voucherIds = [$rootId];
        }

        $placeholders = implode(',', array_fill(0, count($voucherIds), '?'));
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT DISTINCT article_id FROM dg_voucher_items
                 WHERE voucher_id IN (' . $placeholders . ') AND article_id > 0'
            );
            $stmt->execute($voucherIds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            $articleId = (int) ($row['article_id'] ?? 0);
            if ($articleId > 0) {
                $ids[] = $articleId;
            }
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private static function materialArticleIds(int $jobId): array
    {
        if (!self::tableReady('dg_order_job_material')) {
            return [];
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT DISTINCT article_id FROM dg_order_job_material
                 WHERE job_id = :job AND article_id > 0'
            );
            $stmt->execute(['job' => $jobId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            $articleId = (int) ($row['article_id'] ?? 0);
            if ($articleId > 0) {
                $ids[] = $articleId;
            }
        }

        return $ids;
    }

    /**
     * @param list<int> $articleIds
     * @return list<int>
     */
    private static function recipeIdsForArticles(array $articleIds): array
    {
        $ids = [];
        if (self::tableReady('dg_recipe_bom')) {
            foreach (self::idsByArticles(
                'SELECT DISTINCT recipe_id FROM dg_recipe_bom WHERE article_id IN (%s) AND recipe_id > 0',
                $articleIds
            ) as $recipeId) {
                $ids[$recipeId] = $recipeId;
            }
        }
        if (self::tableReady('dg_machine_capacity_profiles')) {
            foreach (self::idsByArticles(
                'SELECT DISTINCT recipe_id FROM dg_machine_capacity_profiles
                 WHERE recipe_id > 0 AND is_active = 1
                   AND (output_article_id IN (%s) OR input_article_id IN (%s))',
                $articleIds,
                true
            ) as $recipeId) {
                $ids[$recipeId] = $recipeId;
            }
        }

        return array_values($ids);
    }

    /**
     * @param list<int> $recipeIds
     * @return list<array<string, mixed>>
     */
    private static function routingRows(array $recipeIds): array
    {
        if ($recipeIds === [] || !self::tableReady('dg_recipe_routing')) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($recipeIds), '?'));
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT work_center_id, label
                 FROM dg_recipe_routing
                 WHERE recipe_id IN (' . $placeholders . ')
                 ORDER BY step_order ASC, id ASC'
            );
            $stmt->execute($recipeIds);

            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param list<int> $articleIds
     * @param list<int> $recipeIds
     * @return list<int>
     */
    private static function capacityWorkCenters(array $articleIds, array $recipeIds): array
    {
        if (!self::tableReady('dg_machine_capacity_profiles')) {
            return [];
        }

        $ids = [];
        try {
            foreach (MachinePlanningRepository::listCapacityProfiles(null, true) as $profile) {
                if (!is_array($profile)) {
                    continue;
                }
                $workCenterId = (int) ($profile['work_center_id'] ?? 0);
                if ($workCenterId < 1) {
                    continue;
                }
                $recipeId = (int) ($profile['recipe_id'] ?? 0);
                $outputId = (int) ($profile['output_article_id'] ?? 0);
                $inputId = (int) ($profile['input_article_id'] ?? 0);
                $articleHit = ($outputId > 0 && in_array($outputId, $articleIds, true))
                    || ($inputId > 0 && in_array($inputId, $articleIds, true));
                $recipeHit = $recipeId > 0 && in_array($recipeId, $recipeIds, true);
                if ($articleHit || $recipeHit) {
                    $ids[$workCenterId] = $workCenterId;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return array_values($ids);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function workCentersById(): array
    {
        $out = [];
        try {
            foreach (WorkCenterRepository::listAll(false) as $center) {
                if (!is_array($center)) {
                    continue;
                }
                $id = (int) ($center['id'] ?? 0);
                if ($id > 0) {
                    $out[$id] = $center;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return $out;
    }

    /**
     * @param list<int> $articleIds
     * @return list<int>
     */
    private static function idsByArticles(string $sqlTemplate, array $articleIds, bool $twice = false): array
    {
        if ($articleIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($articleIds), '?'));
        $sql = $twice
            ? sprintf($sqlTemplate, $placeholders, $placeholders)
            : sprintf($sqlTemplate, $placeholders);
        $params = $twice ? array_merge($articleIds, $articleIds) : $articleIds;
        try {
            $stmt = Database::pdo()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable) {
            return [];
        }

        $ids = [];
        foreach ($rows as $row) {
            $id = (int) ($row['recipe_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private static function periodLabel(string $startsAt, string $endsAt): string
    {
        $start = self::stampLabel($startsAt);
        $end = self::stampLabel($endsAt);
        if ($start === '' && $end === '') {
            return '—';
        }
        if ($start === '') {
            return $end;
        }
        if ($end === '') {
            return $start;
        }

        return $start . ' – ' . $end;
    }

    private static function stampLabel(string $value): string
    {
        $raw = trim($value);
        if ($raw === '') {
            return '';
        }
        $ts = strtotime($raw);
        if ($ts === false) {
            return $raw;
        }

        return date('d.m.Y H:i', $ts);
    }

    private static function tableReady(string $table): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        if (!preg_match('/^[a-z0-9_]+$/', $table)) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM ' . $table . ' LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
