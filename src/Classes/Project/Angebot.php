<?php

namespace Src\Classes\Project;

use Src\Classes\Controller\SendOfferController;
use Src\Classes\Controller\TemplateController;
use Src\Classes\Pdf\TransactionPdf\OfferPDF;
use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use MaxBrennemann\PhpUtilities\Tools;

class Angebot
{
    private int $customerId = 0;
    private Kunde $customer;
    private int $offerId = 0;
    private OfferState $state = OfferState::Open;
    private int $offerNumber = 0;
    private ?string $validUntil = null;
    private ?string $creationDate = null;
    private ?string $performanceDate = null;
    private string $customerReference = "";
    private int $addressId = 0;
    private int $contactId = 0;
    private int $orderId = 0;

    /** @var array<int, array<string>> */
    private array $fahrzeuge;

    public function __construct(int $offerId, int $customerId)
    {
        try {
            $this->customer = new Kunde($customerId);
        } catch (\Exception $e) {
            throw new \Exception("Kunde nicht gefunden");
        }

        $data = DBAccess::selectQuery("SELECT `state`, offer_number, creation_date, valid_until, performance_date, customer_reference, contact_id, address_id, order_id FROM offer WHERE id = :offerId AND customer_id = :customerId;", [
            "offerId" => $offerId,
            "customerId" => $customerId,
        ]);

        if (empty($data)) {
            throw new \Exception("Angebot nicht gefunden");
        }

        $this->state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        $this->offerNumber = (int) $data[0]["offer_number"];
        $this->validUntil = $data[0]["valid_until"];
        $this->creationDate = $data[0]["creation_date"];
        $this->performanceDate = $data[0]["performance_date"];
        $this->customerReference = (string) ($data[0]["customer_reference"] ?? "");
        $this->offerId = $offerId;
        $this->customerId = $customerId;
        $this->addressId = (int) $data[0]["address_id"];
        $this->contactId = (int) $data[0]["contact_id"];
        $this->orderId = (int) $data[0]["order_id"];
        $this->fahrzeuge = Fahrzeug::getSelection($customerId);
    }

    public static function createNewOffer(int $customerId): Angebot
    {
        $validityDays = Settings::get('offer.validityDays');
        $days = is_numeric($validityDays) ? (int) $validityDays : 30;

        $query = "INSERT INTO offer (customer_id, creation_date, `state`, valid_until)
            VALUES (:customerId, NOW(), :state, DATE_ADD(NOW(), INTERVAL :days DAY))";
        $idOffer = DBAccess::insertQuery($query, [
            "customerId" => $customerId,
            "state" => OfferState::Open->value,
            "days" => $days,
        ]);

        OrderHistory::add($idOffer, $idOffer, OrderHistory::TYPE_OFFER, OrderHistory::STATE_ADDED, "Angebot erstellt");

        return new Angebot($idOffer, $customerId);
    }

    public function getId(): int
    {
        return $this->offerId;
    }

    public function getState(): OfferState
    {
        return $this->state;
    }

    public function getOfferNumber(): int
    {
        return $this->offerNumber;
    }

    public function getValidUntil(): ?string
    {
        return $this->validUntil;
    }

    /**
     * Angebotsdatum (Y-m-d), wird im PDF als "Datum" gedruckt
     */
    public function getOfferDate(): string
    {
        $timestamp = $this->creationDate !== null ? strtotime($this->creationDate) : false;
        return date("Y-m-d", $timestamp !== false ? $timestamp : time());
    }

    /**
     * Leistungsdatum (Y-m-d) oder null, wenn keins angegeben ist
     */
    public function getPerformanceDate(): ?string
    {
        return $this->performanceDate;
    }

    /**
     * Anfrage-/Bestellnummer des Kunden
     */
    public function getCustomerReference(): string
    {
        return $this->customerReference;
    }

    public function getCustomer(): Kunde
    {
        return $this->customer;
    }

    public function getAddressId(): int
    {
        return $this->addressId;
    }

    /**
     * Auftrag, der aus dem angenommenen Angebot angelegt wurde (0 = keiner)
     */
    public function getOrderId(): int
    {
        return $this->orderId;
    }

