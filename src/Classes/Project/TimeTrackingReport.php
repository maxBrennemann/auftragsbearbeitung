<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;

/**
 * Auswertung der Zeiterfassung: gefilterte Einträge, Summen, Arbeitszeit gegen Maximum
 * und noch nicht abgerechnete Stunden. Alle sehen alle Einträge (kleines Team);
 * bearbeiten/löschen lassen sich weiterhin nur eigene.
 *
 * Gerechnet wird in PHP: Kunden- und Projektnamen liegen in Tabellen mit verschiedenen
 * Zeichensätzen, gemischte Gruppierungen darüber sind in SQL fehleranfällig, und die Mengen sind klein.
 * Der Wert offener Stunden ergibt sich aus dem Satz der Tätigkeit, sonst invoice.defaultWage.
 *
 * @phpstan-type Filters array{
 *     from: ?string,
 *     to: ?string,
 *     userId: ?int,
 *     customerId: ?int,
 *     projectId: ?int,
 *     activityId: ?int,
 *     status: string
 * }
 * @phpstan-type Sums array{totalMs: int, billableMs: int, openMs: int, openValue: float}
 * @phpstan-type Group array{key: string, label: string, orderId: ?int, totalMs: int, billableMs: int, openMs: int, openValue: float}
 */
class TimeTrackingReport
{
    public const STATUSES = ["all", "billable", "open", "transferred", "nonbillable"];
    public const GROUPINGS = ["customer", "order", "activity", "user"];

    /** Mo–Fr; das Maximum im Mitarbeiterprofil ist ein Wochenwert */
    private const WORKDAYS_PER_WEEK = 5;

    /**
     * @param Filters $filters
     * @return array{
     *     entries: array<int, array<string, mixed>>,
     *     totals: Sums,
     *     groups: array<int, Group>,
     *     workload: array<int, array{userId: int, name: string, workedMs: int, maxHours: ?float}>|null
     * }
     */
    public static function getReport(array $filters, string $groupBy, int $currentUserId): array
    {
        $rows = self::loadRows($filters);
        $defaultWage = TimeTrackingTransfer::getDefaultWage();

        $entries = [];
        $totals = self::emptySums();
        /** @var array<string, array{key: string, label: string, orderId: ?int}> $groupInfo */
        $groupInfo = [];
        /** @var array<string, Sums> $groupSums */
        $groupSums = [];

        foreach ($rows as $row) {
            $sums = self::sumsOf($row, $defaultWage);
            $totals = self::add($totals, $sums);

            [$key, $label, $orderId] = self::groupOf($row, $groupBy);
            $groupInfo[$key] ??= ["key" => $key, "label" => $label, "orderId" => $orderId];
            $groupSums[$key] = self::add($groupSums[$key] ?? self::emptySums(), $sums);

            $entries[] = self::formatEntry($row, $currentUserId);
        }

        $groups = [];
        foreach ($groupInfo as $key => $info) {
            $sums = $groupSums[$key];
            $sums["openValue"] = round($sums["openValue"], 2);
            $groups[] = $info + $sums;
        }
        usort($groups, fn (array $a, array $b) => $b["totalMs"] <=> $a["totalMs"]);
        $totals["openValue"] = round($totals["openValue"], 2);

        return [
            "entries" => $entries,
            "totals" => $totals,
            "groups" => $groups,
            "workload" => self::getWorkload($filters),
        ];
    }

