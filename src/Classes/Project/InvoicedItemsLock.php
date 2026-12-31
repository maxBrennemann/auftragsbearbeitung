<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;

/**
 * Sperre der Rechnungsposten nach Rechnungsstellung.
 *
 * Gesperrt ist ein Auftrag, sobald er eine ausgestellte Rechnung hat (invoice.status = finalized und eine
 * Rechnungsnummer ist vergeben). Dann gilt:
 * - Posten, die auf der Rechnung stehen (posten.isInvoice = 1), lassen sich weder ändern noch löschen,
 *   ihre Reihenfolge untereinander bleibt.
 * - Neue Posten sind nur noch als interne Posten (isInvoice = 0) möglich, interne Posten dürfen auch nicht
 *   nachträglich auf die Rechnung gesetzt werden.
 * - Interne Posten bleiben frei bearbeitbar.
 *
 * Entwürfe sperren nicht. Eine stornierte Rechnung (Invoice::cancel()) sperrt ebenfalls nicht mehr: der Auftrag
 * wird dabei freigegeben und bekommt beim nächsten Aufruf eine neue Entwurfsrechnung. Eine Gutschrift lässt die
 * Rechnung ausgestellt, die Sperre bleibt. Der Zahlungsstand (bezahlt/unbezahlt) spielt keine Rolle.
 */
final class InvoicedItemsLock
{
    public const HTTP_STATUS = 409;

    /**
     * Rechnungsnummer der ausgestellten Rechnung des Auftrags, 0 wenn es keine gibt.
     */
    public static function getFinalizedInvoiceNumber(int $orderId): int
    {
        if ($orderId <= 0) {
            return 0;
        }

        $data = DBAccess::selectQuery("SELECT invoice_number FROM invoice
            WHERE order_id = :orderId AND `status` = :status AND invoice_number > 0
            ORDER BY id DESC LIMIT 1;", [
            "orderId" => $orderId,
            "status" => Invoice::STATUS_FINALIZED,
        ]);

