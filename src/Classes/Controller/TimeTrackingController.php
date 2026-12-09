<?php

namespace Src\Classes\Controller;

use Src\Classes\Project\Settings;
use Src\Classes\Project\TimeTracking;
use Src\Classes\Project\Auftrag;
use Src\Classes\Project\TimeTrackingCatalog;
use Src\Classes\Project\TimeTrackingEntryEditor;
use Src\Classes\Project\TimeTrackingReport;
use Src\Classes\Project\TimeTrackingTransfer;
use Src\Classes\Project\User;
use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use MaxBrennemann\PhpUtilities\Tools;

class TimeTrackingController
{
    public static function showTimeTracking(?int $id = null): void
    {
        $start = Tools::get("start");
        $stop = Tools::get("stop");

        $all = Tools::get("all");
        $all = $all == "true";

        if ($start == null || $stop == null) {
            $all = true;
        }

        $data = self::forCurrentUser()->getTimeTables($start, $stop, $all);

        JSONResponseHandler::sendResponse($data);
    }

    public static function showTimeTrackingOverview(): void
    {
    }

    public static function addEntry(): void
    {
        $start = (int) Tools::get("start");
        $stop = (int) Tools::get("stop");
        $task = (string) Tools::get("task");

        $timeTracking = self::forCurrentUser();
        $id = $timeTracking->addEntry($start, $stop, $task);

        JSONResponseHandler::sendResponse($timeTracking->getFormattedEntry($id) ?? []);
    }

    /**
     * Eintrag für den Bearbeiten-Dialog (alle dürfen ansehen, lockedReason sagt, ob gespeichert werden darf)
     */
    public static function getEntry(): void
    {
        $userId = User::getCurrentUserId();
        self::forCurrentUser();
        $id = (int) Tools::get("id");

        self::run(fn () => TimeTrackingEntryEditor::getDetail($id, $userId, User::isAdmin()));
    }

    /**
     * Zeit nachtragen (für sich selbst): Datum, Abschnitte, Beschreibung und Zuordnung
     */
    public static function createEntry(): void
    {
        $userId = User::getCurrentUserId();
        $segments = self::readSegments();
        $date = (string) Tools::get("date");
        $task = (string) Tools::get("task");
        $assignment = self::readAssignment();

        self::run(fn () => [
            "status" => "success",
            "id" => TimeTrackingEntryEditor::create($userId, $date, $segments, $task, $assignment),
        ]);
    }

    /**
     * Speichert Datum, Abschnitte, Beschreibung und Zuordnung eines beendeten Eintrags
     */
    public static function editEntry(): void
    {
        $userId = User::getCurrentUserId();
        $id = (int) Tools::get("id");
        $segments = self::readSegments();
        $date = (string) Tools::get("date");
        $task = (string) Tools::get("task");
        $assignment = self::readAssignment();

        self::run(function (TimeTracking $t) use ($id, $date, $segments, $task, $assignment, $userId) {
            TimeTrackingEntryEditor::update($id, $date, $segments, $task, $assignment, $userId, User::isAdmin());
            return ["status" => "success"];
        });
    }

    public static function deleteEntry(): void
    {
        $userId = User::getCurrentUserId();
        $id = (int) Tools::get("id");

        $query = "SELECT user_id FROM user_timetracking WHERE id = :id";
        $timeTrackingUserId = DBAccess::selectQuery($query, [
            "id" => $id,
        ]);

        if (empty($timeTrackingUserId)) {
            JSONResponseHandler::returnNotFound();
        }

        if (!User::isAdmin() && (int) $timeTrackingUserId[0]["user_id"] !== $userId) {
            JSONResponseHandler::throwError(403, "Keine Berechtigung");
        }

        try {
            TimeTracking::requireNotTransferred($id);
        } catch (\DomainException $e) {
            JSONResponseHandler::throwError(409, $e->getMessage());
        }

        // Abschnitte werden per Fremdschlüssel mitgelöscht
        $query = "DELETE FROM user_timetracking WHERE id = :id;";
        DBAccess::deleteQuery($query, ["id" => $id]);

        JSONResponseHandler::returnOK();
    }

