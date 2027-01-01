<?php

namespace Src\Classes\Project;

use Src\Classes\Link;
use Src\Classes\Controller\TemplateController;
use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use MaxBrennemann\PhpUtilities\Tools;

class Kunde
{
    private int $kundennummer = 0;
    private string $vorname = "";
    private string $nachname = "";
    private string $firmenname = "";
    private string $strasse = "";
    private string $hausnummer = "";
    private int $postleitzahl = 0;
    private string $ort = "";
    private string $zusatz = "";
    private string $email = "";
    private string $invoiceEmail = "";
    private string $telefonFestnetz = "";
    private string $telefonMobil = "";
    private string $website = "";
    private string $fax = "";
    private string $note = "";

    /** @var Address[] */
    private array $addresses = [];

    public function __construct(int $kundennummer)
    {
        $data = DBAccess::selectQuery("SELECT * 
			FROM kunde
			LEFT JOIN `address` ON address.id = kunde.id_address_primary 
			WHERE Kundennummer = :customerId;", [
            "customerId" => $kundennummer,
        ]);

        if (empty($data)) {
            throw new \Exception("Customer id does not exist or cannot be found");
        }

        $data = $data[0];

        $this->kundennummer = (int) $data["Kundennummer"];
        $this->vorname = $data["Vorname"] ?? "";
        $this->nachname = $data["Nachname"] ?? "";
        $this->firmenname = $data["Firmenname"] ?? "";
        $this->strasse = $data["strasse"] ?? "";
        $this->hausnummer = $data["hausnr"] ?? "";
        $this->postleitzahl = (int) $data["plz"];
        $this->ort = $data["ort"] ?? "";
        $this->zusatz = $data["zusatz"] ?? "";
        $this->email = $data["Email"] ?? "";
        $this->invoiceEmail = $data["invoice_email"] ?? "";
        $this->telefonFestnetz = $data["TelefonFestnetz"] ?? "";
        $this->telefonMobil = $data["TelefonMobil"] ?? "";
        $this->website = $data["Website"] ?? "";
        $this->fax = $data["fax"] ?? "";
        $this->note = $data["note"] ?? "";
    }

    public function getKundennummer(): int
    {
        return $this->kundennummer;
    }

    public function getVorname(): string
    {
        return $this->vorname;
    }

    public function getNachname(): string
    {
        return $this->nachname;
    }

    public function getFirmenname(): string
    {
        return $this->firmenname;
    }

    public function getAlternativeName(): string
    {
        if ($this->firmenname != "") {
            return $this->firmenname;
        }

        return $this->getName();
    }

    public function getFrontOfficeName(): string
    {
        $name = $this->getAlternativeName();
        $name = trim($name);
        if ($name == "") {
            return "Zum Kunden";
        }
        return $name;
    }

    public function getStrasse(int $id = 0): string
    {
        if ($id != 0) {
            $this->loadAddresses();

            if (array_key_exists($id, $this->addresses)) {
                return $this->addresses[$id]->getStrasse();
            } else {
                return "";
            }
        }

        return $this->strasse;
    }

    public function getHausnummer(int $id = 0): string
    {
        if ($id != 0) {
            $this->loadAddresses();
            if (array_key_exists($id, $this->addresses)) {
                return $this->addresses[$id]->getHausnummer();
            } else {
                return "";
            }
        }

        return $this->hausnummer;
    }

    public function getPostleitzahl(int $id = 0): string
    {
        $plz = $this->postleitzahl;

        if ($id != 0) {
            $this->loadAddresses();
            if (array_key_exists($id, $this->addresses)) {
                $plz = (string) $this->addresses[$id]->getPostleitzahl();
            } else {
                $plz = "";
            }
        }

        if ($plz == 0) {
            return "";
        }

        return (string) $plz;
    }

    public function getOrt(int $id = 0): string
    {
        if ($id != 0) {
            $this->loadAddresses();
            if (array_key_exists($id, $this->addresses)) {
                return $this->addresses[$id]->getOrt();
            } else {
                return "";
            }
        }
        return $this->ort;
    }

    /**
     * Adresszusatz (zweite Adresszeile, z. B. "c/o", Abteilung, Hinterhaus) der Hauptadresse bzw. der Adresse $id
     */
    public function getZusatz(int $id = 0): string
    {
        if ($id != 0) {
            $this->loadAddresses();
            if (array_key_exists($id, $this->addresses)) {
                return $this->addresses[$id]->getZusatz();
            }
            return "";
        }

        return $this->zusatz;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getInvoiceEmail(): string
    {
        return $this->invoiceEmail;
    }

    public function getWebsite(): string
    {
        return $this->website;
    }

    public function getName(): string
    {
        return $this->getVorname() . " " . $this->getNachname();
    }

    public function getTelefonFestnetz(): string
    {
        return $this->telefonFestnetz;
    }

    public function getTelefonMobil(): string
    {
        return $this->telefonMobil;
    }

    public function getFax(): string
    {
        return $this->fax;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getOrderIds(): array
    {
        $query = "SELECT Auftragsnummer FROM auftrag WHERE Kundennummer = :kdnr ORDER BY Auftragsnummer DESC";
        $data = DBAccess::selectQuery($query, [
            "kdnr" => $this->kundennummer
        ]);

        return $data;
    }

    public function getOrderCards(): string
    {
        $data = $this->getOrderIds();
        $orders = [];

        foreach ($data as $row) {
            $order = new Auftrag((int) $row["Auftragsnummer"]);
            $orders[] = $order->getOrderCardData();
        }

        return TemplateController::getTemplate("orderCard", [
            "orders" => $orders,
        ]);
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getContactPersons(): array
    {
        $query = "SELECT a.Nummer AS id, a.Vorname AS firstName, a.Nachname AS lastName, a.Email AS email
			FROM ansprechpartner a 
			WHERE a.Kundennummer = :kdnr";
        $data = DBAccess::selectQuery($query, [
            "kdnr" => $this->getKundennummer(),
        ]);

        return $data;
    }

    public function getNotizen(): string
    {
        return $this->note;
    }

    private function loadAddresses(): void
    {
        if ($this->addresses != null) {
            return;
        }

        $addresses = Address::loadAllAddresses($this->kundennummer);
        foreach ($addresses as $address) {
            $newAddress = Address::loadAddress((int) $address["id"]);
            $this->addresses[$address["id"]] = $newAddress;
        }
    }

    public static function addAddress(int $id_customer, string $strasse, string $hausnummer, int $postleitzahl, string $ort, string $zusatz, string $land, int $art = 3): Address
    {
        return Address::createNewAddress($id_customer, $strasse, $hausnummer, $postleitzahl, $ort, $zusatz, $land, $art);
    }

    public static function addCustomer(): void
    {
        /* insert customer data */
        $query = "INSERT INTO kunde (Firmenname, Anrede, Vorname, Nachname, Email, TelefonFestnetz, TelefonMobil, Website, note) VALUES (:firmenname, :anrede, :vorname, :nachname, :email, :telfestnetz, :telmobil, :website, :note)";

        $customerId = DBAccess::insertQuery($query, [
            "firmenname" => Tools::get("customerName") ?? "",
            "anrede" => (int) Tools::get("anrede"),
            "vorname" => Tools::get("prename") ?? "",
            "nachname" => Tools::get("surname") ?? "",
            "email" => Tools::get("companyemail") ?? "",
            "telfestnetz" => Tools::get("telfestnetz") ?? "",
            "telmobil" => Tools::get("telmobil") ?? "",
            "website" => Tools::get("website") ?? "",
            "note" => Tools::get("notes"),
        ]);

        /* insert address data */
        $query = "INSERT INTO `address` (id_customer, strasse, hausnr, plz, ort, zusatz, country) VALUES (:id_customer, :strasse, :hausnr, :plz, :ort, :zusatz, :country)";

        $addressId = DBAccess::insertQuery($query, [
            "id_customer" => $customerId,
            "strasse" => Tools::get("street"),
            "hausnr" => Tools::get("houseNumber"),
            "plz" => (int) Tools::get("plz"),
            "ort" => Tools::get("city"),
            "zusatz" => trim((string) (Tools::get("addressAddition") ?? "")),
            "country" => Tools::get("country"),
        ]);

        /* update customer data */
        DBAccess::updateQuery("UPDATE kunde SET id_address_primary = :addressId WHERE Kundennummer = :customerId", [
            "addressId" => $addressId,
            "customerId" => $customerId,
        ]);

        /* insert ansprechpartner data */
        if (Tools::get("type") == "company") {
            $query = "INSERT INTO ansprechpartner (Kundennummer, Vorname, Nachname, Email, Durchwahl, Mobiltelefonnummer) VALUES (:customerId, :vorname, :nachname, :email, :durchwahl, :mobiltelefonnummer)";
            DBAccess::insertQuery($query, [
                "customerId" => $customerId,
                "vorname" => Tools::get("contactPrename"),
                "nachname" => Tools::get("contactSurname"),
                "email" => Tools::get("emailaddress"),
                "durchwahl" => Tools::get("phoneExtension"),
                "mobiltelefonnummer" => Tools::get("mobileNumber"),
            ]);
        }

        $link = Link::getPageLink("kunde");
        $link .= "?id=" . $customerId;

        JSONResponseHandler::sendResponse([
            "status" => "success",
            "link" => $link,
        ]);
    }

    public static function updateCustomer(): void
    {
        $query = "UPDATE kunde SET
				Vorname = :prename,
				Nachname = :lastname,
				Firmenname = :companyname,
				Email = :email,
                invoice_email = :invoiceEmail,
				Website = :website,
				TelefonFestnetz = :phoneLandline,
				TelefonMobil = :phoneMobile,
				Fax = :fax
			WHERE Kundennummer = :id;";
        DBAccess::updateQuery($query, [
            "prename" => Tools::get("prename") ?? "",
            "lastname" => Tools::get("lastname") ?? "",
            "companyname" => Tools::get("companyname") ?? "",
            "email" => Tools::get("email") ?? "",
            "invoiceEmail" => Tools::get("invoiceEmail") ?? "",
            "website" => Tools::get("website"),
            "phoneLandline" => Tools::get("phoneLandline") ?? "",
            "phoneMobile" => Tools::get("phoneMobile") ?? "",
            "fax" => Tools::get("fax"),
            "id" => (int) Tools::get("id"),
        ]);
        JSONResponseHandler::returnOK();
    }

    /**
     * @return Kunde[]
     */
    public static function getAllCustomerOverviews(): array
    {
        $query = "SELECT Kundennummer FROM kunde ORDER BY CONCAT(Firmenname, Nachname);";
        $data = DBAccess::selectQuery($query);

        $customers = [];
        foreach ($data as $row) {
            $id = (int) $row["Kundennummer"];
            $customers[] = new Kunde($id);
        }

        return $customers;
    }

    /**
     * @return string[]
     */
    public static function getContacts(int $customerId): array
    {
        $contacts = DBAccess::selectQuery("SELECT Nummer AS id, Vorname AS firstName, Nachname AS lastName, Email AS email
			FROM ansprechpartner
			WHERE Kundennummer = :kdnr", [
            "kdnr" => $customerId,
        ]);
        $formattedContacts = [];

        foreach ($contacts as $contact) {
            $id = (int) $contact["id"];
            $formattedContacts[$id] = $contact["firstName"] . " " . $contact["lastName"];

            if (!empty($contact["email"])) {
                $formattedContacts[$id] .= ", " . $contact["email"];
            }
        }

        return $formattedContacts;
    }

    public static function getColors(): void
    {
        $query = "SELECT Auftragsnummer as id_order, color_name, hex_value, short_name, producer
			FROM color, color_auftrag, auftrag 
			WHERE Kundennummer = :kdnr 
				AND color.id = color_auftrag.id_color 
				AND color_auftrag.id_auftrag = Auftragsnummer";
        $data = DBAccess::selectQuery($query, [
            "kdnr" => Tools::get("id"),
        ]);

        $data = Color::convertHex($data);
        JSONResponseHandler::sendResponse($data);
    }

    public static function delete(): void
    {
        $query = "SELECT Auftragsnummer FROM auftrag WHERE Kundennummer = :kdnr";
        $orders = DBAccess::selectQuery($query, [
            "kdnr" => (int) Tools::get("id"),
        ]);

        if (empty($orders)) {
            DBAccess::updateQuery("DELETE FROM kunde WHERE Kundennummer = :kdnr", [
                "kdnr" => (int) Tools::get("id"),
            ]);
            JSONResponseHandler::returnOK();
        } else {
            JSONResponseHandler::throwError(400, "customer has orders");
        }
    }

    public static function setNote(): void
    {
        $id = Tools::get("id");
        $note = Tools::get("note");
        DBAccess::updateQuery("UPDATE kunde SET note = :note WHERE Kundennummer = :customerId", [
            "note" => $note,
            "customerId" => $id,
        ]);
        JSONResponseHandler::returnOK();
    }

    public static function addVehicle(): void
    {
        $id = Tools::get("id");
        $licensePlate = Tools::get("licensePlate");
        $name = Tools::get("name");
        $orderId = (int) Tools::get("orderId");

        $vehicleId = DBAccess::insertQuery("INSERT INTO fahrzeuge (Kennzeichen, Fahrzeug, Kundennummer) VALUES (:licensePlate, :name, :id)", [
            "licensePlate" => $licensePlate,
            "name" => $name,
            "id" => $id,
        ]);

        DBAccess::insertQuery("INSERT INTO fahrzeuge_auftraege (id_fahrzeug, id_auftrag) VALUES (:vehicleId, :orderId)", [
            "vehicleId" => $vehicleId,
            "orderId" => $orderId
        ]);

        OrderHistory::add($orderId, $vehicleId, OrderHistory::TYPE_VEHICLE, OrderHistory::STATE_ADDED);

        JSONResponseHandler::sendResponse([
            "id" => $vehicleId,
        ]);
    }
}
