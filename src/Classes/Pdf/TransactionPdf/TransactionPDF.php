<?php

namespace Src\Classes\Pdf\TransactionPdf;

use Src\Classes\Pdf\PDFGenerator;
use Src\Classes\Pdf\PDFTexts;
use Src\Classes\Project\Auftrag;
use Src\Classes\Project\CompanyProfile;
use Src\Classes\Project\Kunde;
use Src\Classes\Project\Leistung;
use Src\Classes\Project\ProduktPosten;
use Src\Classes\Project\Zeit;

class TransactionPDF extends PDFGenerator
{
    /** @var string */
    protected $title;

    /** @var array<string, string> */
    protected array $companyDetails;

    protected Auftrag $order;
    protected Kunde $customer;

    protected int $orderId;
    protected int $addressId = 0;
    protected int $contactId = 0;

    protected int $bottomMargin = 30;
    protected string $type = "transaction";

    /** @var array<int, list<array{x: float, y: float, width: float, height: float, family: string, style: string, size: float}>> */
    private array $pageOfTotalCells = [];

    public function __construct(string $title, int $orderId)
    {
        parent::__construct($title);
        $this->title = $title;

        $this->orderId = $orderId;
        $this->order = new Auftrag($orderId);

        /* orderId <= 0 means there is no underlying Auftrag yet (e.g. an Angebot) - subclasses are
         * responsible for setting $this->customer themselves in that case */
        if ($orderId > 0) {
            $this->customer = new Kunde($this->order->getKundennummer());
        }

        $this->companyDetails = CompanyProfile::get();
    }

    public function generate(): void
    {
        $this->setPrintHeader(false);

        $this->SetLineStyle([
            "width" => 0.25,
            "color" => [0, 0, 0],
        ]);

        $this->setFooterFont([PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA]);
        $this->SetFooterMargin(PDF_MARGIN_FOOTER);

        $this->AddPage();

        $this->setCellPaddings(1, 1, 1, 1);
        $this->setCellMargins(0, 0, 0, 0);
        $this->setMargins(20, 45, 20, true);

        $this->SetFont("helvetica", "", 8);
        $address = "<p>" . $this->companyDetails["companyImprint"] . "</p>";
        $this->writeHTMLCell(0, 10, 20, 44, $address);
    }

    public function save(): void {}

    /**
     * @param array<int, array<mixed>> $altNames
     * @return void
     */
    protected function fillAddress(array $altNames = []): void
    {
        $lines = $this->getAddressLines($altNames);

        /*
         * Bis zu fünf Zeilen (Firma, Name, Adresszusatz, Straße, Ort) stehen im gewohnten 8-mm-Raster.
         * Bei mehr Zeilen (z. B. viele alternative Kopfzeilen) wird das Raster gestaucht, damit die letzte
         * Zeile wie bisher spätestens bei 81 mm beginnt: der Block bleibt im Sichtfenster und endet vor dem
         * Infoblock/der Postentabelle (frühester Folgeinhalt ab 108 mm).
         */
        $lineheight = 10;
        $step = 8.0;
        $fontSize = 12.0;
        if (count($lines) > 5) {
            $step = 32 / (count($lines) - 1);
            $fontSize = max(8.0, min(12.0, $step / 0.3528 / 1.25));
        }

        $this->SetFont("helvetica", "", $fontSize);
        foreach ($lines as $index => $line) {
            $this->setXY(20, 49 + $index * $step);
            /* stretch 1: zu lange Zeilen werden horizontal gestaucht statt in die rechte Spalte zu laufen */
            $this->Cell(85, $lineheight, $line, 0, 0, 'L', false, '', 1);
        }
        $this->SetFont("helvetica", "", 12);

        $this->Line(20, 105, 25, 105, [
            "width" => 0.4,
            "color" => [0, 0, 0],
        ]);
    }

