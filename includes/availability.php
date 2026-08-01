<?php
/**
 * Availability checks shared by regular and recurring bookings.
 *
 * A recurring booking is stored as a weekly pattern, not as individual rows in
 * `bookings`.  These helpers therefore include that pattern when deciding
 * whether a court can be reserved.
 */

function hasBookingOrEventOverlap(PDO $db, int $courtId, string $start, string $end, ?int $excludeBookingId = null): bool
{
    $sql = "
        SELECT COUNT(*)
        FROM bookings
        WHERE id_court = :court
          AND status NOT IN ('cancelled')
          AND start_datetime < :end
          AND end_datetime > :start
    ";
    $params = [':court' => $courtId, ':start' => $start, ':end' => $end];

    if ($excludeBookingId !== null) {
        $sql .= ' AND id_booking != :exclude';
        $params[':exclude'] = $excludeBookingId;
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    if ((int) $stmt->fetchColumn() > 0) {
        return true;
    }

    $stmt = $db->prepare("
        SELECT COUNT(*)
        FROM event_courts ec
        INNER JOIN events e ON e.id_event = ec.id_event
        WHERE ec.id_court = :court
          AND e.start_datetime < :end
          AND e.end_datetime > :start
    ");
    $stmt->execute([':court' => $courtId, ':start' => $start, ':end' => $end]);

    return (int) $stmt->fetchColumn() > 0;
}

/**
 * Check a datetime range against all active recurring patterns.
 * An exception frees that occurrence for a normal booking.
 */
function hasRecurringOverlap(PDO $db, int $courtId, string $start, string $end, ?int $excludeRecurringId = null): bool
{
    $currentDate = new DateTimeImmutable(date('Y-m-d', strtotime($start)));
    $lastDate = new DateTimeImmutable(date('Y-m-d', strtotime($end)));

    while ($currentDate <= $lastDate) {
        $date = $currentDate->format('Y-m-d');
        $weekday = (int) $currentDate->format('w'); // Sunday = 0, matches recurring_bookings.weekday.

        $sql = "
            SELECT COUNT(*)
            FROM recurring_bookings rb
            WHERE rb.id_court = :court
              AND rb.status = 'active'
              AND rb.weekday = :weekday
              AND :occurrence_date BETWEEN rb.start_date AND rb.end_date
              AND CONCAT(:slot_date_start, ' ', rb.start_time) < :end
              AND CONCAT(:slot_date_end, ' ', rb.end_time) > :start
              AND NOT EXISTS (
                  SELECT 1
                  FROM recurring_exceptions re
                  WHERE re.id_recurring_booking = rb.id_recurring_booking
                    AND re.exception_date = :exception_date
              )
        ";
        $params = [
            ':court' => $courtId,
            ':weekday' => $weekday,
            ':occurrence_date' => $date,
            ':slot_date_start' => $date,
            ':slot_date_end' => $date,
            ':exception_date' => $date,
            ':start' => $start,
            ':end' => $end,
        ];

        if ($excludeRecurringId !== null) {
            $sql .= ' AND rb.id_recurring_booking != :exclude_recurring';
            $params[':exclude_recurring'] = $excludeRecurringId;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        if ((int) $stmt->fetchColumn() > 0) {
            return true;
        }

        $currentDate = $currentDate->modify('+1 day');
    }

    return false;
}

function hasCourtOverlap(PDO $db, int $courtId, string $start, string $end, ?int $excludeBookingId = null, ?int $excludeRecurringId = null): bool
{
    // datetime-local submits `YYYY-MM-DDTHH:MM`. Normalize it because the
    // recurring check compares generated schedule datetimes (`YYYY-MM-DD HH:MM:SS`).
    $start = date('Y-m-d H:i:s', strtotime($start));
    $end = date('Y-m-d H:i:s', strtotime($end));

    return hasBookingOrEventOverlap($db, $courtId, $start, $end, $excludeBookingId)
        || hasRecurringOverlap($db, $courtId, $start, $end, $excludeRecurringId);
}

/**
 * Validate every occurrence of a recurring booking before saving it.
 */
function recurringHasConflict(
    PDO $db,
    int $courtId,
    int $weekday,
    string $startTime,
    string $endTime,
    string $startDate,
    string $endDate,
    ?int $excludeRecurringId = null
): bool {
    $date = new DateTimeImmutable($startDate);
    $end = new DateTimeImmutable($endDate);
    $daysUntilOccurrence = ($weekday - (int) $date->format('w') + 7) % 7;
    $date = $date->modify('+' . $daysUntilOccurrence . ' days');

    while ($date <= $end) {
        $occurrenceStart = $date->format('Y-m-d') . ' ' . $startTime;
        $occurrenceEnd = $date->format('Y-m-d') . ' ' . $endTime;

        if (hasCourtOverlap($db, $courtId, $occurrenceStart, $occurrenceEnd, null, $excludeRecurringId)) {
            return true;
        }

        $date = $date->modify('+7 days');
    }

    return false;
}