        return empty($data) ? 0 : (int) $data[0]["invoice_number"];
    }

    public static function isOrderLocked(int $orderId): bool
    {
        return self::getFinalizedInvoiceNumber($orderId) > 0;
    }

    /**
     * Gesperrte Posten (isInvoice = 1) eines gesperrten Auftrags, sonst leer.
     *
     * @return array<int, int>
     */
    public static function getLockedItemIds(int $orderId): array
    {
        if (!self::isOrderLocked($orderId)) {
            return [];
        }

        $rows = DBAccess::selectQuery("SELECT Postennummer FROM posten WHERE Auftragsnummer = :orderId AND isInvoice = 1 ORDER BY position, Postennummer;", [
            "orderId" => $orderId,
        ]);

        return array_map(fn($row) => (int) $row["Postennummer"], $rows);
    }

    public static function isItemLocked(int $itemId): bool
    {
        $item = self::loadItem($itemId);
        if ($item === null || !$item["isInvoice"]) {
            return false;
        }

        return self::isOrderLocked($item["orderId"]);
    }

    /**
     * Löschen bzw. Ändern eines bestehenden Postens. $newIsInvoice: gewünschter Wert von isInvoice nach der
     * Änderung (null beim Löschen).
     */
    public static function assertItemChangeable(int $itemId, ?bool $newIsInvoice = null): void
    {
        $item = self::loadItem($itemId);
        if ($item === null || $item["orderId"] <= 0) {
            return;
        }

        $invoiceNumber = self::getFinalizedInvoiceNumber($item["orderId"]);
        $message = self::getViolation($invoiceNumber, $item["isInvoice"], $newIsInvoice, $newIsInvoice === null);
        if ($message !== null) {
            JSONResponseHandler::throwError(self::HTTP_STATUS, $message);
        }
    }

    public static function assertCanAdd(int $orderId, bool $addToInvoice): void
    {
        $message = self::getAddViolation(self::getFinalizedInvoiceNumber($orderId), $addToInvoice);
        if ($message !== null) {
            JSONResponseHandler::throwError(self::HTTP_STATUS, $message);
        }
    }

    /**
     * Für Aufrufer außerhalb eines Requests mit JSON-Antwort (z. B. innerhalb einer Transaktion).
     *
     * @throws \DomainException
     */
    public static function ensureCanAdd(int $orderId, bool $addToInvoice): void
    {
        $message = self::getAddViolation(self::getFinalizedInvoiceNumber($orderId), $addToInvoice);
        if ($message !== null) {
            throw new \DomainException($message);
        }
    }

    /**
     * Neue Reihenfolge der Posten eines Auftrags: gesperrte Posten müssen untereinander ihre Reihenfolge
     * behalten, interne Posten dürfen beliebig dazwischen verschoben werden.
     *
     * @param array<int, int> $newOrder alle Postennummern des Auftrags in der neuen Reihenfolge
     */
    public static function assertPositionsAllowed(int $orderId, array $newOrder): void
    {
        $lockedIds = self::getLockedItemIds($orderId);
        if (!self::keepsRelativeOrder($lockedIds, $newOrder)) {
            JSONResponseHandler::throwError(self::HTTP_STATUS, self::lockedMessage(self::getFinalizedInvoiceNumber($orderId), "Die Reihenfolge der Rechnungsposten lässt sich nicht mehr ändern."));
        }
    }

    /**
     * Auftrag einem anderen Kunden zuordnen oder löschen: beides ändert die ausgestellte Rechnung
     * (Empfänger bzw. Rechnungsdaten), solange sie nicht storniert ist.
     */
    public static function assertOrderChangeable(int $orderId, string $action): void
    {
        $invoiceNumber = self::getFinalizedInvoiceNumber($orderId);
        if ($invoiceNumber > 0) {
            JSONResponseHandler::throwError(self::HTTP_STATUS, "Für diesen Auftrag ist die Rechnung Nr. $invoiceNumber ausgestellt, deshalb lässt er sich nicht mehr $action. Bitte zuerst die Rechnung stornieren.");
        }
    }

    /**
     * Reine Entscheidungslogik für bestehende Posten, ohne Datenbank (testbar).
     *
     * @param int $invoiceNumber Nummer der ausgestellten Rechnung, 0 = keine
     * @param bool $isInvoice aktueller Wert von posten.isInvoice
     * @param bool|null $newIsInvoice gewünschter Wert nach der Änderung
     * @param bool $delete Posten soll gelöscht werden
     */
    public static function getViolation(int $invoiceNumber, bool $isInvoice, ?bool $newIsInvoice, bool $delete = false): ?string
    {
        if ($invoiceNumber <= 0) {
            return null;
        }

        if ($isInvoice) {
            return self::lockedMessage($invoiceNumber, $delete
                ? "Der Posten steht auf der Rechnung und lässt sich nicht mehr löschen."
                : "Der Posten steht auf der Rechnung und lässt sich nicht mehr ändern.");
        }

        if ($newIsInvoice === true) {
            return self::lockedMessage($invoiceNumber, "Interne Posten lassen sich nicht mehr auf die Rechnung übernehmen.");
        }

        return null;
    }

    public static function getAddViolation(int $invoiceNumber, bool $addToInvoice): ?string
    {
        if ($invoiceNumber <= 0 || !$addToInvoice) {
            return null;
        }

        return self::lockedMessage($invoiceNumber, "Neue Posten lassen sich nur noch als interne Posten (nicht auf der Rechnung) hinzufügen.");
    }

    /**
     * true, wenn $lockedIds in $newOrder in derselben Reihenfolge vorkommen (andere Ids dürfen dazwischen stehen).
     *
     * @param array<int, int> $lockedIds gesperrte Posten in ihrer bisherigen Reihenfolge
     * @param array<int, int> $newOrder
     */
    public static function keepsRelativeOrder(array $lockedIds, array $newOrder): bool
    {
        $lockedIds = array_values($lockedIds);
        $lockedSet = array_flip($lockedIds);
        $sequence = array_values(array_filter($newOrder, fn($id) => isset($lockedSet[$id])));

        return $sequence === $lockedIds;
    }

    public static function lockedMessage(int $invoiceNumber, string $detail): string
    {
        return "Rechnung Nr. $invoiceNumber ist bereits ausgestellt. $detail Für Korrekturen bitte eine Gutschrift erstellen oder die Rechnung stornieren.";
    }

    /**
     * @return array{orderId: int, offerId: int, isInvoice: bool}|null
     */
    private static function loadItem(int $itemId): ?array
    {
        $data = DBAccess::selectQuery("SELECT Auftragsnummer, offer_id, isInvoice FROM posten WHERE Postennummer = :id;", [
            "id" => $itemId,
        ]);

        if (empty($data)) {
            return null;
        }

        return [
            "orderId" => (int) $data[0]["Auftragsnummer"],
            "offerId" => (int) $data[0]["offer_id"],
            "isInvoice" => (int) $data[0]["isInvoice"] === 1,
        ];
    }
}
