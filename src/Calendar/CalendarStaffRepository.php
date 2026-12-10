<?php
declare(strict_types=1);

/**
 * Datenzugriff für Kalender-Mitarbeiter, Bereiche und Einsatzplanung.
 */
final class CalendarStaffRepository
{
    private const SLOT_STEP_MINUTES = 15;

    /**
     * Migration 095: Orphans (ohne contact_id) per Namensgleichheit an freien Mitarbeiter-Kontakt hängen.
     *
     * @return array{linked: int, remaining: int}
     */
    public static function autoLinkOrphanEmployeesToContacts(): array
    {
        if (!self::useDatabase()) {
            return ['linked' => 0, 'remaining' => 0];
        }

        $pdo = Database::pdo();
        $orphans = $pdo->query(
            'SELECT id, name FROM dg_calendar_employees
             WHERE contact_id IS NULL OR contact_id = 0
             ORDER BY id ASC'
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $usedContactIds = [];
        foreach ($pdo->query(
            'SELECT contact_id FROM dg_calendar_employees WHERE contact_id IS NOT NULL AND contact_id > 0'
        )->fetchAll(PDO::FETCH_COLUMN) ?: [] as $cid) {
            $usedContactIds[(int) $cid] = true;
        }

        $linked = 0;
        $update = $pdo->prepare(
            'UPDATE dg_calendar_employees SET contact_id = :contact_id, name = :name WHERE id = :id'
        );

        foreach ($orphans as $orphan) {
            $empId = (int) ($orphan['id'] ?? 0);
            $name = trim((string) ($orphan['name'] ?? ''));
            if ($empId < 1 || $name === '') {
                continue;
            }

            $contactId = self::findUniqueStaffContactIdByName($name, $usedContactIds);
            if ($contactId < 1) {
                continue;
            }

            $contact = ContactRepository::findById($contactId);
            $label = $contact !== null ? $contact->listLabel() : $name;
            $update->execute([
                'contact_id' => $contactId,
                'name' => $label !== '' ? $label : $name,
                'id' => $empId,
            ]);
            $usedContactIds[$contactId] = true;
            $linked++;
        }

        $remainingStmt = $pdo->query(
            'SELECT COUNT(*) FROM dg_calendar_employees WHERE contact_id IS NULL OR contact_id = 0'
        );
        $remaining = $remainingStmt !== false ? (int) $remainingStmt->fetchColumn() : 0;

        return ['linked' => $linked, 'remaining' => $remaining];
    }

    /**
     * Aktive Kalender-Mitarbeiter ohne Kontakt (nach 095 sollten 0 sein).
     *
     * @return list<array{id: int, name: string}>
     */
    public static function orphanEmployeesWithoutContact(): array
    {
        if (!self::useDatabase()) {
            return [];
        }
        $rows = Database::pdo()->query(
            'SELECT id, name FROM dg_calendar_employees
             WHERE contact_id IS NULL OR contact_id = 0
             ORDER BY is_active DESC, name ASC'
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @param array<int, true> $usedContactIds
     */
    private static function findUniqueStaffContactIdByName(string $name, array $usedContactIds): int
    {
        $needle = mb_strtolower(trim($name));
        if ($needle === '') {
            return 0;
        }

        $matches = [];
        $stmt = Database::pdo()->query(
            "SELECT id, display_name, first_name, last_name
             FROM dg_contacts
             WHERE contact_role IN ('dg_eigenmitarbeiter', 'administrator', 'mitarbeiter')"
        );
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $cid = (int) ($row['id'] ?? 0);
            if ($cid < 1 || isset($usedContactIds[$cid])) {
                continue;
            }
            $display = mb_strtolower(trim((string) ($row['display_name'] ?? '')));
            $composed = mb_strtolower(trim(
                trim((string) ($row['first_name'] ?? '')) . ' ' . trim((string) ($row['last_name'] ?? ''))
            ));
            if ($display === $needle || $composed === $needle) {
                $matches[] = $cid;
            }
        }

        return count($matches) === 1 ? $matches[0] : 0;
    }

    /**
     * Stellt Standarddaten in der Datenbank sicher.
     * @return void
     */
    public static function ensureSeeded(): void
    {
        if (!self::useDatabase()) {
            return;
        }

        $count = (int) Database::pdo()->query('SELECT COUNT(*) FROM dg_calendar_areas')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_calendar_areas (name, sort_order, is_active) VALUES (:name, :sort_order, 1)'
        );
        foreach ([['Nägel', 10], ['Massage', 20], ['Frisör', 30]] as [$name, $sort]) {
            $stmt->execute(['name' => $name, 'sort_order' => $sort]);
        }
    }

    /**
     * Liefert Kalender-Bereiche.
     * @param bool $activeOnly
     * @return list<array<string, mixed>>
     */
    public static function getAreas(bool $activeOnly = false): array
    {
        self::ensureSeeded();
        if (!self::useDatabase()) {
            return [];
        }

        $sql = 'SELECT * FROM dg_calendar_areas';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, name ASC';

        $rows = Database::pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$area) {
            $area['department_name'] = DepartmentRepository::departmentName((string) ($area['department_id'] ?? ''));
        }
        unset($area);

        return $rows;
    }

