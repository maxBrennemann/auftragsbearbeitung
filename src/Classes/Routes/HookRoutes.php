<?php

namespace Src\Classes\Routes;

use MaxBrennemann\PhpUtilities\Router\Routes;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use Src\Classes\Controller\AccessTokenController;
use Src\Classes\Controller\LoginThrottle;
use Src\Classes\ResourceManager;

class HookRoutes extends Routes
{

    public static function handleRequest(string $route): void
    {
        LoginThrottle::check("token");

        $token = ResourceManager::getBearerToken();
        if (!AccessTokenController::isValid($token)) {
            LoginThrottle::registerFailure("token");
            ResourceManager::outputHeaderJSON();
            JSONResponseHandler::throwError(401, "Unauthorized API access");
        }

        parent::handleRequest($route);
    }

    /**
     * @uses \Src\Classes\Project\InvoiceHelper::setInvoicePaidExternal()
     */
    protected static $getRoutes = [
        "/hooks/invoice" => [\Src\Classes\Project\InvoiceHelper::class, "setInvoicePaidExternal"],
    ];

    /**
     * @uses \Src\Classes\Project\InvoiceHelper::setInvoicePaidExternal()
     */
    protected static $postRoutes = [
        "/hooks/invoice" => [\Src\Classes\Project\InvoiceHelper::class, "setInvoicePaidExternal"],
    ];

    protected static $putRoutes = [];

    protected static $deleteRoutes = [];
}
