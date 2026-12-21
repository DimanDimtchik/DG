<?php
declare(strict_types=1);

/**
 * Marken des Zeitplans am einzelnen Vorgang.
 * Liest Meilenstein und Einsatz. Schreibt nichts und legt keinen Termin an.
 * Ein offener Meilenstein hat keinen Plantag. Der Tag kommt nur vom Erreichen.
 * Der Einsatz liegt auf dem Kalendertag des bestehenden Termins.
 */
final class OrderJobScheduleMarkService
{
    public const HINT_NO_DATE = 'ohne Termin';

    /**
     * @return list<array{
     *   kind: string,
     *   id: int,
     *   job_id: int,
     *   label: string,
     *   marker_date: string,
     *   shape: string,
     *   hint: string,
     *   status_label: string,
     *   slot_label: string
     * }>
     */
    public static function listForJob(int $jobId): array
    {
        if ($jobId < 1 || !OrderJobScheduleService::moduleOn()) {
            return [];
        }

        $marks = [];
        if (self::milestonesOn()) {
            foreach (self::milestoneRows($jobId) as $row) {
                $marks[] = $row;
            }
        }
        if (self::dispatchOn()) {
            foreach (self::dispatchRows($jobId) as $row) {
                $marks[] = $row;
            }
        }

        return $marks;
    }

    public static function milestonesOn(): bool
    {
        try {
            return OrderJobMilestoneService::moduleOn();
        } catch (Throwable) {
            return false;
        }
    }

    public static function dispatchOn(): bool
    {
        try {
            return OrderJobDispatchService::moduleOn();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function milestoneRows(int $jobId): array
    {
        try {
            $rows = OrderJobMilestoneService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }

        $marks = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $reached = !empty($row['is_reached']);
            $day = $reached ? OrderJobService::calendarDay((string) ($row['reached_at'] ?? '')) : '';
            $label = trim((string) ($row['label'] ?? ''));
            $marks[] = [
                'kind' => 'milestone',
                'id' => $id,
                'job_id' => $jobId,
                'label' => $label !== '' ? $label : 'Meilenstein',
                'marker_date' => $day,
                'shape' => $day !== '' ? 'marker' : 'none',
                'hint' => $day !== '' ? '' : self::HINT_NO_DATE,
                'status_label' => $reached ? 'erreicht' : 'offen',
                'slot_label' => '',
            ];
        }

        return $marks;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function dispatchRows(int $jobId): array
    {
        try {
            $rows = OrderJobDispatchService::listForJob($jobId);
        } catch (Throwable) {
            return [];
        }

        $marks = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id < 1) {
                continue;
            }
            $day = OrderJobService::calendarDay((string) ($row['slot'] ?? ''));
            $person = trim((string) ($row['person'] ?? ''));
            $label = 'Einsatz';
            if ($person !== '' && $person !== '—') {
                $label .= ' · ' . $person;
            }
            $marks[] = [
                'kind' => 'dispatch',
                'id' => $id,
                'job_id' => $jobId,
                'label' => $label,
                'marker_date' => $day,
                'shape' => $day !== '' ? 'marker' : 'none',
                'hint' => $day !== '' ? '' : self::HINT_NO_DATE,
                'status_label' => trim((string) ($row['status_label'] ?? '')),
                'slot_label' => trim((string) ($row['slot_label'] ?? '')),
            ];
        }

        return $marks;
    }
}
