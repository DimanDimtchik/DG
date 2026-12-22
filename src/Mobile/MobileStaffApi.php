<?php
declare(strict_types=1);

/** Mitarbeiter-App-API `/api/mobile/staff/*`. */
final class MobileStaffApi
{
    /**
     * @param list<string> $parts
     * @return never
     */
    public static function handle(array $parts): void
    {
        $auth = MobileAuthService::requireAuth('staff');
        $contactId = (int) $auth['contact_id'];
        $subjectId = (int) $auth['subject_id'];
        $head = $parts[0] ?? '';
        $sub = $parts[1] ?? '';

        // MF4a — Push-Gerät registrieren / abmelden (Spiegel Kunden-API, app_id=mitarbeiter)
        if ($head === 'push') {
            if ($sub === 'register' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                $body = MobileApi::jsonBody();
                $result = MobilePushDeviceRepository::upsert(
                    'staff',
                    $subjectId > 0 ? $subjectId : $contactId,
                    $contactId,
                    (string) ($body['app_id'] ?? 'mitarbeiter'),
                    (string) ($body['platform'] ?? 'other'),
                    (string) ($body['token'] ?? $body['device_token'] ?? '')
                );
                MobileApi::ok($result);
            }
            if ($sub === 'unregister' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                $body = MobileApi::jsonBody();
                $tok = trim((string) ($body['token'] ?? $body['device_token'] ?? ''));
                $sid = $subjectId > 0 ? $subjectId : $contactId;
                $ok = MobilePushDeviceRepository::disableToken($tok, $sid, 'staff');
                MobileApi::ok(['unregistered' => $ok]);
            }
            MobileApi::fail(404, 'Unbekannter Push-Endpunkt.', 'not_found');
        }

        if ($head === 'profile' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            MobileApi::ok(self::profile($contactId));
        }

        if ($head === 'clock' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            MobileApi::ok([
                'status' => TimeClockService::currentStatus($contactId),
                'summary' => TimeClockService::daySummary($contactId),
            ]);
        }

        if ($head === 'clock' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $body = MobileApi::jsonBody();
            $event = (string) ($body['event_type'] ?? '');
            TimeClockService::recordEvent(
                $contactId,
                $event,
                null,
                TimeClockRepository::SOURCE_MOBILE
            );
            MobileApi::ok([
                'status' => TimeClockService::currentStatus($contactId),
                'summary' => TimeClockService::daySummary($contactId),
            ]);
        }

        if ($head === 'konto' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            OvertimeLotRepository::syncAccrualsFromWorkDays($contactId);
            $balance = OvertimeLotRepository::sumRemainingMinutes($contactId);
            $lots = [];
            foreach (OvertimeLotRepository::listOpenLots($contactId) as $lot) {
                if (!is_array($lot)) {
                    continue;
                }
                $lots[] = [
                    'accrued_date' => (string) ($lot['accrued_date'] ?? ''),
                    'minutes_remaining' => (int) ($lot['minutes_remaining'] ?? 0),
                    'remaining_display' => TimeClockService::formatMinutes((int) ($lot['minutes_remaining'] ?? 0)),
                    'expires_at' => (string) ($lot['expires_at'] ?? ''),
                ];
            }
            MobileApi::ok([
                'balance_minutes' => $balance,
                'balance_display' => TimeClockService::formatMinutes($balance),
                'lots' => $lots,
            ]);
        }

        if ($head === 'absences' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $month = trim((string) ($_GET['month'] ?? ''));
            if ($month === '' || !preg_match('/^\d{4}-\d{2}$/', $month)) {
                $month = date('Y-m');
            }
            $year = (int) substr($month, 0, 4);
            $rows = [];
            foreach (TimeAbsenceRepository::listForContact($contactId, $year) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $type = (string) ($row['type'] ?? '');
                $rows[] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'type' => $type,
                    'type_label' => TimeAbsenceService::typeLabel($type),
                    'type_short' => TimeAbsenceService::typeShort($type),
                    'color' => TimeAbsenceService::typeColor($type),
                    'date_from' => (string) ($row['date_from'] ?? ''),
                    'date_to' => (string) ($row['date_to'] ?? ''),
                    'days_count' => (float) ($row['days_count'] ?? 0),
                    'status' => (string) ($row['status'] ?? ''),
                    'status_label' => TimeVacationService::statusLabel((string) ($row['status'] ?? '')),
                    'reason' => (string) ($row['reason'] ?? ''),
                ];
            }
            $cal = TimeAbsenceService::personalMonthCalendar($contactId, $month);
            MobileApi::ok([
                'year' => $year,
                'month' => $month,
                'calendar' => $cal,
                'enabled_types' => TimeTrackingSettings::enabledAbsenceTypesForKiosk(),
                'type_options' => TimeAbsenceService::typeOptionsForKiosk(),
                'absences' => $rows,
            ]);
        }

        if ($head === 'absences' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $type = (string) ($_POST['type'] ?? MobileApi::jsonBody()['type'] ?? '');
            $from = (string) ($_POST['date_from'] ?? MobileApi::jsonBody()['date_from'] ?? '');
            $to = (string) ($_POST['date_to'] ?? MobileApi::jsonBody()['date_to'] ?? '');
            $reason = (string) ($_POST['reason'] ?? MobileApi::jsonBody()['reason'] ?? '');
            $half = !empty($_POST['half_day']) || !empty(MobileApi::jsonBody()['half_day']);
            $ack = !empty($_POST['acknowledge']) || !empty(MobileApi::jsonBody()['acknowledge']);
            $files = self::evidenceFilesFromRequest();
            $res = TimeAbsenceService::requestFromKiosk(
                $contactId,
                $type,
                $from,
                $to,
                $reason,
                $half,
                $files,
                $ack
            );
            MobileApi::ok($res);
        }