    /**
     * Zeilen des Empfängerblocks: Namenszeilen (Firma/Name oder die alternativen Kopfzeilen des Kunden),
     * danach Adresszusatz (nur wenn gesetzt), Straße und Ort.
     *
     * @param array<int, array<mixed>> $altNames
     * @return list<string>
     */
    protected function getAddressLines(array $altNames = []): array
    {
        $lines = [];

        if (count($altNames) != 0) {
            foreach ($altNames as $altName) {
                $lines[] = (string) $altName["text"];
            }
        } else {
            $firma = $this->customer->getFirmenname();
            if ($firma != "") {
                $lines[] = $firma;
            }

            if ($this->customer->getNachname() != "" && $this->customer->getVorname() != "") {
                $lines[] = $this->customer->getName();
            }
        }

        $zusatz = trim($this->customer->getZusatz($this->addressId));
        if ($zusatz !== "") {
            $lines[] = $zusatz;
        }

        $lines[] = $this->customer->getStrasse($this->addressId) . " " . $this->customer->getHausnummer($this->addressId);
        $lines[] = $this->customer->getPostleitzahl($this->addressId) . " " . $this->customer->getOrt($this->addressId);

        return $lines;
    }

    protected function renderItemsTableHeader(int $y, bool $showPrices = true): void
    {
        $this->setXY(20, $y);
        $this->SetFont("helvetica", "B", 12);
        $this->Cell(15, 10, 'Pos.', 'B');
        $this->Cell(20, 10, 'Menge', 'B');
        $this->Cell(20, 10, 'MEH', 'B');
        $this->Cell($showPrices ? 70 : 120, 10, 'Bezeichnung', 'B');

        if ($showPrices) {
            $this->Cell(20, 10, 'E-Preis', 'B');
            $this->Cell(20, 10, 'G-Preis', 'B');
        }

        $this->SetFont("helvetica", "", 12);
    }

    /* returns the consumed line height so callers can track their own page-break offset */
    protected function renderItemRow(Leistung|ProduktPosten|Zeit $p, int $count, bool $showPrices = true): float
    {
        $lineheight = 10;

        $this->Cell(15, $lineheight, (string) $count);
        $this->Cell(20, $lineheight, $p->getQuantityFormatted());
        $this->Cell(20, $lineheight, $p->getEinheit());

        $descriptionWidth = $showPrices ? 70 : 120;
        if ($showPrices && $p->getOhneBerechnung() == true) {
            $descriptionWidth = 50;
        }

        $height = $this->getStringHeight($descriptionWidth, $p->getDescription());
        $addToOffset = $lineheight;

        if ($height >= $lineheight) {
            $this->MultiCell($descriptionWidth, $lineheight, $p->getDescription(), '', 'L', false, 0, null, null, true, 0, false, true, 0, 'B', false);
            $addToOffset = (float) ceil($height);
        } else {
            $this->Cell($descriptionWidth, $lineheight, $p->getDescription());
        }

        if ($showPrices) {
            if ($p->getOhneBerechnung() == true) {
                $this->SetFont("helvetica", "", 6);
                $this->Cell(20, $lineheight, "Ohne Berechnung");
                $this->SetFont("helvetica", "", 12);
            }

            $this->Cell(20, $lineheight, $p->bekommeEinzelPreis_formatted());
            $this->Cell(20, $lineheight, $p->bekommePreis_formatted(), 0, 0, 'R');
        }

        $this->ln($addToOffset);

        return $addToOffset;
    }

    /**
     * Zwischensumme, MwSt. und Gesamtsumme rechtsbündig unter der Postentabelle.
     */
    protected function addTotals(float $net, float $rate, string $totalLabel): void
    {
        $this->Cell(85, 10, "");
        $this->SetFont("helvetica", "B", 12);
        $this->Cell(60, 10, 'Zwischensumme:', 'T');
        $this->SetFont("helvetica", "", 12);
        $this->Cell(20, 10, $this->formatPrice($net), 'T', 0, 'R');

        $this->ln();
        $this->Cell(85, 10, "");
        $this->SetFont("helvetica", "B", 12);
        $label = ($rate === 0.0) ? 'MwSt. 0%:' : sprintf('%.0f%% MwSt.:', $rate * 100);
        $this->Cell(60, 10, $label, 'B');
        $this->SetFont("helvetica", "", 12);
        $this->Cell(20, 10, $this->formatPrice($net * $rate), 'B', 0, 'R');

        $this->ln();
        $this->Cell(85, 10, "");
        $this->SetFont("helvetica", "B", 12);
        $this->Cell(60, 10, $totalLabel, 'B');
        $this->SetFont("helvetica", "", 12);
        $this->Cell(20, 10, $this->formatPrice($net * (1 + $rate)), 'B', 0, 'R');
    }

    protected function formatPrice(float $value): string
    {
        return number_format($value, 2, ',', '') . ' €';
    }

