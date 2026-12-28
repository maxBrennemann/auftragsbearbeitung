<?php

namespace Src\Classes\Pdf\TransactionPdf;

use Src\Classes\Project\Angebot;
use Src\Classes\Project\CompanyProfile;
use Src\Classes\Project\Config;
use Src\Classes\Project\Posten;
use Src\Classes\Project\Settings;

/**
 * Auftragsbestätigung: bestätigt dem Kunden Umfang, Termin und (standardmäßig) Preis eines Auftrags.
 * Hat keinen eigenen Nummernkreis, Bezug ist die Auftragsnummer. Ohne Preise entspricht die
 * Postentabelle der des Lieferscheins.
 */
class OrderConfirmationPDF extends TransactionPDF
{
    protected string $type = "orderConfirmation";
    private bool $showPrices;
    /** @var array{id: int, offerNumber: int, variant: string, customerReference: string}|null */
    private ?array $offer;

    public function __construct(int $orderId, bool $showPrices = true)
    {
        parent::__construct("Auftragsbestaetigung_" . $orderId, $orderId);
        $this->fileName = "Auftragsbestaetigung_" . $orderId;
        $this->showPrices = $showPrices;
        $this->offer = Angebot::getAcceptedForOrder($orderId);
    }

    public function generate(): void
    {
        parent::generate();

        $this->SetTitle($this->getTitle());
        $this->SetSubject("Auftragsbestätigung");
        $this->SetKeywords("Auftragsbestätigung");

        $this->SetFont("helvetica", "", 12);
        $this->fillAddress();

        $this->Image(CompanyProfile::getLogo(), 125, 46, 60);

        $this->setXY(125, 54);
        $this->setFontStretching(130);
        $this->SetFont("helvetica", "B", 15);
        $this->Cell(60, 20, "AUFTRAGSBESTÄTIGUNG", 0, 0, 'L', false, '', 2);
        $this->setFontStretching();

        $infoHeight = $this->addInfoBlock();
        $this->addIntro(max(112, 69 + $infoHeight + 6));
        $net = $this->addItemsTable();

        if ($this->showPrices) {
            $this->ensureSpace(40);
            $this->ln();
            $vatRaw = Settings::get('invoice.vatRate');
            $rate = is_numeric($vatRaw) ? (float) $vatRaw / 100.0 : 0.19;
            $this->addTotals($net, $rate, "Auftragssumme:");
            $this->ln();
        }

        $this->addClosing();
    }

    /**
     * @return int Höhe des Infoblocks in mm
     */
    private function addInfoBlock(int $y = 69): int
    {
        $rows = [
            "Auftrags-Nr:" => (string) $this->order->getAuftragsnummer(),
            "Datum:" => date("d.m.Y"),
            "Kunden-Nr.:" => (string) $this->customer->getKundennummer(),
        ];

        if ($this->offer !== null && $this->offer["offerNumber"] > 0) {
            $rows["Angebots-Nr:"] = (string) $this->offer["offerNumber"];
        }

        /* null: Seitenzahl wird erst im Footer eingesetzt, siehe pageOfTotalCell() */
        $rows["Seite:"] = null;

        $this->SetFont("helvetica", "", 12);
        $offset = 0;
        foreach ($rows as $label => $value) {
            $this->setXY(125, $y + $offset);
            $this->Cell(30, 10, $label);
            if ($value === null) {
                $this->pageOfTotalCell(30, 10);
            } else {
                $this->Cell(30, 10, $value, 0, 0, 'R');
            }
            $offset += 6;
        }

        return $offset;
    }

    private function addIntro(int $y): void
    {
        $title = trim($this->order->getAuftragsbezeichnung());
        $subject = $title !== "" ? "„{$title}“" : "Nr. " . $this->order->getAuftragsnummer();

        $text = "Sehr geehrte Damen und Herren,\n\nvielen Dank für Ihren Auftrag. Hiermit bestätigen wir Ihnen den Auftrag $subject";
        if ($this->offer !== null && $this->offer["offerNumber"] > 0) {
            $text .= " auf Grundlage unseres Angebots Nr. " . $this->offer["offerNumber"];
            if ($this->offer["variant"] !== "") {
                $text .= " (" . $this->offer["variant"] . ")";
            }
        }
        $text .= " mit folgendem Umfang:";

        $this->setXY(20, $y);
        $this->SetFont("helvetica", "", 11);
        $this->MultiCell(165, 6, $text, 0, 'L');
        $this->SetFont("helvetica", "", 12);

        $this->renderItemsTableHeader((int) $this->GetY() + 2, $this->showPrices);
        $this->ln(12);
    }

    private function addItemsTable(): float
    {
        $positions = Posten::getOrderItems($this->orderId, true, 1);
        $count = 1;
        $sum = 0.0;

        foreach ($positions as $p) {
            $addToOffset = $this->renderItemRow($p, $count, $this->showPrices);
            $sum += $p->bekommePreis();
            $count++;

            /* 297: Din A4 Seitenhöhe, 35: Abstand von unten für die Fußzeile */
            if ($this->GetY() + $addToOffset >= 297 - 35) {
                $this->newPage();
            }
        }

        return $sum;
    }

    private function addClosing(): void
    {
        $lines = [];

        $deadline = $this->order->getDeadline();
        if ($deadline !== "") {
            $lines[] = "Vereinbarter Termin: " . date("d.m.Y", (int) strtotime($deadline));
        }

        $lines[] = "Bitte prüfen Sie die Angaben. Sollte etwas nicht Ihrer Bestellung entsprechen, geben Sie uns bitte umgehend Bescheid.";
        $lines[] = "Mit freundlichen Grüßen\n" . Settings::get("company.name");

        $text = implode("\n\n", $lines);
        $this->ensureSpace($this->getStringHeight(165, $text) + 8, false);
        $this->ln(6);
        $this->SetFont("helvetica", "", 11);
        $this->MultiCell(165, 6, $text, 0, 'L');
        $this->SetFont("helvetica", "", 12);
    }

    /* the items table header is only repeated while items or totals follow */
    private function newPage(bool $withTableHeader = true): void
    {
        $this->AddPage();
        $infoHeight = $this->addInfoBlock(25);

        if ($withTableHeader) {
            $this->renderItemsTableHeader(25 + 39, $this->showPrices);
            $this->ln(12);
        } else {
            $this->setXY(20, 25 + $infoHeight + 10);
        }
    }

    private function ensureSpace(float $height, bool $withTableHeader = true): void
    {
        if ($this->GetY() + $height >= $this->pageHeight - $this->getEstimatedFooterHeight()) {
            $this->newPage($withTableHeader);
        }
    }

    public function getShowPrices(): bool
    {
        return $this->showPrices;
    }

    public function getTitle(): string
    {
        return "Auftragsbestätigung zu Auftrag " . $this->order->getAuftragsnummer() . " für " . $this->customer->getFirmenname() . " " . $this->customer->getName();
    }

    public function getOutputPath(): string
    {
        return Config::get("paths.generatedDir") . $this->fileName . ".pdf";
    }
}