    /**
     * toggles global time tracking view
     */
    public static function toggleDisplayTimeTracking(): void
    {
        $userId = User::getCurrentUserId();
        $value = Settings::toggle("showTimeTracking", $userId);
        JSONResponseHandler::sendResponse([
            "status" => "success",
            "display" => $value,
        ]);
    }

    /**
     * Laufender oder pausierter Timer des Nutzers; timer ist null, wenn keiner läuft
     */
    public static function getActiveEntry(): void
    {
        JSONResponseHandler::sendResponse([
            "timer" => self::forCurrentUser()->getActive(),
        ]);
    }

    /**
     * Optional "start" (Unix-Zeit in ms): Übernahme eines alten, im Browser gespeicherten Timers
     */
    public static function startTimer(): void
    {
        $start = Tools::get("start");
        $startMs = is_numeric($start) ? (int) $start : null;
        $assignment = self::readAssignment();

        self::run(fn (TimeTracking $t) => ["timer" => $t->start($startMs, $assignment)]);
    }

    /**
     * Zuordnung eines eigenen Eintrags ändern; liefert den Timer (falls er läuft) und die Tabellenzeile
     */
    public static function assignEntry(): void
    {
        $id = (int) Tools::get("id");
        $assignment = self::readAssignment();

        self::run(function (TimeTracking $t) use ($id, $assignment) {
            $t->assign($id, $assignment);
            return [
                "timer" => $t->getActive(),
                "entry" => $t->getFormattedEntry($id),
            ];
        });
    }

    public static function pauseTimer(): void
    {
        $id = (int) Tools::get("id");
        self::run(fn (TimeTracking $t) => ["timer" => $t->pause($id)]);
    }

    public static function resumeTimer(): void
    {
        $id = (int) Tools::get("id");
        self::run(fn (TimeTracking $t) => ["timer" => $t->resume($id)]);
    }

    public static function stopTimer(): void
    {
        $id = (int) Tools::get("id");
        $task = trim((string) Tools::get("task"));

        self::run(function (TimeTracking $t) use ($id, $task) {
            $t->stop($id, $task);
            return ["entry" => $t->getFormattedEntry($id)];
        });
    }

    public static function cancelTimer(): void
    {
        $id = (int) Tools::get("id");

        self::run(function (TimeTracking $t) use ($id) {
            $t->cancel($id);
            return ["timer" => null];
        });
    }

    /**
     * Auswahllisten für die Zuordnung; mit customerId nur dessen Aufträge und Projekte (plus interne)
     */
    public static function getOptions(): void
    {
        self::forCurrentUser();
        $customerId = self::optionalId("customerId");

        JSONResponseHandler::sendResponse([
            "activities" => TimeTrackingCatalog::getActivities(),
            "projects" => TimeTrackingCatalog::getProjects(false, $customerId),
            "orders" => TimeTrackingCatalog::getOpenOrders($customerId),
        ]);
    }

    /**
     * alle Tätigkeiten inkl. archivierter (Einstellungen)
     */
    public static function getActivities(): void
    {
        self::forCurrentUser();
        JSONResponseHandler::sendResponse(TimeTrackingCatalog::getActivities(true));
    }

    public static function saveActivity(): void
    {
        $id = self::optionalId("id");
        $rate = Tools::get("hourlyRate");
        $rate = is_string($rate) ? str_replace(",", ".", trim($rate)) : $rate;
        if ($rate !== null && $rate !== "" && !is_numeric($rate)) {
            JSONResponseHandler::throwError(422, "Der Stundensatz muss eine Zahl sein.");
        }
        $hourlyRate = $rate === null || $rate === "" ? null : (float) $rate;

        self::run(fn () => TimeTrackingCatalog::saveActivity(
            $id,
            (string) Tools::get("name"),
            $hourlyRate,
            self::optionalBool("billable") ?? true,
            self::optionalBool("archived") ?? false,
        ));
    }