    protected function getEstimatedFooterHeight(): int
    {
        $texts = PDFTexts::get($this->type);
        $addToOffset = 0;
        $lineheight = 10;
        $this->SetFont("helvetica", "", 10);

        foreach ($texts as $text) {
            $height = $this->getStringHeight(0, $text);

            if ($height >= $lineheight) {
                $addToOffset += (int) ceil($height);
            } else {
                $addToOffset += $lineheight;
            }
        }

        return $this->bottomMargin + $addToOffset;
    }

    /**
     * Gibt "<Seite> von <Gesamt>" als Zelle an der aktuellen Position aus.
     * TCPDF 7 kennt die Seitenzahl erst beim Schließen des Dokuments und ersetzt den Platzhalter
     * von getAliasNbPages() nur in Header/Footer, nicht im Seiteninhalt. Daher wird die Zelle hier nur
     * reserviert und in Footer() gefüllt, der pro Seite mit bekannter Gesamtzahl aufgerufen wird.
     */
    protected function pageOfTotalCell(float $width, float $height): void
    {
        $this->pageOfTotalCells[$this->PageNo()][] = [
            "x" => $this->GetX(),
            "y" => $this->GetY(),
            "width" => $width,
            "height" => $height,
            "family" => $this->getFontFamily(),
            "style" => $this->getFontStyle(),
            "size" => $this->getFontSizePt(),
        ];

        $this->Cell($width, $height, "", 0, 0, 'R');
    }

    private function renderPageOfTotalCells(): void
    {
        /* Position sichern: Footer() misst Texthöhen mit Breite 0, also ab der aktuellen X-Position */
        $x = $this->GetX();
        $y = $this->GetY();

        foreach ($this->pageOfTotalCells[$this->PageNo()] ?? [] as $cell) {
            $this->SetFont($cell["family"], $cell["style"], $cell["size"]);
            $this->setXY($cell["x"], $cell["y"]);
            $this->Cell($cell["width"], $cell["height"], $this->PageNo() . " von " . $this->getAliasNbPages(), 0, 0, 'R');
        }

        $this->setXY($x, $y);
    }

    public function Footer(): void
    {
        $this->renderPageOfTotalCells();

        $texts = PDFTexts::get($this->type);
        $addToOffset = 0;
        $lineheight = 10;
        $this->SetFont("helvetica", "", 10);

        foreach ($texts as $text) {
            $height = $this->getStringHeight(0, $text);

            if ($height >= $lineheight) {
                $this->SetY(-$this->bottomMargin - ceil($height));
                $this->MultiCell(0, $lineheight, $text, '', 'L', false, 0, null, null, true, 0, false, true, 0, 'B', false);
                $addToOffset = +ceil($height);
            } else {
                $this->SetY(-$this->bottomMargin - $lineheight);
                $this->Cell(0, $lineheight, $text);
                $addToOffset += $lineheight;
            }

            $this->SetY(-$this->bottomMargin + $addToOffset);
        }

        $this->SetY(-$this->bottomMargin);
        $this->SetFont('helvetica', 'B', 8);

        $this->Cell(0, 00, "Seite " . $this->getAliasNumPage() . "/" . $this->getAliasNbPages(), 0, 1, 'C', false, '', 0, false, 'T', 'M');

        $this->Cell(0, 0, $this->companyDetails["companyImprint"], 0, 1, 'C', false, '', 0, false, 'T', 'M');

        $this->Cell(0, 0, "Tel.: " . $this->companyDetails["companyPhone"] . " USt-ID-Nr. " . $this->companyDetails["companyUstIdNr"], 0, 1, 'C', false, '', 0, false, 'T', 'M');

        $this->Cell(0, 0, "Bankverbindung: " . $this->companyDetails["companyBank"], 0, 1, 'C', false, '', 0, false, 'T', 'M');

        $this->Cell(0, 0, "IBAN: " . $this->companyDetails["companyIban"] . " BIC: " . $this->companyDetails["companyBic"] . " Kontoinhaber: " . $this->companyDetails["companyKontoinhaber"], 0, 1, 'C', false, '', 0, false, 'T', 'M');

        $this->Cell(0, 0, 'Es gelten unsere Allgemeinen Geschäftsbedingungen (siehe ' . $this->companyDetails["companyWebsite"] . ')', 0, 1, 'C', false, '', 0, false, 'T', 'M');

        $this->Cell(0, 0, 'Die Ware bleibt bis zur vollständigen Bezahlung unser Eigentum.', 0, 1, 'C', false, '', 0, false, 'T', 'M');
    }
}
