<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use MaxBrennemann\PhpUtilities\Tools;

/**
 * Varianten eines Angebots ("Variante A", "Variante B"). Ein Posten gehört entweder zu genau einer
 * Variante (posten.offer_group_id) oder ist ein gemeinsamer Posten (NULL) und damit Teil jeder
 * Variante. Die Position der Variante im Dokument steht in document_layout (content_type 'group'),
 * die Reihenfolge der Posten innerhalb einer Variante in posten.position.
 */
class OfferGroup
{
    /**
     * @return array<int, array{id: int, title: string}>
     */
    public static function getForOffer(int $offerId): array
    {
        $data = DBAccess::selectQuery("SELECT id, title FROM offer_group WHERE offer_id = :offerId ORDER BY id", [
            "offerId" => $offerId,
        ]);

        return array_map(fn($row) => [
            "id" => (int) $row["id"],
            "title" => (string) $row["title"],
        ], $data);
    }

    /**
     * @return array<int, int> Postennummer => Varianten-Id, nur für Posten mit Variante
     */
    public static function getItemGroupMap(int $offerId): array
    {
        $data = DBAccess::selectQuery("SELECT Postennummer, offer_group_id FROM posten WHERE offer_id = :offerId AND offer_group_id IS NOT NULL", [
            "offerId" => $offerId,
        ]);

        $map = [];
        foreach ($data as $row) {
            $map[(int) $row["Postennummer"]] = (int) $row["offer_group_id"];
        }

        return $map;
    }

    /**
     * Ordnet Posten ihren Varianten zu. Varianten-Ids, die nicht zum Angebot gehören, werden als
     * "gemeinsamer Posten" gespeichert.
     *
     * @param array<int, int> $assignment Postennummer => Varianten-Id (0 = gemeinsamer Posten)
     */
    public static function assignItems(int $offerId, array $assignment): void
    {
        $validGroups = array_column(self::getForOffer($offerId), "id");

        foreach ($assignment as $itemId => $groupId) {
            DBAccess::updateQuery("UPDATE posten SET offer_group_id = :groupId WHERE Postennummer = :itemId AND offer_id = :offerId", [
                "groupId" => in_array($groupId, $validGroups, true) ? $groupId : null,
                "itemId" => $itemId,
                "offerId" => $offerId,
            ]);
        }
    }

    /**
     * Übernimmt die Variante aus dem Posten-Formular (Parameter "group", 0 = gemeinsamer Posten).
     * Fehlt der Parameter, bleibt die Zuordnung unverändert. Läuft über das Layout, damit
     * posten.position weiter der Dokumentreihenfolge folgt.
     */
    public static function assignFromRequest(int $offerId, int $itemId): void
    {
        $group = Tools::get("group");
        if ($group === null) {
            return;
        }

        $layout = OfferLayout::forOfferId($offerId);
        if ($layout === null) {
            return;
        }

        $entries = $layout->getOrderedOfferContent();
        $changed = false;
        foreach ($entries as &$entry) {
            if ($entry["type"] === "item" && (int) $entry["id"] === $itemId && (int) $entry["group"] !== (int) $group) {
                $entry["group"] = (int) $group;
                $changed = true;
            }
        }
        unset($entry);

        if ($changed) {
            $layout->saveLayout($entries);
        }
    }

    public static function deleteForOffer(int $offerId): void
    {
        DBAccess::deleteQuery("DELETE FROM offer_group WHERE offer_id = :offerId", [
            "offerId" => $offerId,
        ]);
    }

    /**
     * Bricht mit einem Fehler ab, wenn das Angebot fehlt oder abgeschlossen ist. Gilt auch für die
     * Posten des Angebots (Zeit/Leistung anlegen, ändern, löschen, umsortieren).
     */
    public static function assertEditable(int $offerId): void
    {
        $data = DBAccess::selectQuery("SELECT `state` FROM offer WHERE id = :offerId", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::throwError(404, "Angebot nicht gefunden");
        }

        $state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        if ($state->isFinal()) {
            JSONResponseHandler::throwError(400, "Das Angebot ist abgeschlossen und kann nicht mehr geändert werden");
        }
    }

    private static function getTitleParam(): string
    {
        $title = trim((string) Tools::get("title"));
        if ($title === "") {
            JSONResponseHandler::throwError(400, "Bitte einen Namen für die Variante angeben");
        }

        return mb_substr($title, 0, 128);
    }

    public static function add(): void
    {
        $offerId = (int) Tools::get("offerId");
        self::assertEditable($offerId);
        $title = self::getTitleParam();

        $groupId = DBAccess::insertQuery("INSERT INTO offer_group (offer_id, title) VALUES (:offerId, :title)", [
            "offerId" => $offerId,
            "title" => $title,
        ]);

        OrderHistory::add($offerId, $groupId, OrderHistory::TYPE_OFFER, OrderHistory::STATE_ADDED, "Variante „{$title}“ angelegt");

        JSONResponseHandler::sendResponse([
            "status" => "success",
            "id" => $groupId,
            "title" => $title,
        ]);
    }

    public static function rename(): void
    {
        $offerId = (int) Tools::get("offerId");
        $groupId = (int) Tools::get("groupId");
        self::assertEditable($offerId);
        $title = self::getTitleParam();

        DBAccess::updateQuery("UPDATE offer_group SET title = :title WHERE id = :groupId AND offer_id = :offerId", [
            "title" => $title,
            "groupId" => $groupId,
            "offerId" => $offerId,
        ]);

        JSONResponseHandler::sendResponse([
            "status" => "success",
        ]);
    }

    /**
     * Löscht die Variante; ihre Posten bleiben erhalten und werden zu gemeinsamen Posten.
     */
    public static function delete(): void
    {
        $offerId = (int) Tools::get("offerId");
        $groupId = (int) Tools::get("groupId");
        self::assertEditable($offerId);

        $params = [
            "groupId" => $groupId,
            "offerId" => $offerId,
        ];

        DBAccess::updateQuery("UPDATE posten SET offer_group_id = NULL WHERE offer_group_id = :groupId AND offer_id = :offerId", $params);
        DBAccess::deleteQuery("DELETE FROM document_layout WHERE document_type = 'offer' AND document_id = :offerId AND content_type = 'group' AND content_id = :groupId", $params);
        DBAccess::deleteQuery("DELETE FROM offer_group WHERE id = :groupId AND offer_id = :offerId", $params);

        JSONResponseHandler::sendResponse([
            "status" => "success",
        ]);
    }
}
