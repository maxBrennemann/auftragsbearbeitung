<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;

/**
 * @phpstan-type Assignment array{customerId: ?int, orderId: ?int, projectId: ?int, activityId: ?int, billable: ?bool}
 * @phpstan-type ActiveTimer array{
 *     id: int,
 *     status: string,
 *     startedAt: int,
 *     elapsedMs: int,
 *     customerId: ?int,
 *     customerName: ?string,
 *     orderId: ?int,
 *     orderTitle: ?string,
 *     projectId: ?int,
 *     activityId: ?int,
 *     billable: bool
 * }
 */
class TimeTracking
{
    public const STATUS_RUNNING = "running";
    public const STATUS_PAUSED = "paused";
    public const STATUS_STOPPED = "stopped";

    /** Anzeigename eines Kunden aus Tabellenalias k (Firma, sonst Vor- und Nachname) */
    public const CUSTOMER_NAME_SQL = "IF(k.Firmenname = '', TRIM(CONCAT(k.Vorname, ' ', k.Nachname)), k.Firmenname)";

    private int $userId;

    public function __construct(int $userId)
    {
        $this->userId = (int) $userId;

        if ($this->userId <= 0) {
            throw new \Exception("Invalid user id");
        }
    }

    /**
     * returns time table of current user in this month
     * @return array<int, array<string, string>>
     */
    public function current(int $userId = -1): array
    {
        return self::month(0, $userId);
    }

    /**
     * @param int $month
     * @param int $userId
     * @return array<int, array<string, string>>
     */
    public static function month(int $month, int $userId = -1): array
    {
        $query = "SELECT started_at, 
                stopped_at, 
                duration_ms, 
                MONTHNAME(started_at) AS month_started, 
                task,
                edit_log 
            FROM user_timetracking 
            WHERE user_id = :userId 
                AND MONTH(started_at) = MONTH(CURDATE());";
        $data = DBAccess::selectQuery($query, ["userId" => $userId]);
        return $data;
    }

    public function toTable(): void {}

    public function sum(int $month = 0): void {}

    /**
     * @return array<string, mixed>
     */
    public function getMonthsOverview(): array
    {
        $matchMonths = [
            "January" => "Januar",
            "February" => "Februar",
            "March" => "März",
            "April" => "April",
            "May" => "Mai",
            "June" => "Juni",
            "July" => "Juli",
            "August" => "August",
            "September" => "September",
            "October" => "Oktober",
            "November" => "November",
            "December" => "Dezember",
        ];

        /* https://stackoverflow.com/questions/61990604/sql-how-to-convert-milliseconds-from-a-table-to-hhmmss-in-sql-query */
        $query = "SELECT 
                DATE_FORMAT(started_at, '%H:%i:%s %d.%m.%Y') AS `start`, 
                DATE_FORMAT(stopped_at, '%H:%i:%s %d.%m.%Y') AS `stop`, 
                YEAR(started_at) AS `year`,
                time_format(sec_to_time(duration_ms / 1000), '%H:%i:%s') AS `time`,
                MONTHNAME(started_at) AS month_started,
                task AS `task`, 
                edit_log AS `edit`
            FROM user_timetracking 
            WHERE user_id = :idUser
            ORDER BY started_at DESC;";
        $data = DBAccess::selectQuery($query, [
            "idUser" => $this->userId,
        ]);

        $months = [];
        foreach ($data as $row) {
            $month = $matchMonths[$row["month_started"]] . " " . $row["Jahr"];
            if (isset($months[$month])) {
                $months[$month][] = $row;
            } else {
                $months[$month] = [$row];
            }
        }

        return $months;
    }

    /**
     * @param ?string $start
     * @param ?string $stop
     * @param bool $all
     * @return array<int, array<string, string>>
     */
    public function getTimeTables(?string $start, ?string $stop, bool $all = false): array
    {
        $params = [];

        $dateQuery = "";
        if ($all == false) {
            $dateQuery = "AND DATE(t.started_at) >= :start
            AND DATE(t.stopped_at) <= :stop";
            $params["start"] = $start;
            $params["stop"] = $stop;
        }

        return $this->selectEntries("t.`status` = 'stopped' $dateQuery", $params);
    }

