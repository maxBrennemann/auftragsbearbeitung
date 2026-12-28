<?php

namespace Src\Classes\Pdf\TransactionPdf;

use Src\Classes\Project\Angebot;
use Src\Classes\Project\CompanyProfile;
use Src\Classes\Project\Config;
use Src\Classes\Project\OfferLayout;
use Src\Classes\Project\OfferNumberTracker;
use Src\Classes\Project\Posten;
use Src\Classes\Project\Settings;

class OfferPDF extends TransactionPDF
{
    private int $offerId;
    private int $customerId;
    private Angebot $offer;
    protected string $type = "offer";

    public function __construct(int $offerId, int $customerId)
    {
        parent::__construct("Angebot_" . $offerId, 0);
        $this->fileName = "Angebot_" . $offerId;
        $this->offerId = $offerId;
        $this->customerId = $customerId;
        $this->offer = new Angebot($offerId, $customerId);
        $this->customer = $this->offer->getCustomer();
        $this->addressId = $this->offer->getAddressId();
        $this->contactId = $this->offer->getContactId();
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function generate(): void
    {
        parent::generate();

        $this->SetTitle($this->getTitle());
        $this->SetSubject("Angebot");
        $this->SetKeywords("Angebot");

        $this->SetFont("helvetica", "", 12);
        $this->fillAddress($this->offer->getAltNames());

        $this->Image(CompanyProfile::getLogo(), 125, 46, 60);

        $this->setXY(125, 54);
        $this->setFontStretching(200);
        $this->SetFont("helvetica", "B", 17);
        $this->Cell(60, 20, "ANGEBOT", 0, 0, 'L', false, '', 2);
        $this->setFontStretching();

        $this->addTableHeader();
        $sums = $this->addOfferItems();

        $vatRaw = Settings::get('invoice.vatRate');
        $rate = is_numeric($vatRaw) ? (float) $vatRaw / 100.0 : 0.19;

        if (empty($sums["groups"])) {
            $this->ensureSpace(55);
            $this->ln();
            $this->addTotals($sums["shared"], $rate, "Angebotssumme:");
            return;
        }

        /* with variants every variant gets its own total (shared items included), shown side by side to compare */
        $rows = count($sums["groups"]);
        $this->ensureSpace(24 + 8 * $rows);
        $this->ln(6);
        $this->SetFont("helvetica", "B", 11);
        $this->Cell(70, 8, "Summen der Varianten", 'B');
        $this->Cell(30, 8, "Netto", 'B', 0, 'R');
        $this->Cell(30, 8, ($rate === 0.0) ? 'MwSt. 0%' : sprintf('%.0f%% MwSt.', $rate * 100), 'B', 0, 'R');
        $this->Cell(35, 8, "Angebotssumme", 'B', 0, 'R');
        $this->ln();

        foreach ($sums["groups"] as $group) {
            $net = $sums["shared"] + $group["sum"];
            $this->SetFont("helvetica", "", 11);
            $this->Cell(70, 8, $this->fitText($group["title"], 70), 'B');
            $this->Cell(30, 8, $this->formatPrice($net), 'B', 0, 'R');
            $this->Cell(30, 8, $this->formatPrice($net * $rate), 'B', 0, 'R');
            $this->SetFont("helvetica", "B", 11);
            $this->Cell(35, 8, $this->formatPrice($net * (1 + $rate)), 'B', 0, 'R');
            $this->ln();
        }

        if ($sums["shared"] > 0) {
            $this->SetFont("helvetica", "", 9);
            $this->Cell(165, 6, "Die Summen enthalten jeweils die gemeinsamen Posten (" . $this->formatPrice($sums["shared"]) . " netto).");
            $this->ln();
        }
        $this->SetFont("helvetica", "", 12);
    }

    /* cuts a single-line text so it fits into the given cell width */
    private function fitText(string $text, float $width): string
    {
        if ($this->GetStringWidth($text) <= $width - 2) {
            return $text;
        }

        while (mb_strlen($text) > 1 && $this->GetStringWidth($text . "…") > $width - 2) {
            $text = mb_substr($text, 0, -1);
        }

        return $text . "…";
    }

    /* starts a new page (with the table header) when the next block would run into the footer */
    private function ensureSpace(float $height): void
    {
        if ($this->GetY() + $height >= $this->pageHeight - $this->getEstimatedFooterHeight()) {
            $this->AddPage();
            $this->addTableHeader($this->topMargin);
            $this->ln(10);
        }
    }

    private function addTableHeader(int $y = 69): void
    {
        $validUntil = $this->offer->getValidUntil();
        $validUntilTimestamp = $validUntil ? strtotime($validUntil) : false;
        $validUntilFormatted = $validUntilTimestamp !== false ? date("d.m.Y", $validUntilTimestamp) : "-";

        $rows = [
            "Angebots-Nr:" => (string) $this->getOfferNumber(),
            "Datum:" => date("d.m.Y", (int) strtotime($this->offer->getOfferDate())),
            "Gültig bis:" => $validUntilFormatted,
        ];

        $performanceDate = $this->offer->getPerformanceDate();
        if ($performanceDate !== null) {
            $rows["Leistungsdatum:"] = date("d.m.Y", (int) strtotime($performanceDate));
        }

        $rows["Kunden-Nr.:"] = (string) $this->customer->getKundennummer();

        $customerReference = $this->offer->getCustomerReference();
        if ($customerReference !== "") {
            $rows["Ihre Referenz:"] = $customerReference;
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
                $this->Cell(30, 10, $this->fitText($value, 32), 0, 0, 'R');
            }
            $offset += 6;
        }

        $this->renderItemsTableHeader($y + 45);
    }