    /**
     * Abrechenbare, noch nicht übernommene Stunden über alle Zeiträume, je Auftrag.
     * Einträge ohne Auftrag (nur Kunde oder Projekt) kommen getrennt, sie lassen sich nicht übernehmen.
     *
     * @return array{
     *     orders: array<int, array{orderId: int, title: string, customerName: ?string, openMs: int, openValue: float, entries: int}>,
     *     withoutOrder: array<int, array{label: string, openMs: int, openValue: float, entries: int}>,
     *     totals: array{openMs: int, openValue: float, orders: int}
     * }
     */
    public static function getOpen(): array
    {
        $rows = self::loadRows([
            "from" => null,
            "to" => null,
            "userId" => null,
            "customerId" => null,
            "projectId" => null,
            "activityId" => null,
            "status" => "open",
        ]);
        $defaultWage = TimeTrackingTransfer::getDefaultWage();

        $orders = [];
        $withoutOrder = [];
        foreach ($rows as $row) {
            $sums = self::sumsOf($row, $defaultWage);

            if ($row["order_id"] !== null) {
                $id = (int) $row["order_id"];
                $orders[$id] ??= [
                    "orderId" => $id,
                    "title" => (string) ($row["order_title"] ?? ""),
                    "customerName" => $row["customer_name"] ?? null,
                    "openMs" => 0,
                    "openValue" => 0.0,
                    "entries" => 0,
                ];
                $orders[$id]["openMs"] += $sums["openMs"];
                $orders[$id]["openValue"] += $sums["openValue"];
                $orders[$id]["entries"]++;
                continue;
            }

            $label = $row["customer_name"] ?? ($row["project_name"] !== null ? $row["project_name"] . " (intern)" : "Ohne Zuordnung");
            $withoutOrder[$label] ??= ["label" => $label, "openMs" => 0, "openValue" => 0.0, "entries" => 0];
            $withoutOrder[$label]["openMs"] += $sums["openMs"];
            $withoutOrder[$label]["openValue"] += $sums["openValue"];
            $withoutOrder[$label]["entries"]++;
        }

        $orders = array_values($orders);
        usort($orders, fn (array $a, array $b) => $b["openMs"] <=> $a["openMs"]);
        $withoutOrder = array_values($withoutOrder);

        $openMs = array_sum(array_column($orders, "openMs")) + array_sum(array_column($withoutOrder, "openMs"));
        $openValue = array_sum(array_column($orders, "openValue")) + array_sum(array_column($withoutOrder, "openValue"));

        return [
            "orders" => array_map(fn (array $o) => ["openValue" => round($o["openValue"], 2)] + $o, $orders),
            "withoutOrder" => array_map(fn (array $o) => ["openValue" => round($o["openValue"], 2)] + $o, $withoutOrder),
            "totals" => [
                "openMs" => (int) $openMs,
                "openValue" => round((float) $openValue, 2),
                "orders" => count($orders),
            ],
        ];
    }

