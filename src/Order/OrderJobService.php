<?php
declare(strict_types=1);

/**
 * Bearbeitungskopf zur bestehenden Belegkette.
 * Wurzel nur Auftrag oder Auftragsbestätigung. Ein Kopf je Kette.
 * Legt keinen Beleg an und ändert keinen Belegstatus.
 */
final class OrderJobService
{
    public const STATUS_NEW = 'new';

    /**
     * Sichtbare Bearbeitungsstände. Getrennt vom Belegstatus.
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            'new' => 'Neu',
            'planned' => 'Geplant',
            'ready' => 'Bereit',
            'in_progress' => 'In Arbeit',
            'waiting' => 'Wartet',
            'done' => 'Fertig',
            'accepted' => 'Abgenommen',
            'closed' => 'Abgeschlossen',
            'cancelled' => 'Abgebrochen',
        ];
    }

    public static function normalizeStatusFilter(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === '') {
            return '';
        }

        return isset(self::catalogStatusLabels()[$status]) ? $status : '';
    }

    /**
     * Katalog der Instanz. Fehlen lesbare Einstellungen, gilt der Startkatalog.
     * Liest nur. Schreibt keinen gespeicherten Stand um.
     *
     * @return list<array{key: string, label: string, sort: int, role: string, board_visible: bool, hidden: bool}>
     */
    public static function statusCatalog(): array
    {
        try {
            $config = OrderFulfillmentSettings::config();
            $catalog = $config['status_catalog'] ?? null;
            if (is_array($catalog) && $catalog !== []) {
                return $catalog;
            }
        } catch (Throwable) {
            // Ohne lesbare Einstellungen bleibt der Startkatalog.
        }

        return OrderFulfillmentSettings::startCatalog();
    }

    /**
     * Bezeichnungen in Katalogreihenfolge. Ausgeblendete Stände bleiben lesbar.
     *
     * @return array<string, string>
     */
    public static function catalogStatusLabels(): array
    {
        $labels = [];
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            if ($key === '' || isset($labels[$key])) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $labels[$key] = $label !== '' ? $label : $key;
        }

