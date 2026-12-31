<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;

/**
 * Übernahme erfasster Zeiten als Zeitposten in einen Auftrag.
 * Je Tätigkeit (= je Stundensatz) entsteht ein Posten; die Minuten werden minutengenau summiert,
 * die Arbeitsabschnitte landen als Zeilen in `zeiterfassung` („Mehr“ am Posten).
 * Übernommene Einträge bekommen posten_id und sind damit gesperrt (siehe TimeTracking::requireNotTransferred).
 *
 * @phpstan-type OpenEntry array{
 *     id: int,
 *     date: string,
 *     userName: string,
 *     activityId: ?int,
 *     activityName: ?string,
 *     hourlyRate: ?float,
 *     durationMs: int,
 *     task: string
 * }
 * @phpstan-type TransferGroup array{activityId: ?int, wage: float, description: string}
 */
class TimeTrackingTransfer
{
    /**
     * Beendete, abrechenbare und noch nicht übernommene Einträge eines Auftrags (aller Mitarbeiter)
     *
     * @return array<int, OpenEntry>
     */
    public static function getOpenEntries(int $orderId): array
    {
        $rows = DBAccess::selectQuery("SELECT t.id,
                DATE_FORMAT(t.started_at, '%d.%m.%Y') AS `date`,
                TRIM(CONCAT(u.prename, ' ', u.lastname)) AS user_name,
                t.activity_id, a.name AS activity_name, a.hourly_rate,
                t.duration_ms, t.task
            FROM user_timetracking t
            LEFT JOIN `user` u ON u.id = t.user_id
            LEFT JOIN time_activity a ON a.id = t.activity_id
            WHERE t.order_id = :orderId
                AND t.`status` = 'stopped'
                AND t.is_billable = 1
                AND t.posten_id IS NULL
            ORDER BY t.started_at;", ["orderId" => $orderId]);

        return array_map(fn (array $row) => [
            "id" => (int) $row["id"],
            "date" => (string) $row["date"],
            "userName" => (string) ($row["user_name"] ?? ""),
            "activityId" => is_numeric($row["activity_id"]) ? (int) $row["activity_id"] : null,
            "activityName" => $row["activity_name"] ?? null,
            "hourlyRate" => is_numeric($row["hourly_rate"]) ? (float) $row["hourly_rate"] : null,
            "durationMs" => (int) $row["duration_ms"],
            "task" => (string) $row["task"],
        ], $rows);
    }

    public static function getDefaultWage(): float
    {
        return (float) Settings::get("invoice.defaultWage");
    }

    /**
     * Übernimmt die Einträge; $groups liefert je Tätigkeit Stundensatz und Beschreibung (vom Nutzer geprüft).
     * Alles oder nichts: läuft etwas schief (z. B. hat jemand die Einträge gleichzeitig übernommen), wird zurückgerollt.
     *
     * @param array<int, int> $entryIds
     * @param array<int, TransferGroup> $groups
     * @return array<int, int> IDs der neuen Posten
     */
    public static function transfer(int $orderId, array $entryIds, array $groups, bool $addToInvoice): array
    {
        /* ausgestellte Rechnung: nur noch interne Posten; DomainException wird zu 409, bevor etwas geschrieben wird */
        InvoicedItemsLock::ensureCanAdd($orderId, $addToInvoice);

        $entryIds = array_values(array_unique(array_filter($entryIds, fn (int $id) => $id > 0)));
        if (empty($entryIds)) {
            throw new \InvalidArgumentException("Bitte mindestens einen Eintrag auswählen.");
        }

        $open = [];
        foreach (self::getOpenEntries($orderId) as $entry) {
            $open[$entry["id"]] = $entry;
        }
        $missing = array_diff($entryIds, array_keys($open));
        if (!empty($missing)) {
            throw new \DomainException("Einige Einträge sind nicht mehr offen (schon übernommen oder geändert). Bitte die Liste neu laden.");
        }

        // nach Tätigkeit gruppieren; Schlüssel 0 = ohne Tätigkeit
        $byActivity = [];
        foreach ($entryIds as $id) {
            $byActivity[$open[$id]["activityId"] ?? 0][] = $open[$id];
        }

        $settings = [];
        foreach ($groups as $group) {
            $settings[$group["activityId"] ?? 0] = $group;
        }

        $plan = [];
        foreach ($byActivity as $activityKey => $entries) {
            $setting = $settings[$activityKey] ?? null;
            if ($setting === null) {
                throw new \InvalidArgumentException("Für eine Tätigkeit fehlen Stundensatz und Beschreibung.");
            }
            if ($setting["wage"] < 0) {
                throw new \InvalidArgumentException("Der Stundensatz darf nicht negativ sein.");
            }

            $minutes = (int) round(array_sum(array_column($entries, "durationMs")) / 60000);
            if ($minutes < 1) {
                throw new \InvalidArgumentException("Zusammen weniger als eine Minute, das lässt sich nicht als Posten übernehmen.");
            }

            $description = trim($setting["description"]);
            if ($description === "") {
                $description = $entries[0]["activityName"] ?? "Arbeitszeit";
            }

            $plan[] = [
                "entryIds" => array_column($entries, "id"),
                "minutes" => $minutes,
                "wage" => $setting["wage"],
                "description" => $description,
            ];
        }

        $connection = DBAccess::getConnection();
        $connection->beginTransaction();
        try {
            $itemIds = [];
            foreach ($plan as $item) {
                [$itemId, $timeId] = Posten::insertPosten("zeit", [
                    "Auftragsnummer" => $orderId,
                    "ZeitInMinuten" => $item["minutes"],
                    "Stundenlohn" => $item["wage"],
                    "Beschreibung" => $item["description"],
                    "ohneBerechnung" => 0,
                    "discount" => 0,
                    "addToInvoice" => $addToInvoice ? 1 : 0,
                ]);

                self::copySegments($item["entryIds"], $timeId);
                self::markTransferred($item["entryIds"], $itemId);
                $itemIds[] = $itemId;
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }

        return $itemIds;
    }

    /**
     * Arbeitsabschnitte als Zeiträume am Zeitposten (Minuten seit Mitternacht + Datum);
     * ein Abschnitt über Mitternacht wird am Tageswechsel geteilt
     *
     * @param array<int, int> $entryIds
     */
    private static function copySegments(array $entryIds, int $timeId): void
    {
        $placeholders = implode(",", array_fill(0, count($entryIds), "?"));
        $segments = DBAccess::selectQuery("SELECT started_at, stopped_at
            FROM user_timetracking_segment
            WHERE entry_id IN ($placeholders) AND stopped_at IS NOT NULL
            ORDER BY started_at;", $entryIds);

        $rows = [];
        foreach ($segments as $segment) {
            $start = new \DateTimeImmutable($segment["started_at"]);
            $stop = new \DateTimeImmutable($segment["stopped_at"]);

            while ($start < $stop) {
                $endOfDay = $start->setTime(0, 0)->modify("+1 day");
                $partEnd = $stop < $endOfDay ? $stop : $endOfDay;
                $fromMinutes = (int) $start->format("G") * 60 + (int) $start->format("i");
                // Ende um Mitternacht als 24:00
                $toMinutes = $partEnd == $endOfDay ? 24 * 60 : (int) $partEnd->format("G") * 60 + (int) $partEnd->format("i");

                if ($toMinutes > $fromMinutes) {
                    $rows[] = [$timeId, $fromMinutes, $toMinutes, $start->format("Y-m-d")];
                }
                $start = $partEnd;
            }
        }

        if (!empty($rows)) {
            DBAccess::insertMultiple("INSERT INTO zeiterfassung (id_zeit, from_time, to_time, `date`) VALUES ", $rows);
        }
    }

    /**
     * @param array<int, int> $entryIds
     */
    private static function markTransferred(array $entryIds, int $itemId): void
    {
        $placeholders = implode(",", array_fill(0, count($entryIds), "?"));
        DBAccess::updateQuery("UPDATE user_timetracking SET posten_id = ? WHERE posten_id IS NULL AND id IN ($placeholders);", array_merge([$itemId], $entryIds));

        // gleichzeitig von jemand anderem übernommen: dann wurden nicht alle Zeilen geändert
        if (DBAccess::getAffectedRows() !== count($entryIds)) {
            throw new \DomainException("Die Einträge wurden gerade schon übernommen. Bitte die Liste neu laden.");
        }
    }
}
