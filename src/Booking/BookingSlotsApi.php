<?php
declare(strict_types=1);

/**
 * HTTP-API für verfügbare Buchungs-Slots.
 */
final class BookingSlotsApi
{
    /**
     * HTTP-API-Einstieg.
     * @return void
     * @throws InvalidArgumentException
     */
    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => PublicUiText::message('Nur GET erlaubt.')], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!Database::isConfigured()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => PublicUiText::message('Datenbank nicht konfiguriert.')], JSON_UNESCAPED_UNICODE);
            return;
        }

        MigrationRunner::runPending();
        CalendarWorkingHoursRepository::ensureSeeded();
        CalendarStaffRepository::ensureSeeded();

        $action = trim((string) ($_GET['action'] ?? ''));
        if ($action === 'contacts') {
            self::handleContactSearch();
            return;
        }

        $articleId = max(0, (int) ($_GET['article_id'] ?? 0));
        $employeeId = max(0, (int) ($_GET['employee_id'] ?? 0));
        $excludeBookingId = max(0, (int) ($_GET['exclude_booking_id'] ?? 0)) ?: null;
        $duration = BookingSlotService::resolveDurationMinutes($articleId);
        $date = trim((string) ($_GET['date'] ?? ''));

        try {
            if ($date !== '') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                    throw new InvalidArgumentException('Ungültiges Datum.');
                }

                $slots = BookingSlotService::slotsForDate($date, $articleId, $employeeId, $excludeBookingId);
                echo json_encode([
                    'success' => true,
                    'data' => [
                        'date' => $date,
                        'article_id' => $articleId,
                        'employee_id' => $employeeId,
                        'duration_minutes' => $duration,
                        'slot_step_minutes' => BookingSlotService::slotStepMinutes(),
                        'uses_employees' => $articleId > 0
                            && CalendarStaffRepository::usesEmployeeSchedulingForArticle($articleId),
                        'slots' => $slots,
                    ],
                ], JSON_UNESCAPED_UNICODE);
                return;
            }

            $days = max(1, min(366, (int) ($_GET['days'] ?? 365)));
            $grouped = BookingSlotService::availableSlots($articleId, $employeeId, $days, $excludeBookingId);
            echo json_encode([
                'success' => true,
                'data' => [
                    'article_id' => $articleId,
                    'employee_id' => $employeeId,
                    'duration_minutes' => $duration,
                    'slot_step_minutes' => BookingSlotService::slotStepMinutes(),
                    'slots_by_date' => $grouped,
                ],
            ], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => PublicUiText::message($e->getMessage())], JSON_UNESCAPED_UNICODE);
        }
    }

    private static function handleContactSearch(): void
    {
        $user = AuthService::user();
        if (
            $user === null
            || (!MenuRegistry::canAccess($user, 'terminkalender') && !MenuRegistry::canAccess($user, 'kontakte'))
        ) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => PublicUiText::message('Keine Berechtigung.')], JSON_UNESCAPED_UNICODE);
            return;
        }

        $query = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($query) < 1) {
            echo json_encode(['success' => true, 'data' => ['items' => []]], JSON_UNESCAPED_UNICODE);
            return;
        }

        echo json_encode([
            'success' => true,
            'data' => ['items' => ContactRepository::pickerItems($query, 15, $user)],
        ], JSON_UNESCAPED_UNICODE);
    }
}