    /**
     * Einträge des Nutzers in Tabellenform (Zeiten formatiert, Zuordnung als Text)
     *
     * @param array<string, mixed> $params
     * @return array<int, array<string, string>>
     */
    private function selectEntries(string $where, array $params): array
    {
        $params["idUser"] = $this->userId;

        /* https://stackoverflow.com/questions/61990604/sql-how-to-convert-milliseconds-from-a-table-to-hhmmss-in-sql-query */
        $query = "SELECT
                t.id,
                DATE_FORMAT(t.started_at, '%H:%i:%s') AS `start`,
                DATE_FORMAT(t.stopped_at, '%H:%i:%s') AS `stop`,
                time_format(sec_to_time(t.duration_ms / 1000), '%H:%i:%s') AS `time`,
                DATE_FORMAT(t.started_at, '%d.%m.%Y') as `date`,
                CONCAT_WS(' · ',
                    IF(t.order_id IS NULL, NULL, CONCAT('Auftrag ', t.order_id)),
                    p.name,
                    " . self::CUSTOMER_NAME_SQL . "
                ) AS `assignment`,
                a.name AS `activity`,
                IF(t.posten_id IS NOT NULL, 'übernommen', IF(t.is_billable = 1, 'ja', 'nein')) AS `billable`,
                t.task AS `task`,
                t.edit_log AS `edit`
            FROM user_timetracking t
            LEFT JOIN kunde k ON k.Kundennummer = t.customer_id
            LEFT JOIN time_project p ON p.id = t.project_id
            LEFT JOIN time_activity a ON a.id = t.activity_id
            WHERE t.user_id = :idUser
                AND $where
            ORDER BY t.started_at DESC;";

        return DBAccess::selectQuery($query, $params);
    }

    /**
     * @param array<mixed, array<string, string>> $data
     * @return array<mixed, array<string, string>>
     */
    public function matchMonths(array $data): array
    {
        $matchMonths = [
            "January" => "Januar",
            "February" => "Februar",
            "March" => "März",
            "April" => "April",
            "May" => "Mai",
            "June" => "Juni",
            "July" => "Juli",
            "August" => "August",
            "September" => "September",
            "October" => "Oktober",
            "November" => "November",
            "December" => "Dezember",
        ];

        foreach ($data as &$row) {
            $month = $matchMonths[$row["month_started"]];
            $row["month_started"] = $month;
        }

        return $data;
    }

    /**
     * Fügt einen abgeschlossenen Eintrag nachträglich hinzu (ohne Timer)
     */
    public function addEntry(int $start, int $stop, string $task): int
    {
        $durationMs = $stop - $start;

        $start = date("Y-m-d H:i:s", intdiv($start, 1000));
        $stop = date("Y-m-d H:i:s", intdiv($stop, 1000));

        $query = "INSERT INTO user_timetracking (`user_id`, started_at, stopped_at, `status`, duration_ms, task) VALUES (:userId, :start, :stop, :status, :durationMs, :task);";

        $id = (int) DBAccess::insertQuery($query, [
            "userId" => $this->userId,
            "start" => $start,
            "stop" => $stop,
            "status" => self::STATUS_STOPPED,
            "durationMs" => $durationMs,
            "task" => $task,
        ]);

        DBAccess::insertQuery("INSERT INTO user_timetracking_segment (entry_id, started_at, stopped_at) VALUES (:id, :start, :stop);", [
            "id" => $id,
            "start" => $start,
            "stop" => $stop,
        ]);

        return $id;
    }

    /**
     * Laufender oder pausierter Eintrag des Nutzers, sonst null.
     * elapsedMs ist die bisher gearbeitete Zeit zum Zeitpunkt der Abfrage (ohne Pausen).
     *
     * @return ActiveTimer|null
     */
    public function getActive(): ?array
    {
        $rows = DBAccess::selectQuery("SELECT t.id, t.`status`, t.started_at,
                t.customer_id, t.order_id, t.project_id, t.activity_id, t.is_billable,
                " . self::CUSTOMER_NAME_SQL . " AS customer_name,
                o.Auftragsbezeichnung AS order_title
            FROM user_timetracking t
            LEFT JOIN kunde k ON k.Kundennummer = t.customer_id
            LEFT JOIN auftrag o ON o.Auftragsnummer = t.order_id
            WHERE t.user_id = :userId
                AND t.`status` IN ('running', 'paused')
            ORDER BY t.id DESC
            LIMIT 1;", [
            "userId" => $this->userId,
        ]);