    /**
     * alle Projekte inkl. archivierter (Einstellungen)
     */
    public static function getProjects(): void
    {
        self::forCurrentUser();
        JSONResponseHandler::sendResponse(TimeTrackingCatalog::getProjects(true));
    }

    public static function saveProject(): void
    {
        $id = self::optionalId("id");

        self::run(fn () => TimeTrackingCatalog::saveProject(
            $id,
            (string) Tools::get("name"),
            self::optionalId("customerId"),
            self::optionalBool("archived") ?? false,
        ));
    }

    /**
     * Auswertung mit Filtern (alle Mitarbeiter sichtbar): Einträge, Summen, Gruppen, Arbeitszeit
     */
    public static function getReport(): void
    {
        $userId = User::getCurrentUserId();
        self::forCurrentUser();

        $status = (string) Tools::get("status");
        $groupBy = (string) Tools::get("groupBy");
        $filters = [
            "from" => self::optionalDate("from"),
            "to" => self::optionalDate("to"),
            "userId" => self::optionalId("userId"),
            "customerId" => self::optionalId("customerId"),
            "projectId" => self::optionalId("projectId"),
            "activityId" => self::optionalId("activityId"),
            "status" => in_array($status, TimeTrackingReport::STATUSES, true) ? $status : "all",
        ];

        $report = TimeTrackingReport::getReport(
            $filters,
            in_array($groupBy, TimeTrackingReport::GROUPINGS, true) ? $groupBy : "customer",
            $userId,
        );

        // Name des gefilterten Kunden, damit der Filter nach einem Neuladen (Kunde nur als Nummer in der URL) lesbar ist
        $customerName = null;
        if ($filters["customerId"] !== null) {
            $customer = DBAccess::selectQuery("SELECT " . TimeTracking::CUSTOMER_NAME_SQL . " AS name FROM kunde k WHERE k.Kundennummer = :id;", ["id" => $filters["customerId"]]);
            $customerName = $customer[0]["name"] ?? null;
        }

        JSONResponseHandler::sendResponse($report + ["customerName" => $customerName]);
    }

    /**
     * abrechenbare, noch nicht übernommene Stunden über alle Zeiträume
     */
    public static function getOpenTime(): void
    {
        self::forCurrentUser();
        JSONResponseHandler::sendResponse(TimeTrackingReport::getOpen());
    }

    public static function getReportOptions(): void
    {
        self::forCurrentUser();
        JSONResponseHandler::sendResponse(TimeTrackingReport::getFilterOptions());
    }

    /**
     * @return array<int, array{start: string, stop: string}>
     */
    private static function readSegments(): array
    {
        $segments = [];
        $rawSegments = Tools::get("segments");
        foreach (is_array($rawSegments) ? $rawSegments : [] as $segment) {
            if (is_array($segment)) {
                $segments[] = ["start" => (string) ($segment["start"] ?? ""), "stop" => (string) ($segment["stop"] ?? "")];
            }
        }

        return $segments;
    }

    /** Datum im Format JJJJ-MM-TT oder null */
    private static function optionalDate(string $key): ?string
    {
        $value = Tools::get($key);
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        return $value;
    }

    /**
     * Offene (abrechenbare, noch nicht übernommene) Zeiten eines Auftrags und der Standardsatz
     */
    public static function getOrderEntries(): void
    {
        self::forCurrentUser();
        $orderId = self::requireOrder();

        JSONResponseHandler::sendResponse([
            "entries" => TimeTrackingTransfer::getOpenEntries($orderId),
            "defaultWage" => TimeTrackingTransfer::getDefaultWage(),
        ]);
    }

