<?php

namespace Src\Classes\Controller;

use Src\Classes\Mail\Mailer;
use Src\Classes\Mail\Templates\OrderConfirmationMailTemplate;

class SendOrderConfirmationController
{
    /**
     * @param array{email: string, orderNumber: int, attachment?: array<string, string>} $confirmationData
     * @return bool
     */
    public static function handle(array $confirmationData): bool
    {
        $mailer = new Mailer();
        $template = OrderConfirmationMailTemplate::build($confirmationData);
        $attachment = $confirmationData["attachment"] ?? null;

        return $mailer->send(
            $confirmationData["email"],
            $template["subject"],
            $template["html"],
            $attachment,
            $template["plain"]
        );
    }
}
