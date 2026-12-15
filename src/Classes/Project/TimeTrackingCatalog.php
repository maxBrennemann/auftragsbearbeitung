<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;

/**
 * Auswahllisten der Zeiterfassung: Tätigkeiten und Projekte (in den Einstellungen gepflegt)
 * sowie offene Aufträge. Gelöscht wird nicht, nur archiviert, damit alte Einträge ihre Zuordnung behalten.
 *
 * @phpstan-type Activity array{id: int, name: string, hourlyRate: ?float, billable: bool, archived: bool}
 * @phpstan-type Project array{id: int, name: string, customerId: ?int, customerName: ?string, archived: bool}
 * @phpstan-type OpenOrder array{id: int, title: string, customerId: int, customerName: ?string}
 */
class TimeTrackingCatalog
{
    /**
     * @return array<int, Activity>
     */
    public static function getActivities(bool $includeArchived = false): array
    {
        $where = $includeArchived ? "" : "WHERE is_archived = 0";
        $rows = DBAccess::selectQuery("SELECT id, name, hourly_rate, is_billable, is_archived FROM time_activity $where ORDER BY is_archived, name;");

        return array_map(fn (array $row) => [
            "id" => (int) $row["id"],
            "name" => (string) $row["name"],
            "hourlyRate" => is_numeric($row["hourly_rate"]) ? (float) $row["hourly_rate"] : null,
            "billable" => (int) $row["is_billable"] === 1,
            "archived" => (int) $row["is_archived"] === 1,
        ], $rows);
    }

    /**
     * Legt eine Tätigkeit an ($id null) oder ändert sie
     *
     * @return Activity
     */
    public static function saveActivity(?int $id, string $name, ?float $hourlyRate, bool $billable, bool $archived): array
    {
        $name = self::requireName($name, 64);
        if ($hourlyRate !== null && $hourlyRate < 0) {
            throw new \InvalidArgumentException("Der Stundensatz darf nicht negativ sein.");
        }

        $params = [
            "name" => $name,
            "rate" => $hourlyRate,
            "billable" => $billable ? 1 : 0,
            "archived" => $archived ? 1 : 0,
        ];

        if ($id === null) {
            $id = DBAccess::insertQuery("INSERT INTO time_activity (name, hourly_rate, is_billable, is_archived) VALUES (:name, :rate, :billable, :archived);", $params);
        } else {
            self::requireExists("time_activity", $id, "Die Tätigkeit gibt es nicht.");
            DBAccess::updateQuery("UPDATE time_activity SET name = :name, hourly_rate = :rate, is_billable = :billable, is_archived = :archived WHERE id = :id;", $params + ["id" => $id]);
        }

        foreach (self::getActivities(true) as $activity) {
            if ($activity["id"] === $id) {
                return $activity;
            }
        }

        throw new \LogicException("Tätigkeit nach dem Speichern nicht gefunden.");
    }

    /**
     * @return array<int, Project>
     */
    public static function getProjects(bool $includeArchived = false, ?int $customerId = null): array
    {
        $conditions = [];
        $params = [];
        if (!$includeArchived) {
            $conditions[] = "p.is_archived = 0";
        }
        if ($customerId !== null) {
            // interne Projekte (ohne Kunde) passen immer
            $conditions[] = "(p.customer_id IS NULL OR p.customer_id = :customerId)";
            $params["customerId"] = $customerId;
        }
        $where = empty($conditions) ? "" : "WHERE " . implode(" AND ", $conditions);

        $rows = DBAccess::selectQuery("SELECT p.id, p.name, p.customer_id, p.is_archived,
                " . TimeTracking::CUSTOMER_NAME_SQL . " AS customer_name
            FROM time_project p
            LEFT JOIN kunde k ON k.Kundennummer = p.customer_id
            $where
            ORDER BY p.is_archived, p.name;", $params);

        return array_map(fn (array $row) => [
            "id" => (int) $row["id"],
            "name" => (string) $row["name"],
            "customerId" => is_numeric($row["customer_id"]) ? (int) $row["customer_id"] : null,
            "customerName" => $row["customer_name"] ?? null,
            "archived" => (int) $row["is_archived"] === 1,
        ], $rows);
    }

    /**
     * Legt ein Projekt an ($id null) oder ändert es; ohne Kunde ist es ein internes Projekt
     *
     * @return Project
     */
    public static function saveProject(?int $id, string $name, ?int $customerId, bool $archived): array
    {
        $name = self::requireName($name, 128);
        if ($customerId !== null) {
            $customer = DBAccess::selectQuery("SELECT Kundennummer FROM kunde WHERE Kundennummer = :id;", ["id" => $customerId]);
            if (empty($customer)) {
                throw new \InvalidArgumentException("Den Kunden gibt es nicht.");
            }
        }

        $params = [
            "name" => $name,
            "customerId" => $customerId,
            "archived" => $archived ? 1 : 0,
        ];

        if ($id === null) {
            $id = DBAccess::insertQuery("INSERT INTO time_project (name, customer_id, is_archived) VALUES (:name, :customerId, :archived);", $params);
        } else {
            self::requireExists("time_project", $id, "Das Projekt gibt es nicht.");
            DBAccess::updateQuery("UPDATE time_project SET name = :name, customer_id = :customerId, is_archived = :archived WHERE id = :id;", $params + ["id" => $id]);
        }

        foreach (self::getProjects(true) as $project) {
            if ($project["id"] === $id) {
                return $project;
            }
        }

        throw new \LogicException("Projekt nach dem Speichern nicht gefunden.");
    }

    /**
     * Aufträge, auf die noch Zeit gebucht werden kann: nicht archiviert und noch ohne Rechnung
     *
     * @return array<int, OpenOrder>
     */
    public static function getOpenOrders(?int $customerId = null): array
    {
        $params = [
            "default" => OrderState::Default->value,
            "finished" => OrderState::Finished->value,
        ];
        $customerCondition = "";
        if ($customerId !== null) {
            $customerCondition = "AND o.Kundennummer = :customerId";
            $params["customerId"] = $customerId;
        }

        $rows = DBAccess::selectQuery("SELECT o.Auftragsnummer, o.Auftragsbezeichnung, o.Kundennummer,
                " . TimeTracking::CUSTOMER_NAME_SQL . " AS customer_name
            FROM auftrag o
            LEFT JOIN kunde k ON k.Kundennummer = o.Kundennummer
            WHERE o.Rechnungsnummer = 0
                AND o.`status` IN (:default, :finished)
                $customerCondition
            ORDER BY o.Auftragsnummer DESC
            LIMIT 300;", $params);

        return array_map(fn (array $row) => [
            "id" => (int) $row["Auftragsnummer"],
            "title" => (string) $row["Auftragsbezeichnung"],
            "customerId" => (int) $row["Kundennummer"],
            "customerName" => $row["customer_name"] ?? null,
        ], $rows);
    }

    private static function requireName(string $name, int $maxLength): string
    {
        $name = trim($name);
        if ($name === "") {
            throw new \InvalidArgumentException("Bitte einen Namen angeben.");
        }
        if (mb_strlen($name) > $maxLength) {
            throw new \InvalidArgumentException("Der Name darf höchstens $maxLength Zeichen lang sein.");
        }

        return $name;
    }

    private static function requireExists(string $table, int $id, string $message): void
    {
        $rows = DBAccess::selectQuery("SELECT id FROM $table WHERE id = :id;", ["id" => $id]);
        if (empty($rows)) {
            throw new \OutOfBoundsException($message);
        }
    }
}