        if (empty($rows)) {
            return null;
        }

        $row = $rows[0];
        $id = (int) $row["id"];

        return [
            "id" => $id,
            "status" => (string) $row["status"],
            "startedAt" => (int) strtotime($row["started_at"]) * 1000,
            "elapsedMs" => $this->getElapsedMs($id),
            "customerId" => self::nullableInt($row["customer_id"]),
            "customerName" => $row["customer_name"] ?? null,
            "orderId" => self::nullableInt($row["order_id"]),
            "orderTitle" => $row["order_title"] ?? null,
            "projectId" => self::nullableInt($row["project_id"]),
            "activityId" => self::nullableInt($row["activity_id"]),
            "billable" => (int) $row["is_billable"] === 1,
        ];
    }

    /**
     * Ordnet einen eigenen Eintrag (laufend oder beendet) Kunde, Auftrag, Projekt und Tätigkeit zu
     *
     * @param Assignment $assignment
     */
    public function assign(int $id, array $assignment): void
    {
        $this->requireStatus($id, [self::STATUS_RUNNING, self::STATUS_PAUSED, self::STATUS_STOPPED]);
        self::requireNotTransferred($id);
        $resolved = self::resolveAssignment($assignment);

        DBAccess::updateQuery("UPDATE user_timetracking
            SET customer_id = :customerId,
                order_id = :orderId,
                project_id = :projectId,
                activity_id = :activityId,
                is_billable = :billable
            WHERE id = :id AND user_id = :userId;", [
            "customerId" => $resolved["customerId"],
            "orderId" => $resolved["orderId"],
            "projectId" => $resolved["projectId"],
            "activityId" => $resolved["activityId"],
            "billable" => $resolved["billable"] ? 1 : 0,
            "id" => $id,
            "userId" => $this->userId,
        ]);
    }

    /**
     * Prüft die Zuordnung und ergänzt, was sich ableiten lässt:
     * - ein Auftrag legt den Kunden fest, ein Projekt mit Kunde ebenso; widersprechen sie sich, ist das ein Fehler
     * - "abrechenbar" kommt, wenn nicht angegeben, von der Tätigkeit, sonst: abrechenbar, wenn ein Kunde dran hängt
     *
     * @param Assignment $input
     * @return array{customerId: ?int, orderId: ?int, projectId: ?int, activityId: ?int, billable: bool}
     */
    public static function resolveAssignment(array $input): array
    {
        $customerId = $input["customerId"];
        $orderId = $input["orderId"];
        $projectId = $input["projectId"];
        $activityId = $input["activityId"];
        $billable = $input["billable"];

        if ($orderId !== null) {
            $order = DBAccess::selectQuery("SELECT Kundennummer FROM auftrag WHERE Auftragsnummer = :id;", ["id" => $orderId]);
            if (empty($order)) {
                throw new \InvalidArgumentException("Den Auftrag $orderId gibt es nicht.");
            }

            $orderCustomer = (int) $order[0]["Kundennummer"];
            if ($customerId !== null && $customerId !== $orderCustomer) {
                throw new \InvalidArgumentException("Der Auftrag gehört zu einem anderen Kunden.");
            }
            $customerId = $orderCustomer;
        }

        if ($projectId !== null) {
            $project = DBAccess::selectQuery("SELECT customer_id FROM time_project WHERE id = :id;", ["id" => $projectId]);
            if (empty($project)) {
                throw new \InvalidArgumentException("Das Projekt gibt es nicht.");
            }

            $projectCustomer = self::nullableInt($project[0]["customer_id"]);
            if ($projectCustomer !== null) {
                if ($customerId !== null && $customerId !== $projectCustomer) {
                    throw new \InvalidArgumentException("Das Projekt gehört zu einem anderen Kunden.");
                }
                $customerId = $projectCustomer;
            }
        }

        if ($customerId !== null && $orderId === null) {
            $customer = DBAccess::selectQuery("SELECT Kundennummer FROM kunde WHERE Kundennummer = :id;", ["id" => $customerId]);
            if (empty($customer)) {
                throw new \InvalidArgumentException("Den Kunden gibt es nicht.");
            }
        }

        $activityBillable = null;
        if ($activityId !== null) {
            $activity = DBAccess::selectQuery("SELECT is_billable FROM time_activity WHERE id = :id;", ["id" => $activityId]);
            if (empty($activity)) {
                throw new \InvalidArgumentException("Die Tätigkeit gibt es nicht.");
            }
            $activityBillable = (int) $activity[0]["is_billable"] === 1;
        }

        return [
            "customerId" => $customerId,
            "orderId" => $orderId,
            "projectId" => $projectId,
            "activityId" => $activityId,
            "billable" => $billable ?? $activityBillable ?? ($customerId !== null),
        ];
    }

    /**
     * Übernommene Einträge sind gesperrt, bis der Zeitposten im Auftrag gelöscht wird
     */
    public static function requireNotTransferred(int $id): void
    {
        $rows = DBAccess::selectQuery("SELECT t.posten_id, p.Auftragsnummer
            FROM user_timetracking t
            LEFT JOIN posten p ON p.Postennummer = t.posten_id
            WHERE t.id = :id AND t.posten_id IS NOT NULL;", ["id" => $id]);

        if (!empty($rows)) {
            throw new \DomainException("Dieser Eintrag ist schon als Zeitposten in Auftrag {$rows[0]["Auftragsnummer"]} übernommen. Lösch zuerst den Posten dort, dann lässt er sich wieder ändern.");
        }
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null || $value === "" ? null : (int) $value;
    }

    /**
     * Startet einen neuen Timer. $startMs erlaubt eine frühere Startzeit
     * (Übernahme eines alten, im Browser gespeicherten Timers), nie aber eine in der Zukunft.
     *
     * @param Assignment|null $assignment
     * @return ActiveTimer
     */
    public function start(?int $startMs = null, ?array $assignment = null): array
    {
        // erst prüfen, dann anlegen: eine ungültige Zuordnung soll keinen halben Eintrag hinterlassen
        $resolved = $assignment !== null ? self::resolveAssignment($assignment) : null;

        if ($this->getActive() !== null) {
            throw new \DomainException("Es läuft bereits eine Zeiterfassung.");
        }

        $now = time();
        $start = $startMs !== null ? min(intdiv($startMs, 1000), $now) : $now;
        $startedAt = date("Y-m-d H:i:s", $start);

        $id = (int) DBAccess::insertQuery("INSERT INTO user_timetracking (`user_id`, customer_id, order_id, project_id, activity_id, is_billable, started_at, stopped_at, `status`, duration_ms, task)
            VALUES (:userId, :customerId, :orderId, :projectId, :activityId, :billable, :start, NULL, :status, 0, '');", [
            "userId" => $this->userId,
            "customerId" => $resolved["customerId"] ?? null,
            "orderId" => $resolved["orderId"] ?? null,
            "projectId" => $resolved["projectId"] ?? null,
            "activityId" => $resolved["activityId"] ?? null,
            "billable" => ($resolved["billable"] ?? false) ? 1 : 0,
            "start" => $startedAt,
            "status" => self::STATUS_RUNNING,
        ]);

        DBAccess::insertQuery("INSERT INTO user_timetracking_segment (entry_id, started_at, stopped_at) VALUES (:id, :start, NULL);", [
            "id" => $id,
            "start" => $startedAt,
        ]);

        return $this->requireActive();
    }

    /**
     * @return ActiveTimer
     */
    public function pause(int $id): array
    {
        $this->requireStatus($id, [self::STATUS_RUNNING]);
        $this->closeOpenSegment($id);
        $this->setStatus($id, self::STATUS_PAUSED);

        return $this->requireActive();
    }

    /**
     * @return ActiveTimer
     */
    public function resume(int $id): array
    {
        $this->requireStatus($id, [self::STATUS_PAUSED]);

        DBAccess::insertQuery("INSERT INTO user_timetracking_segment (entry_id, started_at, stopped_at) VALUES (:id, :start, NULL);", [
            "id" => $id,
            "start" => date("Y-m-d H:i:s"),
        ]);
        $this->setStatus($id, self::STATUS_RUNNING);

        return $this->requireActive();
    }

    /**
     * Beendet den Timer. Ende ist das Ende des letzten Abschnitts,
     * eine Pause vor dem Stoppen zählt also nicht mit.
     */
    public function stop(int $id, string $task): void
    {
        $this->requireStatus($id, [self::STATUS_RUNNING, self::STATUS_PAUSED]);
        $this->closeOpenSegment($id);

        DBAccess::updateQuery("UPDATE user_timetracking
            SET stopped_at = (SELECT MAX(s.stopped_at) FROM user_timetracking_segment s WHERE s.entry_id = :idSegments),
                `status` = :status,
                duration_ms = :durationMs,
                task = :task
            WHERE id = :id;", [
            "idSegments" => $id,
            "status" => self::STATUS_STOPPED,
            "durationMs" => $this->getElapsedMs($id),
            "task" => mb_substr($task, 0, 128),
            "id" => $id,
        ]);
    }

    /**
     * Verwirft einen laufenden oder pausierten Timer samt Abschnitten
     */
    public function cancel(int $id): void
    {
        $this->requireStatus($id, [self::STATUS_RUNNING, self::STATUS_PAUSED]);
        DBAccess::deleteQuery("DELETE FROM user_timetracking WHERE id = :id;", [
            "id" => $id,
        ]);
    }

    /**
     * Ein Eintrag in derselben Form wie in getTimeTables()
     *
     * @return array<string, string>|null
     */
    public function getFormattedEntry(int $id): ?array
    {
        $data = $this->selectEntries("t.id = :id", ["id" => $id]);

        return $data[0] ?? null;
    }

    /**
     * Summe aller Abschnitte; ein offener Abschnitt zählt bis jetzt.
     * Gerechnet wird in PHP, damit die Zeitzone dieselbe ist wie beim Schreiben (Europe/Berlin).
     */
    private function getElapsedMs(int $id): int
    {
        $segments = DBAccess::selectQuery("SELECT started_at, stopped_at FROM user_timetracking_segment WHERE entry_id = :id;", [
            "id" => $id,
        ]);

        $now = time();
        $seconds = 0;
        foreach ($segments as $segment) {
            $start = (int) strtotime($segment["started_at"]);
            $stop = empty($segment["stopped_at"]) ? $now : (int) strtotime($segment["stopped_at"]);
            $seconds += max(0, $stop - $start);
        }

        return $seconds * 1000;
    }

    /**
     * Stand direkt nach start/pause/resume; dort muss es einen aktiven Timer geben
     *
     * @return ActiveTimer
     */
    private function requireActive(): array
    {
        $active = $this->getActive();
        if ($active === null) {
            throw new \LogicException("Kein aktiver Timer nach Timer-Aktion.");
        }

        return $active;
    }

    private function closeOpenSegment(int $id): void
    {
        DBAccess::updateQuery("UPDATE user_timetracking_segment SET stopped_at = :now WHERE entry_id = :id AND stopped_at IS NULL;", [
            "now" => date("Y-m-d H:i:s"),
            "id" => $id,
        ]);
    }

    private function setStatus(int $id, string $status): void
    {
        DBAccess::updateQuery("UPDATE user_timetracking SET `status` = :status WHERE id = :id;", [
            "status" => $status,
            "id" => $id,
        ]);
    }

    /**
     * Prüft, dass der Eintrag dem Nutzer gehört und in einem der erlaubten Status ist
     *
     * @param array<int, string> $allowed
     */
    private function requireStatus(int $id, array $allowed): void
    {
        $rows = DBAccess::selectQuery("SELECT `status` FROM user_timetracking WHERE id = :id AND user_id = :userId;", [
            "id" => $id,
            "userId" => $this->userId,
        ]);

        if (empty($rows)) {
            throw new \OutOfBoundsException("Zeiterfassung nicht gefunden.");
        }

        if (!in_array($rows[0]["status"], $allowed, true)) {
            throw new \DomainException(match ($rows[0]["status"]) {
                self::STATUS_PAUSED => "Die Zeiterfassung ist pausiert.",
                self::STATUS_RUNNING => "Die Zeiterfassung läuft bereits.",
                default => "Die Zeiterfassung ist bereits beendet.",
            });
        }
    }
}