        return $labels !== [] ? $labels : self::statusLabels();
    }

    /**
     * Sichtbare Board-Spalten in Katalogreihenfolge.
     * Ausgeblendet oder auf dem Board abgewählt: keine Spalte.
     *
     * @return list<string>
     */
    public static function boardCatalogColumns(): array
    {
        $columns = [];
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (!empty($row['hidden']) || empty($row['board_visible'])) {
                continue;
            }
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            if ($key === '' || in_array($key, $columns, true)) {
                continue;
            }
            $columns[] = $key;
        }

        return $columns;
    }

    /**
     * Anzeige eines gespeicherten Standes. Unbekannter Schlüssel heißt unbekannter Stand.
     * Der gespeicherte Schlüssel bleibt unverändert.
     */
    public static function catalogStatusLabel(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === '') {
            return '';
        }
        $labels = self::catalogStatusLabels();
        if (isset($labels[$status])) {
            return $labels[$status];
        }

        return 'Unbekannter Stand';
    }

    /**
     * Schlüssel für die Board-Gruppierung. Kein stilles Umschreiben auf einen Katalogstand.
     */
    private static function boardStatusKey(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === '' || !preg_match('/^[a-z][a-z0-9_]{0,39}$/', $status)) {
            return '';
        }

        return $status;
    }

    /**
     * Wechsel des Startkatalogs aus der Stufe vor dem eigenen Stand.
     * Die neun Startschlüssel behalten diese Ziele untereinander.
     *
     * @return array<string, list<string>>
     */
    private static function startTransitions(): array
    {
        return [
            'new' => ['planned', 'ready', 'in_progress', 'cancelled'],
            'planned' => ['new', 'ready', 'in_progress', 'waiting', 'cancelled'],
            'ready' => ['planned', 'in_progress', 'waiting', 'cancelled'],
            'in_progress' => ['waiting', 'done', 'cancelled'],
            'waiting' => ['ready', 'in_progress', 'cancelled'],
            'done' => ['in_progress', 'accepted', 'closed', 'cancelled'],
            'accepted' => ['done', 'closed', 'cancelled'],
            'closed' => [],
            'cancelled' => [],
        ];
    }

    /**
     * Erlaubte Folgestände. Startstände behalten die bisherigen Wechsel.
     * Eigener Stand folgt der Rolle. Abschluss nur aus einem abschlussfähigen Stand.
     * Abschluss und Abbruch beenden den Wechsel.
     *
     * @return array<string, list<string>>
     */
    public static function allowedTransitions(): array
    {
        $roles = [];
        $order = [];
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            if ($key === '' || isset($roles[$key])) {
                continue;
            }
            $roles[$key] = (string) ($row['role'] ?? OrderFulfillmentSettings::ROLE_OPEN);
            $order[] = $key;
        }
        if ($roles === []) {
            return self::startTransitions();
        }

        $custom = [];
        foreach ($order as $key) {
            if (!OrderFulfillmentSettings::isStartStatusKey($key)) {
                $custom[] = $key;
            }
        }

        $start = self::startTransitions();
        $map = [];
        foreach ($order as $key) {
            $role = $roles[$key];
            if ($role === OrderFulfillmentSettings::ROLE_CLOSE || $role === OrderFulfillmentSettings::ROLE_CANCEL) {
                $map[$key] = [];
                continue;
            }

            if (OrderFulfillmentSettings::isStartStatusKey($key)) {
                $next = [];
                foreach ($start[$key] ?? [] as $target) {
                    if (isset($roles[$target]) && $target !== $key) {
                        $next[] = $target;
                    }
                }
                foreach ($custom as $customKey) {
                    $customRole = $roles[$customKey];
                    if (
                        $customRole === OrderFulfillmentSettings::ROLE_CLOSE
                        || $customRole === OrderFulfillmentSettings::ROLE_CANCEL
                    ) {
                        continue;
                    }
                    if (!in_array($customKey, $next, true)) {
                        $next[] = $customKey;
                    }
                }
                $map[$key] = $next;
                continue;
            }

            $next = [];
            foreach ($order as $target) {
                if ($target === $key) {
                    continue;
                }
                $targetRole = $roles[$target];
                if ($targetRole === OrderFulfillmentSettings::ROLE_CLOSE) {
                    if ($role === OrderFulfillmentSettings::ROLE_CLOSABLE) {
                        $next[] = $target;
                    }
                    continue;
                }
                if ($targetRole === OrderFulfillmentSettings::ROLE_CANCEL) {
                    $next[] = $target;
                    continue;
                }
                $next[] = $target;
            }
            $map[$key] = $next;
        }

        return $map;
    }

    private static function statusRole(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === '') {
            return '';
        }
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            if ($key === $status) {
                return (string) ($row['role'] ?? '');
            }
        }

        return '';
    }

    private static function closeStatusKey(): string
    {
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            if ((string) ($row['role'] ?? '') === OrderFulfillmentSettings::ROLE_CLOSE) {
                $key = strtolower(trim((string) ($row['key'] ?? '')));
                if ($key !== '') {
                    return $key;
                }
            }
        }

        return OrderFulfillmentSettings::STATUS_KEY_CLOSE;
    }

    private static function closeRejectedMessage(): string
    {
        $closeKey = self::closeStatusKey();
        $closeLabel = self::catalogStatusLabel($closeKey);
        $customClosable = false;
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            if (
                $key !== ''
                && !OrderFulfillmentSettings::isStartStatusKey($key)
                && (string) ($row['role'] ?? '') === OrderFulfillmentSettings::ROLE_CLOSABLE
            ) {
                $customClosable = true;
                break;
            }
        }
        if (!$customClosable && $closeLabel === 'Abgeschlossen') {
            return 'Abgeschlossen ist nur aus Fertig oder Abgenommen möglich.';
        }

        return ($closeLabel !== '' ? $closeLabel : 'Abschluss')
            . ' ist nur aus einem abschlussfähigen Stand möglich.';
    }

    /**
     * @return list<string>
     */
    public static function nextStatuses(string $fromStatus): array
    {
        $fromStatus = self::normalizeStatusFilter($fromStatus);
        if ($fromStatus === '') {
            return [];
        }

        return self::allowedTransitions()[$fromStatus] ?? [];
    }

    public static function canTransition(string $fromStatus, string $toStatus): bool
    {
        $toStatus = self::normalizeStatusFilter($toStatus);
        if ($toStatus === '') {
            return false;
        }

        return in_array($toStatus, self::nextStatuses($fromStatus), true);
    }

    /**
     * @return array<string, string>
     */
    public static function nextStatusLabels(string $fromStatus): array
    {
        $next = [];
        foreach (self::nextStatuses($fromStatus) as $status) {
            $label = self::catalogStatusLabel($status);
            $next[$status] = $label !== '' ? $label : $status;
        }

        return $next;
    }

    /**
     * Offene Pflicht des aktuellen Durchgangs. Baustein aus oder ohne Abnahme: nein.
     */
    public static function acceptanceBlocksChange(int $jobId): bool
    {
        return OrderJobAcceptanceService::blocksStatusChange($jobId);
    }

    /**
     * Folgestände für Akte und Board. Offene Pflicht lässt nur den Abbruch.
     * Fehlt die verlangte Kundenunterschrift, bleibt der Abschluss weg.
     *
     * @return array<string, string>
     */
    public static function nextStatusLabelsForJob(int $jobId, string $fromStatus): array
    {
        $labels = self::nextStatusLabels($fromStatus);
        if ($jobId < 1) {
            return $labels;
        }
        if (self::acceptanceBlocksChange($jobId)) {
            $kept = [];
            foreach ($labels as $status => $label) {
                if (self::statusRole((string) $status) === OrderFulfillmentSettings::ROLE_CANCEL) {
                    $kept[$status] = $label;
                }
            }

            return $kept;
        }
        if (!OrderJobAcceptanceService::blocksClose($jobId)) {
            return $labels;
        }

        $kept = [];
        foreach ($labels as $status => $label) {
            if (self::statusRole((string) $status) !== OrderFulfillmentSettings::ROLE_CLOSE) {
                $kept[$status] = $label;
            }
        }

        return $kept;
    }

    public static function acceptanceBlockMessage(): string
    {
        return 'Standwechsel ist gesperrt, solange ein Pflichtkriterium offen ist oder kein Foto hat.';
    }

    public static function signatureBlockMessage(): string
    {
        return 'Abschluss ist gesperrt, solange die Kundenunterschrift am Auftrag fehlt.';
    }

    /**
     * Kalendertag aus einem Datum. Ungültige Werte bleiben leer.
     */
    public static function calendarDay(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $match) !== 1) {
            return '';
        }
        $day = $match[1];
        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $day);
        if ($parsed === false || $parsed->format('Y-m-d') !== $day) {
            return '';
        }

        return $day;
    }

    /**
     * Wirksame Frist: eigene Frist, sonst Liefer- oder Leistungsdatum des Kopfbelegs.
     */
    public static function effectiveDueDate(string $dueDate, string $deliveryDate): string
    {
        $due = self::calendarDay($dueDate);
        if ($due !== '') {
            return $due;
        }
        $delivery = self::calendarDay($deliveryDate);
        if ($delivery !== '') {
            return $delivery;
        }

        $raw = trim($dueDate);

        return $raw !== '' ? $raw : trim($deliveryDate);
    }

    /**
     * Überfällig, wenn die Frist vor dem Tag liegt und der Stand noch offen ist.
     * Abschlussfähig, Abschluss und Abbruch zählen nicht. Ohne gültige Frist: nein.
     */
    public static function isOverdue(string $dueDate, string $status, ?string $today = null): bool
    {
        $due = self::calendarDay($dueDate);
        if ($due === '') {
            return false;
        }
        $day = self::calendarDay((string) $today);
        if ($day === '') {
            $day = date('Y-m-d');
        }
        if ($due >= $day) {
            return false;
        }

        return self::statusAllowsOverdue($status);
    }

    /**
     * Offen für die Frist: weder abschlussfähig noch Abschluss noch Abbruch.
     * Unbekannter Stand bleibt offen, damit die Frist sichtbar bleibt.
     */
    private static function statusAllowsOverdue(string $status): bool
    {
        $role = self::statusRole($status);
        if ($role === '') {
            return true;
        }

        return $role !== OrderFulfillmentSettings::ROLE_CLOSABLE
            && $role !== OrderFulfillmentSettings::ROLE_CLOSE
            && $role !== OrderFulfillmentSettings::ROLE_CANCEL;
    }

    /**
     * Fehlende Köpfe für vorhandene Aufträge und Auftragsbestätigungen anlegen.
     * Ein Angebot allein bleibt ohne Kopf. Ein Kopf je Kette. Nur bei eingeschaltetem Kern.
     * Ändert keinen Belegstatus und legt keinen Beleg an.
     */
    public static function ensureMissingHeads(?int $userId = null): int
    {
        if (!class_exists('OrderFulfillmentSettings')) {
            return 0;
        }
        try {
            if (!OrderFulfillmentSettings::isEnabled()) {
                return 0;
            }
        } catch (Throwable) {
            return 0;
        }

        OrderJobRepository::ensureReady();
        if (!OrderJobRepository::tablesReady()) {
            return 0;
        }

        $before = 0;
        try {
            $before = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
            $stmt = Database::pdo()->query(
                "SELECT id FROM dg_vouchers
                 WHERE document_kind IN ('work_order', 'order_confirmation')
                 ORDER BY id ASC"
            );
        } catch (Throwable) {
            return 0;
        }
        if ($stmt === false) {
            return 0;
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $voucherId = (int) ($row['id'] ?? 0);
            if ($voucherId < 1) {
                continue;
            }
            try {
                self::ensureForVoucher($voucherId, $userId);
            } catch (Throwable) {
                // Eine kaputte Kette darf die Liste nicht leeren.
            }
        }

        try {
            $after = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_order_jobs')->fetchColumn();
        } catch (Throwable) {
            return 0;
        }

        return max(0, $after - $before);
    }

    /**
     * Vorgänge für die Liste. Legt keinen Kopf an und ändert keinen Beleg.
     * Frist ist die eigene Frist, sonst das Liefer- oder Leistungsdatum des Kopfbelegs.
     *
     * @param array{status?: string, own?: bool, user_id?: int, overdue?: bool, today?: string} $filter
     * @return list<array<string, mixed>>
     */
    public static function listJobs(array $filter = []): array
    {
        OrderJobRepository::ensureReady();
        if (!OrderJobRepository::tablesReady()) {
            return [];
        }

        $status = self::normalizeStatusFilter((string) ($filter['status'] ?? ''));
        $own = !empty($filter['own']);
        $userId = (int) ($filter['user_id'] ?? 0);
        $overdueOnly = !empty($filter['overdue']);
        $today = self::calendarDay((string) ($filter['today'] ?? ''));
        if ($today === '') {
            $today = date('Y-m-d');
        }
        if ($own && $userId < 1) {
            return [];
        }

        $sql = 'SELECT
                j.id,
                j.root_voucher_id,
                j.contact_id,
                j.fulfillment_status,
                j.owner_user_id,
                j.due_date,
                j.title,
                v.invoice_number,
                v.delivery_date,
                v.description,
                c.company_name,
                c.display_name AS contact_display_name,
                c.first_name,
                c.last_name,
                u.display_name AS owner_display_name,
                u.username AS owner_username
             FROM dg_order_jobs j
             LEFT JOIN dg_vouchers v ON v.id = j.root_voucher_id
             LEFT JOIN dg_contacts c ON c.id = j.contact_id
             LEFT JOIN dg_users u ON u.id = j.owner_user_id
             WHERE 1 = 1';
        $params = [];
        if ($status !== '') {
            $sql .= ' AND j.fulfillment_status = :status';
            $params['status'] = $status;
        }
        if ($own) {
            $sql .= ' AND j.owner_user_id = :owner';
            $params['owner'] = $userId;
        }
        $sql .= ' ORDER BY j.id DESC';

        try {
            $stmt = Database::pdo()->prepare($sql);
            $stmt->execute($params);
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $jobStatus = (string) ($row['fulfillment_status'] ?? self::STATUS_NEW);
            $due = self::effectiveDueDate(
                (string) ($row['due_date'] ?? ''),
                (string) ($row['delivery_date'] ?? '')
            );
            $overdue = self::isOverdue($due, $jobStatus, $today);
            if ($overdueOnly && !$overdue) {
                continue;
            }
            $number = trim((string) ($row['invoice_number'] ?? ''));
            if ($number === '') {
                $rootId = (int) ($row['root_voucher_id'] ?? 0);
                $number = $rootId > 0 ? (string) $rootId : '';
            }
            $rows[] = [
                'id' => (int) ($row['id'] ?? 0),
                'root_voucher_id' => (int) ($row['root_voucher_id'] ?? 0),
                'number' => $number,
                'customer' => self::contactLabel($row),
                'fulfillment_status' => $jobStatus,
                'status_label' => self::catalogStatusLabel($jobStatus),
                'due_date' => $due,
                'overdue' => $overdue,
                'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
                'owner' => self::ownerLabel($row),
                'title' => trim((string) ($row['title'] ?? '')),
            ];
        }

        return $rows;
    }

    /**
     * Filter der Vertriebssicht. Nachfassen ist versendet und noch nicht angenommen.
     * Kein neuer Angebotsstatus.
     *
     * @return array<string, string>
     */
    public static function pipelineFilterOptions(): array
    {
        return [
            VoucherDocumentStatus::DRAFT => 'Entwurf',
            'nachfassen' => 'Nachfassen',
            VoucherDocumentStatus::SENT => 'Versendet',
            VoucherDocumentStatus::ACCEPTED => 'Angenommen',
            VoucherDocumentStatus::EXPIRED => 'Abgelaufen',
            VoucherDocumentStatus::CANCELLED => 'Storniert',
        ];
    }

    public static function normalizePipelineFilter(string $filter): string
    {
        $filter = strtolower(trim($filter));
        if ($filter === '' || $filter === 'alle') {
            return '';
        }

        return isset(self::pipelineFilterOptions()[$filter]) ? $filter : '';
    }

    /**
     * Nachfassen liest den bestehenden Stand Versendet.
     */
    public static function pipelineDocumentStatus(string $filter): string
    {
        $filter = self::normalizePipelineFilter($filter);
        if ($filter === 'nachfassen') {
            return VoucherDocumentStatus::SENT;
        }

        return $filter;
    }

    /**
     * Angebote der Belegkette nach dem bestehenden Belegstatus.
     * Legt keinen Bearbeitungskopf an und ändert keinen Belegstatus.
     *
     * @param array{status?: string} $filter
     * @return list<array<string, mixed>>
     */
    public static function listPipelineOffers(array $filter = []): array
    {
        if (!Database::isConfigured()) {
            return [];
        }

        $status = self::pipelineDocumentStatus((string) ($filter['status'] ?? ''));
        $sql = 'SELECT
                v.id,
                v.invoice_number,
                v.description,
                v.document_status,
                v.voucher_date,
                v.contact_id,
                c.company_name,
                c.display_name AS contact_display_name,
                c.first_name,
                c.last_name
             FROM dg_vouchers v
             LEFT JOIN dg_contacts c ON c.id = v.contact_id
             WHERE v.document_kind = :kind';
        $params = ['kind' => VoucherDocumentKind::OFFER];
        if ($status !== '') {
            $sql .= ' AND v.document_status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY v.voucher_date DESC, v.id DESC';

        try {
            $stmt = Database::pdo()->prepare($sql);
            $stmt->execute($params);
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!is_array($row)) {
                continue;
            }
            $voucherId = (int) ($row['id'] ?? 0);
            if ($voucherId < 1) {
                continue;
            }
            $documentStatus = VoucherDocumentStatus::sanitize((string) ($row['document_status'] ?? ''));
            if ($documentStatus === '') {
                $documentStatus = VoucherDocumentStatus::DRAFT;
            }
            $number = trim((string) ($row['invoice_number'] ?? ''));
            if ($number === '') {
                $number = (string) $voucherId;
            }
            $rows[] = [
                'id' => $voucherId,
                'number' => $number,
                'customer' => self::contactLabel($row),
                'document_status' => $documentStatus,
                'status_label' => VoucherDocumentStatus::label($documentStatus),
                'voucher_date' => trim((string) ($row['voucher_date'] ?? '')),
                'description' => trim((string) ($row['description'] ?? '')),
                'follow_up' => $documentStatus === VoucherDocumentStatus::SENT,
            ];
        }

        return $rows;
    }

    /**
     * Vorgänge auf die sichtbaren Board-Spalten legen.
     * Ein Stand außerhalb der Spalten fehlt auf dem Board und bleibt in der Liste.
     * Legt keinen Kopf an und ändert keinen Stand.
     *
     * @param list<array<string, mixed>> $jobs
     * @param list<string> $columns
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groupJobsForBoard(array $jobs, array $columns): array
    {
        $grouped = [];
        foreach ($columns as $column) {
            $status = self::boardStatusKey((string) $column);
            if ($status === '' || isset($grouped[$status])) {
                continue;
            }
            $grouped[$status] = [];
        }

        foreach ($jobs as $job) {
            if (!is_array($job)) {
                continue;
            }
            $status = self::boardStatusKey((string) ($job['fulfillment_status'] ?? ''));
            if ($status === '' || !array_key_exists($status, $grouped)) {
                continue;
            }
            $grouped[$status][] = $job;
        }

        return $grouped;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function contactLabel(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $display = trim((string) ($row['contact_display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }
        $person = trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));

        return $person;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function ownerLabel(array $row): string
    {
        $display = trim((string) ($row['owner_display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }

        return trim((string) ($row['owner_username'] ?? ''));
    }

    /**
     * Vorhandenen Kopf der Kette lesen. Legt nichts an.
     *
     * @return array<string, mixed>|null
     */
    public static function findForVoucher(int $voucherId): ?array
    {
        $chain = self::chainVouchers($voucherId);
        if ($chain === []) {
            return null;
        }

        return OrderJobRepository::findByRootVoucherIds(self::chainIds($chain));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $jobId): ?array
    {
        return OrderJobRepository::findById($jobId);
    }

    /**
     * Akte eines vorhandenen Vorgangs. Legt keinen Kopf an und ändert keinen Beleg.
     * Frist ist die eigene Frist, sonst das Liefer- oder Leistungsdatum des Kopfbelegs.
     *
     * @return array<string, mixed>|null
     */
    public static function fileById(int $jobId): ?array
    {
        $job = self::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }

        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        $root = $rootId > 0 ? OrderJobRepository::findVoucher($rootId) : null;
        $status = (string) ($job['fulfillment_status'] ?? self::STATUS_NEW);
        $due = self::effectiveDueDate(
            (string) ($job['due_date'] ?? ''),
            is_array($root) ? (string) ($root['delivery_date'] ?? '') : ''
        );

        $number = is_array($root) ? trim((string) ($root['invoice_number'] ?? '')) : '';
        if ($number === '' && $rootId > 0) {
            $number = (string) $rootId;
        }

        $title = trim((string) ($job['title'] ?? ''));
        if ($title === '' && is_array($root)) {
            $title = trim((string) ($root['description'] ?? ''));
        }

        $display = self::displayLabels(
            (int) ($job['contact_id'] ?? 0),
            (int) ($job['owner_user_id'] ?? 0)
        );

        $chain = [];
        if ($rootId > 0) {
            foreach (self::chainVouchers($rootId) as $voucher) {
                $voucherId = (int) ($voucher['id'] ?? 0);
                if ($voucherId < 1) {
                    continue;
                }
                $kind = (string) ($voucher['document_kind'] ?? '');
                $kindLabel = VoucherDocumentKind::label($kind);
                if ($kindLabel === '') {
                    $kindLabel = self::chainVoucherTypeLabel($voucherId);
                }
                $docStatus = (string) ($voucher['document_status'] ?? '');
                $docStatusLabel = VoucherDocumentStatus::label($docStatus);
                $voucherNumber = trim((string) ($voucher['invoice_number'] ?? ''));
                if ($voucherNumber === '') {
                    $voucherNumber = (string) $voucherId;
                }
                $chain[] = [
                    'id' => $voucherId,
                    'document_kind' => $kind,
                    'kind_label' => $kindLabel !== '' ? $kindLabel : 'Beleg',
                    'number' => $voucherNumber,
                    'document_status' => $docStatus,
                    'status_label' => $docStatusLabel !== '' ? $docStatusLabel : '—',
                    'is_root' => $voucherId === $rootId,
                    'sort' => VoucherDocumentKind::sortOrder($kind),
                ];
            }
            usort(
                $chain,
                static function (array $left, array $right): int {
                    $byKind = ((int) $left['sort']) <=> ((int) $right['sort']);
                    if ($byKind !== 0) {
                        return $byKind;
                    }

                    return ((int) $left['id']) <=> ((int) $right['id']);
                }
            );
            foreach ($chain as &$item) {
                unset($item['sort']);
            }
            unset($item);
        }

        return [
            'id' => (int) $job['id'],
            'root_voucher_id' => $rootId,
            'contact_id' => (int) ($job['contact_id'] ?? 0),
            'number' => $number,
            'title' => $title,
            'customer' => $display['customer'],
            'fulfillment_status' => $status,
            'status_label' => self::catalogStatusLabel($status),
            'due_date' => $due,
            'owner_user_id' => (int) ($job['owner_user_id'] ?? 0),
            'owner' => $display['owner'],
            'chain' => $chain,
            'history' => self::historyForJob((int) $job['id']),
            'next_statuses' => self::nextStatusLabels($status),
        ];
    }

    /**
     * Standwechsel am Bearbeitungskopf. Schreibt ein Ereignis.
     * Akte und Board nutzen denselben Wechsel.
     * Ändert keinen Belegstatus und bucht nicht.
     * Ein Stand mit der Rolle Abschluss hängt einen Snapshot an.
     * Der Kontakt steht am Ereignis, wenn der Wechsel aus der Mitarbeiter-App kommt.
     *
     * @return array<string, mixed>
     */
    public static function changeStatus(int $jobId, string $toStatus, ?int $userId = null, ?int $contactId = null, string $note = ''): array
    {
        $job = self::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            throw new InvalidArgumentException('Auftrag nicht gefunden.');
        }

        $fromStatus = self::normalizeStatusFilter((string) ($job['fulfillment_status'] ?? self::STATUS_NEW));
        $toStatus = self::normalizeStatusFilter($toStatus);
        if ($fromStatus === '') {
            throw new InvalidArgumentException('Der bisherige Stand ist unbekannt.');
        }
        if ($toStatus === '') {
            throw new InvalidArgumentException('Bitte einen gültigen Stand wählen.');
        }
        if ($toStatus === $fromStatus) {
            throw new InvalidArgumentException('Der Stand ist unverändert.');
        }
        if (
            self::statusRole($toStatus) === OrderFulfillmentSettings::ROLE_CLOSE
            && self::statusRole($fromStatus) !== OrderFulfillmentSettings::ROLE_CLOSABLE
        ) {
            throw new InvalidArgumentException(self::closeRejectedMessage());
        }
        if (!self::canTransition($fromStatus, $toStatus)) {
            throw new InvalidArgumentException('Dieser Standwechsel ist nicht erlaubt.');
        }
        if (self::statusRole($toStatus) !== OrderFulfillmentSettings::ROLE_CANCEL) {
            OrderJobAcceptanceService::ensureCurrentPassage($jobId, $userId);
            if (self::acceptanceBlocksChange($jobId)) {
                throw new InvalidArgumentException(self::acceptanceBlockMessage());
            }
            if (
                self::statusRole($toStatus) === OrderFulfillmentSettings::ROLE_CLOSE
                && OrderJobAcceptanceService::blocksClose($jobId)
            ) {
                throw new InvalidArgumentException(self::signatureBlockMessage());
            }
        }
        if (!OrderJobRepository::eventsReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $updated = OrderJobRepository::updateFulfillmentStatus(
                $jobId,
                $fromStatus,
                $toStatus,
                self::statusRole($toStatus) === OrderFulfillmentSettings::ROLE_CLOSE
            );
            if (!$updated) {
                throw new RuntimeException('Der Stand hat sich inzwischen geändert.');
            }
            OrderJobRepository::insertEvent([
                'job_id' => $jobId,
                'kind' => 'status',
                'from_value' => $fromStatus,
                'to_value' => $toStatus,
                'note' => trim($note),
                'created_by' => $userId !== null ? $userId : 0,
                'created_by_contact_id' => $contactId !== null ? $contactId : 0,
            ]);
            if (self::statusRole($toStatus) === OrderFulfillmentSettings::ROLE_CLOSE) {
                self::appendResultSnapshot($jobId, $userId);
            }
            OrderJobAcceptanceService::beginPassage($jobId, $toStatus, $userId);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $fresh = self::fileById($jobId);
        if ($fresh === null) {
            throw new RuntimeException('Auftrag nach dem Standwechsel nicht lesbar.');
        }

        return $fresh;
    }

    /**
     * Abschluss oder Abbruch. Die Mitarbeiter-App setzt diese Rollen nicht.
     */
    public static function isCloseOrCancelStatus(string $status): bool
    {
        $status = self::normalizeStatusFilter($status);
        if ($status === '') {
            return false;
        }
        $role = self::statusRole($status);

        return $role === OrderFulfillmentSettings::ROLE_CLOSE
            || $role === OrderFulfillmentSettings::ROLE_CANCEL;
    }

    /**
     * Historie eines Vorgangs. Standwechsel erscheinen mit deutschem Stand.
     *
     * @return list<array<string, mixed>>
     */
    public static function historyForJob(int $jobId): array
    {
        $rows = [];
        foreach (OrderJobRepository::listEvents($jobId) as $event) {
            $kind = (string) ($event['kind'] ?? '');
            $from = (string) ($event['from_value'] ?? '');
            $to = (string) ($event['to_value'] ?? '');
            $fromLabel = $from !== '' ? $from : '—';
            $toLabel = $to !== '' ? $to : '—';
            if ($kind === 'status') {
                $fromLabel = $from !== '' ? self::catalogStatusLabel($from) : '—';
                $toLabel = $to !== '' ? self::catalogStatusLabel($to) : '—';
            } elseif ($kind === 'schedule') {
                $fromLabel = self::scheduleEventLabel($from);
                $toLabel = self::scheduleEventLabel($to);
            } elseif ($kind === 'step') {
                $fromLabel = self::stepEventLabel($from);
                $toLabel = self::stepEventLabel($to);
            }
            $actor = self::historyActor($event);
            $rows[] = [
                'id' => (int) ($event['id'] ?? 0),
                'kind' => $kind,
                'kind_label' => $kind === 'status' ? 'Stand' : ($kind === 'schedule' ? 'Zeitplan' : ($kind === 'step' ? 'Schritt' : ($kind === 'note' ? 'Bemerkung' : 'Änderung'))),
                'from_value' => $from,
                'to_value' => $to,
                'from_label' => $fromLabel,
                'to_label' => $toLabel,
                'note' => (string) ($event['note'] ?? ''),
                'created_at' => (string) ($event['created_at'] ?? ''),
                'created_by' => (int) ($event['created_by'] ?? 0),
                'actor' => $actor,
            ];
        }

        return $rows;
    }

    /**
     * Bemerkung des zugewiesenen Kontakts. Nur anhängen. Kein Löschen, kein Belegstatus.
     * Fremder, gelöster oder ausgeschalteter Kopf: null. Leerer Text wird abgelehnt.
     *
     * @return array<string, mixed>|null
     */
    public static function appendStaffNote(int $jobId, int $contactId, string $text): ?array
    {
        if ($jobId < 1 || $contactId < 1) {
            return null;
        }
        if (!OrderFulfillmentSettings::isEnabled()) {
            return null;
        }

        OrderJobRepository::ensureReady();
        if (!self::hasOpenStaffAssignment($jobId, $contactId)) {
            return null;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null) {
            return null;
        }

        $role = self::statusRole((string) ($job['fulfillment_status'] ?? ''));
        if ($role === OrderFulfillmentSettings::ROLE_CLOSE || $role === OrderFulfillmentSettings::ROLE_CANCEL) {
            throw new InvalidArgumentException('An diesem Auftrag kann keine Bemerkung mehr geschrieben werden.');
        }

        $text = trim($text);
        if ($text === '') {
            throw new InvalidArgumentException('Bitte eine Bemerkung eingeben.');
        }
        if (mb_strlen($text) > 1000) {
            throw new InvalidArgumentException('Die Bemerkung ist zu lang.');
        }
        if (!OrderJobRepository::eventsReady() || !OrderJobRepository::eventContactColumnReady()) {
            throw new RuntimeException('Historie ist noch nicht angelegt.');
        }

        $eventId = OrderJobRepository::insertEvent([
            'job_id' => $jobId,
            'kind' => 'note',
            'from_value' => '',
            'to_value' => '',
            'note' => $text,
            'created_by' => 0,
            'created_by_contact_id' => $contactId,
        ]);

        foreach (self::historyForJob($jobId) as $row) {
            if ((int) ($row['id'] ?? 0) === $eventId) {
                return $row;
            }
        }

        throw new RuntimeException('Bemerkung nach dem Speichern nicht lesbar.');
    }

    /**
     * Person der Historie: zuerst der Mitarbeiter-Kontakt, sonst der CRM-Benutzer.
     *
     * @param array<string, mixed> $event
     */
    public static function historyActor(array $event): string
    {
        $contact = trim((string) ($event['contact_display_name'] ?? ''));
        if ($contact === '') {
            $contact = trim((string) ($event['contact_company_name'] ?? ''));
        }
        if ($contact === '') {
            $contact = trim(
                trim((string) ($event['contact_first_name'] ?? ''))
                . ' '
                . trim((string) ($event['contact_last_name'] ?? ''))
            );
        }
        if ($contact !== '') {
            return $contact;
        }

        $actor = trim((string) ($event['actor_display_name'] ?? ''));
        if ($actor === '') {
            $actor = trim((string) ($event['actor_username'] ?? ''));
        }

        return $actor;
    }

    private static function hasOpenStaffAssignment(int $jobId, int $contactId): bool
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_order_job_assignees
                 WHERE job_id = :job
                   AND contact_id = :contact
                   AND released_at IS NULL
                 LIMIT 1'
            );
            $stmt->execute([
                'job' => $jobId,
                'contact' => $contactId,
            ]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Ereigniswert Beginn / Frist. Leere Seite bleibt ein Strich. Datum als TT.MM.JJJJ.
     */
    private static function scheduleEventLabel(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '—';
        }
        $parts = explode(' / ', $value, 2);
        $start = self::displayCalendarDay(trim((string) ($parts[0] ?? '')));
        $due = self::displayCalendarDay(trim((string) ($parts[1] ?? '')));

        return 'Beginn ' . $start . ', Frist ' . $due;
    }

    /**
     * Ereigniswert eines Schritts. Datum als TT.MM.JJJJ. Fertig, offen und entfernt bleiben Text.
     */
    public static function stepEventLabel(string $value): string
    {
        $value = trim($value);
        if ($value === '' || $value === '—') {
            return '—';
        }
        if ($value === 'offen' || $value === 'fertig' || $value === 'entfernt') {
            return $value;
        }
        $parts = explode(' | ', $value);
        if (count($parts) === 3) {
            $title = trim((string) $parts[0]);
            $start = self::displayCalendarDay(trim((string) $parts[1]));
            $end = self::displayCalendarDay(trim((string) $parts[2]));

            return ($title !== '' ? $title : 'Schritt') . ', Beginn ' . $start . ', Ende ' . $end;
        }
        if (count($parts) === 2) {
            $title = trim((string) $parts[0]);
            $state = trim((string) $parts[1]);
            if ($state === 'offen' || $state === 'fertig' || $state === 'entfernt') {
                return ($title !== '' ? $title : 'Schritt') . ': ' . $state;
            }
        }

        return $value;
    }

    private static function displayCalendarDay(string $value): string
    {
        if ($value === '' || $value === '—') {
            return '—';
        }
        $day = self::calendarDay($value);
        if ($day === '' || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $match) !== 1) {
            return $value;
        }

        return $match[3] . '.' . $match[2] . '.' . $match[1];
    }

    /**
     * Belegart ohne Dokumentart, etwa Kundengutschrift. Fehlt die Spalte, bleibt die Bezeichnung leer.
     */
    private static function chainVoucherTypeLabel(int $voucherId): string
    {
        if ($voucherId < 1 || !OrderJobRepository::tablesReady()) {
            return '';
        }
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT voucher_type FROM dg_vouchers WHERE id = :id LIMIT 1'
            );
            $stmt->execute(['id' => $voucherId]);
            $type = VoucherRepository::normalizeVoucherType((string) $stmt->fetchColumn());
            if ($type === 'credit') {
                return 'Kundengutschrift';
            }
        } catch (Throwable) {
            return '';
        }

        return '';
    }

    /**
     * @return array{customer: string, owner: string}
     */
    private static function displayLabels(int $contactId, int $ownerUserId): array
    {
        $customer = '';
        $owner = '';
        if (!OrderJobRepository::tablesReady()) {
            return ['customer' => $customer, 'owner' => $owner];
        }

        try {
            if ($contactId > 0) {
                $stmt = Database::pdo()->prepare(
                    'SELECT company_name, display_name, first_name, last_name
                     FROM dg_contacts
                     WHERE id = :id
                     LIMIT 1'
                );
                $stmt->execute(['id' => $contactId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $customer = self::contactLabel([
                        'company_name' => $row['company_name'] ?? '',
                        'contact_display_name' => $row['display_name'] ?? '',
                        'first_name' => $row['first_name'] ?? '',
                        'last_name' => $row['last_name'] ?? '',
                    ]);
                }
            }
            if ($ownerUserId > 0) {
                $stmt = Database::pdo()->prepare(
                    'SELECT display_name, username
                     FROM dg_users
                     WHERE id = :id
                     LIMIT 1'
                );
                $stmt->execute(['id' => $ownerUserId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if (is_array($row)) {
                    $owner = self::ownerLabel([
                        'owner_display_name' => $row['display_name'] ?? '',
                        'owner_username' => $row['username'] ?? '',
                    ]);
                }
            }
        } catch (Throwable) {
            return ['customer' => $customer, 'owner' => $owner];
        }

        return ['customer' => $customer, 'owner' => $owner];
    }

    /**
     * Stand der Planung. Bezeichnung „Planung“ im Katalog, sonst der Startschlüssel planned.
     */
    public static function planningStatusKey(): string
    {
        foreach (self::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            $label = mb_strtolower(trim((string) ($row['label'] ?? '')));
            if ($key !== '' && $label === 'planung') {
                return $key;
            }
        }

        $labels = self::catalogStatusLabels();

        return isset($labels['planned']) ? 'planned' : '';
    }

    /**
     * Nach der Angebotsannahme: Kopf falls er fehlt, Stand Neu nach Planung.
     * Ein schon weitergelaufener Auftrag bleibt stehen. Kein Belegstatus, keine Buchung.
     *
     * @return array<string, mixed>|null
     */
    public static function applyAcceptedOfferPlanning(int $voucherId, ?int $userId = null): ?array
    {
        if ($voucherId < 1) {
            return null;
        }

        $enabled = false;
        try {
            $enabled = OrderFulfillmentSettings::isEnabled();
        } catch (Throwable) {
            $enabled = OrderJobRepository::tablesReady();
        }
        if (!$enabled) {
            return null;
        }

        $job = self::ensureForVoucher($voucherId, $userId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }

        $jobId = (int) $job['id'];
        $status = strtolower(trim((string) ($job['fulfillment_status'] ?? self::STATUS_NEW)));
        if ($status !== self::STATUS_NEW && self::statusRole($status) !== OrderFulfillmentSettings::ROLE_START) {
            return $job;
        }

        $target = self::planningStatusKey();
        if ($target === '' || $target === $status || !self::canTransition($status, $target)) {
            return $job;
        }

        try {
            $changed = self::changeStatus(
                $jobId,
                $target,
                $userId,
                null,
                'Automatisch nach der Annahme.'
            );
            if (OrderJobRepository::eventsReady()) {
                OrderJobRepository::insertEvent([
                    'job_id' => $jobId,
                    'kind' => 'note',
                    'from_value' => '',
                    'to_value' => '',
                    'note' => 'Automatisch nach der Annahme auf Planung gesetzt.',
                    'created_by' => $userId !== null ? $userId : 0,
                ]);
            }

            return $changed;
        } catch (Throwable) {
            $fresh = self::findById($jobId);

            return $fresh ?? $job;
        }
    }

    /**
     * Kopf der Kette anlegen oder den vorhandenen lesen.
     * Ohne Auftrag und ohne Auftragsbestätigung entsteht kein Kopf.
     *
     * @return array<string, mixed>|null
     */
    public static function ensureForVoucher(int $voucherId, ?int $userId = null): ?array
    {
        $chain = self::chainVouchers($voucherId);
        if ($chain === []) {
            return null;
        }

        $existing = OrderJobRepository::findByRootVoucherIds(self::chainIds($chain));
        if ($existing !== null) {
            return $existing;
        }

        $root = self::resolveRootVoucher($chain);
        if ($root === null) {
            return null;
        }

        try {
            $jobId = OrderJobRepository::insert([
                'root_voucher_id' => (int) $root['id'],
                'contact_id' => (int) ($root['contact_id'] ?? 0),
                'fulfillment_status' => self::STATUS_NEW,
                'title' => '',
                'created_by' => $userId !== null ? $userId : 0,
            ]);
        } catch (Throwable $e) {
            $raced = OrderJobRepository::findByRootVoucherId((int) $root['id']);
            if ($raced !== null) {
                return $raced;
            }
            $again = OrderJobRepository::findByRootVoucherIds(self::chainIds($chain));
            if ($again !== null) {
                return $again;
            }
            throw $e;
        }

        $created = OrderJobRepository::findById($jobId);
        if ($created !== null) {
            OrderJobAcceptanceService::beginPassage(
                $jobId,
                (string) ($created['fulfillment_status'] ?? self::STATUS_NEW),
                $userId
            );
        }

        return $created;
    }

    /**
     * Wurzel der Bearbeitung: Auftrag vor Auftragsbestätigung.
     *
     * @param list<array<string, mixed>> $chain
     * @return array<string, mixed>|null
     */
    public static function resolveRootVoucher(array $chain): ?array
    {
        $workOrder = self::firstOfKind($chain, 'work_order');
        if ($workOrder !== null) {
            return $workOrder;
        }

        return self::firstOfKind($chain, 'order_confirmation');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function chainVouchers(int $voucherId): array
    {
        $start = OrderJobRepository::findVoucher($voucherId);
        if ($start === null) {
            return [];
        }

        $rootId = (int) $start['id'];
        $guard = 0;
        $seenUp = [];
        while ($guard < 50) {
            $guard++;
            if (isset($seenUp[$rootId])) {
                break;
            }
            $seenUp[$rootId] = true;
            $row = OrderJobRepository::findVoucher($rootId);
            if ($row === null) {
                break;
            }
            $parentId = (int) ($row['parent_voucher_id'] ?? 0);
            if ($parentId < 1 || $parentId === $rootId) {
                break;
            }
            $rootId = $parentId;
        }

        $pending = [$rootId];
        $seen = [];
        $chain = [];
        while ($pending !== []) {
            $id = array_shift($pending);
            if ($id < 1 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $row = OrderJobRepository::findVoucher($id);
            if ($row === null) {
                continue;
            }
            $chain[] = $row;
            foreach (OrderJobRepository::childVoucherIds($id) as $childId) {
                $pending[] = $childId;
            }
        }

        return $chain;
    }

    /**
     * @param list<array<string, mixed>> $chain
     * @return list<int>
     */
    private static function chainIds(array $chain): array
    {
        $ids = [];
        foreach ($chain as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Hängt den Ergebnisstand zum Abschluss an. Eine vorhandene Zeile bleibt unverändert.
     * Fehlt die Tabelle noch, bleibt der Abschluss ohne Snapshot.
     */
    private static function appendResultSnapshot(int $jobId, ?int $userId): void
    {
        if (!self::snapshotsReady()) {
            return;
        }

        $result = OrderJobResultService::forJob($jobId);
        if ($result === null) {
            throw new RuntimeException('Ergebnis für den Snapshot ist nicht lesbar.');
        }

        $minutes = (int) ($result['labor_minutes'] ?? 0);
        $hours = round($minutes / 60, 2);
        $rate = '';
        try {
            $rate = trim(OrderFulfillmentSettings::laborRate());
        } catch (Throwable) {
            $rate = '';
        }
        $rateValue = ($rate !== '' && is_numeric($rate)) ? round((float) $rate, 4) : null;

        $materialAmount = !empty($result['material_recorded'])
            ? round((float) ($result['material_amount'] ?? 0), 2)
            : null;
        $laborAmount = !empty($result['labor_recorded'])
            ? round((float) ($result['labor_amount'] ?? 0), 2)
            : null;
        $machineAmount = (!empty($result['machine_visible']) && !empty($result['machine_recorded']))
            ? round((float) ($result['machine_amount'] ?? 0), 2)
            : null;
        $resultAmount = array_key_exists('result_amount', $result) && $result['result_amount'] !== null
            ? round((float) $result['result_amount'], 2)
            : null;

        $lines = [
            'material_recorded' => !empty($result['material_recorded']),
            'labor_recorded' => !empty($result['labor_recorded']),
            'machine_visible' => !empty($result['machine_visible']),
            'machine_recorded' => !empty($result['machine_recorded']),
            'labor_minutes' => $minutes,
            'result_label' => (string) ($result['result_label'] ?? ''),
            'revenue_lines' => is_array($result['revenue_lines'] ?? null) ? $result['revenue_lines'] : [],
            'material_lines' => is_array($result['material_lines'] ?? null) ? $result['material_lines'] : [],
            'labor_lines' => is_array($result['labor_lines'] ?? null) ? $result['labor_lines'] : [],
            'machine_lines' => is_array($result['machine_lines'] ?? null) ? $result['machine_lines'] : [],
        ];
        $json = json_encode($lines, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_order_job_snapshots (
                job_id, revenue_net, material_amount, hours, labor_amount,
                machine_amount, result_amount, labor_rate, lines_json, created_by
            ) VALUES (
                :job_id, :revenue_net, :material_amount, :hours, :labor_amount,
                :machine_amount, :result_amount, :labor_rate, :lines_json, :created_by
            )'
        );
        $stmt->bindValue('job_id', $jobId, PDO::PARAM_INT);
        $stmt->bindValue('revenue_net', number_format(round((float) ($result['revenue'] ?? 0), 2), 2, '.', ''));
        self::bindNullableDecimal($stmt, 'material_amount', $materialAmount);
        $stmt->bindValue('hours', number_format($hours, 2, '.', ''));
        self::bindNullableDecimal($stmt, 'labor_amount', $laborAmount);
        self::bindNullableDecimal($stmt, 'machine_amount', $machineAmount);
        self::bindNullableDecimal($stmt, 'result_amount', $resultAmount);
        if ($rateValue === null) {
            $stmt->bindValue('labor_rate', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue('labor_rate', number_format($rateValue, 4, '.', ''));
        }
        $stmt->bindValue('lines_json', $json);
        if ($userId !== null && $userId > 0) {
            $stmt->bindValue('created_by', $userId, PDO::PARAM_INT);
        } else {
            $stmt->bindValue('created_by', null, PDO::PARAM_NULL);
        }
        $stmt->execute();
    }

    private static function snapshotsReady(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_order_job_snapshots LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private static function bindNullableDecimal(PDOStatement $stmt, string $name, ?float $value): void
    {
        if ($value === null) {
            $stmt->bindValue($name, null, PDO::PARAM_NULL);

            return;
        }
        $stmt->bindValue($name, number_format($value, 2, '.', ''));
    }

    /**
     * @param list<array<string, mixed>> $chain
     * @return array<string, mixed>|null
     */
    private static function firstOfKind(array $chain, string $kind): ?array
    {
        $match = null;
        foreach ($chain as $row) {
            if ((string) ($row['document_kind'] ?? '') !== $kind) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            if ($match === null || $id < (int) $match['id']) {
                $match = $row;
            }
        }

        return $match;
    }
}
