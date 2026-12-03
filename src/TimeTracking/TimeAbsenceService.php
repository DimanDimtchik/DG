<?php
declare(strict_types=1);

/**
 * Zeiterfassung Z4d: Abwesenheit (Urlaub/Krankheit/OT-Abbau/…) + Team-Monatskalender.
 */
final class TimeAbsenceService
{
    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'vacation' => 'Urlaub',
            'sick' => 'Krankheit',
            'other' => 'Sonstiges',
            'ot_comp' => 'Überstundenabbau',
            'unpaid_leave' => 'Unbezahlter Urlaub',
            'special_leave' => 'Sonderurlaub',
            default => $type,
        };
    }

    public static function typeShort(string $type): string
    {
        return match ($type) {
            'vacation' => 'U',
            'sick' => 'K',
            'other' => 'S',
            'ot_comp' => 'Ü',
            'unpaid_leave' => 'N',
            'special_leave' => 'So',
            default => '?',
        };
    }

    /** Hex-Farbe für Kalender / Legende (App + UI). */
    public static function typeColor(string $type): string
    {
        return match ($type) {
            'sick' => '#DC2626',
            'vacation' => '#EAB308',
            'ot_comp' => '#0284C7',
            'unpaid_leave' => '#64748B',
            'special_leave' => '#7C3AED',
            'other' => '#EA580C',
            default => '#94A3B8',
        };
    }

    /**
     * Pflicht-Bestätigungstext für Mitarbeiter-Anträge (null = keine Checkbox).
     */
    public static function requestAcknowledgeText(string $type): ?string
    {
        return match ($type) {
            'vacation' => 'Ich bestätige: Dieser Antrag gilt erst, wenn er genehmigt ist.',
            'sick' => 'Ich bestätige: Die Krankmeldung gilt erst, wenn die Krankenkasse bestätigt hat.',
            'unpaid_leave' => 'Ich bestätige: Für diesen Tag bzw. Zeitraum wird kein Entgelt gezahlt.',
            'ot_comp' => 'Ich bestätige: Das Zeitkonto wird für diesen Abbau angepasst.',
            default => null,
        };
    }

    /**
     * Pflicht-Checkbox für Typen mit requestAcknowledgeText.
     */
    public static function assertRequestAcknowledged(string $type, bool $acknowledged): void
    {
        if (self::requestAcknowledgeText($type) === null) {
            return;
        }
        if (!$acknowledged) {
            throw new InvalidArgumentException('Bitte den Hinweis bestätigen (Checkbox).');
        }
    }

    /**
     * @return list<array{type: string, label: string, short: string, color: string, allows_half_day: bool, needs_evidence: bool, acknowledge_text: string|null}>
     */
    public static function typeOptionsForKiosk(): array
    {
        $out = [];
        foreach (TimeTrackingSettings::enabledAbsenceTypesForKiosk() as $type) {
            $type = (string) $type;
            $out[] = [
                'type' => $type,
                'label' => self::typeLabel($type),
                'short' => self::typeShort($type),
                'color' => self::typeColor($type),
                'allows_half_day' => $type === 'vacation',
                'needs_evidence' => TimeAbsenceEvidenceStorage::allowsEvidence($type),
                'acknowledge_text' => self::requestAcknowledgeText($type),
            ];
        }

        return $out;
    }

    /**
     * Persönlicher Monatskalender: Soll-Arbeitszeit + eigene Abwesenheiten.
     *
     * @return array{
     *   year_month: string,
     *   month_label: string,
     *   days: list<array<string, mixed>>,
     *   legend: list<array<string, mixed>>
     * }
     */
    public static function personalMonthCalendar(int $contactId, string $yearMonth): array
    {
        if ($contactId < 1) {
            throw new InvalidArgumentException('Kontakt fehlt.');
        }
        if (!preg_match('/^(\d{4})-(\d{2})$/', $yearMonth, $m)) {
            $yearMonth = date('Y-m');
            preg_match('/^(\d{4})-(\d{2})$/', $yearMonth, $m);
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $from = sprintf('%04d-%02d-01', $y, $mo);
        $first = new DateTimeImmutable($from);
        $daysInMonth = (int) $first->format('t');
        $to = sprintf('%04d-%02d-%02d', $y, $mo, $daysInMonth);

        $monthNames = [
            1 => 'Januar', 2 => 'Februar', 3 => 'März', 4 => 'April',
            5 => 'Mai', 6 => 'Juni', 7 => 'Juli', 8 => 'August',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Dezember',
        ];

        /** @var array<string, list<array<string, mixed>>> $byDate */
        $byDate = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $byDate[sprintf('%04d-%02d-%02d', $y, $mo, $d)] = [];
        }

        foreach (TimeAbsenceRepository::listOverlappingRange($from, $to, null) as $row) {
            if ((int) ($row['contact_id'] ?? 0) !== $contactId) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            if ($status === 'cancelled' || $status === 'rejected') {
                continue;
            }
            $start = (string) ($row['date_from'] ?? '');
            $end = (string) ($row['date_to'] ?? '');
            if ($start === '' || $end === '') {
                continue;
            }
            $type = (string) ($row['type'] ?? '');
            $cursor = new DateTimeImmutable(max($start, $from));
            $last = new DateTimeImmutable(min($end, $to));
            for ($day = $cursor; $day <= $last; $day = $day->modify('+1 day')) {
                $key = $day->format('Y-m-d');
                if (!isset($byDate[$key])) {
                    continue;
                }
                $byDate[$key][] = [
                    'id' => (int) ($row['id'] ?? 0),
                    'type' => $type,
                    'type_label' => self::typeLabel($type),
                    'type_short' => self::typeShort($type),
                    'color' => self::typeColor($type),
                    'status' => $status,
                    'status_label' => class_exists('TimeVacationService')
                        ? TimeVacationService::statusLabel($status)
                        : $status,
                ];
            }
        }

        $weekdayLabels = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
        $today = date('Y-m-d');
        $days = [];

        $startPad = ((int) $first->format('N')) - 1;
        for ($i = $startPad; $i > 0; $i--) {
            $dt = $first->modify('-' . $i . ' days');
            $days[] = self::personalDayPayload($contactId, $dt, false, $today, $weekdayLabels, []);
        }

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
            $dt = new DateTimeImmutable($date);
            $days[] = self::personalDayPayload(
                $contactId,
                $dt,
                true,
                $today,
                $weekdayLabels,
                $byDate[$date] ?? []
            );
        }

        $endPad = (7 - (count($days) % 7)) % 7;
        $lastInMonth = new DateTimeImmutable($to);
        for ($i = 1; $i <= $endPad; $i++) {
            $dt = $lastInMonth->modify('+' . $i . ' days');
            $days[] = self::personalDayPayload($contactId, $dt, false, $today, $weekdayLabels, []);
        }

        return [
            'year_month' => $yearMonth,
            'month_label' => ($monthNames[$mo] ?? $yearMonth) . ' ' . $y,
            'days' => $days,
            'legend' => self::typeOptionsForKiosk(),
        ];
    }

    /**
     * @param array<int, string> $weekdayLabels
     * @param list<array<string, mixed>> $absences
     * @return array<string, mixed>
     */
    private static function personalDayPayload(
        int $contactId,
        DateTimeImmutable $dt,
        bool $inMonth,
        string $today,
        array $weekdayLabels,
        array $absences,
    ): array {
        $date = $dt->format('Y-m-d');
        $weekday = (int) $dt->format('N');
        $planned = $inMonth ? TimeScheduleService::targetMinutesIgnoringAbsence($contactId, $date) : 0;
        $primary = null;
        foreach ($absences as $a) {
            if (($a['status'] ?? '') === 'approved') {
                $primary = $a;
                break;
            }
        }
        if ($primary === null && $absences !== []) {
            $primary = $absences[0];
        }

        $displayStyle = null;
        $displayColor = null;
        if (is_array($primary)) {
            $displayColor = (string) ($primary['color'] ?? '');
            $displayStyle = (($primary['status'] ?? '') === 'approved') ? 'fill' : 'outline';
        }

        return [
            'date' => $date,
            'day' => (int) $dt->format('j'),
            'weekday' => $weekday,
            'weekday_label' => $weekdayLabels[$weekday] ?? '',
            'in_month' => $inMonth,
            'is_today' => $date === $today,
            'is_weekend' => $weekday >= 6,
            'planned_minutes' => $planned,
            'planned_display' => $planned > 0 ? TimeClockService::formatMinutes($planned) : '',
            'absence' => $primary,
            'absences' => $absences,
            'display_style' => $displayStyle,
            'display_color' => $displayColor,
        ];
    }

    /**
     * Kiosk: Abwesenheitsantrag für Session-Kontakt (ohne CRM-User).
     *
     * @return array{id: int, message: string}
     */
    public static function requestFromKiosk(
        int $contactId,
        string $type,
        string $dateFrom,
        string $dateTo,
        string $reason,
        bool $halfDay = false,
        array $evidenceFiles = [],
        bool $acknowledged = false,
    ): array {
        if ($contactId < 1) {
            throw new InvalidArgumentException('Kein Mitarbeiter angemeldet.');
        }
        if (!in_array($type, TimeTrackingSettings::enabledAbsenceTypesForKiosk(), true)) {
            throw new InvalidArgumentException('Dieser Abwesenheitstyp ist nicht freigeschaltet.');
        }
        self::assertRequestAcknowledged($type, $acknowledged);

        $days = null;
        if ($halfDay) {
            if ($type !== 'vacation') {
                throw new InvalidArgumentException('Halber Tag nur bei Urlaub.');
            }
            if ($dateFrom !== $dateTo) {
                throw new InvalidArgumentException('Halber Tag nur bei gleichem Von-/Bis-Datum.');
            }
            $wd = TimeAbsenceRepository::countWorkingDays($dateFrom, $dateTo);
            if ($wd < 1) {
                throw new InvalidArgumentException('Halber Tag nur an einem Werktag (Mo–Fr).');
            }
            $days = 0.5;
        }

        if ($type === 'ot_comp') {
            self::assertOtCompPossible($contactId, $dateFrom, $dateTo);
        }

        $id = TimeAbsenceRepository::create([
            'contact_id' => $contactId,
            'type' => $type,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'days_count' => $days,
            'status' => 'requested',
            'reason' => $reason,
            'created_by' => null,
        ]);

        $attached = 0;
        if (TimeAbsenceEvidenceStorage::allowsEvidence($type) && $evidenceFiles !== []) {
            $attached = TimeAbsenceEvidenceStorage::storeUploads($id, $contactId, $evidenceFiles, null);
        }

        $row = TimeAbsenceRepository::findById($id);
        $daysCount = $row !== null ? (float) ($row['days_count'] ?? 0) : 0.0;
        $msg = self::typeLabel($type) . ' beantragt';
        if ($type === 'vacation') {
            $msg .= sprintf(' (%.1f Tage)', $daysCount);
        }
        if ($attached > 0) {
            $msg .= sprintf(' · %d Nachweis(e)', $attached);
        }
        $msg .= ' — wartet auf HR-Bestätigung.';

        return ['id' => $id, 'message' => $msg];
    }

    /**
     * HR: Abwesenheit direkt genehmigt (+ optional Attest-Ref).
     *
     * @return array{id: int, message: string}
     */
    public static function recordApproved(
        User $user,
        int $contactId,
        string $type,
        string $dateFrom,
        string $dateTo,
        string $reason,
        ?string $documentRef = null,
        bool $halfDay = false,
        array $evidenceFiles = [],
    ): array {
        if (!TimeClockService::canViewTeam($user)) {
            throw new RuntimeException('Keine Berechtigung (nur HR/Admin/full).');
        }
        if (!in_array($type, TimeAbsenceRepository::TYPES, true)) {
            throw new InvalidArgumentException('Ungültiger Abwesenheitstyp.');
        }

        $days = null;
        if ($halfDay) {
            if ($type !== 'vacation') {
                throw new InvalidArgumentException('Halber Tag nur bei Urlaub.');
            }
            if ($dateFrom !== $dateTo) {
                throw new InvalidArgumentException('Halber Tag nur bei gleichem Von-/Bis-Datum.');
            }
            $wd = TimeAbsenceRepository::countWorkingDays($dateFrom, $dateTo);
            if ($wd < 1) {
                throw new InvalidArgumentException('Halber Tag nur an einem Werktag (Mo–Fr).');
            }
            $days = 0.5;
        }

        if ($type === 'ot_comp') {
            self::assertOtCompPossible($contactId, $dateFrom, $dateTo);
        }

        $id = TimeAbsenceRepository::create([
            'contact_id' => $contactId,
            'type' => $type,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'days_count' => $days,
            'status' => 'approved',
            'reason' => $reason,
            'document_ref' => in_array($type, ['sick', 'other', 'special_leave'], true) ? $documentRef : null,
            'created_by' => (int) ($user->id ?? 0) > 0 ? (int) $user->id : null,
        ]);
        TimeAbsenceRepository::setStatus($id, 'approved', (int) ($user->id ?? 0));

        $attached = 0;
        if (TimeAbsenceEvidenceStorage::allowsEvidence($type) && $evidenceFiles !== []) {
            $attached = TimeAbsenceEvidenceStorage::storeUploads(
                $id,
                $contactId,
                $evidenceFiles,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
        }

        $otMsg = '';
        if ($type === 'ot_comp') {
            $otMsg = self::applyOtCompConversion(
                $contactId,
                $dateFrom,
                $dateTo,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
        }

        $row = TimeAbsenceRepository::findById($id);
        $daysCount = $row !== null ? (float) ($row['days_count'] ?? 0) : 0.0;
        $msg = self::typeLabel($type) . ' erfasst (genehmigt)';
        if ($type === 'vacation') {
            $msg .= sprintf(' — %.1f Tage', $daysCount);
            $year = (int) substr($dateFrom, 0, 4);
            $rest = TimeVacationEntitlementRepository::restDays($contactId, $year);
            if ($daysCount > $rest) {
                $msg .= sprintf(' (Hinweis: Restanspruch aktuell %.1f Tage)', $rest);
            }
        }
        if ($attached > 0) {
            $msg .= sprintf(' · %d Nachweis(e)', $attached);
        }
        if ($otMsg !== '') {
            $msg .= ' — ' . $otMsg;
        }
        if (TimeAbsenceOverlapService::isInterruptType($type)) {
            $carve = TimeAbsenceOverlapService::applyInterrupt(
                $id,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
            if (($carve['message'] ?? '') !== '') {
                $msg .= ' · ' . $carve['message'];
            }
        }
        $msg .= '.';

        return ['id' => $id, 'message' => $msg];
    }

    /**
     * HR: bestehende Abwesenheit bearbeiten (alle Typen/Status).
     *
     * @return array{message: string}
     */
    public static function updateByHr(
        User $user,
        int $absenceId,
        string $dateFrom,
        string $dateTo,
        string $type,
        string $status,
        string $reason,
    ): array {
        $row = TimeAbsenceRepository::findById($absenceId);
        if ($row === null) {
            throw new InvalidArgumentException('Abwesenheit nicht gefunden.');
        }
        $contactId = (int) ($row['contact_id'] ?? 0);
        if (!AbsenceApprovalService::canDecide($user, $contactId) && !TimeClockService::canViewTeam($user)) {
            throw new RuntimeException('Keine Berechtigung.');
        }
        if (!in_array($type, TimeAbsenceRepository::TYPES, true)) {
            throw new InvalidArgumentException('Ungültiger Typ.');
        }
        if (!in_array($status, TimeAbsenceRepository::STATUSES, true)) {
            throw new InvalidArgumentException('Ungültiger Status.');
        }

        $prevType = (string) ($row['type'] ?? '');
        $prevStatus = (string) ($row['status'] ?? '');
        $by = (int) ($user->id ?? 0) > 0 ? (int) $user->id : null;

        // Vorher Interruptor: Urlaub wiederherstellen, dann neu speichern/schneiden
        if (TimeAbsenceOverlapService::isInterruptType($prevType) && $prevStatus === 'approved') {
            TimeAbsenceOverlapService::restoreAfterInterruptRemoved($absenceId, $by);
        }

        TimeAbsenceRepository::updateDatesAndMeta($absenceId, [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'type' => $type,
            'status' => $status,
            'reason' => $reason,
            'decided_by' => $by,
        ]);

        // MF4c: Push nur bei HR-Statuswechsel beantragt → genehmigt/abgelehnt (eigener Kontakt)
        if ($prevStatus !== $status) {
            $notifyRow = $row;
            $notifyRow['type'] = $type;
            $notifyRow['date_from'] = $dateFrom;
            $notifyRow['date_to'] = $dateTo;
            MobileStaffPushNotifier::afterHrDecision($notifyRow, $prevStatus, $status);
        }

        $msg = 'Abwesenheit gespeichert';
        if (TimeAbsenceOverlapService::isInterruptType($type) && $status === 'approved') {
            $carve = TimeAbsenceOverlapService::applyInterrupt($absenceId, $by);
            if (($carve['message'] ?? '') !== '') {
                $msg .= ' · ' . $carve['message'];
            }
        } elseif (
            TimeAbsenceOverlapService::isInterruptType($type)
            && in_array($status, ['rejected', 'cancelled'], true)
        ) {
            $restored = TimeAbsenceOverlapService::restoreAfterInterruptRemoved($absenceId, $by);
            if ($restored > 0) {
                $msg .= sprintf(' · %.1f Urlaubstag(e) wiederhergestellt', $restored);
            }
        }
        $msg .= '.';

        return ['message' => $msg];
    }

    /**
     * MA: eigene Krankmeldung als beantragt (HR bestätigt).
     *
     * @return array{id: int, message: string}
     */
    public static function requestOwnSick(
        User $user,
        string $dateFrom,
        string $dateTo,
        string $reason,
        ?string $documentRef = null,
        array $evidenceFiles = [],
        bool $acknowledged = false,
    ): array {
        if (!RoleResolver::canEdit($user)) {
            throw new RuntimeException('Keine Berechtigung.');
        }
        self::assertRequestAcknowledged('sick', $acknowledged);
        $ownId = ContactRepository::findStaffContactIdForUser($user);
        if ($ownId === null) {
            throw new InvalidArgumentException('Kein Mitarbeiter-Kontakt verknüpft.');
        }

        $id = TimeAbsenceRepository::create([
            'contact_id' => $ownId,
            'type' => 'sick',
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'status' => 'requested',
            'reason' => $reason,
            'document_ref' => $documentRef,
            'created_by' => (int) ($user->id ?? 0) > 0 ? (int) $user->id : null,
        ]);

        $attached = 0;
        if ($evidenceFiles !== []) {
            $attached = TimeAbsenceEvidenceStorage::storeUploads(
                $id,
                $ownId,
                $evidenceFiles,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
        }

        $msg = 'Krankmeldung eingereicht — wartet auf HR-Bestätigung.';
        if ($attached > 0) {
            $msg = sprintf('Krankmeldung mit %d Nachweis(en) eingereicht — wartet auf HR-Bestätigung.', $attached);
        }

        return ['id' => $id, 'message' => $msg];
    }

    /**
     * @return array{message: string}
     */
    public static function approve(User $user, int $absenceId): array
    {
        $row = self::requirePendingNonVacation($absenceId);
        if (!AbsenceApprovalService::canDecide($user, (int) ($row['contact_id'] ?? 0))) {
            throw new RuntimeException('Keine Berechtigung für Freigabe.');
        }
        $type = (string) ($row['type'] ?? '');
        $contactId = (int) ($row['contact_id'] ?? 0);
        $dateFrom = (string) ($row['date_from'] ?? '');
        $dateTo = (string) ($row['date_to'] ?? '');

        if ($type === 'ot_comp') {
            self::assertOtCompPossible($contactId, $dateFrom, $dateTo);
        }

        $prevStatus = (string) ($row['status'] ?? 'requested');
        TimeAbsenceRepository::setStatus($absenceId, 'approved', (int) ($user->id ?? 0));
        MobileStaffPushNotifier::afterHrDecision($row, $prevStatus, 'approved');

        $msg = self::typeLabel($type) . ' bestätigt';
        if ($type === 'ot_comp') {
            $otMsg = self::applyOtCompConversion(
                $contactId,
                $dateFrom,
                $dateTo,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
            if ($otMsg !== '') {
                $msg .= ' — ' . $otMsg;
            }
        }
        if (TimeAbsenceOverlapService::isInterruptType($type)) {
            $carve = TimeAbsenceOverlapService::applyInterrupt(
                $absenceId,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
            if (($carve['message'] ?? '') !== '') {
                $msg .= ' · ' . $carve['message'];
            }
        }
        $msg .= '.';

        return ['message' => $msg];
    }

    public static function reject(User $user, int $absenceId, string $reason): void
    {
        $row = self::requirePendingNonVacation($absenceId);
        if (!AbsenceApprovalService::canDecide($user, (int) ($row['contact_id'] ?? 0))) {
            throw new RuntimeException('Keine Berechtigung.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidArgumentException('Ablehnungsgrund erforderlich.');
        }
        $prevStatus = (string) ($row['status'] ?? 'requested');
        TimeAbsenceRepository::setStatus($absenceId, 'rejected', (int) ($user->id ?? 0), $reason);
        MobileStaffPushNotifier::afterHrDecision($row, $prevStatus, 'rejected');
        if (TimeAbsenceOverlapService::isInterruptType((string) ($row['type'] ?? ''))) {
            TimeAbsenceOverlapService::restoreAfterInterruptRemoved(
                $absenceId,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
        }
    }

    public static function cancelOwn(User $user, int $absenceId): void
    {
        $row = TimeAbsenceRepository::findById($absenceId);
        if ($row === null || (string) ($row['type'] ?? '') === 'vacation') {
            throw new InvalidArgumentException('Eintrag nicht gefunden.');
        }
        $ownId = ContactRepository::findStaffContactIdForUser($user);
        if ($ownId === null || $ownId !== (int) ($row['contact_id'] ?? 0)) {
            throw new RuntimeException('Nur eigene Anträge können zurückgezogen werden.');
        }
        $wasApprovedInterrupt = TimeAbsenceOverlapService::isInterruptType((string) ($row['type'] ?? ''))
            && (string) ($row['status'] ?? '') === 'approved';
        TimeAbsenceRepository::cancel($absenceId, (int) ($user->id ?? 0));
        if ($wasApprovedInterrupt) {
            TimeAbsenceOverlapService::restoreAfterInterruptRemoved(
                $absenceId,
                (int) ($user->id ?? 0) > 0 ? (int) $user->id : null
            );
        }
    }

    /**
     * Monatskalender: Tage → Liste Abwesenheiten (genehmigt).
     *
     * @param list<array{id: int, label: string}> $staffOptions
     * @return array{
     *   year_month: string,
     *   days: list<array{date: string, date_display: string, weekday: string, items: list<array<string, mixed>>}>
     * }
     */
    public static function monthCalendar(string $yearMonth, array $staffOptions): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $yearMonth, $m)) {
            $yearMonth = date('Y-m');
            $m = [];
            preg_match('/^(\d{4})-(\d{2})$/', $yearMonth, $m);
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $from = sprintf('%04d-%02d-01', $y, $mo);
        $daysInMonth = (int) (new DateTimeImmutable($from))->format('t');
        $to = sprintf('%04d-%02d-%02d', $y, $mo, $daysInMonth);

        $labels = [];
        foreach ($staffOptions as $opt) {
            $labels[(int) ($opt['id'] ?? 0)] = (string) ($opt['label'] ?? '');
        }

        $byDate = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = sprintf('%04d-%02d-%02d', $y, $mo, $d);
            $byDate[$date] = [];
        }

        foreach (TimeAbsenceRepository::listOverlappingRange($from, $to, 'approved') as $row) {
            $cid = (int) ($row['contact_id'] ?? 0);
            $start = (string) ($row['date_from'] ?? '');
            $end = (string) ($row['date_to'] ?? '');
            if ($start === '' || $end === '') {
                continue;
            }
            $cursor = new DateTimeImmutable(max($start, $from));
            $last = new DateTimeImmutable(min($end, $to));
            for ($day = $cursor; $day <= $last; $day = $day->modify('+1 day')) {
                $key = $day->format('Y-m-d');
                if (!isset($byDate[$key])) {
                    continue;
                }
                $byDate[$key][] = [
                    'absence_id' => (int) ($row['id'] ?? 0),
                    'contact_id' => $cid,
                    'label' => $labels[$cid] ?? ('#' . $cid),
                    'type' => (string) ($row['type'] ?? ''),
                    'type_label' => self::typeLabel((string) ($row['type'] ?? '')),
                    'type_short' => self::typeShort((string) ($row['type'] ?? '')),
                    'document_ref' => $row['document_ref'] ?? null,
                ];
            }
        }

        $weekdayLabels = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];
        $days = [];
        foreach ($byDate as $date => $items) {
            $dt = new DateTimeImmutable($date);
            $days[] = [
                'date' => $date,
                'date_display' => $dt->format('d.m.'),
                'weekday' => $weekdayLabels[(int) $dt->format('N')] ?? '',
                'items' => $items,
            ];
        }

        return ['year_month' => $yearMonth, 'days' => $days];
    }

    /**
     * Minutenbedarf und Werktage für Überstundenabbau (Soll ohne Abwesenheits-Null).
     *
     * @return array{total_minutes: int, days: list<array{date: string, minutes: int}>}
     */
    public static function otCompPlan(int $contactId, string $dateFrom, string $dateTo): array
    {
        if ($contactId < 1
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)
            || $dateTo < $dateFrom) {
            throw new InvalidArgumentException('Ungültiger Zeitraum für Überstundenabbau.');
        }

        $days = [];
        $total = 0;
        $from = new DateTimeImmutable($dateFrom);
        $to = new DateTimeImmutable($dateTo);
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') > 5) {
                continue;
            }
            $ymd = $d->format('Y-m-d');
            $mins = TimeScheduleService::targetMinutesIgnoringAbsence($contactId, $ymd);
            if ($mins < 1) {
                continue;
            }
            $days[] = ['date' => $ymd, 'minutes' => $mins];
            $total += $mins;
        }

        if ($total < 1 || $days === []) {
            throw new InvalidArgumentException('Keine Werktage mit Soll-Stunden im Zeitraum.');
        }

        return ['total_minutes' => $total, 'days' => $days];
    }

    private static function assertOtCompPossible(int $contactId, string $dateFrom, string $dateTo): void
    {
        $c = ContactRepository::findById($contactId);
        $raw = $c !== null && is_array($c->employeeData ?? null) ? $c->employeeData : [];
        $employeeData = is_array($raw) ? EmployeeData::sanitize($raw) : EmployeeData::empty();
        if (EmployeeData::isMinijob($employeeData)) {
            throw new InvalidArgumentException('Minijob: kein Überstundenkonto / kein Abbau.');
        }
        if (!EmployeeData::overtimeAllowed($employeeData)) {
            throw new InvalidArgumentException('Überstunden für diesen Mitarbeiter nicht freigegeben.');
        }

        $plan = self::otCompPlan($contactId, $dateFrom, $dateTo);
        OvertimeLotRepository::syncAccrualsFromWorkDays($contactId);
        $available = OvertimeLotRepository::sumRemainingMinutes($contactId);
        if ($available < $plan['total_minutes']) {
            throw new InvalidArgumentException(sprintf(
                'Überstundenkonto unzureichend: benötigt %s h, vorhanden %s h.',
                TimeClockService::formatMinutes($plan['total_minutes']),
                TimeClockService::formatMinutes($available)
            ));
        }
    }

    /**
     * FIFO-Abbuchung + Ist-Gutschrift pro Tag. Rückgabe Kurztext für Flash.
     */
    private static function applyOtCompConversion(
        int $contactId,
        string $dateFrom,
        string $dateTo,
        ?int $userId,
    ): string {
        $plan = self::otCompPlan($contactId, $dateFrom, $dateTo);
        OvertimeLotRepository::syncAccrualsFromWorkDays($contactId);
        $reduced = OvertimeLotRepository::reduceMinutesFifo($contactId, $plan['total_minutes']);
        if ($reduced < $plan['total_minutes']) {
            throw new RuntimeException(sprintf(
                'Konto-Abbuchung unvollständig (%s von %s h). Bitte manuell prüfen.',
                TimeClockService::formatMinutes($reduced),
                TimeClockService::formatMinutes($plan['total_minutes'])
            ));
        }

        OvertimeLotRepository::insertReductionAudit(
            $contactId,
            $reduced,
            'Überstundenabbau Abwesenheit ' . $dateFrom . '–' . $dateTo,
            $userId
        );

        foreach ($plan['days'] as $day) {
            $ymd = (string) ($day['date'] ?? '');
            $mins = (int) ($day['minutes'] ?? 0);
            if ($ymd === '' || $mins < 1) {
                continue;
            }
            $existing = TimeWorkDayRepository::find($contactId, $ymd);
            $worked = $existing !== null ? max(0, (int) ($existing['worked_minutes'] ?? 0)) : 0;
            $break = $existing !== null ? max(0, (int) ($existing['break_minutes'] ?? 0)) : 0;
            $newWorked = max($worked, $mins);
            TimeWorkDayRepository::upsert($contactId, $ymd, [
                'scheduled_minutes' => $mins,
                'worked_minutes' => $newWorked,
                'break_minutes' => $break,
                'overtime_minutes' => max(0, $newWorked - $mins),
                'status' => 'closed',
            ]);
        }

        return sprintf(
            '%s h vom Zeitkonto als Ist gutgeschrieben',
            TimeClockService::formatMinutes($reduced)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function requirePendingNonVacation(int $absenceId): array
    {
        $row = TimeAbsenceRepository::findById($absenceId);
        if ($row === null || (string) ($row['type'] ?? '') === 'vacation') {
            throw new InvalidArgumentException('Abwesenheitsantrag nicht gefunden.');
        }
        if ((string) ($row['status'] ?? '') !== 'requested') {
            throw new InvalidArgumentException('Nur beantragte Einträge können bestätigt werden.');
        }

        return $row;
    }
}
