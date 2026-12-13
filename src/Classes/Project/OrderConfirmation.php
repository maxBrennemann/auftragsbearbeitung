<?php

namespace Src\Classes\Project;

use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use MaxBrennemann\PhpUtilities\Tools;
use Src\Classes\Controller\ActionLock;
use Src\Classes\Controller\SendOrderConfirmationController;
use Src\Classes\Pdf\TransactionPdf\OrderConfirmationPDF;

/**
 * Auftragsbestätigung zu einem Auftrag, wahlweise mit oder ohne Preise. Kein eigener Nummernkreis,
 * Bezug ist die Auftragsnummer; das PDF wird bei jedem Abruf neu erzeugt.
 */
class OrderConfirmation
{
    private static function showPrices(): bool
    {
        return (string) Tools::get("prices") !== "0";
    }

    public static function getPDF(): void
    {
        $orderId = (int) Tools::get("id");
        $pdf = new OrderConfirmationPDF($orderId, self::showPrices());

        $pdf->generate();
        $pdf->generateOutput($pdf->getTitle());
    }

    public static function send(): void
    {
        $orderId = (int) Tools::get("id");
        $showPrices = self::showPrices();

        ActionLock::acquireOrFail("order-confirmation-send", $orderId);

        try {
            $order = new Auftrag($orderId);
        } catch (\Exception $e) {
            JSONResponseHandler::throwError(404, "Auftrag nicht gefunden");
        }

        $customer = new Kunde($order->getKundennummer());
        $email = $customer->getEmail() !== "" ? $customer->getEmail() : $customer->getInvoiceEmail();
        if ($email === "") {
            JSONResponseHandler::throwError(400, "Kunde hat keine E-Mail-Adresse hinterlegt");
        }

        $pdf = new OrderConfirmationPDF($orderId, $showPrices);
        $pdf->generate();
        $pdf->saveOutput();

        $sent = SendOrderConfirmationController::handle([
            "email" => $email,
            "orderNumber" => $orderId,
            "attachment" => [
                $pdf->getOutputPath() => $pdf->getTitle() . ".pdf",
            ],
        ]);

        if (!$sent) {
            JSONResponseHandler::throwError(500, "Die Auftragsbestätigung konnte nicht versendet werden");
        }

        $variant = $showPrices ? "" : " (ohne Preise)";
        OrderHistory::add($orderId, $orderId, OrderHistory::TYPE_ORDER, OrderHistory::STATE_SENT, "Auftragsbestätigung$variant per E-Mail an $email versendet");

        JSONResponseHandler::sendResponse([
            "status" => "success",
        ]);
    }
}
