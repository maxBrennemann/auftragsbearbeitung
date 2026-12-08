<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\DBAccess;
use Src\Classes\Controller\TemplateController;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use MaxBrennemann\PhpUtilities\Tools;

/**
 * Reihenfolge und Gliederung eines Angebots.
 *
 * Es gibt genau eine Reihenfolge: Texte, gemeinsame Posten und Varianten stehen in document_layout,
 * die Posten einer Variante folgen im Dokument direkt auf ihre Variante. posten.position wird nach
 * jeder Änderung auf diese Dokumentreihenfolge gesetzt, damit Postentabelle, PDF und der daraus
 * erzeugte Auftrag dieselbe Reihenfolge zeigen.
 */
class OfferLayout
{
    private Angebot $offer;
    private DocumentLayout $documentLayout;

    public function __construct(Angebot $offer)
    {
        $this->offer = $offer;
        $this->documentLayout = new DocumentLayout("offer", $offer->getId());
    }

    public static function forOfferId(int $offerId): ?OfferLayout
    {
        $data = DBAccess::selectQuery("SELECT customer_id FROM offer WHERE id = :offerId", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            return null;
        }

        return new OfferLayout(new Angebot($offerId, (int) $data[0]["customer_id"]));
    }

    /**
     * Inhalt in Dokumentreihenfolge. Posten-Einträge tragen "group" (0 = gemeinsamer Posten),
     * Varianten-Einträge haben den Typ "group" und als content ihren Namen.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOrderedOfferContent(): array
    {
        $offerId = $this->offer->getId();
        $items = Posten::getOfferItems($offerId);
        $texts = array_filter($this->offer->getTexts(), fn($el) => $el["active"] != 0);
        $groups = OfferGroup::getForOffer($offerId);
        $groupIds = array_column($groups, "id");
        $groupMap = OfferGroup::getItemGroupMap($offerId);

        $topLevel = [];
        $groupItems = [];

        foreach ($items as $item) {
            $id = $item->getPostennummer();
            $groupId = $groupMap[$id] ?? 0;
            if (!in_array($groupId, $groupIds, true)) {
                $groupId = 0;
            }

            $entry = [
                "id" => $id,
                "type" => "item",
                "content" => $item->getDescription(),
                "group" => $groupId,
            ];

            if ($groupId > 0) {
                $groupItems[$groupId][] = $entry;
            } else {
                $topLevel[] = $entry;
            }
        }

        foreach ($texts as $text) {
            $topLevel[] = [
                "id" => $text["id"],
                "type" => "text",
                "content" => $text["text"],
            ];
        }

        foreach ($groups as $group) {
            $topLevel[] = [
                "id" => $group["id"],
                "type" => "group",
                "content" => $group["title"],
            ];
        }

        $result = [];
        foreach ($this->documentLayout->getOrderedContent($topLevel) as $entry) {
            $result[] = $entry;
            if ($entry["type"] === "group") {
                array_push($result, ...($groupItems[$entry["id"]] ?? []));
            }
        }

        return $result;
    }

    /**
     * Speichert Reihenfolge und Variantenzuordnung aus dem Dialog "Reihenfolge und Varianten".
     *
     * @param array<int, mixed> $entries Einträge {id, type, group?} in der angezeigten Reihenfolge
     */
    public function saveLayout(array $entries): void
    {
        $offerId = $this->offer->getId();
        $current = $this->getOrderedOfferContent();

        $valid = [];
        foreach ($current as $entry) {
            $valid[$entry["type"] . "-" . $entry["id"]] = true;
        }
        $groupIds = array_column(OfferGroup::getForOffer($offerId), "id");

        $layout = [];
        $assignment = [];
        $itemsByGroup = [];

        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $type = (string) ($entry["type"] ?? "");
            $id = (int) ($entry["id"] ?? 0);
            if (!isset($valid["$type-$id"])) {
                continue;
            }

            if ($type !== "item") {
                $layout[] = ["id" => $id, "type" => $type];
                continue;
            }

            $groupId = (int) ($entry["group"] ?? 0);
            if (!in_array($groupId, $groupIds, true)) {
                $groupId = 0;
            }

            $assignment[$id] = $groupId;
            if ($groupId === 0) {
                $layout[] = ["id" => $id, "type" => "item"];
            } else {
                $itemsByGroup[$groupId][] = $id;
            }
        }

        OfferGroup::assignItems($offerId, $assignment);
        if (!$this->documentLayout->replaceItemsOrder($layout)) {
            JSONResponseHandler::throwError(500, "Die Reihenfolge konnte nicht gespeichert werden");
        }

