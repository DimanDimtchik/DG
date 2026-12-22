<?php
declare(strict_types=1);

/** HR-Teams: Stammdaten, Mitglieder (Kontakte), Inventar. */
final class TeamRepository
{
    public const ASSET_KINDS = [
        'vehicle' => 'Fahrzeug',
        'device' => 'Gerät',
        'other' => 'Sonstiges',
    ];

    public const LOCATION_KINDS = [
        'unknown' => 'Unbekannt',
        'warehouse' => 'Lager',
        'vehicle' => 'Fahrzeug',
        'holder' => 'Beim Halter',
    ];

    /** @var list<string> */
    private const HOLDER_ROLES = ['dg_eigenmitarbeiter', 'administrator', 'mitarbeiter'];

    private static ?bool $locationSchemaReady = null;

    public static function tableReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            MigrationRunner::runPending();
            $stmt = Database::pdo()->query("SHOW TABLES LIKE 'dg_teams'");

            return $stmt !== false && $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function list(?string $departmentId = null, bool $activeOnly = false): array
    {
        if (!self::tableReady()) {
            return [];
        }
        MigrationRunner::runPending();

        $sql = 'SELECT t.*, d.name AS department_name
                FROM dg_teams t
                LEFT JOIN dg_departments d ON d.id = t.department_id';
        $where = [];
        $params = [];
        if ($departmentId !== null && $departmentId !== '') {
            $where[] = 't.department_id = :department_id';
            $params['department_id'] = $departmentId;
        }
        if ($activeOnly) {
            $where[] = 't.is_active = 1';
        }
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY d.sort_order ASC, d.name ASC, t.sort_order ASC, t.name ASC';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        while ($row = $stmt->fetch()) {
            $rows[] = self::hydrateListRow($row);
        }