    /**
     * Übernimmt Einträge als Zeitposten (je Tätigkeit einer).
     * Erwartet entryIds, groups [{activityId, wage, description}] und addToInvoice.
     */
    public static function transferToOrder(): void
    {
        $orderId = self::requireOrder();

        $entryIds = Tools::get("entryIds");
        $entryIds = is_array($entryIds) ? array_map("intval", array_filter($entryIds, "is_numeric")) : [];

        $groups = [];
        $rawGroups = Tools::get("groups");
        foreach (is_array($rawGroups) ? $rawGroups : [] as $group) {
            if (!is_array($group)) {
                continue;
            }
            $wage = str_replace(",", ".", trim((string) ($group["wage"] ?? "")));
            if (!is_numeric($wage)) {
                JSONResponseHandler::throwError(422, "Der Stundensatz muss eine Zahl sein.");
            }
            $activityId = $group["activityId"] ?? null;
            $groups[] = [
                "activityId" => is_numeric($activityId) && (int) $activityId > 0 ? (int) $activityId : null,
                "wage" => (float) $wage,
                "description" => (string) ($group["description"] ?? ""),
            ];
        }
        $addToInvoice = self::optionalBool("addToInvoice") ?? true;

        self::run(function () use ($orderId, $entryIds, $groups, $addToInvoice) {
            $itemIds = TimeTrackingTransfer::transfer($orderId, $entryIds, $groups, $addToInvoice);
            return [
                "status" => "success",
                "itemIds" => $itemIds,
                "price" => (new Auftrag($orderId))->preisBerechnen(),
            ];
        });
    }

    private static function requireOrder(): int
    {
        $orderId = (int) Tools::get("orderId");
        $order = DBAccess::selectQuery("SELECT Auftragsnummer FROM auftrag WHERE Auftragsnummer = :id;", ["id" => $orderId]);
        if (empty($order)) {
            JSONResponseHandler::returnNotFound("Auftrag nicht gefunden");
        }

        return $orderId;
    }

    /**
     * @return array{customerId: ?int, orderId: ?int, projectId: ?int, activityId: ?int, billable: ?bool}
     */
    private static function readAssignment(): array
    {
        return [
            "customerId" => self::optionalId("customerId"),
            "orderId" => self::optionalId("orderId"),
            "projectId" => self::optionalId("projectId"),
            "activityId" => self::optionalId("activityId"),
            "billable" => self::optionalBool("billable"),
        ];
    }

    /** positive Ganzzahl oder null (leer, 0, fehlt) */
    private static function optionalId(string $key): ?int
    {
        $value = Tools::get($key);
        if (!is_numeric($value) || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }

    private static function optionalBool(string $key): ?bool
    {
        $value = Tools::get($key);
        if ($value === null || $value === "") {
            return null;
        }

        return in_array($value, [true, 1, "1", "true"], true);
    }

    private static function forCurrentUser(): TimeTracking
    {
        $userId = User::getCurrentUserId();
        if ($userId <= 0) {
            JSONResponseHandler::throwError(401, "Unvalidated user");
        }

        return new TimeTracking($userId);
    }

    /**
     * Führt eine Timer-Aktion aus und übersetzt Fehler in passende HTTP-Antworten
     *
     * @param callable(TimeTracking): array<string, mixed> $action
     */
    private static function run(callable $action): void
    {
        $timeTracking = self::forCurrentUser();

        try {
            $data = $action($timeTracking);
        } catch (\OutOfBoundsException $e) {
            JSONResponseHandler::returnNotFound($e->getMessage());
        } catch (\InvalidArgumentException $e) {
            JSONResponseHandler::throwError(422, $e->getMessage());
        } catch (\DomainException $e) {
            JSONResponseHandler::throwError(409, $e->getMessage());
        }

        JSONResponseHandler::sendResponse($data);
    }
}
