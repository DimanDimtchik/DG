<?php
declare(strict_types=1);

/**
 * Liest den aktuellen Ort eines Team-Inventars und bildet den Fundhinweis.
 * Der Ort ist location_kind. Die Team-Gliederung und der Ort des Fahrzeugs ändern ihn nicht.
 * Liest nur. Ändert keinen Artikelbestand und schreibt keine Historie.
 */
final class TeamAssetLocationService
{
    public const HINT_UNKNOWN = 'Ort noch nicht erfasst.';

    public const HINT_UNASSIGNED = 'Am Auftrag ist noch kein Gerät zugeordnet.';

    public static function schemaReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query(
                'SELECT license_plate, location_kind, stock_place_id, location_vehicle_id FROM dg_team_assets WHERE 1 = 0'
            );
            Database::pdo()->query('SELECT id FROM dg_team_asset_holders WHERE 1 = 0');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{
     *   asset_id: int,
     *   name: string,
     *   inventory_no: string,
     *   location_kind: string,
     *   warehouse: string,
     *   shelf: string,
     *   place: string,
     *   vehicle_id: int|null,
     *   vehicle_name: string,
     *   vehicle_inventory_no: string,
     *   license_plate: string,
     *   holder_label: string,
     *   hint: string
     * }|null
     */
    public static function read(int $assetId): ?array
    {
        if ($assetId < 1 || !self::schemaReady()) {
            return null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, name, inventory_no, location_kind, stock_place_id, location_vehicle_id
             FROM dg_team_assets
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $assetId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $kind = self::sanitizeKind((string) ($row['location_kind'] ?? 'unknown'));
        $placeId = isset($row['stock_place_id']) && $row['stock_place_id'] !== null
            ? (int) $row['stock_place_id'] : 0;
        $vehicleId = isset($row['location_vehicle_id']) && $row['location_vehicle_id'] !== null
            ? (int) $row['location_vehicle_id'] : 0;

        $warehouse = '';
        $shelf = '';
        $place = '';
        $vehicleName = '';
        $vehicleInventory = '';
        $plate = '';
        $holderLabel = '';

        if ($kind === 'warehouse') {
            $spot = self::warehouseSpot($placeId);
            if ($spot === null) {
                $kind = 'unknown';
            } else {
                $warehouse = $spot['warehouse'];
                $shelf = $spot['shelf'];
                $place = $spot['place'];
            }
        } elseif ($kind === 'vehicle') {
            $vehicle = self::vehicleRow($vehicleId);
            if ($vehicle === null) {
                $kind = 'unknown';
                $vehicleId = 0;
            } else {
                $vehicleName = $vehicle['name'];
                $vehicleInventory = $vehicle['inventory_no'];
                $plate = $vehicle['license_plate'];
            }
        } elseif ($kind === 'holder') {
            $holderLabel = self::openHolderLabel($assetId);
        }

        $hint = self::hintForKind($kind, $warehouse, $shelf, $place, $plate, $vehicleName, $vehicleInventory, $holderLabel);

        return [
            'asset_id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'inventory_no' => (string) ($row['inventory_no'] ?? ''),
            'location_kind' => $kind,
            'warehouse' => $warehouse,
            'shelf' => $shelf,
            'place' => $place,
            'vehicle_id' => $vehicleId > 0 ? $vehicleId : null,
            'vehicle_name' => $vehicleName,
            'vehicle_inventory_no' => $vehicleInventory,
            'license_plate' => $plate,
            'holder_label' => $holderLabel,
            'hint' => $hint,
        ];
    }

    public static function hintForAsset(int $assetId): string
    {
        $read = self::read($assetId);

        return is_array($read) ? (string) $read['hint'] : self::HINT_UNKNOWN;
    }

    public static function hintForEquipment(?int $assetId): string
    {
        if ($assetId === null || $assetId < 1) {
            return self::HINT_UNASSIGNED;
        }

        return self::hintForAsset($assetId);
    }

    private static function sanitizeKind(string $kind): string
    {
        return in_array($kind, ['warehouse', 'vehicle', 'holder', 'unknown'], true) ? $kind : 'unknown';
    }

    /**
     * @return array{warehouse: string, shelf: string, place: string}|null
     */
    private static function warehouseSpot(int $placeId): ?array
    {
        if ($placeId < 1) {
            return null;
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT l.code AS location_code, l.name AS location_name,
                        s.code AS shelf_code, p.code AS place_code
                 FROM dg_stock_places p
                 INNER JOIN dg_stock_locations l ON l.id = p.location_id
                 INNER JOIN dg_stock_shelves s ON s.id = p.shelf_id
                 WHERE p.id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $placeId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }
        if (!is_array($row)) {
            return null;
        }

        $warehouse = trim((string) ($row['location_name'] ?? ''));
        if ($warehouse === '') {
            $warehouse = trim((string) ($row['location_code'] ?? ''));
        }
        $shelf = trim((string) ($row['shelf_code'] ?? ''));
        $place = trim((string) ($row['place_code'] ?? ''));
        if ($warehouse === '' || $shelf === '' || $place === '') {
            return null;
        }

        return [
            'warehouse' => $warehouse,
            'shelf' => $shelf,
            'place' => $place,
        ];
    }

    /**
     * @return array{name: string, inventory_no: string, license_plate: string}|null
     */
    private static function vehicleRow(int $vehicleId): ?array
    {
        if ($vehicleId < 1) {
            return null;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT name, inventory_no, license_plate, kind
             FROM dg_team_assets
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $vehicleId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (string) ($row['kind'] ?? '') !== 'vehicle') {
            return null;
        }

        return [
            'name' => trim((string) ($row['name'] ?? '')),
            'inventory_no' => trim((string) ($row['inventory_no'] ?? '')),
            'license_plate' => trim((string) ($row['license_plate'] ?? '')),
        ];
    }

    private static function openHolderLabel(int $assetId): string
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT c.display_name, c.company_name, c.first_name, c.last_name
                 FROM dg_team_asset_holders h
                 LEFT JOIN dg_contacts c ON c.id = h.contact_id
                 WHERE h.team_asset_id = :id AND h.held_until IS NULL
                 ORDER BY h.id DESC
                 LIMIT 1'
            );
            $stmt->execute(['id' => $assetId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return '';
        }
        if (!is_array($row)) {
            return '';
        }

        $display = trim((string) ($row['display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }
        $person = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
        if ($person !== '') {
            return $person;
        }

        return trim((string) ($row['company_name'] ?? ''));
    }

    private static function hintForKind(
        string $kind,
        string $warehouse,
        string $shelf,
        string $place,
        string $plate,
        string $vehicleName,
        string $vehicleInventory,
        string $holderLabel
    ): string {
        if ($kind === 'warehouse') {
            return 'Das benötigte Gerät liegt in Lager ' . $warehouse
                . ', Regal ' . $shelf
                . ', Platz ' . $place . '.';
        }
        if ($kind === 'vehicle') {
            return 'Das benötigte Gerät liegt im Fahrzeug ' . self::vehicleHintLabel($plate, $vehicleName, $vehicleInventory) . '.';
        }
        if ($kind === 'holder') {
            if ($holderLabel !== '') {
                return 'Das benötigte Gerät ist beim Halter ' . $holderLabel . '.';
            }

            return 'Das benötigte Gerät ist beim Halter.';
        }

        return self::HINT_UNKNOWN;
    }

    private static function vehicleHintLabel(string $plate, string $name, string $inventoryNo): string
    {
        if ($plate !== '') {
            return $plate;
        }
        if ($name !== '' && $inventoryNo !== '') {
            return $name . ', Inventarnummer ' . $inventoryNo;
        }
        if ($name !== '') {
            return $name;
        }
        if ($inventoryNo !== '') {
            return 'Inventarnummer ' . $inventoryNo;
        }

        return 'ohne Kennzeichen';
    }
}