        /* posten.position follows the document order: shared items in place, variant items right after their variant */
        $itemOrder = [];
        foreach ($layout as $entry) {
            if ($entry["type"] === "item") {
                $itemOrder[] = $entry["id"];
            } elseif ($entry["type"] === "group") {
                array_push($itemOrder, ...($itemsByGroup[$entry["id"]] ?? []));
                unset($itemsByGroup[$entry["id"]]);
            }
        }
        foreach ($itemsByGroup as $ids) {
            array_push($itemOrder, ...$ids);
        }

        Posten::storePositions("offer_id", $offerId, $itemOrder);
    }

    /**
     * Übernimmt eine in der Postentabelle geänderte Reihenfolge (posten.position) in die
     * Dokumentreihenfolge. Für Posten gilt die Tabellenreihenfolge; eine Variante steht dort, wo ihr
     * erster Posten steht, und hält ihre Posten zusammen. Texte (und Varianten ohne Posten) bleiben
     * hinter dem Posten, hinter dem sie vorher standen.
     */
    public function syncFromItemPositions(): void
    {
        $offerId = $this->offer->getId();
        $content = $this->getOrderedOfferContent();

        /* previous item id => entries that followed it, "start" for entries before the first item */
        $anchored = [];
        $anchor = "start";
        $itemGroup = [];
        $groupHasItems = [];
        foreach ($content as $entry) {
            if ($entry["type"] === "item") {
                $anchor = (string) $entry["id"];
                $itemGroup[$entry["id"]] = $entry["group"];
                if ($entry["group"] > 0) {
                    $groupHasItems[$entry["group"]] = true;
                }
            }
        }
        $anchor = "start";
        foreach ($content as $entry) {
            if ($entry["type"] === "item") {
                $anchor = (string) $entry["id"];
            } elseif ($entry["type"] === "text" || !isset($groupHasItems[$entry["id"]])) {
                $anchored[$anchor][] = $entry;
            }
        }

        $tableOrder = array_map(fn($item) => $item->getPostennummer(), Posten::getOfferItems($offerId));
        $groupEntries = [];
        foreach ($content as $entry) {
            if ($entry["type"] === "group") {
                $groupEntries[$entry["id"]] = $entry;
            }
        }

        $entries = $anchored["start"] ?? [];
        $emittedGroups = [];
        foreach ($tableOrder as $itemId) {
            $groupId = $itemGroup[$itemId] ?? 0;

            if ($groupId === 0) {
                $entries[] = ["id" => $itemId, "type" => "item", "group" => 0];
                array_push($entries, ...($anchored[(string) $itemId] ?? []));
                continue;
            }

            if (isset($emittedGroups[$groupId])) {
                continue;
            }
            $emittedGroups[$groupId] = true;

            $members = array_values(array_filter($tableOrder, fn($id) => ($itemGroup[$id] ?? 0) === $groupId));
            $entries[] = $groupEntries[$groupId];
            foreach ($members as $memberId) {
                $entries[] = ["id" => $memberId, "type" => "item", "group" => $groupId];
            }
            foreach ($members as $memberId) {
                array_push($entries, ...($anchored[(string) $memberId] ?? []));
            }
        }

        $this->saveLayout($entries);
    }

    public static function getItemsOrderTemplate(): void
    {
        $offerId = (int) Tools::get("offerId");
        $customerId = (int) Tools::get("customerId");

        $offer = new Angebot($offerId, $customerId);
        $offerLayout = new OfferLayout($offer);

        $template = TemplateController::getTemplate("offerItemsOrder", [
            "items" => $offerLayout->getOrderedOfferContent(),
            "groups" => OfferGroup::getForOffer($offerId),
        ]);

        JSONResponseHandler::sendResponse([
            "template" => $template,
        ]);
    }

    public static function updateItemsOrder(): void
    {
        $offerId = (int) Tools::get("offerId");
        $customerId = (int) Tools::get("customerId");

        $positions = json_decode((string) Tools::get("positions"), true);
        if (!is_array($positions)) {
            JSONResponseHandler::throwError(400, "Ungültige Reihenfolge");
        }

        $offer = new Angebot($offerId, $customerId);
        if ($offer->getState()->isFinal()) {
            JSONResponseHandler::throwError(400, "Das Angebot ist abgeschlossen und kann nicht mehr geändert werden");
        }

        $offerLayout = new OfferLayout($offer);
        $offerLayout->saveLayout($positions);

        JSONResponseHandler::returnOK();
    }
}