    /**
     * Gearbeitete Zeit je Mitarbeiter im Zeitraum gegen das anteilige Wochenmaximum
     * (Werktage Mo–Fr vom Beginn bis zum Ende, höchstens bis heute; Feiertage nicht berücksichtigt).
     * Ohne Zeitraum gibt es keinen Vergleich (null).
     *
     * @param Filters $filters
     * @return array<int, array{userId: int, name: string, workedMs: int, maxHours: ?float}>|null
     */
    public static function getWorkload(array $filters): ?array
    {
        if ($filters["from"] === null || $filters["to"] === null) {
            return null;
        }

        $end = min($filters["to"], date("Y-m-d"));
        $workdays = self::countWorkdays($filters["from"], $end);

        $params = ["from" => $filters["from"], "to" => $filters["to"]];
        $userCondition = "";
        if ($filters["userId"] !== null) {
            $userCondition = "AND u.id = :userId";
            $params["userId"] = $filters["userId"];
        }

        // alle Mitarbeiter mit Maximum oder mit erfasster Zeit im Zeitraum
        $rows = DBAccess::selectQuery("SELECT u.id, TRIM(CONCAT(u.prename, ' ', u.lastname)) AS name, u.max_working_hours,
                COALESCE(SUM(t.duration_ms), 0) AS worked_ms
            FROM `user` u
            LEFT JOIN user_timetracking t ON t.user_id = u.id
                AND t.`status` = 'stopped'
                AND DATE(t.started_at) BETWEEN :from AND :to
            WHERE 1 = 1 $userCondition
            GROUP BY u.id, u.prename, u.lastname, u.max_working_hours
            HAVING worked_ms > 0 OR u.max_working_hours > 0
            ORDER BY name;", $params);

        return array_map(fn (array $row) => [
            "userId" => (int) $row["id"],
            "name" => (string) $row["name"],
            "workedMs" => (int) $row["worked_ms"],
            "maxHours" => (int) $row["max_working_hours"] > 0
                ? round((int) $row["max_working_hours"] / self::WORKDAYS_PER_WEEK * $workdays, 2)
                : null,
        ], $rows);
    }

    /**
     * Mitarbeiter, Tätigkeiten und Projekte (auch archivierte) für die Filter
     *
     * @return array{users: array<int, array{id: int, name: string}>, activities: array<int, mixed>, projects: array<int, mixed>}
     */
    public static function getFilterOptions(): array
    {
        $users = DBAccess::selectQuery("SELECT id, TRIM(CONCAT(prename, ' ', lastname)) AS name FROM `user` ORDER BY prename, lastname;");

        return [
            "users" => array_map(fn (array $u) => ["id" => (int) $u["id"], "name" => (string) $u["name"]], $users),
            "activities" => TimeTrackingCatalog::getActivities(true),
            "projects" => TimeTrackingCatalog::getProjects(true),
        ];
    }

    public static function countWorkdays(string $from, string $to): int
    {
        $start = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        $days = 0;
        for ($day = $start; $day <= $end; $day = $day->modify("+1 day")) {
            if ((int) $day->format("N") <= self::WORKDAYS_PER_WEEK) {
                $days++;
            }
        }

        return $days;
    }

    /**
     * @param Filters $filters
     * @return array<int, array<string, mixed>>
     */
    private static function loadRows(array $filters): array
    {
        $conditions = ["t.`status` = 'stopped'"];
        $params = [];

        if ($filters["from"] !== null) {
            $conditions[] = "DATE(t.started_at) >= :from";
            $params["from"] = $filters["from"];
        }
        if ($filters["to"] !== null) {
            $conditions[] = "DATE(t.started_at) <= :to";
            $params["to"] = $filters["to"];
        }
        foreach (["userId" => "t.user_id", "customerId" => "t.customer_id", "projectId" => "t.project_id", "activityId" => "t.activity_id"] as $key => $column) {
            if ($filters[$key] !== null) {
                $conditions[] = "$column = :$key";
                $params[$key] = $filters[$key];
            }
        }
        $conditions[] = match ($filters["status"]) {
            "billable" => "t.is_billable = 1",
            "open" => "t.is_billable = 1 AND t.posten_id IS NULL",
            "transferred" => "t.posten_id IS NOT NULL",
            "nonbillable" => "t.is_billable = 0",
            default => "1 = 1",
        };

        $where = implode(" AND ", $conditions);

        return DBAccess::selectQuery("SELECT t.id, t.user_id, t.started_at, t.stopped_at, t.duration_ms, t.task, t.edit_log,
                t.customer_id, t.order_id, t.project_id, t.activity_id, t.is_billable, t.posten_id,
                TRIM(CONCAT(u.prename, ' ', u.lastname)) AS user_name,
                " . TimeTracking::CUSTOMER_NAME_SQL . " AS customer_name,
                o.Auftragsbezeichnung AS order_title,
                p.name AS project_name,
                a.name AS activity_name,
                a.hourly_rate
            FROM user_timetracking t
            LEFT JOIN `user` u ON u.id = t.user_id
            LEFT JOIN kunde k ON k.Kundennummer = t.customer_id
            LEFT JOIN auftrag o ON o.Auftragsnummer = t.order_id
            LEFT JOIN time_project p ON p.id = t.project_id
            LEFT JOIN time_activity a ON a.id = t.activity_id
            WHERE $where
            ORDER BY t.started_at DESC;", $params);
    }

    /**
     * @param array<string, mixed> $row
     * @return Sums
     */
    private static function sumsOf(array $row, float $defaultWage): array
    {
        $ms = (int) $row["duration_ms"];
        $billable = (int) $row["is_billable"] === 1;
        $open = $billable && $row["posten_id"] === null;
        $rate = is_numeric($row["hourly_rate"]) ? (float) $row["hourly_rate"] : $defaultWage;

        return [
            "totalMs" => $ms,
            "billableMs" => $billable ? $ms : 0,
            "openMs" => $open ? $ms : 0,
            "openValue" => $open ? $ms / 3_600_000 * $rate : 0.0,
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return array{0: string, 1: string, 2: ?int}
     */
    private static function groupOf(array $row, string $groupBy): array
    {
        return match ($groupBy) {
            "order" => $row["order_id"] !== null
                ? ["o" . $row["order_id"], "Auftrag {$row["order_id"]} · " . ($row["order_title"] ?? ""), (int) $row["order_id"]]
                : ["-", "Ohne Auftrag", null],
            "activity" => $row["activity_id"] !== null
                ? ["a" . $row["activity_id"], (string) $row["activity_name"], null]
                : ["-", "Ohne Tätigkeit", null],
            "user" => ["u" . $row["user_id"], (string) ($row["user_name"] ?? "Mitarbeiter {$row["user_id"]}"), null],
            // Kunde; ohne Kunde das Projekt (intern), sonst ohne Zuordnung
            default => $row["customer_id"] !== null
                ? ["c" . $row["customer_id"], (string) ($row["customer_name"] ?? "Kunde {$row["customer_id"]}"), null]
                : ($row["project_id"] !== null
                    ? ["p" . $row["project_id"], $row["project_name"] . " (intern)", null]
                    : ["-", "Ohne Zuordnung", null]),
        };
    }

    /**
     * Tabellenzeile wie auf der Zeiterfassungsseite, mit Mitarbeiter
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function formatEntry(array $row, int $currentUserId): array
    {
        $start = strtotime((string) $row["started_at"]);
        $stop = $row["stopped_at"] !== null ? strtotime((string) $row["stopped_at"]) : false;
        $seconds = intdiv((int) $row["duration_ms"], 1000);

        $assignment = array_filter([
            $row["order_id"] !== null ? "Auftrag {$row["order_id"]}" : null,
            $row["project_name"],
            $row["customer_name"],
        ]);

        return [
            "id" => (int) $row["id"],
            "date" => $start ? date("d.m.Y", $start) : "",
            "start" => $start ? date("H:i", $start) : "",
            "stop" => $stop ? date("H:i", $stop) : "",
            "time" => sprintf("%d:%02d", intdiv($seconds, 3600), intdiv($seconds % 3600, 60)),
            "user" => (string) ($row["user_name"] ?? ""),
            "assignment" => implode(" · ", $assignment),
            "activity" => (string) ($row["activity_name"] ?? ""),
            "billable" => $row["posten_id"] !== null ? "übernommen" : ((int) $row["is_billable"] === 1 ? "ja" : "nein"),
            "task" => (string) $row["task"],
            "edit" => (string) ($row["edit_log"] ?? ""),
            "own" => (int) $row["user_id"] === $currentUserId,
        ];
    }

    /**
     * @return Sums
     */
    private static function emptySums(): array
    {
        return ["totalMs" => 0, "billableMs" => 0, "openMs" => 0, "openValue" => 0.0];
    }

    /**
     * @param Sums $target
     * @param Sums $sums
     * @return Sums
     */
    private static function add(array $target, array $sums): array
    {
        $target["totalMs"] += $sums["totalMs"];
        $target["billableMs"] += $sums["billableMs"];
        $target["openMs"] += $sums["openMs"];
        $target["openValue"] += $sums["openValue"];

        return $target;
    }
}