        if ($head === 'shifts' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $week = trim((string) ($_GET['week'] ?? ''));
            if ($week === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $week)) {
                $week = (new DateTimeImmutable('monday this week'))->format('Y-m-d');
            }
            $monday = new DateTimeImmutable($week);
            if ((int) $monday->format('N') !== 1) {
                $monday = $monday->modify('monday this week');
            }
            $sunday = $monday->modify('+6 days');
            $map = TimeShiftAssignmentRepository::mapForRange(
                $monday->format('Y-m-d'),
                $sunday->format('Y-m-d')
            );
            $mine = [];
            foreach ($map as $row) {
                if (!is_array($row) || (int) ($row['contact_id'] ?? 0) !== $contactId) {
                    continue;
                }
                $start = (string) ($row['start_time'] ?? '');
                $end = (string) ($row['end_time'] ?? '');
                $mins = 0;
                if ($start !== '' && $end !== '' && preg_match('/^\d{1,2}:\d{2}/', $start) && preg_match('/^\d{1,2}:\d{2}/', $end)) {
                    $s = (int) substr($start, 0, 2) * 60 + (int) substr($start, 3, 2);
                    $e = (int) substr($end, 0, 2) * 60 + (int) substr($end, 3, 2);
                    $mins = max(0, $e - $s);
                }
                $mine[] = [
                    'date' => (string) ($row['work_date'] ?? ''),
                    'template_name' => (string) ($row['template_name'] ?? ''),
                    'start_time' => $start,
                    'end_time' => $end,
                    'duration_minutes' => $mins,
                ];
            }
            usort($mine, static fn ($a, $b): int => strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? '')));
            MobileApi::ok([
                'week_monday' => $monday->format('Y-m-d'),
                'week_sunday' => $sunday->format('Y-m-d'),
                'shifts' => $mine,
            ]);
        }

        if ($head === 'arbeitsplan' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            $week = trim((string) ($_GET['week'] ?? ''));
            if ($week === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $week)) {
                $week = (new DateTimeImmutable('monday this week'))->format('Y-m-d');
            }
            $monday = TimeShiftAssignmentRepository::mondayOfWeek($week);
            $dates = TimeShiftAssignmentRepository::weekDates($monday);
            $sunday = $dates[6] ?? $monday;
            $employeeId = CalendarStaffRepository::findEmployeeIdByContactId($contactId);
            $days = [];
            foreach ($dates as $d) {
                $days[$d] = [];
            }
            if ($employeeId > 0 && CalendarStaffRepository::dayWindowsTableReady()) {
                foreach (CalendarStaffRepository::listDayWindows($employeeId, $monday, $sunday) as $row) {
                    $d = (string) ($row['work_date'] ?? '');
                    if ($d === '' || !isset($days[$d])) {
                        continue;
                    }
                    $days[$d][] = [
                        'start_time' => (string) ($row['start_time'] ?? ''),
                        'end_time' => (string) ($row['end_time'] ?? ''),
                    ];
                }
            }
            MobileApi::ok([
                'week_monday' => $monday,
                'week_sunday' => $sunday,
                'employee_id' => $employeeId,
                'calendar_linked' => $employeeId > 0,
                'days' => $days,
            ]);
        }

        if ($head === 'arbeitsplan' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $employeeId = CalendarStaffRepository::findEmployeeIdByContactId($contactId);
            if ($employeeId < 1) {
                MobileApi::fail(400, 'Kein Kalender-Mitarbeiter verknüpft.', 'no_calendar_employee');
            }
            if (!CalendarStaffRepository::dayWindowsTableReady()) {
                MobileApi::fail(503, 'Arbeitsplan nicht verfügbar (Migration).', 'migration');
            }
            $body = MobileApi::jsonBody();
            $rawDays = $body['days'] ?? null;
            if (!is_array($rawDays)) {
                MobileApi::fail(400, 'days erforderlich.', 'bad_request');
            }
            $map = [];
            foreach ($rawDays as $date => $windows) {
                $date = (string) $date;
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    continue;
                }
                $list = [];
                if (is_array($windows)) {
                    foreach ($windows as $w) {
                        if (!is_array($w)) {
                            continue;
                        }
                        $list[] = [
                            'start_time' => trim((string) ($w['start_time'] ?? '')),
                            'end_time' => trim((string) ($w['end_time'] ?? '')),
                        ];
                    }
                }
                $map[$date] = $list;
            }
            try {
                $res = CalendarStaffRepository::replaceDayWindowsMap($employeeId, $map, null);
                MobileApi::ok([
                    'employee_id' => $employeeId,
                    'message' => (string) ($res['message'] ?? 'Gespeichert.'),
                    'days' => (int) ($res['days'] ?? 0),
                    'windows' => (int) ($res['windows'] ?? 0),
                ]);
            } catch (Throwable $e) {
                MobileApi::fail(400, $e->getMessage(), 'bad_request');
            }
        }

        if ($head === 'documents' && $sub === 'download' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            self::downloadDocument($contactId);
        }

        if ($head === 'documents' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            self::uploadDocument($contactId);
        }

        if ($head === 'documents' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            MobileApi::ok(self::documentsPayload($contactId));
        }

        // ES6a: Unterschrift Upload/Canvas → appendNew source=app (nur eigener Kontakt)
        if ($head === 'signature' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            self::saveSignature($contactId);
        }

        if ($head === 'signature' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            MobileApi::ok(self::signaturePayload($contactId));
        }

        // MAA5a — eigenes Inventar. Nur offene Halterschaft des angemeldeten Kontakts.
        if ($head === 'inventory' && $sub === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            MobileApi::ok(self::inventoryPayload($contactId));
        }

        // MAA5b — Ort melden. Nur gehaltenes Mittel oder Mittel am eigenen offenen Auftrag.
        $inventoryAction = $parts[2] ?? '';
        if (
            $head === 'inventory'
            && $sub !== ''
            && ctype_digit($sub)
            && $inventoryAction === 'location'
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        ) {
            try {
                $saved = self::reportInventoryLocation($contactId, (int) $sub, MobileApi::jsonBody());
                if ($saved === null) {
                    MobileApi::fail(404, 'Inventar nicht gefunden.', 'not_found');
                }
                MobileApi::ok($saved);
            } catch (InvalidArgumentException $e) {
                $message = $e->getMessage();
                if ($message === 'Inventar nicht gefunden.') {
                    MobileApi::fail(404, $message, 'not_found');
                }
                MobileApi::fail(400, $message, 'bad_request');
            }
        }

        // MAA1c — Liste der eigenen offenen Zuweisungen.
        if ($head === 'jobs' && $sub === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
            MobileApi::ok(self::jobsPayload($contactId));
        }

        // MAA2a — Akte nur bei offener eigener Zuweisung. Kein Schreiben.
        $jobPath = $parts[2] ?? '';
        if (
            $head === 'jobs'
            && $sub !== ''
            && $jobPath === ''
            && ctype_digit($sub)
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
        ) {
            $file = self::jobFilePayload($contactId, (int) $sub);
            if ($file === null) {
                MobileApi::fail(404, 'Auftrag nicht gefunden.', 'not_found');
            }
            MobileApi::ok($file);
        }

        // MAA3b — Abnahme und Foto am eigenen Kopf. Dieselben Dienste wie die CRM-Akte.
        $jobItem = $parts[3] ?? '';
        $jobPhoto = $parts[4] ?? '';
        if ($head === 'jobs' && $sub !== '' && ctype_digit($sub) && $jobPath === 'acceptance') {
            $jobId = (int) $sub;
            $method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
            try {
                if ($jobItem === '' && $method === 'GET') {
                    $acceptance = self::jobAcceptancePayload($contactId, $jobId);
                    if ($acceptance === null) {
                        MobileApi::fail(404, 'Auftrag nicht gefunden.', 'not_found');
                    }
                    MobileApi::ok($acceptance);
                }
                if ($jobItem === 'photo' && $method === 'POST') {
                    $itemId = self::acceptanceItemId();
                    $saved = self::attachStaffAcceptancePhoto(
                        $contactId,
                        $jobId,
                        $itemId,
                        self::acceptanceUploadField()
                    );
                    if ($saved === null) {
                        MobileApi::fail(404, 'Auftrag nicht gefunden.', 'not_found');
                    }
                    MobileApi::ok($saved);
                }
                if ($jobItem === 'fulfill' && $method === 'POST') {
                    $itemId = self::acceptanceItemId();
                    $saved = self::fulfillStaffAcceptance(
                        $contactId,
                        $jobId,
                        $itemId,
                        self::acceptanceUploadField()
                    );
                    if ($saved === null) {
                        MobileApi::fail(404, 'Auftrag nicht gefunden.', 'not_found');
                    }
                    MobileApi::ok($saved);
                }
                if ($jobItem === 'photos' && ctype_digit($jobPhoto) && $method === 'GET') {
                    $photo = self::staffAcceptancePhoto($contactId, $jobId, (int) $jobPhoto);
                    if ($photo === null) {
                        MobileApi::fail(404, 'Foto nicht gefunden.', 'not_found');
                    }
                    try {
                        OrderJobAcceptancePhotoStorage::sendDownload($jobId, (int) $jobPhoto);
                    } catch (RuntimeException) {
                        MobileApi::fail(404, 'Foto nicht gefunden.', 'not_found');
                    }
                }
            } catch (InvalidArgumentException $e) {
                MobileApi::fail(400, $e->getMessage(), 'bad_request');
            }
        }

        // MAA3c — Standwechsel am eigenen offenen Kopf. Derselbe Dienst wie die CRM-Akte.
        if (
            $head === 'jobs'
            && $sub !== ''
            && $jobPath === 'status'
            && ctype_digit($sub)
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        ) {
            try {
                $body = MobileApi::jsonBody();
                $toStatus = (string) ($body['status'] ?? $body['fulfillment_status'] ?? '');
                $saved = self::changeStaffJobStatus($contactId, (int) $sub, $toStatus);
                if ($saved === null) {
                    MobileApi::fail(404, 'Auftrag nicht gefunden.', 'not_found');
                }
                MobileApi::ok($saved);
            } catch (InvalidArgumentException $e) {
                MobileApi::fail(400, $e->getMessage(), 'bad_request');
            }
        }

        // MAA3a — Bemerkung nur am eigenen offenen Kopf. Nur anhängen.
        if (
            $head === 'jobs'
            && $sub !== ''
            && $jobPath === 'notes'
            && ctype_digit($sub)
            && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        ) {
            try {
                $body = MobileApi::jsonBody();
                $text = (string) ($body['text'] ?? $body['note'] ?? '');
                $saved = OrderJobService::appendStaffNote((int) $sub, $contactId, $text);
                if ($saved === null) {
                    MobileApi::fail(404, 'Auftrag nicht gefunden.', 'not_found');
                }
                MobileApi::ok([
                    'note' => [
                        'id' => (int) ($saved['id'] ?? 0),
                        'text' => (string) ($saved['note'] ?? ''),
                        'created_at' => (string) ($saved['created_at'] ?? ''),
                        'actor' => (string) ($saved['actor'] ?? ''),
                    ],
                    'notes' => self::jobNotes((int) $sub),
                ]);
            } catch (InvalidArgumentException $e) {
                MobileApi::fail(400, $e->getMessage(), 'bad_request');
            }
        }

        MobileApi::fail(404, 'Unbekannter Mitarbeiter-Endpunkt.', 'not_found');
    }

    /**
     * @return array<string, mixed>
     */
    private static function profile(int $contactId): array
    {
        $c = ContactRepository::findById($contactId);
        if ($c === null) {
            throw new InvalidArgumentException('Kontakt nicht gefunden.');
        }
        $raw = is_array($c->employeeData ?? null) ? $c->employeeData : [];
        $data = EmployeeData::sanitize($raw);

        $sections = [];
        foreach (EmployeeData::sectionLabels() as $sectionId => $sectionLabel) {
            if ($sectionId === 'documents') {
                continue;
            }
            $fields = [];
            foreach (EmployeeData::fields() as $key => $meta) {
                if (($meta['section'] ?? '') !== $sectionId) {
                    continue;
                }
                $value = trim((string) ($data[$key] ?? ''));
                $display = $value;
                if ($value !== '' && ($meta['type'] ?? '') === 'select') {
                    $options = EmployeeData::selectOptions($key);
                    if ($options !== []) {
                        $display = (string) ($options[$value] ?? $value);
                    }
                }
                if ($key === 'disability_degree' && $display !== '') {
                    $display .= ' %';
                }
                if ($key === 'disability_supplementary_codes' && $display !== '') {
                    $display = EmployeeData::formatSupplementaryCodes($display);
                }
                if ($key === 'overtime_allowed') {
                    $display = $value === '1' || $value === 'true' || $value === 'yes' ? 'Ja' : ($value === '' ? '' : 'Nein');
                }
                $fields[] = [
                    'key' => $key,
                    'label' => (string) ($meta['label'] ?? $key),
                    'value' => $display === '' ? null : $display,
                ];
            }
            if ($sectionId === 'retention') {
                $retention = EmployeeData::retentionUntil($data);
                if ($retention !== null) {
                    $fields[] = [
                        'key' => 'retention_until',
                        'label' => 'Löschfrist (10 Jahre nach Austritt)',
                        'value' => $retention,
                    ];
                }
            }
            if ($fields === []) {
                continue;
            }
            $sections[] = [
                'id' => $sectionId,
                'label' => $sectionLabel,
                'fields' => $fields,
            ];
        }

        $banks = [];
        foreach ((array) ($c->bankAccounts ?? []) as $account) {
            if (!is_array($account) || BankAccountTypes::isEmpty($account)) {
                continue;
            }
            $banks[] = [
                'type_label' => BankAccountTypes::label((string) ($account['type'] ?? 'giro')),
                'fields' => BankAccountTypes::detailFields($account),
            ];
        }

        $addressParts = array_values(array_filter([
            trim((string) ($c->address1Extra ?? '')),
            trim((string) ($c->address1Street ?? '')),
            trim(trim((string) ($c->address1Postal ?? '')) . ' ' . trim((string) ($c->address1City ?? ''))),
            trim((string) ($c->address1Country ?? '')),
        ], static fn (string $p): bool => $p !== ''));

        return [
            'contact' => array_merge(MobileAuthService::contactPublic($contactId), [
                'login' => (string) ($c->login ?? ''),
                'salutation' => (string) ($c->salutation ?? ''),
                'first_name' => (string) ($c->firstName ?? ''),
                'last_name' => (string) ($c->lastName ?? ''),
                'email2' => (string) ($c->email2 ?? ''),
                'phone2' => (string) ($c->phone2 ?? ''),
                'customer_number' => (string) ($c->customerNumber ?? ''),
                'address_lines' => $addressParts,
                'address_street' => (string) ($c->address1Street ?? ''),
                'address_postal' => (string) ($c->address1Postal ?? ''),
                'address_city' => (string) ($c->address1City ?? ''),
                'address_country' => (string) ($c->address1Country ?? ''),
            ]),
            'sections' => $sections,
            'bank_accounts' => $banks,
            // Abwärtskompatibel für ältere App-Builds
            'employee' => [
                'job_type' => (string) ($data['job_type'] ?? ''),
                'working_hours' => (string) ($data['working_hours'] ?? ''),
                'daily_work_minutes' => (string) ($data['daily_work_minutes'] ?? ''),
                'entry_date' => (string) ($data['entry_date'] ?? ''),
                'contract_start' => (string) ($data['contract_start'] ?? ''),
                'employment_relationship' => (string) ($data['employment_relationship'] ?? ''),
                'work_location' => (string) ($data['work_location'] ?? ''),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function documentsPayload(int $contactId): array
    {
        $c = ContactRepository::findById($contactId);
        $files = is_array($c?->employeeFiles ?? null) ? $c->employeeFiles : [];
        $uploaded = EmployeeDocuments::listUploaded($files);
        $slots = [];
        foreach (EmployeeData::allDocumentTypes() as $type => $label) {
            $typeFiles = [];
            foreach ($uploaded as $doc) {
                if (!is_array($doc) || (string) ($doc['type'] ?? '') !== $type) {
                    continue;
                }
                $typeFiles[] = $doc;
            }
            $slots[] = [
                'type' => $type,
                'label' => $label,
                'multi' => ContactFileStorage::isMultiType($type),
                'files' => $typeFiles,
            ];
        }

        return [
            'documents' => $uploaded,
            'slots' => $slots,
        ];
    }

    /** @return never */
    private static function uploadDocument(int $contactId): void
    {
        $type = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($_POST['type'] ?? ''))) ?? '';
        if ($type === '' || !isset(EmployeeData::allDocumentTypes()[$type])) {
            MobileApi::fail(400, 'Unbekannter Dokumenttyp.', 'bad_request');
        }
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            MobileApi::fail(400, 'Bitte eine Datei wählen (PDF/JPG/PNG).', 'bad_request');
        }
        $c = ContactRepository::findById($contactId);
        if ($c === null) {
            MobileApi::fail(404, 'Kontakt nicht gefunden.', 'not_found');
        }
        $existing = is_array($c->employeeFiles ?? null) ? $c->employeeFiles : ContactFileStorage::emptyFiles();
        try {
            $merged = ContactFileStorage::processUploads($contactId, [$type => $_FILES['file']], $existing);
        } catch (Throwable $e) {
            MobileApi::fail(400, $e->getMessage(), 'bad_request');
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('UPDATE dg_contacts SET employee_files = :employee_files WHERE id = :id');
        $stmt->execute([
            'employee_files' => ContactFileStorage::encodeFiles($merged),
            'id' => $contactId,
        ]);
        MobileApi::ok(self::documentsPayload($contactId));
    }

    /** @return never */
    private static function downloadDocument(int $contactId): void
    {
        $type = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($_GET['type'] ?? ''))) ?? '';
        $fileIndex = isset($_GET['file']) ? (int) $_GET['file'] : null;
        $c = ContactRepository::findById($contactId);
        $files = is_array($c?->employeeFiles ?? null) ? $c->employeeFiles : [];
        $entry = $files[$type] ?? null;
        if ($type === '' || !is_array($entry)) {
            MobileApi::fail(404, 'Dokument nicht gefunden.', 'not_found');
        }
        // Multi-file types (z. B. medical_certificates)
        if ($fileIndex !== null && isset($entry[$fileIndex]) && is_array($entry[$fileIndex])) {
            $entry = $entry[$fileIndex];
        }
        $pathRel = (string) ($entry['path'] ?? '');
        if ($pathRel === '' || str_contains($pathRel, '..')) {
            MobileApi::fail(404, 'Datei fehlt.', 'not_found');
        }
        $abs = DG_ROOT . '/' . ltrim(str_replace('\\', '/', $pathRel), '/');
        if (!is_file($abs)) {
            // try storage-relative
            $abs2 = DG_STORAGE . '/' . ltrim(str_replace('\\', '/', $pathRel), '/');
            $abs = is_file($abs2) ? $abs2 : $abs;
        }
        if (!is_file($abs)) {
            MobileApi::fail(404, 'Datei fehlt auf dem Server.', 'not_found');
        }
        $name = basename((string) ($entry['original_name'] ?? 'dokument.bin'));
        $mime = (string) ($entry['mime'] ?? 'application/octet-stream');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        header('Content-Length: ' . (string) filesize($abs));
        header('Cache-Control: private, no-store');
        readfile($abs);
        exit;
    }

    /**
     * ES6a: aktive Signatur des verknüpften CRM-Users (Anzeige).
     *
     * @return array<string, mixed>
     */
    private static function signaturePayload(int $contactId): array
    {
        $ownerUserId = DepartmentRepository::resolveUserIdForContact($contactId);
        if ($ownerUserId <= 0) {
            return [
                'has_crm_user' => false,
                'active' => null,
            ];
        }
        $active = UserSignatureStore::activeForUser($ownerUserId);
        if ($active === null) {
            return [
                'has_crm_user' => true,
                'user_id' => $ownerUserId,
                'active' => null,
            ];
        }

        return [
            'has_crm_user' => true,
            'user_id' => $ownerUserId,
            'active' => [
                'id' => (int) ($active['id'] ?? 0),
                'media_id' => (string) ($active['media_id'] ?? ''),
                'source' => (string) ($active['source'] ?? ''),
                'source_ref' => (string) ($active['source_ref'] ?? ''),
                'valid_from' => (string) ($active['valid_from'] ?? ''),
                'preview_url' => class_exists('MediaStorage')
                    ? MediaStorage::publicUrl((string) ($active['media_id'] ?? ''))
                    : '',
            ],
        ];
    }

    /**
     * ES6a: PNG/WebP-Upload oder PNG-Data-URL → appendNew source=app.
     *
     * @return never
     */
    private static function saveSignature(int $contactId): void
    {
        $ownerUserId = DepartmentRepository::resolveUserIdForContact($contactId);
        if ($ownerUserId <= 0) {
            MobileApi::fail(
                400,
                'Kein CRM-Benutzer mit diesem Kontakt verknüpft (E-Mail oder Login).',
                'no_crm_user'
            );
        }

        $file = null;
        foreach (['signature_file', 'file', 'signature'] as $key) {
            if (isset($_FILES[$key]) && is_array($_FILES[$key])) {
                $file = $_FILES[$key];
                break;
            }
        }

        try {
            if ($file !== null) {
                $id = UserSignatureStore::appendFromAppUpload(
                    $ownerUserId,
                    $contactId,
                    $file,
                    $ownerUserId
                );
            } else {
                $body = MobileApi::jsonBody();
                $dataUrl = trim((string) ($body['data_url'] ?? $body['signature_png'] ?? ''));
                $b64 = trim((string) ($body['png_base64'] ?? ''));
                if ($dataUrl === '' && $b64 !== '') {
                    $dataUrl = 'data:image/png;base64,' . $b64;
                }
                if ($dataUrl === '') {
                    MobileApi::fail(
                        400,
                        'Unterschrift fehlt (Datei PNG/WebP oder data_url / png_base64).',
                        'bad_request'
                    );
                }
                $id = UserSignatureStore::appendFromAppDataUrl(
                    $ownerUserId,
                    $contactId,
                    $dataUrl,
                    $ownerUserId
                );
            }
        } catch (InvalidArgumentException $e) {
            MobileApi::fail(400, $e->getMessage(), 'bad_request');
        } catch (Throwable $e) {
            MobileApi::fail(500, 'Unterschrift konnte nicht gespeichert werden.', 'server_error');
        }

        $payload = self::signaturePayload($contactId);
        $payload['saved_id'] = $id;
        $payload['message'] = 'Unterschrift gespeichert. Vorherige Version bleibt in der Historie (kein Löschen).';
        MobileApi::ok($payload);
    }

    /**
     * Multipart-Nachweis aus App/Web: Feld „evidence“ oder „evidence[]“.
     *
     * @return array<string, mixed>
     */
    private static function evidenceFilesFromRequest(): array
    {
        foreach (['evidence', 'evidence[]'] as $key) {
            if (!isset($_FILES[$key]) || !is_array($_FILES[$key])) {
                continue;
            }
            $field = $_FILES[$key];
            if (!isset($field['tmp_name'])) {
                continue;
            }
            // Einzeldatei unter Key „evidence[]“ → in Multi-Struktur bringen
            if (!is_array($field['tmp_name'])) {
                return [
                    'name' => [$field['name'] ?? 'upload'],
                    'type' => [$field['type'] ?? ''],
                    'tmp_name' => [$field['tmp_name']],
                    'error' => [$field['error'] ?? UPLOAD_ERR_NO_FILE],
                    'size' => [$field['size'] ?? 0],
                ];
            }

            return $field;
        }

        return [];
    }

    /**
     * Offene Halter-Zuweisungen des angemeldeten Kontakts.
     * Persönliches Inventar hängt am Team, nicht am Auftragsschalter.
     * Fremdes Inventar fehlt. Der Ort wird getrennt gemeldet.
     *
     * @return array{
     *   items: list<array<string, mixed>>,
     *   places: list<array{id: int, label: string}>,
     *   vehicles: list<array{id: int, label: string}>
     * }
     */
    public static function inventoryPayload(int $contactId): array
    {
        return [
            'items' => self::listOwnHeldInventory($contactId),
            'places' => self::inventoryPlaceOptions(),
            'vehicles' => self::inventoryVehicleOptions(),
        ];
    }

    /**
     * Lagerplätze der bestehenden Lagerstruktur, damit die App den Ort melden kann.
     *
     * @return list<array{id: int, label: string}>
     */
    private static function inventoryPlaceOptions(): array
    {
        if (!Database::isConfigured()) {
            return [];
        }
        try {
            $stmt = Database::pdo()->query(
                'SELECT p.id, l.code AS location_code, l.name AS location_name,
                        s.code AS shelf_code, p.code AS place_code
                 FROM dg_stock_places p
                 INNER JOIN dg_stock_locations l ON l.id = p.location_id
                 INNER JOIN dg_stock_shelves s ON s.id = p.shelf_id
                 WHERE p.is_active = 1
                 ORDER BY l.code ASC, s.code ASC, p.code ASC'
            );
            $rows = $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $location = trim((string) ($row['location_name'] ?? ''));
            if ($location === '') {
                $location = trim((string) ($row['location_code'] ?? ''));
            }
            $out[] = [
                'id' => $id,
                'label' => 'Lager ' . $location
                    . ', Regal ' . trim((string) ($row['shelf_code'] ?? ''))
                    . ', Platz ' . trim((string) ($row['place_code'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * Fahrzeuge, die beim Melden des Orts genannt werden können.
     *
     * @return list<array{id: int, label: string}>
     */
    private static function inventoryVehicleOptions(): array
    {
        if (!Database::isConfigured() || !TeamAssetLocationService::schemaReady()) {
            return [];
        }
        try {
            $stmt = Database::pdo()->query(
                'SELECT a.id, a.name, a.inventory_no, a.license_plate, t.name AS team_name
                 FROM dg_team_assets a
                 LEFT JOIN dg_teams t ON t.id = a.team_id
                 WHERE a.kind = \'vehicle\'
                 ORDER BY a.name ASC, a.id ASC'
            );
            $rows = $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $plate = trim((string) ($row['license_plate'] ?? ''));
            $inventoryNo = trim((string) ($row['inventory_no'] ?? ''));
            $label = $name !== '' ? $name : 'Fahrzeug';
            if ($plate !== '') {
                $label .= ' · ' . $plate;
            } elseif ($inventoryNo !== '') {
                $label .= ' · ' . $inventoryNo;
            }
            $out[] = [
                'id' => $id,
                'label' => $label,
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOwnHeldInventory(int $contactId): array
    {
        if ($contactId < 1 || !Database::isConfigured() || !TeamAssetLocationService::schemaReady()) {
            return [];
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT a.id, a.kind, a.name, a.inventory_no, a.license_plate, h.held_from
                 FROM dg_team_asset_holders h
                 INNER JOIN dg_team_assets a ON a.id = h.team_asset_id
                 WHERE h.contact_id = :contact AND h.held_until IS NULL
                 ORDER BY a.name ASC, a.id ASC'
            );
            $stmt->execute(['contact' => $contactId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $assetId = (int) ($row['id'] ?? 0);
            if ($assetId < 1) {
                continue;
            }
            $kind = strtolower(trim((string) ($row['kind'] ?? 'other')));
            if (!in_array($kind, ['vehicle', 'device', 'other'], true)) {
                $kind = 'other';
            }
            $read = TeamAssetLocationService::read($assetId);
            $out[] = [
                'id' => $assetId,
                'kind' => $kind,
                'kind_label' => self::inventoryKindLabel($kind),
                'name' => (string) ($row['name'] ?? ''),
                'inventory_no' => (string) ($row['inventory_no'] ?? ''),
                'license_plate' => $kind === 'vehicle' ? trim((string) ($row['license_plate'] ?? '')) : '',
                'held_from' => (string) ($row['held_from'] ?? ''),
                'location_kind' => is_array($read) ? (string) ($read['location_kind'] ?? 'unknown') : 'unknown',
                'location_hint' => is_array($read)
                    ? (string) ($read['hint'] ?? TeamAssetLocationService::HINT_UNKNOWN)
                    : TeamAssetLocationService::HINT_UNKNOWN,
            ];
        }

        return $out;
    }

    private static function inventoryKindLabel(string $kind): string
    {
        return match ($kind) {
            'vehicle' => 'Fahrzeug',
            'device' => 'Gerät',
            default => 'Sonstiges',
        };
    }

    /**
     * Ort eines Mittels melden, das der Kontakt hält oder das an seinem offenen Auftrag hängt.
     * Fremdes Mittel: null. Die Meldung bucht nicht und ändert keinen Artikelbestand.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>|null
     */
    public static function reportInventoryLocation(int $contactId, int $assetId, array $input): ?array
    {
        if ($contactId < 1 || $assetId < 1 || !Database::isConfigured()) {
            return null;
        }
        if (!TeamAssetLocationService::schemaReady() || !self::staffMayReportLocation($contactId, $assetId)) {
            return null;
        }

        $kind = strtolower(trim((string) ($input['location_kind'] ?? '')));
        $placeId = isset($input['stock_place_id']) ? (int) $input['stock_place_id'] : 0;
        $vehicleId = isset($input['location_vehicle_id']) ? (int) $input['location_vehicle_id'] : 0;
        $note = (string) ($input['note'] ?? '');

        $saved = TeamRepository::reportLocationByContact(
            $assetId,
            $contactId,
            $kind,
            $placeId > 0 ? $placeId : null,
            $vehicleId > 0 ? $vehicleId : null,
            $note
        );

        $read = TeamAssetLocationService::read($assetId);

        return [
            'item' => [
                'id' => $assetId,
                'location_kind' => is_array($read) ? (string) ($read['location_kind'] ?? $saved['location_kind']) : $saved['location_kind'],
                'location_hint' => is_array($read)
                    ? (string) ($read['hint'] ?? TeamAssetLocationService::HINT_UNKNOWN)
                    : TeamAssetLocationService::HINT_UNKNOWN,
                'stock_place_id' => $saved['stock_place_id'],
                'location_vehicle_id' => $saved['location_vehicle_id'],
            ],
            'history_id' => (int) ($saved['history_id'] ?? 0),
        ];
    }

    private static function staffMayReportLocation(int $contactId, int $assetId): bool
    {
        if (self::staffHoldsAsset($contactId, $assetId)) {
            return true;
        }

        return self::staffOpenJobHasAsset($contactId, $assetId);
    }

    private static function staffHoldsAsset(int $contactId, int $assetId): bool
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_team_asset_holders
                 WHERE team_asset_id = :asset
                   AND contact_id = :contact
                   AND held_until IS NULL
                 LIMIT 1'
            );
            $stmt->execute([
                'asset' => $assetId,
                'contact' => $contactId,
            ]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    private static function staffOpenJobHasAsset(int $contactId, int $assetId): bool
    {
        if (!OrderFulfillmentSettings::isEnabled() || !OrderFulfillmentSettings::moduleEnabled('equipment')) {
            return false;
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT e.job_id
                 FROM dg_order_job_equipment e
                 INNER JOIN dg_order_job_assignees a ON a.job_id = e.job_id
                 WHERE e.team_asset_id = :asset
                   AND a.contact_id = :contact
                   AND a.released_at IS NULL
                   AND e.end_date IS NULL'
            );
            $stmt->execute([
                'asset' => $assetId,
                'contact' => $contactId,
            ]);
            $jobIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) {
            return false;
        }

        foreach ($jobIds as $jobId) {
            $job = OrderJobRepository::findById((int) $jobId);
            if ($job === null || (int) ($job['id'] ?? 0) < 1) {
                continue;
            }
            if (!self::staffJobIsClosed($job)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Eigene offene Aufträge des angemeldeten Kontakts.
     * Hauptswitch aus: leere Liste und Hinweis. Keine Beträge. Noch keine Akte.
     *
     * @return array<string, mixed>
     */
    public static function jobsPayload(int $contactId): array
    {
        if (!OrderFulfillmentSettings::isEnabled()) {
            return [
                'enabled' => false,
                'jobs' => [],
                'message' => 'Die Auftragsbearbeitung ist aus.',
            ];
        }

        return [
            'enabled' => true,
            'jobs' => self::listOwnOpenJobs($contactId),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOwnOpenJobs(int $contactId): array
    {
        if ($contactId < 1 || !Database::isConfigured()) {
            return [];
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT j.id,
                        j.title,
                        j.fulfillment_status,
                        j.due_date,
                        j.contact_id,
                        v.delivery_date,
                        c.company_name,
                        c.display_name AS contact_display_name,
                        c.first_name,
                        c.last_name
                 FROM dg_order_job_assignees a
                 INNER JOIN dg_order_jobs j ON j.id = a.job_id
                 LEFT JOIN dg_vouchers v ON v.id = j.root_voucher_id
                 LEFT JOIN dg_contacts c ON c.id = j.contact_id
                 WHERE a.contact_id = :contact
                   AND a.released_at IS NULL
                 ORDER BY j.id DESC'
            );
            $stmt->execute(['contact' => $contactId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $closed = [];
        foreach (OrderJobService::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            $role = (string) ($row['role'] ?? '');
            if ($role === OrderFulfillmentSettings::ROLE_CLOSE || $role === OrderFulfillmentSettings::ROLE_CANCEL) {
                $key = strtolower(trim((string) ($row['key'] ?? '')));
                if ($key !== '') {
                    $closed[$key] = true;
                }
            }
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $status = strtolower(trim((string) ($row['fulfillment_status'] ?? '')));
            if ($status !== '' && isset($closed[$status])) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $out[] = [
                'id' => $id,
                'title' => trim((string) ($row['title'] ?? '')),
                'status' => $status,
                'status_label' => OrderJobService::catalogStatusLabel($status),
                'due_date' => OrderJobService::effectiveDueDate(
                    (string) ($row['due_date'] ?? ''),
                    (string) ($row['delivery_date'] ?? '')
                ),
                'customer' => self::jobCustomerLabel($row),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function jobCustomerLabel(array $row): string
    {
        $company = trim((string) ($row['company_name'] ?? ''));
        if ($company !== '') {
            return $company;
        }
        $display = trim((string) ($row['contact_display_name'] ?? ''));
        if ($display !== '') {
            return $display;
        }

        return trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? ''));
    }

    /**
     * Akte eines eigenen Kopfes. Fremd, gelöst oder Hauptswitch aus: null.
     * Keine Beträge, keine Belegkette, kein Snapshot. Legt nichts an.
     *
     * @return array<string, mixed>|null
     */
    public static function jobFilePayload(int $contactId, int $jobId): ?array
    {
        if ($contactId < 1 || $jobId < 1 || !Database::isConfigured()) {
            return null;
        }
        if (!OrderFulfillmentSettings::isEnabled()) {
            return null;
        }
        if (!self::hasOpenAssignment($contactId, $jobId)) {
            return null;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }

        $rootId = (int) ($job['root_voucher_id'] ?? 0);
        $root = $rootId > 0 ? OrderJobRepository::findVoucher($rootId) : null;
        $status = strtolower(trim((string) ($job['fulfillment_status'] ?? OrderJobService::STATUS_NEW)));
        $title = trim((string) ($job['title'] ?? ''));
        if ($title === '' && is_array($root)) {
            $title = trim((string) ($root['description'] ?? ''));
        }
        $number = is_array($root) ? trim((string) ($root['invoice_number'] ?? '')) : '';
        if ($number === '' && $rootId > 0) {
            $number = (string) $rootId;
        }

        $customerId = (int) ($job['contact_id'] ?? 0);
        $customer = self::jobCustomerContact($customerId);

        $payload = [
            'id' => (int) $job['id'],
            'title' => $title,
            'number' => $number,
            'status' => $status,
            'status_label' => OrderJobService::catalogStatusLabel($status),
            'due_date' => OrderJobService::effectiveDueDate(
                (string) ($job['due_date'] ?? ''),
                is_array($root) ? (string) ($root['delivery_date'] ?? '') : ''
            ),
            'customer' => $customer['label'],
            'address_lines' => $customer['address_lines'],
            'phone' => $customer['phone'],
            'positions' => self::jobRootPositions($rootId),
            'notes' => self::jobNotes($jobId),
            'appointments' => [],
            'equipment' => [],
            'equipment_enabled' => false,
            'acceptance' => null,
            'hours' => [],
            'next_statuses' => self::staffNextStatuses($jobId, $status, $job),
            'status_change_blocked' => false,
            'status_change_block_reason' => '',
        ];
        $blocked = OrderJobService::acceptanceBlocksChange($jobId);
        $payload['status_change_blocked'] = $blocked;
        $payload['status_change_block_reason'] = $blocked ? OrderJobService::acceptanceBlockMessage() : '';

        if (OrderFulfillmentSettings::moduleEnabled('dispatch')) {
            $payload['appointments'] = self::jobAppointments($jobId);
        }
        if (OrderFulfillmentSettings::moduleEnabled('equipment')) {
            $payload['equipment'] = self::jobEquipment($jobId);
            $payload['equipment_enabled'] = true;
        }
        if (OrderFulfillmentSettings::moduleEnabled('checklist')) {
            $payload['acceptance'] = self::jobAcceptance($jobId);
        }
        if (OrderFulfillmentSettings::moduleEnabled('time_material')) {
            $payload['hours'] = self::jobOwnHours($jobId, $contactId);
        }

        return $payload;
    }

    /**
     * Kriterien des aktuellen Durchgangs. Legt den fehlenden Durchgang an, wie die CRM-Akte.
     * Fremd, gelöst oder Hauptswitch aus: null. Checkliste aus: Ablehnung.
     *
     * @return array{items: list<array<string, mixed>>}|null
     */
    public static function jobAcceptancePayload(int $contactId, int $jobId): ?array
    {
        if (self::requireStaffAcceptance($contactId, $jobId, false) === null) {
            return null;
        }

        OrderJobAcceptanceService::ensureCurrentPassage($jobId, null);

        return self::jobAcceptance($jobId);
    }

    /**
     * Foto am Kriterium anhängen. Nur eigener offener Kopf. Löscht kein früheres Foto.
     *
     * @param array<string, mixed> $fileField
     * @return array{items: list<array<string, mixed>>}|null
     */
    public static function attachStaffAcceptancePhoto(
        int $contactId,
        int $jobId,
        int $itemId,
        array $fileField
    ): ?array {
        if (self::requireStaffAcceptance($contactId, $jobId, true) === null) {
            return null;
        }

        OrderJobAcceptanceService::attachPhoto($jobId, $itemId, $fileField, null);

        return self::jobAcceptance($jobId);
    }

    /**
     * Kriterium erfüllen. Ohne Foto lehnt der Abnahmedienst ab.
     *
     * @param array<string, mixed> $fileField
     * @return array{items: list<array<string, mixed>>}|null
     */
    public static function fulfillStaffAcceptance(
        int $contactId,
        int $jobId,
        int $itemId,
        array $fileField = []
    ): ?array {
        if (self::requireStaffAcceptance($contactId, $jobId, true) === null) {
            return null;
        }

        OrderJobAcceptanceService::fulfill($jobId, $itemId, $fileField, null);

        return self::jobAcceptance($jobId);
    }

    /**
     * Foto nur am eigenen Kopf. Fremdes Foto oder fremder Kopf: null.
     * Die Antwort nennt keinen Ablagepfad.
     *
     * @return array<string, mixed>|null
     */
    public static function staffAcceptancePhoto(int $contactId, int $jobId, int $photoId): ?array
    {
        if ($photoId < 1 || self::requireStaffAcceptance($contactId, $jobId, false) === null) {
            return null;
        }

        $row = OrderJobAcceptancePhotoStorage::findForJob($jobId, $photoId);
        if ($row === null) {
            return null;
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'item_id' => (int) ($row['item_id'] ?? 0),
            'original_name' => (string) ($row['original_name'] ?? ''),
            'created_at' => (string) ($row['created_at'] ?? ''),
        ];
    }

    /**
     * Folgestände für die App. Abschluss und Abbruch fehlen. Offene Pflicht blendet die Liste nicht aus,
     * damit der gesperrte Wechsel den Grund zeigen kann.
     *
     * @param array<string, mixed> $job
     * @return list<array{key: string, label: string}>
     */
    private static function staffNextStatuses(int $jobId, string $fromStatus, array $job): array
    {
        if ($jobId < 1 || self::staffJobIsClosed($job)) {
            return [];
        }

        $out = [];
        foreach (OrderJobService::nextStatusLabels($fromStatus) as $key => $label) {
            $status = strtolower(trim((string) $key));
            if ($status === '' || OrderJobService::isCloseOrCancelStatus($status)) {
                continue;
            }
            $text = trim((string) $label);
            $out[] = [
                'key' => $status,
                'label' => $text !== '' ? $text : $status,
            ];
        }

        return $out;
    }

    /**
     * Standwechsel am eigenen offenen Kopf. Abschluss und Abbruch bleiben im Büro.
     * Offene Pflicht sperrt wie in der CRM-Akte. Kein Belegstatus, keine Buchung.
     *
     * @return array<string, mixed>|null
     */
    public static function changeStaffJobStatus(int $contactId, int $jobId, string $toStatus): ?array
    {
        if ($contactId < 1 || $jobId < 1 || !Database::isConfigured()) {
            return null;
        }
        if (!OrderFulfillmentSettings::isEnabled()) {
            return null;
        }
        if (!self::hasOpenAssignment($contactId, $jobId)) {
            return null;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }
        if (self::staffJobIsClosed($job)) {
            throw new InvalidArgumentException('An diesem Auftrag kann der Stand nicht mehr geändert werden.');
        }

        $toStatus = OrderJobService::normalizeStatusFilter($toStatus);
        if ($toStatus === '') {
            throw new InvalidArgumentException('Bitte einen gültigen Stand wählen.');
        }
        if (OrderJobService::isCloseOrCancelStatus($toStatus)) {
            throw new InvalidArgumentException('Abschluss und Abbruch bleiben im Büro.');
        }

        OrderJobService::changeStatus($jobId, $toStatus, null, $contactId);

        return self::jobFilePayload($contactId, $jobId);
    }

    /**
     * Sichtbarer eigener Kopf und eingeschaltete Abnahme. Schreiben nur am offenen Stand.
     *
     * @return array<string, mixed>|null
     */
    private static function requireStaffAcceptance(int $contactId, int $jobId, bool $write): ?array
    {
        if ($contactId < 1 || $jobId < 1 || !Database::isConfigured()) {
            return null;
        }
        if (!OrderFulfillmentSettings::isEnabled()) {
            return null;
        }
        if (!self::hasOpenAssignment($contactId, $jobId)) {
            return null;
        }

        $job = OrderJobRepository::findById($jobId);
        if ($job === null || (int) ($job['id'] ?? 0) < 1) {
            return null;
        }
        if (!OrderJobAcceptanceService::moduleOn()) {
            throw new InvalidArgumentException('Die Abnahme ist ausgeschaltet.');
        }
        if ($write && self::staffJobIsClosed($job)) {
            throw new InvalidArgumentException('An diesem Auftrag kann die Abnahme nicht mehr geändert werden.');
        }

        return $job;
    }

    /**
     * @param array<string, mixed> $job
     */
    private static function staffJobIsClosed(array $job): bool
    {
        $status = strtolower(trim((string) ($job['fulfillment_status'] ?? '')));
        if ($status === '') {
            return false;
        }
        foreach (OrderJobService::statusCatalog() as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (strtolower(trim((string) ($row['key'] ?? ''))) !== $status) {
                continue;
            }
            $role = (string) ($row['role'] ?? '');

            return $role === OrderFulfillmentSettings::ROLE_CLOSE
                || $role === OrderFulfillmentSettings::ROLE_CANCEL;
        }

        return $status === 'closed' || $status === 'cancelled';
    }

    private static function acceptanceItemId(): int
    {
        $raw = $_POST['item_id'] ?? $_POST['acceptance_item_id'] ?? null;
        if ($raw === null || $raw === '') {
            $body = MobileApi::jsonBody();
            $raw = $body['item_id'] ?? $body['acceptance_item_id'] ?? 0;
        }

        return (int) $raw;
    }

    /**
     * @return array<string, mixed>
     */
    private static function acceptanceUploadField(): array
    {
        if (isset($_FILES['acceptance_photo']) && is_array($_FILES['acceptance_photo'])) {
            return $_FILES['acceptance_photo'];
        }
        if (isset($_FILES['file']) && is_array($_FILES['file'])) {
            return $_FILES['file'];
        }

        return [];
    }

    private static function hasOpenAssignment(int $contactId, int $jobId): bool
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
     * @return array{label: string, address_lines: list<string>, phone: string}
     */
    private static function jobCustomerContact(int $contactId): array
    {
        $empty = ['label' => '', 'address_lines' => [], 'phone' => ''];
        if ($contactId < 1) {
            return $empty;
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT company_name, display_name, first_name, last_name,
                        phone_1, phone_2,
                        address1_extra, address1_street, address1_postal, address1_city, address1_country
                 FROM dg_contacts
                 WHERE id = :id
                 LIMIT 1'
            );
            $stmt->execute(['id' => $contactId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return $empty;
        }
        if (!is_array($row)) {
            return $empty;
        }

        $phone = trim((string) ($row['phone_1'] ?? ''));
        if ($phone === '') {
            $phone = trim((string) ($row['phone_2'] ?? ''));
        }

        return [
            'label' => self::jobCustomerLabel([
                'company_name' => $row['company_name'] ?? '',
                'contact_display_name' => $row['display_name'] ?? '',
                'first_name' => $row['first_name'] ?? '',
                'last_name' => $row['last_name'] ?? '',
            ]),
            'address_lines' => self::jobAddressLines($row),
            'phone' => $phone,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return list<string>
     */
    private static function jobAddressLines(array $row): array
    {
        $extra = trim((string) ($row['address1_extra'] ?? ''));
        $street = trim((string) ($row['address1_street'] ?? ''));
        $postal = trim((string) ($row['address1_postal'] ?? ''));
        $city = trim((string) ($row['address1_city'] ?? ''));
        $country = trim((string) ($row['address1_country'] ?? ''));
        if ($extra === '' && $street === '' && $postal === '' && $city === '') {
            return [];
        }

        $place = trim($postal . ' ' . $city);

        return array_values(array_filter(
            [$extra, $street, $place, $country],
            static fn (string $part): bool => $part !== ''
        ));
    }

    /**
     * Positionen des Kopfbelegs. Menge und Bezeichnung, ohne Betrag.
     *
     * @return list<array<string, mixed>>
     */
    private static function jobRootPositions(int $rootId): array
    {
        if ($rootId < 1) {
            return [];
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT line_no, article_number, title, quantity, unit
                 FROM dg_voucher_items
                 WHERE voucher_id = :voucher
                 ORDER BY line_no ASC, id ASC'
            );
            $stmt->execute(['voucher' => $rootId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'line_no' => (int) ($row['line_no'] ?? 0),
                'article_number' => trim((string) ($row['article_number'] ?? '')),
                'title' => trim((string) ($row['title'] ?? '')),
                'quantity' => (string) ($row['quantity'] ?? ''),
                'unit' => trim((string) ($row['unit'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function jobNotes(int $jobId): array
    {
        $out = [];
        foreach (OrderJobRepository::listEvents($jobId) as $event) {
            if ((string) ($event['kind'] ?? '') !== 'note') {
                continue;
            }
            $out[] = [
                'id' => (int) ($event['id'] ?? 0),
                'text' => (string) ($event['note'] ?? ''),
                'created_at' => (string) ($event['created_at'] ?? ''),
                'actor' => OrderJobService::historyActor($event),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function jobAppointments(int $jobId): array
    {
        try {
            $rows = OrderJobDispatchService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'slot' => (string) ($row['slot'] ?? ''),
                'slot_label' => (string) ($row['slot_label'] ?? ''),
                'person' => (string) ($row['person'] ?? ''),
                'status_label' => (string) ($row['status_label'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Zugewiesene Mittel mit Fundhinweis aus dem gespeicherten Ort.
     * Einsatzmittel aus: der Aufrufer liefert eine leere Liste.
     *
     * @return list<array<string, mixed>>
     */
    private static function jobEquipment(int $jobId): array
    {
        try {
            $rows = OrderJobEquipmentService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $assetId = (int) ($row['team_asset_id'] ?? 0);
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'team_asset_id' => $assetId > 0 ? $assetId : 0,
                'label' => (string) ($row['label'] ?? ''),
                'start_date' => (string) ($row['start_date'] ?? ''),
                'end_date' => (string) ($row['end_date'] ?? ''),
                'note' => (string) ($row['note'] ?? ''),
                'location_hint' => TeamAssetLocationService::hintForEquipment($assetId > 0 ? $assetId : null),
            ];
        }

        return $out;
    }

    /**
     * Aktueller Durchgang, nur lesen. Legt keinen Durchgang an.
     *
     * @return array{items: list<array<string, mixed>>}
     */
    private static function jobAcceptance(int $jobId): array
    {
        $empty = ['items' => []];
        if ($jobId < 1 || !OrderJobAcceptanceService::tablesReady()) {
            return $empty;
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id FROM dg_order_job_passages
                 WHERE job_id = :job AND ended_at IS NULL
                 ORDER BY id DESC
                 LIMIT 1'
            );
            $stmt->execute(['job' => $jobId]);
            $passageId = (int) $stmt->fetchColumn();
        } catch (Throwable) {
            return $empty;
        }
        if ($passageId < 1) {
            return $empty;
        }

        try {
            $stmt = Database::pdo()->prepare(
                'SELECT id, label, is_required, is_fulfilled
                 FROM dg_order_job_acceptance_items
                 WHERE passage_id = :passage
                 ORDER BY id ASC'
            );
            $stmt->execute(['passage' => $passageId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return $empty;
        }

        $itemIds = array_map(
            static fn (array $row): int => (int) ($row['id'] ?? 0),
            array_values(array_filter($rows, 'is_array'))
        );
        $photosByItem = self::jobAcceptancePhotos($itemIds);

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $itemId = (int) ($row['id'] ?? 0);
            $photos = $photosByItem[$itemId] ?? [];
            $items[] = [
                'id' => $itemId,
                'label' => (string) ($row['label'] ?? ''),
                'is_required' => (int) ($row['is_required'] ?? 0) === 1,
                'is_fulfilled' => (int) ($row['is_fulfilled'] ?? 0) === 1,
                'photo_count' => count($photos),
                'photos' => $photos,
            ];
        }

        return ['items' => $items];
    }

    /**
     * Fotos ohne Ablagepfad. Der Pfad bleibt auf dem Server.
     *
     * @param list<int> $itemIds
     * @return array<int, list<array{id: int, original_name: string, created_at: string}>>
     */
    private static function jobAcceptancePhotos(array $itemIds): array
    {
        $ids = [];
        foreach ($itemIds as $itemId) {
            $id = (int) $itemId;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        $ids = array_values($ids);
        if ($ids === []) {
            return [];
        }

        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = Database::pdo()->prepare(
                "SELECT id, item_id, original_name, created_at
                 FROM dg_order_job_acceptance_photos
                 WHERE item_id IN ({$placeholders})
                 ORDER BY id ASC"
            );
            $stmt->execute($ids);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $itemId = (int) ($row['item_id'] ?? 0);
            if ($itemId < 1) {
                continue;
            }
            $out[$itemId][] = [
                'id' => (int) ($row['id'] ?? 0),
                'original_name' => (string) ($row['original_name'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Eigene Stunden. Satz und Personalkosten bleiben weg.
     *
     * @return list<array<string, mixed>>
     */
    private static function jobOwnHours(int $jobId, int $contactId): array
    {
        try {
            $rows = OrderJobTimeService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || (int) ($row['contact_id'] ?? 0) !== $contactId) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'work_date' => (string) ($row['work_date'] ?? ''),
                'minutes' => (int) ($row['minutes'] ?? 0),
                'hours_label' => (string) ($row['hours_label'] ?? ''),
                'note' => (string) ($row['note'] ?? ''),
            ];
        }

        return $out;
    }
}