    private function getOfferNumber(): int
    {
        $offerNumber = $this->offer->getOfferNumber();
        if ($offerNumber == 0) {
            $offerNumber = OfferNumberTracker::peekNextOfferNumber();
        }

        return $offerNumber;
    }

    public function getOutputPath(): string
    {
        return Config::get("paths.generatedDir") . $this->fileName . ".pdf";
    }

    /**
     * Rendert Posten, Texte und Varianten in Dokumentreihenfolge.
     *
     * @return array{shared: float, groups: array<int, array{title: string, sum: float}>}
     *   shared: Summe der gemeinsamen Posten (ohne Variante), groups: Summe je Variante
     */
    private function addOfferItems(): array
    {
        $lineheight = 10;
        $positions = Posten::getOfferItems($this->offerId);
        $this->setXY(20, 124);
        $count = 1;
        $shared = 0.0;
        $groups = [];
        $currentGroup = 0;

        $offerLayout = new OfferLayout($this->offer);
        $mergedItems = $offerLayout->getOrderedOfferContent();

        foreach ($mergedItems as $entry) {
            $type = $entry["type"];
            $id = $entry["id"];
            $content = (string) $entry["content"];
            $addToOffset = 0;

            /* a variant ends with the first entry that is not one of its items */
            $entryGroup = $type === "item" ? (int) $entry["group"] : 0;
            if ($currentGroup > 0 && $entryGroup !== $currentGroup) {
                $this->addGroupSubtotal($groups[$currentGroup]["sum"]);
                $currentGroup = 0;
            }

            if ($type == "group") {
                $groups[$id] = [
                    "title" => $content,
                    "sum" => 0.0,
                ];
                $currentGroup = (int) $id;

                $this->ensureSpace(30);
                $this->ln(4);
                $this->SetFont("helvetica", "B", 12);
                $this->Cell(165, 8, $this->fitText($content, 165), 'B');
                $this->SetFont("helvetica", "", 12);
                $this->ln(10);
                continue;
            }

            if ($type == "item") {
                $p = array_find($positions, fn($p) => $p->getPostennummer() == $id);
                if ($p === null) {
                    continue;
                }

                if ($entryGroup > 0 && isset($groups[$entryGroup])) {
                    $groups[$entryGroup]["sum"] += $p->bekommePreis();
                } else {
                    $shared += $p->bekommePreis();
                }

                $addToOffset = $this->renderItemRow($p, $count);
                $count++;
            } else if ($type == "text") {
                $this->Cell(55, $lineheight, "");

                $heigth = $this->getStringHeight(70, $content);
                $addToOffset = $lineheight;

                if ($heigth >= $lineheight) {
                    $this->MultiCell(70, $lineheight, $content, '', 'L', false, 0, null, null, true, 0, false, true, 0, 'B', false);
                    $addToOffset = ceil($heigth);
                } else {
                    $this->Cell(70, $lineheight, $content);
                }
                $this->Cell(40, $lineheight, "");
                $this->ln($addToOffset);
            }

            /* 297: Din A4 Seitenhöhe, 35: Abstand von unten für die Fußzeile */
            if ($this->GetY() + $addToOffset >= 297 - 35) {
                $this->AddPage();
                $this->addTableHeader(25);
                $this->ln(10);
            }
        }

        if ($currentGroup > 0) {
            $this->addGroupSubtotal($groups[$currentGroup]["sum"]);
        }

        return [
            "shared" => $shared,
            "groups" => $groups,
        ];
    }

    private function addGroupSubtotal(float $sum): void
    {
        $this->ensureSpace(10);
        $this->Cell(85, 8, "");
        $this->SetFont("helvetica", "I", 10);
        $this->Cell(60, 8, "Summe der Variante (netto):", 'T');
        $this->Cell(20, 8, $this->formatPrice($sum), 'T', 0, 'R');
        $this->SetFont("helvetica", "", 12);
        $this->ln();
    }

    public function getTitle(): string
    {
        return "Angebot " . $this->offerId . " für " . $this->customer->getFirmenname() . " " . $this->customer->getName();
    }
}