        return $rows;
    }

    public static function findById(int $id): ?array
    {
        if ($id < 1 || !self::tableReady()) {
            return null;
        }
        MigrationRunner::runPending();

        $stmt = Database::pdo()->prepare(
            'SELECT t.*, d.name AS department_name
             FROM dg_teams t
             LEFT JOIN dg_departments d ON d.id = t.department_id
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $team = self::hydrateListRow($row);
        $team['members'] = self::membersForTeam($id);
        $team['assets'] = self::assetsForTeam($id);

        return $team;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function membersForTeam(int $teamId): array
    {
        if ($teamId < 1 || !self::tableReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT tm.team_id, tm.contact_id, tm.member_role,
                    c.display_name, c.company_name, c.first_name, c.last_name, c.contact_role
             FROM dg_team_members tm
             INNER JOIN dg_contacts c ON c.id = tm.contact_id
             WHERE tm.team_id = :team_id
             ORDER BY tm.member_role DESC, c.display_name ASC, c.id ASC'
        );
        $stmt->execute(['team_id' => $teamId]);
        $out = [];
        while ($row = $stmt->fetch()) {
            $out[] = [
                'team_id' => (int) $row['team_id'],
                'contact_id' => (int) $row['contact_id'],
                'member_role' => (string) $row['member_role'] === 'lead' ? 'lead' : 'member',
                'label' => self::contactLabel($row),
                'contact_role' => (string) ($row['contact_role'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function assetsForTeam(int $teamId): array
    {
        if ($teamId < 1 || !self::tableReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_team_assets WHERE team_id = :team_id ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute(['team_id' => $teamId]);
        $out = [];
        while ($row = $stmt->fetch()) {
            $kind = self::sanitizeAssetKind((string) ($row['kind'] ?? 'other'));
            $asset = [
                'id' => (int) $row['id'],
                'team_id' => (int) $row['team_id'],
                'parent_asset_id' => isset($row['parent_asset_id']) && $row['parent_asset_id'] !== null
                    ? (int) $row['parent_asset_id'] : null,
                'kind' => $kind,
                'kind_label' => self::ASSET_KINDS[$kind] ?? $kind,
                'name' => (string) ($row['name'] ?? ''),
                'inventory_no' => (string) ($row['inventory_no'] ?? ''),
                'notes' => (string) ($row['notes'] ?? ''),
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'license_plate' => '',
                'location_kind' => 'unknown',
                'stock_place_id' => null,
                'location_vehicle_id' => null,
                'holder_contact_id' => 0,
            ];
            if (self::locationSchemaReady()) {
                $asset['license_plate'] = (string) ($row['license_plate'] ?? '');
                $asset['location_kind'] = self::sanitizeLocationKind((string) ($row['location_kind'] ?? 'unknown'));
                $asset['stock_place_id'] = isset($row['stock_place_id']) && $row['stock_place_id'] !== null
                    ? (int) $row['stock_place_id'] : null;
                $asset['location_vehicle_id'] = isset($row['location_vehicle_id']) && $row['location_vehicle_id'] !== null
                    ? (int) $row['location_vehicle_id'] : null;
                $asset['holder_contact_id'] = self::openHolderContactId((int) $row['id']);
            }
            $out[] = $asset;
        }

        return $out;
    }

    public static function locationSchemaReady(): bool
    {
        if (self::$locationSchemaReady !== null) {
            return self::$locationSchemaReady;
        }
        if (!self::tableReady()) {
            self::$locationSchemaReady = false;

            return false;
        }
        try {
            Database::pdo()->query(
                'SELECT license_plate, location_kind, stock_place_id, location_vehicle_id FROM dg_team_assets WHERE 1 = 0'
            );
            Database::pdo()->query('SELECT id FROM dg_team_asset_holders WHERE 1 = 0');
            Database::pdo()->query('SELECT id FROM dg_team_asset_location_events WHERE 1 = 0');
            self::$locationSchemaReady = true;
        } catch (Throwable) {
            self::$locationSchemaReady = false;
        }

        return self::$locationSchemaReady;
    }

    /**
     * Mitarbeiter meldet den aktuellen Ort. Schreibt Ort und anhängende Historie mit Kontakt.
     * Ändert keinen Halter, keine Team-Gliederung und keinen Artikelbestand.
     *
     * @return array{
     *   history_id: int,
     *   location_kind: string,
     *   stock_place_id: int|null,
     *   location_vehicle_id: int|null
     * }
     */
    public static function reportLocationByContact(
        int $assetId,
        int $contactId,
        string $kind,
        ?int $stockPlaceId,
        ?int $locationVehicleId,
        string $note
    ): array {
        if ($assetId < 1 || $contactId < 1 || !self::locationSchemaReady()) {
            throw new InvalidArgumentException('Inventar nicht gefunden.');
        }

        $exists = Database::pdo()->prepare('SELECT id FROM dg_team_assets WHERE id = :id LIMIT 1');
        $exists->execute(['id' => $assetId]);
        if ($exists->fetchColumn() === false) {
            throw new InvalidArgumentException('Inventar nicht gefunden.');
        }

        $kind = self::sanitizeLocationKind($kind);
        if (!in_array($kind, ['warehouse', 'vehicle', 'holder'], true)) {
            throw new InvalidArgumentException('Bitte einen Ort wählen: mitgenommen, Fahrzeug oder Lagerplatz.');
        }

        $placeId = null;
        $vehicleId = null;
        if ($kind === 'warehouse') {
            $placeId = $stockPlaceId !== null ? $stockPlaceId : 0;
            if ($placeId < 1) {
                throw new InvalidArgumentException('Bitte einen Lagerplatz wählen.');
            }
            if (!self::stockPlaceExists($placeId)) {
                throw new InvalidArgumentException('Ungültiger Lagerplatz.');
            }
        } elseif ($kind === 'vehicle') {
            $vehicleId = $locationVehicleId !== null ? $locationVehicleId : 0;
            if ($vehicleId < 1 || $vehicleId === $assetId || !self::assetIsVehicle($vehicleId)) {
                throw new InvalidArgumentException('Bitte ein Fahrzeug für den Ort wählen.');
            }
        } elseif (self::openHolderContactId($assetId) < 1) {
            throw new InvalidArgumentException('Ort beim Halter braucht einen Halter.');
        }

        $note = trim($note);
        if ($note === '') {
            $note = 'Ort gemeldet';
        }
        $note = mb_substr($note, 0, 1000);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $previous = self::currentLocation($assetId);
            $pdo->prepare(
                'UPDATE dg_team_assets
                 SET location_kind = :location_kind, stock_place_id = :stock_place_id, location_vehicle_id = :location_vehicle_id
                 WHERE id = :id'
            )->execute([
                'location_kind' => $kind,
                'stock_place_id' => $placeId,
                'location_vehicle_id' => $vehicleId,
                'id' => $assetId,
            ]);
            $pdo->prepare(
                'INSERT INTO dg_team_asset_location_events
                    (team_asset_id, prev_location_kind, prev_stock_place_id, prev_location_vehicle_id,
                     location_kind, stock_place_id, location_vehicle_id, contact_id, created_by, note)
                 VALUES
                    (:team_asset_id, :prev_location_kind, :prev_stock_place_id, :prev_location_vehicle_id,
                     :location_kind, :stock_place_id, :location_vehicle_id, :contact_id, NULL, :note)'
            )->execute([
                'team_asset_id' => $assetId,
                'prev_location_kind' => $previous['location_kind'],
                'prev_stock_place_id' => $previous['stock_place_id'],
                'prev_location_vehicle_id' => $previous['location_vehicle_id'],
                'location_kind' => $kind,
                'stock_place_id' => $placeId,
                'location_vehicle_id' => $vehicleId,
                'contact_id' => $contactId,
                'note' => $note,
            ]);
            $historyId = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'history_id' => $historyId,
            'location_kind' => $kind,
            'stock_place_id' => $placeId,
            'location_vehicle_id' => $vehicleId,
        ];
    }

    /**
     * Fahrzeuge aller Teams für den aktuellen Ort. Liest nur.
     *
     * @return list<array{id: int, team_id: int, label: string}>
     */
    public static function vehicleOptions(): array
    {
        if (!self::tableReady()) {
            return [];
        }

        $plateSelect = self::locationSchemaReady() ? ', a.license_plate' : '';
        $stmt = Database::pdo()->query(
            'SELECT a.id, a.team_id, a.name, a.inventory_no' . $plateSelect . ', t.name AS team_name
             FROM dg_team_assets a
             INNER JOIN dg_teams t ON t.id = a.team_id
             WHERE a.kind = \'vehicle\'
             ORDER BY t.name ASC, a.name ASC, a.id ASC'
        );
        if ($stmt === false) {
            return [];
        }

        $out = [];
        while ($row = $stmt->fetch()) {
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'team_id' => (int) ($row['team_id'] ?? 0),
                'label' => self::vehicleLabel($row),
            ];
        }

        return $out;
    }

    /**
     * Lagerplätze der bestehenden Lagerstruktur. Liest nur.
     *
     * @return list<array{id: int, label: string}>
     */
    public static function stockPlaceOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        try {
            $stmt = Database::pdo()->query(
                'SELECT p.id, l.code AS location_code, l.name AS location_name,
                        h.code AS hall_code, s.code AS shelf_code, p.code AS place_code
                 FROM dg_stock_places p
                 INNER JOIN dg_stock_locations l ON l.id = p.location_id
                 INNER JOIN dg_stock_halls h ON h.id = p.hall_id
                 INNER JOIN dg_stock_shelves s ON s.id = p.shelf_id
                 WHERE p.is_active = 1
                 ORDER BY l.code ASC, h.code ASC, s.code ASC, p.sort_order ASC, p.code ASC'
            );
        } catch (Throwable) {
            return [];
        }
        if ($stmt === false) {
            return [];
        }

        $out = [];
        while ($row = $stmt->fetch()) {
            $location = trim((string) ($row['location_name'] ?? ''));
            if ($location === '') {
                $location = (string) ($row['location_code'] ?? '');
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'label' => 'Lager ' . $location
                    . ', Regal ' . (string) ($row['shelf_code'] ?? '')
                    . ', Platz ' . (string) ($row['place_code'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Inventar aller Teams zur Auftragszuordnung. Liest nur.
     *
     * @return list<array<string, mixed>>
     */
    public static function listAssetsForAssignment(): array
    {
        if (!self::tableReady()) {
            return [];
        }

        $stmt = Database::pdo()->query(
            'SELECT a.id, a.team_id, a.kind, a.name, a.inventory_no, t.name AS team_name
             FROM dg_team_assets a
             INNER JOIN dg_teams t ON t.id = a.team_id
             ORDER BY t.name ASC, a.sort_order ASC, a.id ASC'
        );
        if ($stmt === false) {
            return [];
        }

        $out = [];
        while ($row = $stmt->fetch()) {
            $kind = self::sanitizeAssetKind((string) ($row['kind'] ?? 'other'));
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'team_id' => (int) ($row['team_id'] ?? 0),
                'team_name' => (string) ($row['team_name'] ?? ''),
                'kind' => $kind,
                'kind_label' => self::ASSET_KINDS[$kind] ?? $kind,
                'name' => (string) ($row['name'] ?? ''),
                'inventory_no' => (string) ($row['inventory_no'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findAssetById(int $id): ?array
    {
        if ($id < 1 || !self::tableReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT a.id, a.team_id, a.kind, a.name, a.inventory_no, t.name AS team_name
             FROM dg_team_assets a
             INNER JOIN dg_teams t ON t.id = a.team_id
             WHERE a.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $kind = self::sanitizeAssetKind((string) ($row['kind'] ?? 'other'));

        return [
            'id' => (int) ($row['id'] ?? 0),
            'team_id' => (int) ($row['team_id'] ?? 0),
            'team_name' => (string) ($row['team_name'] ?? ''),
            'kind' => $kind,
            'kind_label' => self::ASSET_KINDS[$kind] ?? $kind,
            'name' => (string) ($row['name'] ?? ''),
            'inventory_no' => (string) ($row['inventory_no'] ?? ''),
        ];
    }

    /**
     * Teams eines Kontakts (für Kontaktformular).
     *
     * @return list<array<string, mixed>>
     */
    public static function teamsForContact(int $contactId): array
    {
        if ($contactId < 1 || !self::tableReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT t.id, t.name, t.department_id, d.name AS department_name, tm.member_role
             FROM dg_team_members tm
             INNER JOIN dg_teams t ON t.id = tm.team_id
             LEFT JOIN dg_departments d ON d.id = t.department_id
             WHERE tm.contact_id = :cid
             ORDER BY d.name ASC, t.name ASC'
        );
        $stmt->execute(['cid' => $contactId]);
        $out = [];
        while ($row = $stmt->fetch()) {
            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'department_id' => (string) ($row['department_id'] ?? ''),
                'department_name' => (string) ($row['department_name'] ?? ''),
                'member_role' => (string) $row['member_role'] === 'lead' ? 'lead' : 'member',
                'member_role_label' => (string) $row['member_role'] === 'lead' ? 'Teamleitung' : 'Mitglied',
            ];
        }

        return $out;
    }

    /**
     * Kontakt-IDs, die in mindestens einem Team der Abteilung sind.
     *
     * @return list<int>
     */
    public static function contactIdsInDepartmentTeams(string $departmentId): array
    {
        if ($departmentId === '' || !self::tableReady()) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT DISTINCT tm.contact_id
             FROM dg_team_members tm
             INNER JOIN dg_teams t ON t.id = tm.team_id
             WHERE t.department_id = :department_id'
        );
        $stmt->execute(['department_id' => $departmentId]);
        $ids = [];
        while ($row = $stmt->fetch()) {
            $ids[] = (int) $row['contact_id'];
        }

        return $ids;
    }

    /**
     * @return array{id: int}
     */
    public static function save(array $data, ?int $id, ?int $userId): array
    {
        if (!self::tableReady()) {
            throw new RuntimeException('Team-Tabellen nicht verfügbar.');
        }
        MigrationRunner::runPending();

        $departmentId = trim((string) ($data['department_id'] ?? ''));
        if ($departmentId === '' || !DepartmentRepository::exists($departmentId)) {
            throw new InvalidArgumentException('Bitte eine gültige Abteilung wählen.');
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Teamname ist erforderlich.');
        }
        $description = trim((string) ($data['description'] ?? ''));
        $isActive = !empty($data['is_active']) ? 1 : 0;
        $sortOrder = (int) ($data['sort_order'] ?? 0);

        $pdo = Database::pdo();
        if ($id !== null && $id > 0) {
            $existing = self::findById($id);
            if ($existing === null) {
                throw new InvalidArgumentException('Team nicht gefunden.');
            }
            $postedAssets = is_array($data['assets'] ?? null) ? $data['assets'] : [];
            self::assertAssignedAssetsKept($id, $postedAssets);
            self::assertRemovableAssetsKept($id, $postedAssets);
            $pdo->prepare(
                'UPDATE dg_teams
                 SET department_id = :department_id, name = :name, description = :description,
                     is_active = :is_active, sort_order = :sort_order
                 WHERE id = :id'
            )->execute([
                'department_id' => $departmentId,
                'name' => mb_substr($name, 0, 191),
                'description' => $description !== '' ? $description : null,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
                'id' => $id,
            ]);
            $teamId = $id;
        } else {
            $pdo->prepare(
                'INSERT INTO dg_teams (department_id, name, description, is_active, sort_order, created_by)
                 VALUES (:department_id, :name, :description, :is_active, :sort_order, :created_by)'
            )->execute([
                'department_id' => $departmentId,
                'name' => mb_substr($name, 0, 191),
                'description' => $description !== '' ? $description : null,
                'is_active' => $isActive,
                'sort_order' => $sortOrder,
                'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            ]);
            $teamId = (int) $pdo->lastInsertId();
        }

        self::replaceMembers($teamId, is_array($data['members'] ?? null) ? $data['members'] : []);
        self::replaceAssets($teamId, is_array($data['assets'] ?? null) ? $data['assets'] : [], $userId);

        return ['id' => $teamId];
    }

    public static function delete(int $id): void
    {
        if ($id < 1 || !self::tableReady()) {
            return;
        }
        foreach (self::assetsForTeam($id) as $asset) {
            $assetId = (int) ($asset['id'] ?? 0);
            if (self::assetAssignedToOrder($assetId)) {
                throw new InvalidArgumentException('Das Team kann nicht gelöscht werden, solange ein Inventareintrag einem Auftrag zugeordnet ist.');
            }
            if (self::assetHasCustodyHistory($assetId) || self::assetIsLocationVehicle($assetId)) {
                throw new InvalidArgumentException('Das Team kann nicht gelöscht werden, solange Inventar einen Halter oder eine Ortshistorie hat.');
            }
        }
        Database::pdo()->prepare('DELETE FROM dg_teams WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param list<array<string, mixed>>|array<string, mixed> $members
     */
    private static function replaceMembers(int $teamId, array $members): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM dg_team_members WHERE team_id = :team_id')->execute(['team_id' => $teamId]);
        $ins = $pdo->prepare(
            'INSERT INTO dg_team_members (team_id, contact_id, member_role)
             VALUES (:team_id, :contact_id, :member_role)'
        );
        $seen = [];
        foreach ($members as $row) {
            if (!is_array($row)) {
                continue;
            }
            $contactId = (int) ($row['contact_id'] ?? 0);
            if ($contactId < 1 || isset($seen[$contactId])) {
                continue;
            }
            if (ContactRepository::findById($contactId) === null) {
                continue;
            }
            $role = (string) ($row['member_role'] ?? 'member') === 'lead' ? 'lead' : 'member';
            $ins->execute([
                'team_id' => $teamId,
                'contact_id' => $contactId,
                'member_role' => $role,
            ]);
            $seen[$contactId] = true;
        }
    }

    /**
     * @param list<array<string, mixed>>|array<string, mixed> $assets
     */
    private static function replaceAssets(int $teamId, array $assets, ?int $userId): void
    {
        $pdo = Database::pdo();
        $existingIds = [];
        $existingStmt = $pdo->prepare('SELECT id FROM dg_team_assets WHERE team_id = :team_id');
        $existingStmt->execute(['team_id' => $teamId]);
        while ($existingRow = $existingStmt->fetch()) {
            $existingIds[(int) ($existingRow['id'] ?? 0)] = true;
        }
        unset($existingIds[0]);

        $schemaReady = self::locationSchemaReady();
        if ($schemaReady) {
            self::assertPostedCustody($assets);
        }

        if ($schemaReady) {
            $ins = $pdo->prepare(
                'INSERT INTO dg_team_assets (team_id, parent_asset_id, kind, name, inventory_no, license_plate, notes, sort_order)
                 VALUES (:team_id, :parent_asset_id, :kind, :name, :inventory_no, :license_plate, :notes, :sort_order)'
            );
            $upd = $pdo->prepare(
                'UPDATE dg_team_assets
                 SET kind = :kind, name = :name, inventory_no = :inventory_no, license_plate = :license_plate,
                     notes = :notes, sort_order = :sort_order
                 WHERE id = :id AND team_id = :team_id'
            );
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO dg_team_assets (team_id, parent_asset_id, kind, name, inventory_no, notes, sort_order)
                 VALUES (:team_id, :parent_asset_id, :kind, :name, :inventory_no, :notes, :sort_order)'
            );
            $upd = $pdo->prepare(
                'UPDATE dg_team_assets
                 SET kind = :kind, name = :name, inventory_no = :inventory_no, notes = :notes, sort_order = :sort_order
                 WHERE id = :id AND team_id = :team_id'
            );
        }

        $postedKeep = [];
        foreach ($assets as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }
            $postedId = (int) ($row['id'] ?? 0);
            if ($postedId > 0 && isset($existingIds[$postedId])) {
                $postedKeep[$postedId] = true;
            }
        }
        foreach (array_keys($existingIds) as $existingId) {
            if (isset($postedKeep[$existingId])) {
                continue;
            }
            if (self::assetAssignedToOrder($existingId)) {
                throw new InvalidArgumentException('Ein Inventareintrag ist einem Auftrag zugeordnet und kann nicht entfernt werden.');
            }
            if (self::assetHasCustodyHistory($existingId) || self::assetIsLocationVehicle($existingId)) {
                throw new InvalidArgumentException('Ein Inventareintrag mit Halter oder Ortshistorie kann nicht entfernt werden.');
            }
        }

        $indexToId = [];
        $keptIds = [];
        $pendingParents = [];

        foreach (array_values($assets) as $index => $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $kind = self::sanitizeAssetKind((string) ($row['kind'] ?? 'other'));
            $inventoryNo = mb_substr(trim((string) ($row['inventory_no'] ?? '')), 0, 64);
            $licensePlate = $kind === 'vehicle'
                ? mb_substr(trim((string) ($row['license_plate'] ?? '')), 0, 32)
                : '';
            $notes = trim((string) ($row['notes'] ?? ''));
            $sortOrder = (int) ($row['sort_order'] ?? $index);
            $postedId = (int) ($row['id'] ?? 0);
            $assetId = 0;

            if ($postedId > 0 && isset($existingIds[$postedId]) && !isset($keptIds[$postedId])) {
                if ($schemaReady && $kind !== 'vehicle' && self::assetIsLocationVehicle($postedId)) {
                    throw new InvalidArgumentException('Das Fahrzeug ist noch Ort eines anderen Inventars.');
                }
                $update = [
                    'kind' => $kind,
                    'name' => mb_substr($name, 0, 191),
                    'inventory_no' => $inventoryNo,
                    'notes' => $notes !== '' ? $notes : null,
                    'sort_order' => $sortOrder,
                    'id' => $postedId,
                    'team_id' => $teamId,
                ];
                if ($schemaReady) {
                    $update['license_plate'] = $licensePlate;
                }
                $upd->execute($update);
                $assetId = $postedId;
            } else {
                $insert = [
                    'team_id' => $teamId,
                    'parent_asset_id' => null,
                    'kind' => $kind,
                    'name' => mb_substr($name, 0, 191),
                    'inventory_no' => $inventoryNo,
                    'notes' => $notes !== '' ? $notes : null,
                    'sort_order' => $sortOrder,
                ];
                if ($schemaReady) {
                    $insert['license_plate'] = $licensePlate;
                }
                $ins->execute($insert);
                $assetId = (int) $pdo->lastInsertId();
            }

            $keptIds[$assetId] = true;
            $indexToId[(string) $index] = $assetId;
            $tempKey = trim((string) ($row['temp_key'] ?? ''));
            if ($tempKey !== '') {
                $indexToId[$tempKey] = $assetId;
            }
            $pendingParents[] = [
                'id' => $assetId,
                'parent_temp' => trim((string) ($row['parent_temp'] ?? '')),
                'parent_asset_id' => (int) ($row['parent_asset_id'] ?? 0),
                'row' => $row,
                'is_new' => !($postedId > 0 && isset($existingIds[$postedId])),
            ];
        }

        $parentUpd = $pdo->prepare(
            'UPDATE dg_team_assets SET parent_asset_id = :parent WHERE id = :id AND team_id = :team_id'
        );
        $pdo->prepare('UPDATE dg_team_assets SET parent_asset_id = NULL WHERE team_id = :team_id')
            ->execute(['team_id' => $teamId]);
        foreach ($pendingParents as $pending) {
            $parentId = null;
            if ($pending['parent_temp'] !== '' && isset($indexToId[$pending['parent_temp']])) {
                $parentId = $indexToId[$pending['parent_temp']];
            } elseif ($pending['parent_asset_id'] > 0 && isset($keptIds[$pending['parent_asset_id']])) {
                $parentId = $pending['parent_asset_id'];
            }
            if ($parentId === $pending['id']) {
                $parentId = null;
            }
            $parentUpd->execute([
                'parent' => $parentId,
                'id' => $pending['id'],
                'team_id' => $teamId,
            ]);
        }

        if ($schemaReady) {
            foreach ($pendingParents as $pending) {
                self::applyCustody(
                    (int) $pending['id'],
                    is_array($pending['row'] ?? null) ? $pending['row'] : [],
                    $indexToId,
                    $keptIds,
                    $userId,
                    !empty($pending['is_new'])
                );
            }
        }

        $del = $pdo->prepare('DELETE FROM dg_team_assets WHERE id = :id AND team_id = :team_id');
        foreach (array_keys($existingIds) as $existingId) {
            if (isset($keptIds[$existingId])) {
                continue;
            }
            $del->execute(['id' => $existingId, 'team_id' => $teamId]);
        }
    }

    /**
     * @param list<array<string, mixed>>|array<string, mixed> $assets
     */
    private static function assertPostedCustody(array $assets): void
    {
        $temps = [];
        foreach (array_values($assets) as $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }
            $temp = trim((string) ($row['temp_key'] ?? ''));
            if ($temp !== '') {
                $temps[$temp] = self::sanitizeAssetKind((string) ($row['kind'] ?? 'other'));
            }
        }

        foreach ($assets as $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }
            if (!array_key_exists('location_kind', $row) && !array_key_exists('holder_contact_id', $row)) {
                continue;
            }
            $holderId = (int) ($row['holder_contact_id'] ?? 0);
            if ($holderId > 0 && !self::contactCanHold($holderId)) {
                throw new InvalidArgumentException('Dieser Kontakt kann kein Inventar halten.');
            }
            if (!array_key_exists('location_kind', $row)) {
                continue;
            }
            $kind = self::sanitizeLocationKind((string) ($row['location_kind'] ?? 'unknown'));
            if ($kind === 'warehouse') {
                $placeId = (int) ($row['stock_place_id'] ?? 0);
                if ($placeId < 1) {
                    throw new InvalidArgumentException('Bitte einen Lagerplatz wählen.');
                }
                if (!self::stockPlaceExists($placeId)) {
                    throw new InvalidArgumentException('Ungültiger Lagerplatz.');
                }
            }
            if ($kind === 'holder' && $holderId < 1) {
                throw new InvalidArgumentException('Ort beim Halter braucht einen Halter.');
            }
            if ($kind === 'vehicle') {
                $vehicleTemp = trim((string) ($row['location_vehicle_temp'] ?? ''));
                $vehicleId = (int) ($row['location_vehicle_id'] ?? 0);
                $vehicleRef = trim((string) ($row['location_vehicle_ref'] ?? ''));
                if ($vehicleRef !== '') {
                    if (str_starts_with($vehicleRef, 'temp:')) {
                        $vehicleTemp = substr($vehicleRef, 5);
                    } elseif (str_starts_with($vehicleRef, 'id:')) {
                        $vehicleId = (int) substr($vehicleRef, 3);
                    }
                }
                if ($vehicleTemp === '' && $vehicleId < 1) {
                    throw new InvalidArgumentException('Bitte ein Fahrzeug für den Ort wählen.');
                }
                if ($vehicleTemp !== '' && (($temps[$vehicleTemp] ?? '') !== 'vehicle')) {
                    throw new InvalidArgumentException('Ungültiges Fahrzeug für den Ort.');
                }
                if ($vehicleTemp === '' && $vehicleId > 0 && !self::assetIsVehicle($vehicleId)) {
                    throw new InvalidArgumentException('Ungültiges Fahrzeug für den Ort.');
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int> $indexToId
     * @param array<int, true> $keptIds
     */
    private static function applyCustody(
        int $assetId,
        array $row,
        array $indexToId,
        array $keptIds,
        ?int $userId,
        bool $isNew
    ): void {
        if ($assetId < 1) {
            return;
        }

        $previous = self::currentLocation($assetId);
        $holderPosted = array_key_exists('holder_contact_id', $row);
        $locationPosted = array_key_exists('location_kind', $row);

        if ($holderPosted) {
            self::applyHolder($assetId, (int) ($row['holder_contact_id'] ?? 0), $userId);
        }

        if (!$locationPosted) {
            return;
        }

        $kind = self::sanitizeLocationKind((string) ($row['location_kind'] ?? 'unknown'));
        $placeId = null;
        $vehicleId = null;
        if ($kind === 'warehouse') {
            $placeId = (int) ($row['stock_place_id'] ?? 0);
        } elseif ($kind === 'vehicle') {
            $vehicleId = self::resolveLocationVehicleId($assetId, $row, $indexToId, $keptIds);
        } elseif ($kind === 'holder') {
            $holderId = $holderPosted
                ? (int) ($row['holder_contact_id'] ?? 0)
                : self::openHolderContactId($assetId);
            if ($holderId < 1) {
                throw new InvalidArgumentException('Ort beim Halter braucht einen Halter.');
            }
        }

        $same = $previous['location_kind'] === $kind
            && (int) ($previous['stock_place_id'] ?? 0) === (int) ($placeId ?? 0)
            && (int) ($previous['location_vehicle_id'] ?? 0) === (int) ($vehicleId ?? 0);
        if ($same && !$isNew) {
            return;
        }
        if ($same && $isNew && $kind === 'unknown') {
            return;
        }

        Database::pdo()->prepare(
            'UPDATE dg_team_assets
             SET location_kind = :location_kind, stock_place_id = :stock_place_id, location_vehicle_id = :location_vehicle_id
             WHERE id = :id'
        )->execute([
            'location_kind' => $kind,
            'stock_place_id' => $placeId,
            'location_vehicle_id' => $vehicleId,
            'id' => $assetId,
        ]);

        Database::pdo()->prepare(
            'INSERT INTO dg_team_asset_location_events
                (team_asset_id, prev_location_kind, prev_stock_place_id, prev_location_vehicle_id,
                 location_kind, stock_place_id, location_vehicle_id, contact_id, created_by, note)
             VALUES
                (:team_asset_id, :prev_location_kind, :prev_stock_place_id, :prev_location_vehicle_id,
                 :location_kind, :stock_place_id, :location_vehicle_id, NULL, :created_by, :note)'
        )->execute([
            'team_asset_id' => $assetId,
            'prev_location_kind' => $previous['location_kind'],
            'prev_stock_place_id' => $previous['stock_place_id'],
            'prev_location_vehicle_id' => $previous['location_vehicle_id'],
            'location_kind' => $kind,
            'stock_place_id' => $placeId,
            'location_vehicle_id' => $vehicleId,
            'created_by' => $userId !== null && $userId > 0 ? $userId : null,
            'note' => 'Ort im Büro geändert',
        ]);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, int> $indexToId
     * @param array<int, true> $keptIds
     */
    private static function resolveLocationVehicleId(int $assetId, array $row, array $indexToId, array $keptIds): int
    {
        $vehicleTemp = trim((string) ($row['location_vehicle_temp'] ?? ''));
        $vehicleId = (int) ($row['location_vehicle_id'] ?? 0);
        $vehicleRef = trim((string) ($row['location_vehicle_ref'] ?? ''));
        if ($vehicleRef !== '') {
            if (str_starts_with($vehicleRef, 'temp:')) {
                $vehicleTemp = substr($vehicleRef, 5);
                $vehicleId = 0;
            } elseif (str_starts_with($vehicleRef, 'id:')) {
                $vehicleId = (int) substr($vehicleRef, 3);
                $vehicleTemp = '';
            }
        }
        if ($vehicleTemp !== '' && isset($indexToId[$vehicleTemp])) {
            $vehicleId = (int) $indexToId[$vehicleTemp];
        }
        if ($vehicleId < 1 || $vehicleId === $assetId || !self::assetIsVehicle($vehicleId)) {
            throw new InvalidArgumentException('Ungültiges Fahrzeug für den Ort.');
        }
        if ($vehicleTemp !== '' && !isset($keptIds[$vehicleId]) && !self::assetIsVehicle($vehicleId)) {
            throw new InvalidArgumentException('Ungültiges Fahrzeug für den Ort.');
        }

        return $vehicleId;
    }

    private static function applyHolder(int $assetId, int $contactId, ?int $userId): void
    {
        $current = self::openHolderContactId($assetId);
        if ($current === $contactId) {
            return;
        }
        $pdo = Database::pdo();
        if ($current > 0) {
            $pdo->prepare(
                'UPDATE dg_team_asset_holders
                 SET held_until = CURRENT_TIMESTAMP
                 WHERE team_asset_id = :team_asset_id AND held_until IS NULL'
            )->execute(['team_asset_id' => $assetId]);
        }
        if ($contactId < 1) {
            return;
        }
        if (!self::contactCanHold($contactId)) {
            throw new InvalidArgumentException('Dieser Kontakt kann kein Inventar halten.');
        }
        $pdo->prepare(
            'INSERT INTO dg_team_asset_holders (team_asset_id, contact_id, created_by)
             VALUES (:team_asset_id, :contact_id, :created_by)'
        )->execute([
            'team_asset_id' => $assetId,
            'contact_id' => $contactId,
            'created_by' => $userId !== null && $userId > 0 ? $userId : null,
        ]);
    }

    /**
     * @return array{location_kind: string, stock_place_id: int|null, location_vehicle_id: int|null}
     */
    private static function currentLocation(int $assetId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT location_kind, stock_place_id, location_vehicle_id FROM dg_team_assets WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $assetId]);
        $row = $stmt->fetch();
        if ($row === false) {
            return ['location_kind' => 'unknown', 'stock_place_id' => null, 'location_vehicle_id' => null];
        }

        return [
            'location_kind' => self::sanitizeLocationKind((string) ($row['location_kind'] ?? 'unknown')),
            'stock_place_id' => isset($row['stock_place_id']) && $row['stock_place_id'] !== null
                ? (int) $row['stock_place_id'] : null,
            'location_vehicle_id' => isset($row['location_vehicle_id']) && $row['location_vehicle_id'] !== null
                ? (int) $row['location_vehicle_id'] : null,
        ];
    }

    private static function openHolderContactId(int $assetId): int
    {
        if ($assetId < 1 || !self::locationSchemaReady()) {
            return 0;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT contact_id FROM dg_team_asset_holders
             WHERE team_asset_id = :team_asset_id AND held_until IS NULL
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['team_asset_id' => $assetId]);
        $contactId = $stmt->fetchColumn();

        return $contactId === false ? 0 : (int) $contactId;
    }

    private static function contactCanHold(int $contactId): bool
    {
        if ($contactId < 1) {
            return false;
        }
        $stmt = Database::pdo()->prepare('SELECT contact_role FROM dg_contacts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $contactId]);
        $role = $stmt->fetchColumn();

        return is_string($role) && in_array($role, self::HOLDER_ROLES, true);
    }

    private static function stockPlaceExists(int $placeId): bool
    {
        if ($placeId < 1) {
            return false;
        }
        try {
            $stmt = Database::pdo()->prepare('SELECT 1 FROM dg_stock_places WHERE id = :id AND is_active = 1 LIMIT 1');
            $stmt->execute(['id' => $placeId]);

            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    private static function assetIsVehicle(int $assetId): bool
    {
        if ($assetId < 1) {
            return false;
        }
        $stmt = Database::pdo()->prepare('SELECT kind FROM dg_team_assets WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $assetId]);

        return (string) $stmt->fetchColumn() === 'vehicle';
    }

    private static function assetIsLocationVehicle(int $assetId): bool
    {
        if ($assetId < 1 || !self::locationSchemaReady()) {
            return false;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT 1 FROM dg_team_assets WHERE location_vehicle_id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $assetId]);

        return $stmt->fetchColumn() !== false;
    }

    private static function assetHasCustodyHistory(int $assetId): bool
    {
        if ($assetId < 1 || !self::locationSchemaReady()) {
            return false;
        }
        $holders = Database::pdo()->prepare(
            'SELECT 1 FROM dg_team_asset_holders WHERE team_asset_id = :id LIMIT 1'
        );
        $holders->execute(['id' => $assetId]);
        if ($holders->fetchColumn() !== false) {
            return true;
        }
        $events = Database::pdo()->prepare(
            'SELECT 1 FROM dg_team_asset_location_events WHERE team_asset_id = :id LIMIT 1'
        );
        $events->execute(['id' => $assetId]);

        return $events->fetchColumn() !== false;
    }

    /**
     * @param list<array<string, mixed>>|array<string, mixed> $assets
     */
    private static function assertRemovableAssetsKept(int $teamId, array $assets): void
    {
        $kept = [];
        foreach ($assets as $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }
            $assetId = (int) ($row['id'] ?? 0);
            if ($assetId > 0) {
                $kept[$assetId] = true;
            }
        }
        foreach (self::assetsForTeam($teamId) as $asset) {
            $assetId = (int) ($asset['id'] ?? 0);
            if ($assetId < 1 || isset($kept[$assetId])) {
                continue;
            }
            if (self::assetHasCustodyHistory($assetId) || self::assetIsLocationVehicle($assetId)) {
                throw new InvalidArgumentException('Ein Inventareintrag mit Halter oder Ortshistorie kann nicht entfernt werden.');
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function vehicleLabel(array $row): string
    {
        $name = trim((string) ($row['name'] ?? ''));
        $plate = trim((string) ($row['license_plate'] ?? ''));
        $inventoryNo = trim((string) ($row['inventory_no'] ?? ''));
        $team = trim((string) ($row['team_name'] ?? ''));
        $label = $name !== '' ? $name : ('Fahrzeug #' . (int) ($row['id'] ?? 0));
        if ($plate !== '') {
            $label .= ' · ' . $plate;
        } elseif ($inventoryNo !== '') {
            $label .= ' · ' . $inventoryNo;
        }
        if ($team !== '') {
            $label = $team . ' · ' . $label;
        }

        return $label;
    }

    /**
     * @param list<array<string, mixed>>|array<string, mixed> $assets
     */
    private static function assertAssignedAssetsKept(int $teamId, array $assets): void
    {
        $kept = [];
        foreach ($assets as $row) {
            if (!is_array($row) || trim((string) ($row['name'] ?? '')) === '') {
                continue;
            }
            $assetId = (int) ($row['id'] ?? 0);
            if ($assetId > 0) {
                $kept[$assetId] = true;
            }
        }
        foreach (self::assetsForTeam($teamId) as $asset) {
            $assetId = (int) ($asset['id'] ?? 0);
            if ($assetId > 0 && !isset($kept[$assetId]) && self::assetAssignedToOrder($assetId)) {
                throw new InvalidArgumentException('Ein Inventareintrag ist einem Auftrag zugeordnet und kann nicht entfernt werden.');
            }
        }
    }

    private static function assetAssignedToOrder(int $assetId): bool
    {
        if ($assetId < 1) {
            return false;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT 1 FROM dg_order_job_equipment WHERE team_asset_id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $assetId]);

            return $stmt->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    public static function sanitizeAssetKind(string $kind): string
    {
        $kind = strtolower(trim($kind));

        return isset(self::ASSET_KINDS[$kind]) ? $kind : 'other';
    }

    public static function sanitizeLocationKind(string $kind): string
    {
        $kind = strtolower(trim($kind));

        return isset(self::LOCATION_KINDS[$kind]) ? $kind : 'unknown';
    }

    public static function emptyForm(): array
    {
        return [
            'department_id' => '',
            'name' => '',
            'description' => '',
            'is_active' => '1',
            'sort_order' => '0',
            'members' => [],
            'assets' => [],
        ];
    }

    public static function toForm(array $team): array
    {
        $assets = is_array($team['assets'] ?? null) ? $team['assets'] : [];
        $idToTemp = [];
        foreach ($assets as $i => $asset) {
            $temp = 'a' . $i;
            $idToTemp[(int) ($asset['id'] ?? 0)] = $temp;
            $assets[$i]['temp_key'] = $temp;
        }
        foreach ($assets as $i => $asset) {
            $parentId = (int) ($asset['parent_asset_id'] ?? 0);
            $assets[$i]['parent_temp'] = $parentId > 0 ? ($idToTemp[$parentId] ?? '') : '';
            $vehicleId = (int) ($asset['location_vehicle_id'] ?? 0);
            $assets[$i]['location_vehicle_temp'] = $vehicleId > 0 ? ($idToTemp[$vehicleId] ?? '') : '';
        }

        return [
            'department_id' => (string) ($team['department_id'] ?? ''),
            'name' => (string) ($team['name'] ?? ''),
            'description' => (string) ($team['description'] ?? ''),
            'is_active' => !empty($team['is_active']) ? '1' : '0',
            'sort_order' => (string) (int) ($team['sort_order'] ?? 0),
            'members' => is_array($team['members'] ?? null) ? $team['members'] : [],
            'assets' => $assets,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function hydrateListRow(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $memberCount = 0;
        $assetCount = 0;
        if ($id > 0 && self::tableReady()) {
            $c = Database::pdo()->prepare('SELECT COUNT(*) FROM dg_team_members WHERE team_id = :id');
            $c->execute(['id' => $id]);
            $memberCount = (int) $c->fetchColumn();
            $a = Database::pdo()->prepare('SELECT COUNT(*) FROM dg_team_assets WHERE team_id = :id');
            $a->execute(['id' => $id]);
            $assetCount = (int) $a->fetchColumn();
        }

        return [
            'id' => $id,
            'department_id' => (string) ($row['department_id'] ?? ''),
            'department_name' => (string) ($row['department_name'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'is_active' => !empty($row['is_active']),
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'member_count' => $memberCount,
            'asset_count' => $assetCount,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function contactLabel(array $row): string
    {
        $label = trim((string) ($row['display_name'] ?? ''));
        if ($label === '') {
            $label = trim((string) ($row['company_name'] ?? ''));
        }
        if ($label === '') {
            $label = trim(trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? '')));
        }

        return $label !== '' ? $label : ('Kontakt #' . (int) ($row['contact_id'] ?? 0));
    }
}
