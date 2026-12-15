<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;

/**
 * Nachträgliches Bearbeiten eines beendeten Eintrags: Datum, Arbeitsabschnitte (Pausen bleiben so erhalten),
 * Beschreibung und Zuordnung. Erlaubt für eigene Einträge und Admins; übernommene Einträge sind gesperrt.
 * Jede Änderung wird als kurze Notiz in edit_log festgehalten (alle sehen alle Einträge).
 *
 * @phpstan-import-type Assignment from TimeTracking
 * @phpstan-type Segment array{start: string, stop: string}
 */
class TimeTrackingEntryEditor
{
    private const EDIT_LOG_LENGTH = 256;
    private const TASK_LENGTH = 128;

    /**
     * Eintrag für den Bearbeiten-Dialog; editable/lockedReason sagen, ob gespeichert werden darf
     *
     * @return array<string, mixed>
     */
    public static function getDetail(int $id, int $currentUserId, bool $isAdmin): array
    {
        $rows = DBAccess::selectQuery("SELECT t.id, t.user_id, t.`status`, t.started_at, t.task,
                t.customer_id, t.order_id, t.project_id, t.activity_id, t.is_billable, t.posten_id,
                " . TimeTracking::CUSTOMER_NAME_SQL . " AS customer_name,
                o.Auftragsbezeichnung AS order_title,
                p.name AS project_name,
                a.name AS activity_name,
                TRIM(CONCAT(u.prename, ' ', u.lastname)) AS user_name,
                po.Auftragsnummer AS transferred_order
            FROM user_timetracking t
            LEFT JOIN kunde k ON k.Kundennummer = t.customer_id
            LEFT JOIN auftrag o ON o.Auftragsnummer = t.order_id
            LEFT JOIN time_project p ON p.id = t.project_id
            LEFT JOIN time_activity a ON a.id = t.activity_id
            LEFT JOIN `user` u ON u.id = t.user_id
            LEFT JOIN posten po ON po.Postennummer = t.posten_id
            WHERE t.id = :id;", ["id" => $id]);

        if (empty($rows)) {
            throw new \OutOfBoundsException("Den Eintrag gibt es nicht.");
        }
        $row = $rows[0];

        $segments = DBAccess::selectQuery("SELECT started_at, stopped_at FROM user_timetracking_segment WHERE entry_id = :id ORDER BY started_at;", ["id" => $id]);

        return [
            "id" => $id,
            "userName" => (string) ($row["user_name"] ?? ""),
            "date" => date("Y-m-d", (int) strtotime($row["started_at"])),
            "segments" => array_map(fn (array $s) => [
                "start" => date("H:i", (int) strtotime($s["started_at"])),
                "stop" => empty($s["stopped_at"]) ? "" : date("H:i", (int) strtotime($s["stopped_at"])),
            ], $segments),
            "task" => (string) $row["task"],
            "customerId" => is_numeric($row["customer_id"]) ? (int) $row["customer_id"] : null,
            "customerName" => $row["customer_name"] ?? null,
            "orderId" => is_numeric($row["order_id"]) ? (int) $row["order_id"] : null,
            "orderTitle" => $row["order_title"] ?? null,
            "projectId" => is_numeric($row["project_id"]) ? (int) $row["project_id"] : null,
            "projectName" => $row["project_name"] ?? null,
            "activityId" => is_numeric($row["activity_id"]) ? (int) $row["activity_id"] : null,
            "activityName" => $row["activity_name"] ?? null,
            "billable" => (int) $row["is_billable"] === 1,
            "lockedReason" => self::lockedReason($row, $currentUserId, $isAdmin),
        ];
    }

    /**
     * Zeit nachtragen: legt einen beendeten Eintrag für den Nutzer an (gleiche Prüfungen wie beim Bearbeiten).
     * In edit_log steht „nachgetragen“, damit solche Einträge erkennbar bleiben.
     *
     * @param array<int, Segment> $segments
     * @param Assignment $assignment
     */
    public static function create(int $userId, string $date, array $segments, string $task, array $assignment): int
    {
        $newSegments = self::parseSegments($date, $segments);
        $resolved = TimeTracking::resolveAssignment($assignment);
        $durationMs = array_sum(array_map(fn (array $s) => ($s[1]->getTimestamp() - $s[0]->getTimestamp()) * 1000, $newSegments));

        $connection = DBAccess::getConnection();
        $connection->beginTransaction();
        try {
            $id = DBAccess::insertQuery("INSERT INTO user_timetracking
                    (user_id, customer_id, order_id, project_id, activity_id, is_billable, started_at, stopped_at, `status`, duration_ms, task, edit_log)
                VALUES (:userId, :customerId, :orderId, :projectId, :activityId, :billable, :startedAt, :stoppedAt, :status, :durationMs, :task, :editLog);", [
                "userId" => $userId,
                "customerId" => $resolved["customerId"],
                "orderId" => $resolved["orderId"],
                "projectId" => $resolved["projectId"],
                "activityId" => $resolved["activityId"],
                "billable" => $resolved["billable"] ? 1 : 0,
                "startedAt" => $newSegments[0][0]->format("Y-m-d H:i:s"),
                "stoppedAt" => end($newSegments)[1]->format("Y-m-d H:i:s"),
                "status" => TimeTracking::STATUS_STOPPED,
                "durationMs" => $durationMs,
                "task" => mb_substr(trim($task), 0, self::TASK_LENGTH),
                "editLog" => date("d.m.Y") . " " . self::userName($userId) . ": nachgetragen",
            ]);

            $values = array_map(fn (array $s) => [$id, $s[0]->format("Y-m-d H:i:s"), $s[1]->format("Y-m-d H:i:s")], $newSegments);
            DBAccess::insertMultiple("INSERT INTO user_timetracking_segment (entry_id, started_at, stopped_at) VALUES ", $values);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $id;
    }

    /**
     * @param array<int, Segment> $segments Uhrzeiten HH:MM; Ende vor Beginn heißt: am nächsten Tag
     * @param Assignment $assignment
     */
    public static function update(int $id, string $date, array $segments, string $task, array $assignment, int $editorId, bool $isAdmin): void
    {
        $rows = DBAccess::selectQuery("SELECT user_id, `status`, posten_id, task, edit_log, customer_id, order_id, project_id, activity_id, is_billable, duration_ms
            FROM user_timetracking WHERE id = :id;", ["id" => $id]);
        if (empty($rows)) {
            throw new \OutOfBoundsException("Den Eintrag gibt es nicht.");
        }
        $row = $rows[0];

        $locked = self::lockedReason($row, $editorId, $isAdmin);
        if ($locked !== null) {
            throw new \DomainException($locked);
        }

        $newSegments = self::parseSegments($date, $segments);
        $resolved = TimeTracking::resolveAssignment($assignment);
        $task = mb_substr(trim($task), 0, self::TASK_LENGTH);

        $oldSegments = DBAccess::selectQuery("SELECT started_at, stopped_at FROM user_timetracking_segment WHERE entry_id = :id ORDER BY started_at;", ["id" => $id]);
        $timesChanged = self::minuteKey($oldSegments) !== self::minuteKey(array_map(fn (array $s) => [
            "started_at" => $s[0]->format("Y-m-d H:i:s"),
            "stopped_at" => $s[1]->format("Y-m-d H:i:s"),
        ], $newSegments));

        $newDurationMs = $timesChanged
            ? array_sum(array_map(fn (array $s) => ($s[1]->getTimestamp() - $s[0]->getTimestamp()) * 1000, $newSegments))
            : (int) $row["duration_ms"];

        $changes = [];
        if ($timesChanged) {
            $changes[] = "Zeit " . self::formatDuration((int) $row["duration_ms"]) . " → " . self::formatDuration($newDurationMs) . " h";
        }
        if ($task !== (string) $row["task"]) {
            $changes[] = "Beschreibung";
        }
        $oldAssignment = [
            self::toInt($row["customer_id"]), self::toInt($row["order_id"]), self::toInt($row["project_id"]), self::toInt($row["activity_id"]), (int) $row["is_billable"] === 1,
        ];
        $newAssignment = [$resolved["customerId"], $resolved["orderId"], $resolved["projectId"], $resolved["activityId"], $resolved["billable"]];
        if ($oldAssignment !== $newAssignment) {
            $changes[] = "Zuordnung";
        }

        if (empty($changes)) {
            return;
        }

        $editLog = mb_substr(date("d.m.Y") . " " . self::userName($editorId) . ": " . implode(", ", $changes)
            . ($row["edit_log"] ? " | " . $row["edit_log"] : ""), 0, self::EDIT_LOG_LENGTH);

        $connection = DBAccess::getConnection();
        $connection->beginTransaction();
        try {
            if ($timesChanged) {
                DBAccess::deleteQuery("DELETE FROM user_timetracking_segment WHERE entry_id = :id;", ["id" => $id]);
                $values = array_map(fn (array $s) => [$id, $s[0]->format("Y-m-d H:i:s"), $s[1]->format("Y-m-d H:i:s")], $newSegments);
                DBAccess::insertMultiple("INSERT INTO user_timetracking_segment (entry_id, started_at, stopped_at) VALUES ", $values);
            }

            DBAccess::updateQuery("UPDATE user_timetracking
                SET started_at = :startedAt,
                    stopped_at = :stoppedAt,
                    duration_ms = :durationMs,
                    task = :task,
                    customer_id = :customerId,
                    order_id = :orderId,
                    project_id = :projectId,
                    activity_id = :activityId,
                    is_billable = :billable,
                    edit_log = :editLog
                WHERE id = :id;", [
                "startedAt" => $newSegments[0][0]->format("Y-m-d H:i:s"),
                "stoppedAt" => end($newSegments)[1]->format("Y-m-d H:i:s"),
                "durationMs" => $newDurationMs,
                "task" => $task,
                "customerId" => $resolved["customerId"],
                "orderId" => $resolved["orderId"],
                "projectId" => $resolved["projectId"],
                "activityId" => $resolved["activityId"],
                "billable" => $resolved["billable"] ? 1 : 0,
                "editLog" => $editLog,
                "id" => $id,
            ]);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Abschnitte als Zeitpunkte. Der erste beginnt am gewählten Datum, jeder weitere am Tag, an dem der vorige endete;
     * ein Ende vor dem Beginn bedeutet „nach Mitternacht“. Überschneidungen sind nicht erlaubt.
     *
     * @param array<int, Segment> $segments
     * @return non-empty-array<int, array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>
     */
    private static function parseSegments(string $date, array $segments): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            throw new \InvalidArgumentException("Bitte ein gültiges Datum angeben.");
        }
        if (empty($segments)) {
            throw new \InvalidArgumentException("Bitte mindestens einen Zeitabschnitt angeben.");
        }

        $result = [];
        $day = $date;
        $previousStop = null;
        foreach ($segments as $index => $segment) {
            $number = $index + 1;
            if (!self::isTime($segment["start"]) || !self::isTime($segment["stop"])) {
                throw new \InvalidArgumentException("Abschnitt $number: Beginn und Ende im Format HH:MM angeben.");
            }

            $start = new \DateTimeImmutable("$day {$segment["start"]}");
            $stop = new \DateTimeImmutable("$day {$segment["stop"]}");
            if ($stop <= $start) {
                $stop = $stop->modify("+1 day");
            }
            if ($previousStop !== null && $start < $previousStop) {
                throw new \InvalidArgumentException("Abschnitt $number beginnt, bevor der vorige endet. Abschnitte bitte zeitlich nacheinander angeben.");
            }
            if ($stop > new \DateTimeImmutable()) {
                throw new \InvalidArgumentException("Abschnitt $number endet in der Zukunft.");
            }

            $result[] = [$start, $stop];
            $previousStop = $stop;
            $day = $stop->format("Y-m-d");
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function lockedReason(array $row, int $userId, bool $isAdmin): ?string
    {
        if ((int) $row["user_id"] !== $userId && !$isAdmin) {
            return "Bearbeiten geht nur bei eigenen Einträgen.";
        }
        if ($row["status"] !== TimeTracking::STATUS_STOPPED) {
            return "Laufende Zeiterfassungen bitte oben über den Timer ändern.";
        }
        if ($row["posten_id"] !== null) {
            $order = $row["transferred_order"] ?? null;
            return "Dieser Eintrag ist schon als Zeitposten" . ($order ? " in Auftrag $order" : "") . " übernommen. Lösch zuerst den Posten dort, dann lässt er sich wieder ändern.";
        }

        return null;
    }

    /**
     * Vergleichsschlüssel auf Minuten genau, damit unveränderte Zeiten (mit Sekunden) nicht als Änderung zählen
     *
     * @param array<int, array<string, mixed>> $segments
     */
    private static function minuteKey(array $segments): string
    {
        return implode("|", array_map(fn (array $s) => substr((string) $s["started_at"], 0, 16) . "-" . substr((string) $s["stopped_at"], 0, 16), $segments));
    }

    private static function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    private static function toInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function formatDuration(int $ms): string
    {
        $minutes = (int) round($ms / 60000);
        return sprintf("%d:%02d", intdiv($minutes, 60), $minutes % 60);
    }

    private static function userName(int $userId): string
    {
        $rows = DBAccess::selectQuery("SELECT TRIM(CONCAT(prename, ' ', lastname)) AS name FROM `user` WHERE id = :id;", ["id" => $userId]);
        return (string) ($rows[0]["name"] ?? "Mitarbeiter $userId");
    }
}