    /**
     * Liefert Kalender-Mitarbeiter.
     * @param bool $activeOnly
     * @return list<array<string, mixed>>
     */
    public static function getEmployees(bool $activeOnly = false): array
    {
        if (!self::useDatabase()) {
            return [];
        }

        $sql = 'SELECT * FROM dg_calendar_employees';
        if ($activeOnly) {
            $sql .= ' WHERE is_active = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, name ASC';

        $employees = Database::pdo()->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($employees as &$employee) {
            $employee['area_ids'] = self::getEmployeeAreaIds((int) $employee['id']);
            $employee['contact_label'] = self::contactLabel((int) ($employee['contact_id'] ?? 0));
        }
        unset($employee);

        return $employees;
    }

    /**
     * Liefert Abwesenheiten für die Kalender-UI — Spiegel genehmigter Z4-Einträge
     * (Kontakt der Kalender-Mitarbeiter). Fallback: alte dg_calendar_employee_absences.
     *
     * @return list<array<string, mixed>>
     */
    public static function getAllAbsences(): array
    {
        if (!self::useDatabase()) {
            return [];
        }

        $mirrored = self::mirroredAbsencesFromTimeTracking();
        if ($mirrored !== null) {
            return $mirrored;
        }

        $stmt = Database::pdo()->query(
            'SELECT a.*, e.name AS employee_name
             FROM dg_calendar_employee_absences a
             INNER JOIN dg_calendar_employees e ON e.id = a.employee_id
             ORDER BY a.start_date DESC, a.end_date DESC, e.name ASC'
        );

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return list<array<string, mixed>>|null null = Z4 nicht nutzbar, Legacy verwenden
     */
    private static function mirroredAbsencesFromTimeTracking(): ?array
    {
        if (!class_exists('TimeAbsenceRepository') || !TimeAbsenceRepository::tableReady()) {
            return null;
        }

        $byContact = [];
        foreach (self::getEmployees(false) as $employee) {
            $cid = (int) ($employee['contact_id'] ?? 0);
            $eid = (int) ($employee['id'] ?? 0);
            if ($cid < 1 || $eid < 1) {
                continue;
            }
            $byContact[$cid] = [
                'employee_id' => $eid,
                'employee_name' => (string) ($employee['name'] ?? ''),
            ];
        }
        if ($byContact === []) {
            return [];
        }

        $from = (new DateTimeImmutable('first day of january last year'))->format('Y-m-d');
        $to = (new DateTimeImmutable('+2 years'))->format('Y-m-d');
        $out = [];
        foreach (TimeAbsenceRepository::listOverlappingRange($from, $to, 'approved', 1000) as $row) {
            $cid = (int) ($row['contact_id'] ?? 0);
            if (!isset($byContact[$cid])) {
                continue;
            }
            $type = (string) ($row['type'] ?? 'other');
            if (!in_array($type, ['vacation', 'sick', 'other'], true)) {
                $type = 'other';
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'employee_id' => $byContact[$cid]['employee_id'],
                'employee_name' => $byContact[$cid]['employee_name'],
                'absence_type' => $type,
                'start_date' => (string) ($row['date_from'] ?? ''),
                'end_date' => (string) ($row['date_to'] ?? ''),
                'note' => trim((string) ($row['reason'] ?? '')),
                'source' => 'z4',
            ];
        }

        usort(
            $out,
            static function (array $a, array $b): int {
                return strcmp((string) ($b['start_date'] ?? ''), (string) ($a['start_date'] ?? ''))
                    ?: strcmp((string) ($a['employee_name'] ?? ''), (string) ($b['employee_name'] ?? ''));
            }
        );

        return $out;
    }

    /**
     * Speichert absence — ab Z4-Spiegel nicht mehr; bitte Zeiterfassung.
     *
     * @param array $input
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function saveAbsence(array $input): array
    {
        if (class_exists('TimeAbsenceRepository') && TimeAbsenceRepository::tableReady()) {
            throw new RuntimeException(
                'Abwesenheiten bitte unter Zeiterfassung (Urlaub / Krankheit) erfassen — der Kalender spiegelt nur genehmigte Einträge.'
            );
        }

        $employeeId = (int) ($input['employee_id'] ?? 0);
        $type = (string) ($input['absence_type'] ?? 'vacation');
        $startDate = trim((string) ($input['start_date'] ?? ''));
        $endDate = trim((string) ($input['end_date'] ?? ''));
        $note = trim((string) ($input['note'] ?? ''));

        if ($employeeId < 1 || self::getEmployee($employeeId) === null) {
            throw new InvalidArgumentException('Mitarbeiter nicht gefunden.');
        }
        if (!in_array($type, ['vacation', 'sick', 'other'], true)) {
            $type = 'vacation';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            throw new InvalidArgumentException('Gültiges Von- und Bis-Datum erforderlich.');
        }
        if ($endDate < $startDate) {
            throw new InvalidArgumentException('Das Enddatum darf nicht vor dem Startdatum liegen.');
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO dg_calendar_employee_absences (employee_id, absence_type, start_date, end_date, note)
             VALUES (:employee_id, :absence_type, :start_date, :end_date, :note)'
        );
        $stmt->execute([
            'employee_id' => $employeeId,
            'absence_type' => $type,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'note' => $note,
        ]);

        return ['message' => 'Abwesenheit gespeichert.'];
    }

    /**
     * Führt aus: delete absence.
     * @param int $id
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function deleteAbsence(int $id): array
    {
        if (class_exists('TimeAbsenceRepository') && TimeAbsenceRepository::tableReady()) {
            throw new RuntimeException(
                'Abwesenheiten bitte unter Zeiterfassung stornieren/ablehnen — der Kalender spiegelt nur.'
            );
        }
        if ($id < 1) {
            throw new InvalidArgumentException('ID erforderlich.');
        }
        Database::pdo()->prepare('DELETE FROM dg_calendar_employee_absences WHERE id = :id')->execute(['id' => $id]);

        return ['message' => 'Abwesenheit gelöscht.'];
    }

    /**
     * CRM-Benutzer für Kalender-MA-Verknüpfung:
     * nur aktive Mitarbeiter bzw. Admin, die noch keinem Kalender-MA zugeordnet sind.
     * Beim Bearbeiten ($forEmployeeId) bleibt der aktuell verknüpfte Benutzer wählbar.
     *
     * @return list<User>
     */
    public static function linkableUsers(int $forEmployeeId = 0): array
    {
        $usedUserIds = [];
        foreach (self::getEmployees() as $employee) {
            $userId = (int) ($employee['user_id'] ?? 0);
            $employeeId = (int) ($employee['id'] ?? 0);
            if ($userId < 1) {
                continue;
            }
            if ($forEmployeeId > 0 && $employeeId === $forEmployeeId) {
                continue;
            }
            $usedUserIds[$userId] = true;
        }

        $out = [];
        foreach (UserRepository::all() as $user) {
            if (isset($usedUserIds[$user->id])) {
                continue;
            }
            if (!RoleResolver::isStaff($user)) {
                continue;
            }
            $out[] = $user;
        }

        return $out;
    }

    /**
     * Methode linkable contacts.
     * @param int $forEmployeeId
     * @return array<string, mixed>
     */
    public static function linkableContacts(int $forEmployeeId = 0): array
    {
        return ContactRepository::calendarLinkableContacts($forEmployeeId);
    }

    /**
     * Methode department member suggestions.
     * @return array<string, mixed>
     */
    public static function departmentMemberSuggestions(): array
    {
        if (!self::useDatabase()) {
            return [];
        }

        $existingByUser = [];
        $existingByContact = [];
        foreach (self::getEmployees() as $employee) {
            $employeeId = (int) $employee['id'];
            $userId = (int) ($employee['user_id'] ?? 0);
            $contactId = (int) ($employee['contact_id'] ?? 0);
            if ($userId > 0) {
                $existingByUser[$userId] = $employeeId;
            }
            if ($contactId > 0) {
                $existingByContact[$contactId] = $employeeId;
            }
        }

        $areasByDepartment = [];
        foreach (self::getAreas() as $area) {
            $departmentId = trim((string) ($area['department_id'] ?? ''));
            if ($departmentId === '' || empty($area['is_active'])) {
                continue;
            }
            $areaId = (int) $area['id'];
            $areasByDepartment[$departmentId]['ids'][] = $areaId;
            $areasByDepartment[$departmentId]['names'][] = (string) $area['name'];
        }

        $suggestions = [];
        foreach (DepartmentRepository::allWithMembers() as $department) {
            $departmentId = (string) $department['id'];
            $areaIds = $areasByDepartment[$departmentId]['ids'] ?? [];
            $areaNames = $areasByDepartment[$departmentId]['names'] ?? [];
            if ($areaIds === []) {
                continue;
            }

            foreach ($department['members'] as $member) {
                $contactId = (int) ($member['contact_id'] ?? 0);
                $userId = (int) ($member['user_id'] ?? 0);
                if ($contactId < 1 && $userId < 1) {
                    continue;
                }

                $crmUser = $userId > 0 ? UserRepository::findById($userId) : null;
                if ($contactId < 1 && $crmUser !== null) {
                    $contactId = ContactRepository::findStaffContactIdForUser($crmUser) ?? 0;
                }

                $contactLabel = '';
                if ($contactId > 0) {
                    $contact = ContactRepository::findById($contactId);
                    $contactLabel = $contact ? $contact->listLabel() : '';
                }

                $calendarEmployeeId = ($userId > 0 ? ($existingByUser[$userId] ?? 0) : 0)
                    ?: ($contactId > 0 ? ($existingByContact[$contactId] ?? 0) : 0);
                $alreadyEmployee = $calendarEmployeeId > 0;
                $hasContact = $contactId > 0;
                $canAdd = $hasContact && !$alreadyEmployee;

                $hint = '';
                if ($alreadyEmployee) {
                    $hint = 'Bereits als Kalender-Mitarbeiter angelegt.';
                } elseif (!$hasContact) {
                    $hint = 'Kein passender Mitarbeiter-Kontakt (gleiche E-Mail oder Login in Kontakte).';
                }

                $userLabel = $contactLabel;
                if ($userLabel === '' && $crmUser !== null) {
                    $userLabel = trim($crmUser->displayName) !== '' ? $crmUser->displayName : $crmUser->username;
                }
                if ($userLabel === '') {
                    $userLabel = 'Kontakt #' . $contactId;
                }

                $suggestions[] = [
                    'department_id' => $departmentId,
                    'department_name' => (string) $department['name'],
                    'member_role' => (string) ($member['role'] ?? ''),
                    'user_id' => $userId,
                    'user_label' => $userLabel,
                    'contact_id' => $contactId,
                    'contact_label' => $contactLabel,
                    'area_ids' => $areaIds,
                    'area_names' => $areaNames,
                    'has_contact' => $hasContact,
                    'already_employee' => $alreadyEmployee,
                    'calendar_employee_id' => $calendarEmployeeId,
                    'can_add' => $canAdd,
                    'hint' => $hint,
                ];
            }
        }

        usort(
            $suggestions,
            static function (array $left, array $right): int {
                if ($left['can_add'] !== $right['can_add']) {
                    return $left['can_add'] ? -1 : 1;
                }

                $departmentCompare = strcasecmp($left['department_name'], $right['department_name']);
                if ($departmentCompare !== 0) {
                    return $departmentCompare;
                }

                return strcasecmp($left['user_label'], $right['user_label']);
            }
        );

        return $suggestions;
    }

    /**
     * Methode area department map.
     * @return array<string, mixed>
     */
    public static function areaDepartmentMap(): array
    {
        $map = [];
        foreach (self::getAreas() as $area) {
            $departmentId = trim((string) ($area['department_id'] ?? ''));
            if ($departmentId !== '') {
                $map[(string) (int) $area['id']] = $departmentId;
            }
        }

        return $map;
    }

    /**
     * Speichert einen Kalender-Bereich.
     * @param array $input
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function saveArea(array $input): array
    {
        $id = (int) ($input['area_id'] ?? 0);
        $name = trim((string) ($input['name'] ?? ''));
        $sortOrder = max(0, (int) ($input['sort_order'] ?? 0));
        $isActive = empty($input['is_active']) ? 0 : 1;
        $departmentId = trim((string) ($input['department_id'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Bitte geben Sie einen Bereichsnamen ein.');
        }
        if ($departmentId !== '' && !DepartmentRepository::exists($departmentId)) {
            throw new InvalidArgumentException('Die gewählte Abteilung existiert nicht.');
        }

        $pdo = Database::pdo();
        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE dg_calendar_areas
                 SET name = :name, sort_order = :sort_order, is_active = :is_active, department_id = :department_id
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'name' => $name,
                'sort_order' => $sortOrder,
                'is_active' => $isActive,
                'department_id' => $departmentId,
            ]);
            if ($stmt->rowCount() === 0 && self::getArea($id) === null) {
                throw new RuntimeException('Bereich nicht gefunden.');
            }

            return ['message' => 'Bereich aktualisiert.'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO dg_calendar_areas (name, department_id, sort_order, is_active)
             VALUES (:name, :department_id, :sort_order, :is_active)'
        );
        $stmt->execute([
            'name' => $name,
            'department_id' => $departmentId,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
        ]);

        return ['message' => 'Bereich gespeichert.'];
    }

    /**
     * Löscht einen Kalender-Bereich.
     * @param int $id
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     */
    public static function deleteArea(int $id): array
    {
        if ($id < 1) {
            throw new InvalidArgumentException('ID erforderlich.');
        }

        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM dg_calendar_employee_areas WHERE area_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM dg_calendar_areas WHERE id = :id')->execute(['id' => $id]);

        return ['message' => 'Bereich gelöscht.'];
    }

    /**
     * Speichert einen Kalender-Mitarbeiter.
     * @param array $input
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function saveEmployee(array $input): array
    {
        $id = (int) ($input['employee_id'] ?? 0);
        $name = trim((string) ($input['name'] ?? ''));
        $sortOrder = max(0, (int) ($input['sort_order'] ?? 0));
        $isActive = empty($input['is_active']) ? 0 : 1;
        $userId = max(0, (int) ($input['user_id'] ?? 0));
        $contactId = max(0, (int) ($input['contact_id'] ?? 0));
        $supervisorId = max(0, (int) ($input['supervisor_id'] ?? 0));
        $areaIds = array_values(array_filter(array_map('intval', (array) ($input['area_ids'] ?? []))));

        if ($contactId < 1) {
            throw new InvalidArgumentException(
                'Kalender-Mitarbeiter brauchen einen Mitarbeiter-Kontakt (Personal). Bitte Kontakt wählen.'
            );
        }
        $contact = ContactRepository::findById($contactId);
        if ($contact === null || !ContactRepository::isStaffContactRole($contact->contactRole)) {
            throw new InvalidArgumentException('Der gewählte Kontakt ist kein Mitarbeiter-Kontakt.');
        }
        if ($name === '') {
            $name = $contact->listLabel();
        }

        if ($name === '') {
            throw new InvalidArgumentException('Bitte geben Sie einen Namen ein oder wählen Sie einen Kontakt.');
        }
        if ($areaIds === []) {
            throw new InvalidArgumentException('Bitte wählen Sie mindestens einen Bereich aus.');
        }
        if ($userId > 0) {
            $linkedUser = UserRepository::findById($userId);
            if ($linkedUser === null) {
                throw new InvalidArgumentException('Der gewählte CRM-Benutzer existiert nicht.');
            }
            if (!RoleResolver::isStaff($linkedUser)) {
                throw new InvalidArgumentException(
                    'Nur CRM-Benutzer mit Mitarbeiter-Markierung oder Admin-Rolle können verknüpft werden.'
                );
            }
        }
        if ($supervisorId > 0) {
            if ($supervisorId === $id) {
                throw new InvalidArgumentException('Ein Mitarbeiter kann nicht sein eigener Vorgesetzter sein.');
            }
            if (self::getEmployee($supervisorId) === null) {
                throw new InvalidArgumentException('Der gewählte Vorgesetzte existiert nicht.');
            }
        }

        $pdo = Database::pdo();
        $conflictSql = 'SELECT id FROM dg_calendar_employees WHERE contact_id = :contact_id';
        $conflictParams = ['contact_id' => $contactId];
        if ($id > 0) {
            $conflictSql .= ' AND id != :id';
            $conflictParams['id'] = $id;
        }
        $stmt = $pdo->prepare($conflictSql);
        $stmt->execute($conflictParams);
        if ($stmt->fetchColumn()) {
            throw new InvalidArgumentException('Dieser Kontakt ist bereits einem anderen Kalender-Mitarbeiter zugeordnet.');
        }
        if ($userId > 0) {
            $conflictSql = 'SELECT id FROM dg_calendar_employees WHERE user_id = :user_id';
            $params = ['user_id' => $userId];
            if ($id > 0) {
                $conflictSql .= ' AND id != :id';
                $params['id'] = $id;
            }
            $stmt = $pdo->prepare($conflictSql);
            $stmt->execute($params);
            if ($stmt->fetchColumn()) {
                throw new InvalidArgumentException('Dieser CRM-Benutzer ist bereits einem anderen Kalender-Mitarbeiter zugeordnet.');
            }
        }

        if ($id > 0) {
            if (self::getEmployee($id) === null) {
                throw new RuntimeException('Mitarbeiter nicht gefunden.');
            }
            $stmt = $pdo->prepare(
                'UPDATE dg_calendar_employees
                 SET name = :name, contact_id = :contact_id, sort_order = :sort_order, is_active = :is_active,
                     user_id = :user_id, supervisor_id = :supervisor_id
                 WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'name' => $name,
                'contact_id' => $contactId,
                'sort_order' => $sortOrder,
                'is_active' => $isActive,
                'user_id' => $userId,
                'supervisor_id' => $supervisorId,
            ]);
            self::saveEmployeeAreas($id, $areaIds);

            return ['message' => 'Mitarbeiter aktualisiert.'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO dg_calendar_employees (name, contact_id, sort_order, is_active, user_id, supervisor_id)
             VALUES (:name, :contact_id, :sort_order, :is_active, :user_id, :supervisor_id)'
        );
        $stmt->execute([
            'name' => $name,
            'contact_id' => $contactId,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'user_id' => $userId,
            'supervisor_id' => $supervisorId,
        ]);
        $newId = (int) $pdo->lastInsertId();
        self::saveEmployeeAreas($newId, $areaIds);

        return ['message' => 'Mitarbeiter gespeichert.'];
    }

    /**
     * Löscht einen Kalender-Mitarbeiter.
     * @param int $id
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public static function deleteEmployee(int $id): array
    {
        if ($id < 1) {
            throw new InvalidArgumentException('ID erforderlich.');
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM dg_bookings
             WHERE employee_id = :id AND LOWER(status) NOT IN ('storniert', 'cancelled', 'canceled', 'cancel')"
        );
        $stmt->execute(['id' => $id]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new RuntimeException('Mitarbeiter hat noch aktive Buchungen. Bitte deaktivieren statt löschen.');
        }

        $pdo->prepare('DELETE FROM dg_calendar_employee_areas WHERE employee_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM dg_calendar_employee_hours WHERE employee_id = :id')->execute(['id' => $id]);
        if (self::dayWindowsTableReady()) {
            $pdo->prepare('DELETE FROM dg_calendar_employee_day_windows WHERE employee_id = :id')->execute(['id' => $id]);
        }
        $pdo->prepare('DELETE FROM dg_calendar_employee_absences WHERE employee_id = :id')->execute(['id' => $id]);
        $pdo->prepare('DELETE FROM dg_calendar_employees WHERE id = :id')->execute(['id' => $id]);

        return ['message' => 'Mitarbeiter gelöscht.'];
    }

    /**
     * Speichert Arbeitszeiten eines Mitarbeiters.
     * @param int $employeeId Mitarbeiter-/Benutzer-ID
     * @param array $windows Zeitfenster
     * @return array<string, mixed>
     * @throws InvalidArgumentException
     */
    public static function saveEmployeeHours(int $employeeId, array $windows): array
    {
        if ($employeeId < 1 || self::getEmployee($employeeId) === null) {
            throw new InvalidArgumentException('Mitarbeiter nicht gefunden.');
        }

        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM dg_calendar_employee_hours WHERE employee_id = :id')->execute(['id' => $employeeId]);

        $stmt = $pdo->prepare(
            'INSERT INTO dg_calendar_employee_hours (employee_id, weekday, start_time, end_time)
             VALUES (:employee_id, :weekday, :start_time, :end_time)'
        );

        $saved = 0;
        foreach ($windows as $window) {
            $weekday = (int) ($window['weekday'] ?? 0);
            if ($weekday < 1 || $weekday > 7) {
                continue;
            }
            $start = self::normalizeTime((string) ($window['start_time'] ?? ''));
            $end = self::normalizeTime((string) ($window['end_time'] ?? ''));
            if ($start === '' || $end === '' || $start >= $end) {
                continue;
            }
            $stmt->execute([
                'employee_id' => $employeeId,
                'weekday' => $weekday,
                'start_time' => $start,
                'end_time' => $end,
            ]);
            $saved++;
        }

        return ['message' => 'Arbeitszeiten gespeichert.', 'count' => $saved];
    }

    public static function dayWindowsTableReady(): bool
    {
        if (!self::useDatabase()) {
            return false;
        }
        try {
            $r = Database::pdo()->query("SHOW TABLES LIKE 'dg_calendar_employee_day_windows'");

            return $r !== false && $r->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Kalender-Mitarbeiter-ID zum Kontakt (aktive Zeile bevorzugt).
     */
    public static function findEmployeeIdByContactId(int $contactId): int
    {
        if ($contactId < 1 || !self::useDatabase()) {
            return 0;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id FROM dg_calendar_employees
             WHERE contact_id = :cid
             ORDER BY is_active DESC, sort_order ASC, id ASC
             LIMIT 1'
        );
        $stmt->execute(['cid' => $contactId]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : 0;
    }

    /**
     * @return list<array{id: int, work_date: string, start_time: string, end_time: string, updated_by: int|null}>
     */
    public static function listDayWindows(int $employeeId, string $fromYmd, string $toYmd): array
    {
        if (!self::dayWindowsTableReady()
            || $employeeId < 1
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromYmd)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toYmd)
        ) {
            return [];
        }
        $stmt = Database::pdo()->prepare(
            'SELECT id, work_date, start_time, end_time, updated_by
             FROM dg_calendar_employee_day_windows
             WHERE employee_id = :eid AND work_date >= :from AND work_date <= :to
             ORDER BY work_date ASC, start_time ASC, id ASC'
        );
        $stmt->execute(['eid' => $employeeId, 'from' => $fromYmd, 'to' => $toYmd]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'work_date' => (string) ($row['work_date'] ?? ''),
                'start_time' => (string) ($row['start_time'] ?? ''),
                'end_time' => (string) ($row['end_time'] ?? ''),
                'updated_by' => isset($row['updated_by']) && $row['updated_by'] !== null
                    ? (int) $row['updated_by']
                    : null,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{id: int, work_date: string, start_time: string, end_time: string}>
     */
    public static function listDayWindowsForDate(int $employeeId, string $workDate): array
    {
        return self::listDayWindows($employeeId, $workDate, $workDate);
    }

    /**
     * Ersetzt Planfenster eines Tages (leeres Array = Tag löschen → Wochenraster-Fallback).
     *
     * @param list<array{start_time?: string, end_time?: string}> $windows
     * @return array{message: string, count: int}
     */
    public static function replaceDayWindowsForDate(
        int $employeeId,
        string $workDate,
        array $windows,
        ?int $updatedBy = null
    ): array {
        if ($employeeId < 1 || self::getEmployee($employeeId) === null) {
            throw new InvalidArgumentException('Mitarbeiter nicht gefunden.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
            throw new InvalidArgumentException('Ungültiges Datum.');
        }
        if (!self::dayWindowsTableReady()) {
            throw new RuntimeException('Arbeitsplan-Tabelle fehlt — Migration 141 ausführen.');
        }

        $normalized = [];
        foreach ($windows as $window) {
            if (!is_array($window)) {
                continue;
            }
            $start = self::normalizeTime((string) ($window['start_time'] ?? ''));
            $end = self::normalizeTime((string) ($window['end_time'] ?? ''));
            if ($start === '' || $end === '' || $start >= $end) {
                continue;
            }
            $normalized[] = ['start_time' => $start, 'end_time' => $end];
        }

        $pdo = Database::pdo();
        $pdo->prepare(
            'DELETE FROM dg_calendar_employee_day_windows WHERE employee_id = :eid AND work_date = :d'
        )->execute(['eid' => $employeeId, 'd' => $workDate]);

        if ($normalized === []) {
            return ['message' => 'Planfenster für den Tag entfernt (Wochenraster gilt wieder).', 'count' => 0];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO dg_calendar_employee_day_windows
                (employee_id, work_date, start_time, end_time, updated_by)
             VALUES (:eid, :d, :start, :end, :uid)'
        );
        $uid = $updatedBy !== null && $updatedBy > 0 ? $updatedBy : null;
        foreach ($normalized as $w) {
            $stmt->execute([
                'eid' => $employeeId,
                'd' => $workDate,
                'start' => $w['start_time'],
                'end' => $w['end_time'],
                'uid' => $uid,
            ]);
        }

        return ['message' => 'Arbeitsplan für den Tag gespeichert.', 'count' => count($normalized)];
    }

    /**
     * Speichert Wochen-/Monatsplan: days[YYYY-MM-DD] = list of {start_time,end_time}.
     * Fehlende Tage in $days werden nicht angefasst; leere Liste löscht den Tag.
     *
     * @param array<string, list<array{start_time?: string, end_time?: string}>> $days
     * @return array{message: string, days: int, windows: int}
     */
    public static function replaceDayWindowsMap(int $employeeId, array $days, ?int $updatedBy = null): array
    {
        $dayCount = 0;
        $windowCount = 0;
        foreach ($days as $date => $windows) {
            $date = (string) $date;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            if (!is_array($windows)) {
                $windows = [];
            }
            $res = self::replaceDayWindowsForDate($employeeId, $date, $windows, $updatedBy);
            ++$dayCount;
            $windowCount += (int) ($res['count'] ?? 0);
        }

        return [
            'message' => 'Arbeitsplan gespeichert (' . $dayCount . ' Tage, ' . $windowCount . ' Fenster).',
            'days' => $dayCount,
            'windows' => $windowCount,
        ];
    }

    /**
     * Planfenster für den Tag, sonst Wochenraster.
     *
     * @return list<array{start_time: string, end_time: string}>
     */
    public static function resolveWindowsForDay(int $employeeId, DateTimeImmutable $day): array
    {
        if ($employeeId < 1) {
            return [];
        }
        if (self::dayWindowsTableReady()) {
            $dated = self::listDayWindowsForDate($employeeId, $day->format('Y-m-d'));
            if ($dated !== []) {
                $out = [];
                foreach ($dated as $row) {
                    $out[] = [
                        'start_time' => (string) ($row['start_time'] ?? ''),
                        'end_time' => (string) ($row['end_time'] ?? ''),
                    ];
                }

                return $out;
            }
        }

        return self::getHoursForWeekday($employeeId, (int) $day->format('N'));
    }

    /**
     * Schicht → Kalender-Planfenster (ein Fenster; Übernacht-Schichten werden übersprungen).
     */
    public static function syncDayWindowFromShift(
        int $contactId,
        string $workDate,
        string $startTime,
        string $endTime,
        ?int $updatedBy = null
    ): void {
        $employeeId = self::findEmployeeIdByContactId($contactId);
        if ($employeeId < 1 || !self::dayWindowsTableReady()) {
            return;
        }
        $start = self::normalizeTime($startTime);
        $end = self::normalizeTime($endTime);
        if ($start === '' || $end === '' || $start >= $end) {
            // Übernacht oder ungültig: Planfenster löschen, Wochenraster bleibt
            self::replaceDayWindowsForDate($employeeId, $workDate, [], $updatedBy);

            return;
        }
        self::replaceDayWindowsForDate(
            $employeeId,
            $workDate,
            [['start_time' => $start, 'end_time' => $end]],
            $updatedBy
        );
    }

    /**
     * Schicht gelöscht → Planfenster für den Tag entfernen.
     */
    public static function clearDayWindowsForContactDate(
        int $contactId,
        string $workDate,
        ?int $updatedBy = null
    ): void {
        $employeeId = self::findEmployeeIdByContactId($contactId);
        if ($employeeId < 1 || !self::dayWindowsTableReady()) {
            return;
        }
        self::replaceDayWindowsForDate($employeeId, $workDate, [], $updatedBy);
    }

    /**
     * Führt aus: parse hours windows.
     * @param array $input Eingabedaten
     * @return list<array{weekday: int, start_time: string, end_time: string}>
     */
    public static function parseHoursWindows(array $input): array
    {
        $raw = [];
        if (!empty($input['windows_json'])) {
            $decoded = json_decode((string) $input['windows_json'], true);
            if (is_array($decoded)) {
                $raw = $decoded;
            }
        }

        $windows = [];
        foreach ($raw as $window) {
            if (!is_array($window)) {
                continue;
            }
            $windows[] = [
                'weekday' => (int) ($window['weekday'] ?? 0),
                'start_time' => trim((string) ($window['start_time'] ?? '')),
                'end_time' => trim((string) ($window['end_time'] ?? '')),
            ];
        }

        return $windows;
    }

    /**
     * Führt aus: render hours editor html.
     * @param int $employeeId
     * @return string
     * @throws InvalidArgumentException
     */
    public static function renderHoursEditorHtml(int $employeeId): string
    {
        $employee = self::getEmployee($employeeId);
        if ($employee === null) {
            throw new InvalidArgumentException('Mitarbeiter nicht gefunden.');
        }

        $labels = self::weekdayLabels();
        $hours = self::getEmployeeHours($employeeId);
        $byDay = [];
        foreach (array_keys($labels) as $wd) {
            $byDay[$wd] = [];
        }
        foreach ($hours as $row) {
            $wd = (int) $row['weekday'];
            if (isset($byDay[$wd])) {
                $byDay[$wd][] = $row;
            }
        }

        ob_start();
        ?>
        <div class="dg-cal-schedule-panel" data-employee-id="<?= (int) $employeeId ?>">
          <p class="dg-lead">Wöchentliche Arbeitszeiten für <strong><?= View::escape((string) $employee['name']) ?></strong> (Raster: <?= self::SLOT_STEP_MINUTES ?> Minuten). Ohne Zeitfenster ist der Mitarbeiter nicht buchbar.</p>
          <div class="dg-cal-schedule-editor">
            <?php foreach ($labels as $weekday => $label) : ?>
              <div class="dg-cal-schedule-day" data-weekday="<?= (int) $weekday ?>">
                <div class="dg-cal-schedule-day__label"><?= View::escape($label) ?></div>
                <div class="dg-cal-schedule-day__windows">
                  <?php
                    $dayWindows = $byDay[$weekday] !== [] ? $byDay[$weekday] : [['start_time' => '', 'end_time' => '']];
                    foreach ($dayWindows as $window) :
                        $start = self::formatTimeHm((string) ($window['start_time'] ?? ''));
                        $end = self::formatTimeHm((string) ($window['end_time'] ?? ''));
                  ?>
                    <div class="dg-cal-schedule-window">
                      <?= self::timeSelectHtml('schedule-start', $start) ?>
                      <span class="dg-cal-schedule-sep">–</span>
                      <?= self::timeSelectHtml('schedule-end', $end) ?>
                      <button type="button" class="dg-button dg-button--small dg-cal-remove-window" title="Fenster entfernen">&times;</button>
                    </div>
                  <?php endforeach; ?>
                </div>
                <button type="button" class="dg-button dg-button--small dg-cal-add-window">+ Fenster</button>
              </div>
            <?php endforeach; ?>
            <p>
              <button type="button" class="dg-button dg-button--primary dg-cal-save-hours" data-employee-id="<?= (int) $employeeId ?>">Arbeitszeiten speichern</button>
            </p>
          </div>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Methode employee has hours.
     * @param int $employeeId
     * @return bool
     */
    public static function employeeHasHours(int $employeeId): bool
    {
        return self::getEmployeeHours($employeeId) !== [];
    }

    /**
     * Methode hours summary.
     * @param int $employeeId
     * @return string
     */
    public static function hoursSummary(int $employeeId): string
    {
        $hours = self::getEmployeeHours($employeeId);
        if ($hours === []) {
            return '';
        }

        $labels = self::weekdayLabels();
        $byDay = [];
        foreach ($hours as $row) {
            $wd = (int) $row['weekday'];
            $byDay[$wd][] = self::formatTimeHm((string) $row['start_time']) . '–' . self::formatTimeHm((string) $row['end_time']);
        }

        $parts = [];
        foreach ($labels as $wd => $label) {
            if (!empty($byDay[$wd])) {
                $parts[] = $label . ' ' . implode(', ', $byDay[$wd]);
            }
        }

        return implode('; ', $parts);
    }

    /**
     * Methode absence type label.
     * @param string $type
     * @return string
     */
    public static function absenceTypeLabel(string $type): string
    {
        return match ($type) {
            'vacation' => 'Urlaub',
            'sick' => 'Krank',
            default => 'Sonstiges',
        };
    }

    /**
     * Liefert employee by id.
     * @param int $id
     * @return array|null
     */
    public static function getEmployeeById(int $id): ?array
    {
        return self::getEmployee($id);
    }

    /**
     * Prüft: is employee absent on date.
     * @param int $employeeId
     * @param string $dateYmd
     * @return bool
     */
    public static function isEmployeeAbsentOnDate(int $employeeId, string $dateYmd): bool
    {
        if ($employeeId < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd) || !self::useDatabase()) {
            return false;
        }

        $employee = self::getEmployee($employeeId);
        $contactId = is_array($employee) ? (int) ($employee['contact_id'] ?? 0) : 0;
        if ($contactId > 0
            && class_exists('TimeAbsenceRepository')
            && TimeAbsenceRepository::tableReady()
        ) {
            return TimeAbsenceRepository::approvedOnDate($contactId, $dateYmd) !== null;
        }

        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM dg_calendar_employee_absences
             WHERE employee_id = :employee_id AND start_date <= :d_from AND end_date >= :d_to'
        );
        $stmt->execute(['employee_id' => $employeeId, 'd_from' => $dateYmd, 'd_to' => $dateYmd]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Liefert hours for weekday.
     * @param int $employeeId
     * @param int $weekday
     * @return array<string, mixed>
     */
    public static function getHoursForWeekday(int $employeeId, int $weekday): array
    {
        $windows = [];
        foreach (self::getEmployeeHours($employeeId) as $row) {
            if ((int) ($row['weekday'] ?? 0) !== $weekday) {
                continue;
            }
            $windows[] = [
                'start_time' => (string) ($row['start_time'] ?? ''),
                'end_time' => (string) ($row['end_time'] ?? ''),
            ];
        }

        return $windows;
    }

    /**
     * Methode window bounds on day.
     * @param DateTimeImmutable $day
     * @param string $startTime
     * @param string $endTime
     * @return array|null
     */
    public static function windowBoundsOnDay(DateTimeImmutable $day, string $startTime, string $endTime): ?array
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', trim($startTime), $startMatch)) {
            return null;
        }
        if (!preg_match('/^(\d{1,2}):(\d{2})/', trim($endTime), $endMatch)) {
            return null;
        }

        $windowStart = $day->setTime((int) $startMatch[1], (int) $startMatch[2], 0);
        $windowEnd = $day->setTime((int) $endMatch[1], (int) $endMatch[2], 0);

        if ($windowEnd <= $windowStart) {
            return null;
        }

        return [$windowStart, $windowEnd];
    }

    /**
     * Prüft: is employee working at.
     * @param int $employeeId
     * @param DateTimeImmutable $slotStart
     * @param DateTimeImmutable $slotEnd
     * @return bool
     */
    public static function isEmployeeWorkingAt(
        int $employeeId,
        DateTimeImmutable $slotStart,
        DateTimeImmutable $slotEnd,
    ): bool {
        if ($employeeId < 1) {
            return false;
        }

        $windows = self::resolveWindowsForDay($employeeId, $slotStart);
        if ($windows === []) {
            return false;
        }

        foreach ($windows as $window) {
            $bounds = self::windowBoundsOnDay($slotStart, $window['start_time'], $window['end_time']);
            if ($bounds === null) {
                continue;
            }

            [$windowStart, $windowEnd] = $bounds;
            if ($slotStart >= $windowStart && $slotEnd <= $windowEnd) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft: is employee schedulable at.
     * @param int $employeeId
     * @param string $slotDatetime
     * @param int $durationMinutes
     * @return bool
     */
    public static function isEmployeeSchedulableAt(int $employeeId, string $slotDatetime, int $durationMinutes): bool
    {
        if ($employeeId < 1 || $durationMinutes < 1) {
            return false;
        }

        $normalized = BookingSlotService::normalizeSlotDatetime($slotDatetime);
        $slotStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized, new DateTimeZone((string) App::config('timezone', 'Europe/Berlin')));
        if (!$slotStart) {
            return false;
        }

        if (self::isEmployeeAbsentOnDate($employeeId, $slotStart->format('Y-m-d'))) {
            return false;
        }

        $slotEnd = $slotStart->modify('+' . $durationMinutes . ' minutes');

        return self::isEmployeeWorkingAt($employeeId, $slotStart, $slotEnd);
    }

    /**
     * Liefert merged day windows for employees.
     * @param list<int> $employeeIds
     * @param DateTimeImmutable $day
     * @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>
     */
    public static function getMergedDayWindowsForEmployees(array $employeeIds, DateTimeImmutable $day): array
    {
        $ranges = [];

        foreach ($employeeIds as $employeeId) {
            $employeeId = (int) $employeeId;
            if ($employeeId < 1) {
                continue;
            }
            if (self::isEmployeeAbsentOnDate($employeeId, $day->format('Y-m-d'))) {
                continue;
            }

            foreach (self::resolveWindowsForDay($employeeId, $day) as $window) {
                $bounds = self::windowBoundsOnDay($day, $window['start_time'], $window['end_time']);
                if ($bounds !== null) {
                    $ranges[] = $bounds;
                }
            }
        }

        if ($ranges === []) {
            return [];
        }

        usort($ranges, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($ranges as $range) {
            if ($merged === []) {
                $merged[] = $range;
                continue;
            }

            $lastIndex = count($merged) - 1;
            if ($range[0] <= $merged[$lastIndex][1]) {
                if ($range[1] > $merged[$lastIndex][1]) {
                    $merged[$lastIndex][1] = $range[1];
                }
            } else {
                $merged[] = $range;
            }
        }

        return $merged;
    }

    /**
     * Liefert employee day windows.
     * @param int $employeeId
     * @param DateTimeImmutable $day
     * @return array<string, mixed>
     */
    public static function getEmployeeDayWindows(int $employeeId, DateTimeImmutable $day): array
    {
        return self::getMergedDayWindowsForEmployees([$employeeId], $day);
    }

    /**
     * Prüft: has active employees.
     * @return bool
     */
    public static function hasActiveEmployees(): bool
    {
        if (!self::useDatabase()) {
            return false;
        }

        $count = (int) Database::pdo()->query(
            'SELECT COUNT(*) FROM dg_calendar_employees
             WHERE is_active = 1 AND contact_id IS NOT NULL AND contact_id > 0'
        )->fetchColumn();

        return $count > 0;
    }

    /**
     * Liefert employee ids for area.
     * @param int $areaId
     * @return array<string, mixed>
     */
    public static function getEmployeeIdsForArea(int $areaId): array
    {
        if ($areaId < 1 || !self::useDatabase()) {
            return [];
        }

        $area = self::getArea($areaId);
        if ($area === null) {
            return [];
        }

        $stmt = Database::pdo()->prepare(
            'SELECT DISTINCT e.id
             FROM dg_calendar_employees e
             INNER JOIN dg_calendar_employee_areas ea ON ea.employee_id = e.id
             WHERE ea.area_id = :area_id AND e.is_active = 1
             ORDER BY e.sort_order ASC, e.name ASC'
        );
        $stmt->execute(['area_id' => $areaId]);
        $employeeIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);

        $departmentId = trim((string) ($area['department_id'] ?? ''));
        $employeeIds = array_values(array_filter(
            $employeeIds,
            static function (int $employeeId): bool {
                $employee = self::getEmployeeById($employeeId);
                if ($employee === null) {
                    return false;
                }

                return (int) ($employee['contact_id'] ?? 0) > 0;
            }
        ));

        if ($departmentId === '') {
            return $employeeIds;
        }

        $deptUserIds = DepartmentRepository::userIdsForDepartment($departmentId);

        return array_values(array_filter(
            $employeeIds,
            static function (int $employeeId) use ($deptUserIds): bool {
                $employee = self::getEmployeeById($employeeId);
                if ($employee === null) {
                    return false;
                }

                $userId = (int) ($employee['user_id'] ?? 0);
                if ($userId > 0) {
                    return in_array($userId, $deptUserIds, true);
                }

                // Kontakt verknüpft, aber kein CRM-Benutzer: bei Abteilungsfilter trotzdem erlauben
                // (Kontakt ist Pflicht; Abteilungszuordnung läuft sonst über Benutzer).
                return true;
            }
        ));
    }

    /**
     * Uses Employee Scheduling For Article.
     * @param int $articleId
     * @return bool
     */
    public static function usesEmployeeSchedulingForArticle(int $articleId): bool
    {
        if ($articleId < 1 || !self::hasActiveEmployees()) {
            return false;
        }

        $areaId = CalendarArticleRepository::getAreaId($articleId);

        return $areaId > 0 && self::getEmployeeIdsForArea($areaId) !== [];
    }

    /**
     * Liefert qualified employee ids for article.
     * @param int $articleId
     * @return array<string, mixed>
     */
    public static function getQualifiedEmployeeIdsForArticle(int $articleId): array
    {
        return self::getEmployeeIdsForArea(CalendarArticleRepository::getAreaId($articleId));
    }

    /**
     * Liefert merged day windows for article.
     * @param int $articleId
     * @param DateTimeImmutable $day
     * @return array<string, mixed>
     */
    public static function getMergedDayWindowsForArticle(int $articleId, DateTimeImmutable $day): array
    {
        return self::getMergedDayWindowsForEmployees(self::getQualifiedEmployeeIdsForArticle($articleId), $day);
    }

    /**
     * Methode booking employee options.
     * @return array<string, mixed>
     */
    public static function bookingEmployeeOptions(): array
    {
        $options = [];
        foreach (self::getEmployees(true) as $employee) {
            if ((int) ($employee['contact_id'] ?? 0) < 1) {
                continue;
            }
            $id = (int) ($employee['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $name = trim((string) ($employee['name'] ?? ''));
            if ($name === '') {
                $name = trim((string) ($employee['contact_label'] ?? ''));
            }
            if ($name === '') {
                $name = 'Mitarbeiter #' . $id;
            }
            $options[] = [
                'id' => $id,
                'name' => $name,
                'label' => $name, // Alias für ältere Views/Templates
                'area_ids' => array_map('intval', $employee['area_ids'] ?? []),
            ];
        }

        return $options;
    }

    /**
     * Methode employee name.
     * @param int $employeeId
     * @return string
     */
    public static function employeeName(int $employeeId): string
    {
        $employee = self::getEmployeeById($employeeId);

        return $employee ? (string) ($employee['name'] ?? '') : '';
    }

    /**
     * Liefert Uhrzeit-Optionen für Select-Felder.
     * @return list<string>
     */
    public static function timeOptions(): array
    {
        $options = [];
        for ($hour = 0; $hour < 24; $hour++) {
            for ($minute = 0; $minute < 60; $minute += self::SLOT_STEP_MINUTES) {
                $options[] = sprintf('%02d:%02d', $hour, $minute);
            }
        }

        return $options;
    }

    /**
     * Liefert Wochentags-Bezeichnungen.
     * @return array<int, string>
     */
    public static function weekdayLabels(): array
    {
        return [
            1 => 'Montag',
            2 => 'Dienstag',
            3 => 'Mittwoch',
            4 => 'Donnerstag',
            5 => 'Freitag',
            6 => 'Samstag',
            7 => 'Sonntag',
        ];
    }

    /**
     * Liefert einen Kalender-Bereich.
     * @param int $id
     * @return array|null
     */
    private static function getArea(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_calendar_areas WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Liefert einen Kalender-Mitarbeiter.
     * @param int $id
     * @return array|null
     */
    private static function getEmployee(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM dg_calendar_employees WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['area_ids'] = self::getEmployeeAreaIds($id);

        return $row;
    }

    /**
     * Liefert employee area ids.
     * @param int $employeeId
     * @return array<string, mixed>
     */
    private static function getEmployeeAreaIds(int $employeeId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT area_id FROM dg_calendar_employee_areas WHERE employee_id = :employee_id'
        );
        $stmt->execute(['employee_id' => $employeeId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * Speichert employee areas.
     * @param int $employeeId
     * @param array $areaIds
     * @return void
     */
    private static function saveEmployeeAreas(int $employeeId, array $areaIds): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM dg_calendar_employee_areas WHERE employee_id = :id')->execute(['id' => $employeeId]);
        $stmt = $pdo->prepare(
            'INSERT INTO dg_calendar_employee_areas (employee_id, area_id) VALUES (:employee_id, :area_id)'
        );
        foreach ($areaIds as $areaId) {
            if ($areaId > 0) {
                $stmt->execute(['employee_id' => $employeeId, 'area_id' => $areaId]);
            }
        }
    }

    /**
     * Liefert Arbeitszeiten eines Mitarbeiters.
     * @param int $employeeId
     * @return list<array<string, mixed>>
     */
    private static function getEmployeeHours(int $employeeId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM dg_calendar_employee_hours WHERE employee_id = :employee_id ORDER BY weekday ASC, start_time ASC'
        );
        $stmt->execute(['employee_id' => $employeeId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Erzeugt HTML für eine Uhrzeit-Auswahl.
     * @param string $class
     * @param string $selected
     * @return string
     */
    private static function timeSelectHtml(string $class, string $selected): string
    {
        $html = '<select class="' . View::escape($class) . '"><option value="">—</option>';
        foreach (self::timeOptions() as $option) {
            $sel = $option === $selected ? ' selected' : '';
            $html .= '<option value="' . View::escape($option) . '"' . $sel . '>' . View::escape($option) . '</option>';
        }
        $html .= '</select>';

        return $html;
    }

    /**
     * Führt aus: normalize time.
     * @param string $value
     * @return string
     */
    private static function normalizeTime(string $value): string
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', trim($value), $m)) {
            return '';
        }
        $total = ((int) $m[1] * 60) + (int) $m[2];
        $snapped = (int) round($total / self::SLOT_STEP_MINUTES) * self::SLOT_STEP_MINUTES;
        if ($snapped >= 24 * 60) {
            $snapped = 24 * 60 - self::SLOT_STEP_MINUTES;
        }

        return sprintf('%02d:%02d:00', intdiv($snapped, 60), $snapped % 60);
    }

    /**
     * Methode format time hm.
     * @param string $time
     * @return string
     */
    private static function formatTimeHm(string $time): string
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})/', $time, $m)) {
            return '';
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }

    /**
     * Prüft, ob die Datenbanktabelle verfügbar ist.
     * @return bool
     */
    private static function useDatabase(): bool
    {
        if (!Database::isConfigured()) {
            return false;
        }
        try {
            Database::pdo()->query('SELECT 1 FROM dg_calendar_areas LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Methode contact label.
     * @param int $contactId
     * @return string
     */
    private static function contactLabel(int $contactId): string
    {
        if ($contactId < 1) {
            return '';
        }

        $contact = ContactRepository::findById($contactId);

        return $contact ? $contact->listLabel() : '';
    }
}