    public function getContactId(): int
    {
        return $this->contactId;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getAltNames(): array
    {
        return CustomerAltNames::getForCustomer($this->customerId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTexts(): array
    {
        return DocumentText::getTexts("offer", $this->offerId, "offer_default_text");
    }

    public static function toggleText(): void
    {
        $offerId = (int) Tools::get("offerId");
        $textId = (int) Tools::get("textId");

        $id = DocumentText::toggleText("offer", $offerId, $textId, (string) Tools::get("text"));

        if ($textId == 0) {
            JSONResponseHandler::sendResponse([
                "status" => "success",
                "id" => $id,
            ]);
            return;
        }

        JSONResponseHandler::sendResponse([
            "status" => "success",
        ]);
    }

    public static function addText(): void
    {
        $offerId = (int) Tools::get("offerId");
        $text = (string) Tools::get("text");

        $id = DocumentText::addText("offer", $offerId, $text);

        JSONResponseHandler::sendResponse([
            "status" => "success",
            "id" => $id,
        ]);
    }

    public static function editText(): void
    {
        $offerId = (int) Tools::get("offerId");
        $textId = (int) Tools::get("textId");
        $text = (string) Tools::get("text");

        DocumentText::editText("offer", $offerId, $textId, $text);

        JSONResponseHandler::sendResponse([
            "status" => "success",
        ]);
    }

    public static function deleteText(): void
    {
        $offerId = (int) Tools::get("offerId");
        $textId = (int) Tools::get("textId");

        DocumentText::deleteText("offer", $offerId, $textId);

        JSONResponseHandler::sendResponse([
            "status" => "success",
        ]);
    }

    /**
     * Ob das Angebot schon einmal per E-Mail versendet wurde (laut Verlauf)
     */
    public function wasSent(): bool
    {
        $history = OrderHistory::getOfferHistory($this->offerId);
        return array_any($history, fn($entry) => $entry["state"] === OrderHistory::STATE_SENT);
    }

    public function getCustomerEmail(): false|string
    {
        $email = $this->customer->getEmail();
        if ($email == "") {
            return false;
        }
        return $email;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public static function getOpenOffers(): array
    {
        $query = "SELECT o.id, o.offer_number, o.creation_date, o.valid_until, o.customer_id, o.customer_reference,
                k.Firmenname AS company, CONCAT(k.Vorname, ' ', k.Nachname) AS name,
                (SELECT COUNT(*) FROM posten p WHERE p.offer_id = o.id) AS item_count
            FROM offer o, kunde k
            WHERE o.`state` = :state
                AND k.Kundennummer = o.customer_id
            ORDER BY o.creation_date DESC, o.id DESC;";
        return DBAccess::selectQuery($query, [
            "state" => OfferState::Open->value,
        ]);
    }

    public static function deleteOffer(): void
    {
        $offerId = (int) Tools::get("offerId");
        $data = DBAccess::selectQuery("SELECT `state` FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::throwError(404, "Angebot existiert nicht");
        }

        /* an accepted offer is the basis of an existing order and has to stay reproducible */
        $state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        if ($state === OfferState::Accepted) {
            JSONResponseHandler::throwError(400, "Ein angenommenes Angebot kann nicht gelöscht werden");
        }

        Posten::deleteOfferItems($offerId);
        OfferGroup::deleteForOffer($offerId);

        $params = ["offerId" => $offerId];
        DBAccess::deleteQuery("DELETE FROM document_text WHERE document_type = 'offer' AND document_id = :offerId;", $params);
        DBAccess::deleteQuery("DELETE FROM document_layout WHERE document_type = 'offer' AND document_id = :offerId;", $params);
        DBAccess::deleteQuery("DELETE FROM offer WHERE id = :offerId;", $params);

        JSONResponseHandler::sendResponse([
            "success" => true,
        ]);
    }

    public static function completeOffer(): void
    {
        $offerId = (int) Tools::get("offerId");
        $data = DBAccess::selectQuery("SELECT offer_number, `state` FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::throwError(404, "Angebot existiert nicht");
        }

        $state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        if ($state->isFinal()) {
            JSONResponseHandler::throwError(400, "Angebot ist bereits abgeschlossen");
        }

        $offerNumber = (int) $data[0]["offer_number"];
        if ($offerNumber == 0) {
            $offerNumber = OfferNumberTracker::completeOffer($offerId);
            OrderHistory::add($offerId, $offerId, OrderHistory::TYPE_OFFER, OrderHistory::STATE_FINISHED, "Angebot abgeschlossen, Nr. $offerNumber vergeben");
        }

        JSONResponseHandler::sendResponse([
            "success" => true,
            "offerNumber" => $offerNumber,
        ]);
    }

    public static function rejectOffer(): void
    {
        $offerId = (int) Tools::get("offerId");
        $data = DBAccess::selectQuery("SELECT `state` FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::throwError(404, "Angebot existiert nicht");
        }

        $state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        if ($state->isFinal()) {
            JSONResponseHandler::throwError(400, "Angebot ist bereits abgeschlossen");
        }

        DBAccess::updateQuery("UPDATE offer SET `state` = :state WHERE id = :offerId;", [
            "state" => OfferState::Rejected->value,
            "offerId" => $offerId,
        ]);

        OrderHistory::add($offerId, $offerId, OrderHistory::TYPE_OFFER, OrderHistory::STATE_REJECTED, "Angebot abgelehnt");

        JSONResponseHandler::sendResponse([
            "success" => true,
        ]);
    }

    public static function sendOffer(): void
    {
        $offerId = (int) Tools::get("offerId");
        $data = DBAccess::selectQuery("SELECT customer_id FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::throwError(404, "Angebot existiert nicht");
        }

        $customerId = (int) $data[0]["customer_id"];
        $offer = new Angebot($offerId, $customerId);

        if ($offer->getState()->isFinal()) {
            JSONResponseHandler::throwError(400, "Angebot ist bereits abgeschlossen");
        }

        $email = $offer->getCustomerEmail();
        if ($email === false) {
            JSONResponseHandler::throwError(400, "Kunde hat keine E-Mail-Adresse hinterlegt");
        }

        $offerNumber = $offer->getOfferNumber();
        if ($offerNumber == 0) {
            $offerNumber = OfferNumberTracker::completeOffer($offerId);
            OrderHistory::add($offerId, $offerId, OrderHistory::TYPE_OFFER, OrderHistory::STATE_FINISHED, "Angebot abgeschlossen, Nr. $offerNumber vergeben");
        }

        $offerPDF = new OfferPDF($offerId, $customerId);
        $offerPDF->generate();
        $offerPDF->saveOutput();

        $sent = SendOfferController::handle([
            "email" => $email,
            "offerNumber" => $offerNumber,
            "attachment" => [$offerPDF->getOutputPath() => $offerPDF->getTitle()],
        ]);

        if ($sent) {
            OrderHistory::add($offerId, $offerId, OrderHistory::TYPE_OFFER, OrderHistory::STATE_SENT, "Angebot per E-Mail versendet");
        }

        JSONResponseHandler::sendResponse([
            "success" => $sent,
        ]);
    }

    /**
     * @param int $groupId gewählte Variante; 0 übernimmt nur die gemeinsamen Posten, wenn das Angebot
     *   Varianten hat (ohne Varianten werden alle Posten übernommen)
     */
    public static function attachToOrder(int $offerId, int $orderId, int $groupId = 0): void
    {
        $data = DBAccess::selectQuery("SELECT `state`, offer_number FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            return;
        }

        $state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        if ($state->isFinal()) {
            return;
        }

        $groups = OfferGroup::getForOffer($offerId);
        $group = array_find($groups, fn($g) => $g["id"] === $groupId);
        Posten::copyOfferItemsToOrder($offerId, $orderId, empty($groups) ? null : ($group["id"] ?? 0));

        $offerNumber = (int) $data[0]["offer_number"];
        if ($offerNumber == 0) {
            $offerNumber = OfferNumberTracker::completeOffer($offerId);
        }

        $variantInfo = $group !== null ? ", {$group["title"]}" : "";

        DBAccess::updateQuery("UPDATE offer SET `state` = :state, order_id = :orderId, accepted_group_id = :groupId WHERE id = :offerId;", [
            "state" => OfferState::Accepted->value,
            "orderId" => $orderId,
            "groupId" => $group["id"] ?? null,
            "offerId" => $offerId,
        ]);

        OrderHistory::add($offerId, $offerId, OrderHistory::TYPE_OFFER, OrderHistory::STATE_ACCEPTED, "Angebot angenommen$variantInfo, Auftrag #$orderId erstellt");
        OrderHistory::add($orderId, $orderId, OrderHistory::TYPE_ORDER, OrderHistory::STATE_ADDED, "Aus Angebot #$offerId erstellt (Angebotsnr. $offerNumber$variantInfo)");
    }

    /**
     * Das angenommene Angebot, aus dem ein Auftrag angelegt wurde.
     *
     * @return array{id: int, offerNumber: int, variant: string, customerReference: string}|null
     */
    public static function getAcceptedForOrder(int $orderId): ?array
    {
        $data = DBAccess::selectQuery("SELECT o.id, o.offer_number, o.customer_reference, g.title
            FROM offer o
            LEFT JOIN offer_group g ON g.id = o.accepted_group_id
            WHERE o.order_id = :orderId AND o.`state` = :state
            ORDER BY o.id DESC
            LIMIT 1", [
            "orderId" => $orderId,
            "state" => OfferState::Accepted->value,
        ]);

        if (empty($data)) {
            return null;
        }

        return [
            "id" => (int) $data[0]["id"],
            "offerNumber" => (int) $data[0]["offer_number"],
            "variant" => (string) ($data[0]["title"] ?? ""),
            "customerReference" => (string) ($data[0]["customer_reference"] ?? ""),
        ];
    }

    public static function getOfferTemplate(): void
    {
        $customerId = (int) Tools::get("customerId");
        if ($customerId == 0) {
            JSONResponseHandler::returnNotFound("No customer id given");
        }

        $offer = self::createNewOffer($customerId);
        self::sendOfferTemplate($offer);
    }

    public static function getExistingOfferTemplate(): void
    {
        $offerId = (int) Tools::get("offerId");

        $data = DBAccess::selectQuery("SELECT customer_id FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::returnNotFound("Angebot nicht gefunden");
        }

        $offer = new Angebot($offerId, (int) $data[0]["customer_id"]);
        self::sendOfferTemplate($offer);
    }

    private static function sendOfferTemplate(Angebot $offer): void
    {
        $services = DBAccess::selectQuery("SELECT Bezeichnung, Nummer, Aufschlag FROM leistung");
        $content = TemplateController::getTemplate("offer", [
            "offer" => $offer,
            "customer" => $offer->customer,
            "vehicles" => $offer->fahrzeuge,
            "customerId" => $offer->customerId,
            "services" => $services,
            "history" => OrderHistory::representOfferHistoryAsHTML($offer->offerId, 3, true),
            "wasSent" => $offer->wasSent(),
        ]);

        JSONResponseHandler::sendResponse([
            "content" => $content,
            "offerId" => $offer->getId(),
            "customerId" => $offer->customerId,
        ]);
    }

    public static function getOfferItems(): void
    {
        $offerId = (int) Tools::get("id");
        $items = Posten::getOfferItems($offerId);

        JSONResponseHandler::sendResponse(Posten::formatItemsForTable($items));
    }

    /**
     * Summen für die Übersicht unter den Posten, gerechnet wie im PDF:
     * gemeinsame Posten plus je Variante deren eigene Posten.
     *
     * @return array{shared: float, vatRate: float, groups: array<int, array{title: string, net: float}>}
     */
    public function getTotals(): array
    {
        $items = Posten::getOfferItems($this->offerId);
        $groups = OfferGroup::getForOffer($this->offerId);
        $groupMap = OfferGroup::getItemGroupMap($this->offerId);

        $groupSums = [];
        foreach ($groups as $group) {
            $groupSums[$group["id"]] = [
                "title" => $group["title"],
                "net" => 0.0,
            ];
        }

        $shared = 0.0;
        foreach ($items as $item) {
            $groupId = $groupMap[$item->getPostennummer()] ?? 0;
            if (isset($groupSums[$groupId])) {
                $groupSums[$groupId]["net"] += $item->bekommePreis();
            } else {
                $shared += $item->bekommePreis();
            }
        }

        $vatRaw = Settings::get('invoice.vatRate');

        return [
            "shared" => $shared,
            "vatRate" => is_numeric($vatRaw) ? (float) $vatRaw / 100.0 : 0.19,
            "groups" => array_values($groupSums),
        ];
    }

    public static function getSummary(): void
    {
        $offerId = (int) Tools::get("offerId");
        $data = DBAccess::selectQuery("SELECT customer_id FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::returnNotFound("Angebot nicht gefunden");
        }

        $offer = new Angebot($offerId, (int) $data[0]["customer_id"]);

        JSONResponseHandler::sendResponse([
            "template" => TemplateController::getTemplate("offerSummary", [
                "totals" => $offer->getTotals(),
            ]),
        ]);
    }

    public static function getPDF(): void
    {
        $offerId = (int) Tools::get("offerId");
        $customerId = (int) Tools::get("customerId");
        $offerPDF = new OfferPDF($offerId, $customerId);
        $offerPDF->generate();
        $offerPDF->generateOutput();
    }

    public static function setAddress(): void
    {
        $offerId = (int) Tools::get("offerId");
        $customerId = (int) Tools::get("customerId");
        $addressId = (int) Tools::get("addressId");

        if ($addressId !== 0 && !Address::hasAddress($customerId, $addressId)) {
            JSONResponseHandler::sendErrorResponse(400, "Adresse gehört nicht zum Kunden dieses Angebots.");
            return;
        }

        $query = "UPDATE offer SET address_id = :addressId WHERE id = :offerId AND customer_id = :customerId;";
        DBAccess::updateQuery($query, [
            "addressId" => $addressId,
            "offerId" => $offerId,
            "customerId" => $customerId,
        ]);

        JSONResponseHandler::returnOK();
    }

    /**
     * Speichert Angebotsdatum, Gültig bis, Leistungsdatum und die Referenz des Kunden.
     * Es wird nur das übergebene Feld geändert.
     */
    public static function setData(): void
    {
        $offerId = (int) Tools::get("offerId");
        $field = (string) Tools::get("field");
        $value = trim((string) Tools::get("value"));

        $columns = [
            "offerDate" => "creation_date",
            "validUntil" => "valid_until",
            "performanceDate" => "performance_date",
            "customerReference" => "customer_reference",
        ];

        if (!isset($columns[$field])) {
            JSONResponseHandler::sendErrorResponse(400, "Unbekanntes Feld");
            return;
        }

        $data = DBAccess::selectQuery("SELECT `state` FROM offer WHERE id = :offerId;", [
            "offerId" => $offerId,
        ]);

        if (empty($data)) {
            JSONResponseHandler::throwError(404, "Angebot existiert nicht");
        }

        $state = OfferState::tryFrom($data[0]["state"]) ?? OfferState::Open;
        if ($state->isFinal()) {
            JSONResponseHandler::throwError(400, "Angebot ist bereits abgeschlossen");
        }

        if ($field === "customerReference") {
            $value = mb_substr($value, 0, 64);
        } else if ($value !== "") {
            $date = \DateTime::createFromFormat("!Y-m-d", $value);
            if ($date === false || $date->format("Y-m-d") !== $value) {
                JSONResponseHandler::sendErrorResponse(400, "Ungültiges Datum");
                return;
            }
        } else if ($field !== "performanceDate") {
            JSONResponseHandler::sendErrorResponse(400, "Das Datum darf nicht leer sein");
            return;
        }

        $column = $columns[$field];
        DBAccess::updateQuery("UPDATE offer SET `$column` = :value WHERE id = :offerId;", [
            "value" => $value === "" ? null : $value,
            "offerId" => $offerId,
        ]);

        JSONResponseHandler::returnOK();
    }

    public static function setContact(): void
    {
        $offerId = (int) Tools::get("offerId");
        $customerId = (int) Tools::get("customerId");
        $contactId = (int) Tools::get("contactId");

        $query = "UPDATE offer SET contact_id = :contactId WHERE id = :offerId AND customer_id = :customerId;";
        DBAccess::updateQuery($query, [
            "contactId" => $contactId,
            "offerId" => $offerId,
            "customerId" => $customerId,
        ]);

        JSONResponseHandler::returnOK();
    }

    public static function handleAltNames(): void
    {
        $customerId = (int) Tools::get("customerId");
        $add = Tools::get("add");
        $edit = Tools::get("edit");
        $remove = Tools::get("remove");

        foreach (json_decode($add) as $text) {
            CustomerAltNames::add($customerId, $text);
        }

        foreach (json_decode($edit, true) as $editText) {
            CustomerAltNames::edit($customerId, (int) $editText["id"], $editText["text"]);
        }

        foreach (json_decode($remove) as $removeId) {
            CustomerAltNames::remove($customerId, (int) $removeId);
        }

        JSONResponseHandler::returnOK();
    }

    public static function getAltNamesTemplate(): void
    {
        $offerId = (int) Tools::get("offerId");
        $customerId = (int) Tools::get("customerId");

        $offer = new Angebot($offerId, $customerId);
        $altNames = $offer->getAltNames();

        $template = TemplateController::getTemplate("invoiceAltNames", [
            "altNames" => $altNames,
        ]);

        JSONResponseHandler::sendResponse([
            "template" => $template,
        ]);
    }
}
