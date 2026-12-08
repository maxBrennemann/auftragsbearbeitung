<?php

namespace Src\Classes\Mail\Templates;

use Src\Classes\Project\Settings;

class OrderConfirmationMailTemplate
{
    /**
     * @param array{email: string, orderNumber: int, attachment?: array<string, string>} $confirmationData
     * @return array{html: string, plain: string, subject: string}
     */
    public static function build(array $confirmationData): array
    {
        $orderNumber = $confirmationData["orderNumber"];
        $subject = "Auftragsbestätigung zu Ihrem Auftrag Nr. {$orderNumber}";
        $companyName = Settings::get("company.name");
        $htmlBody = "
            <p>Sehr geehrte Damen und Herren,</p>
            <p>vielen Dank für Ihren Auftrag. Anbei erhalten Sie unsere Auftragsbestätigung zu Auftrag <strong>Nr. {$orderNumber}</strong>.</p>
            <p>Bitte prüfen Sie die Angaben und melden Sie sich, falls etwas nicht Ihrer Bestellung entspricht.</p>
            <p>Mit freundlichen Grüßen, <br>{$companyName}</p>
            <img src=\"cid:logo\" width=\"120\" alt=\"{$companyName} Logo\" style=\"margin-top:8px;\">
        ";

        return [
            "subject" => $subject,
            "html" => $htmlBody,
            "plain" => strip_tags($htmlBody),
        ];
    }
}
