<?php

namespace Src\Classes\Routes;

use MaxBrennemann\PhpUtilities\Router\Routes;

class OrderItemRoutes extends Routes
{
    /**
     * @uses Classes\Project\Zeit::empty()
     * @uses Classes\Project\Auftrag::getOrderItems()
     * @uses Classes\Project\Auftrag::getInvoicePostenTableAjax()
     * @uses Classes\Project\Zeit::get()
     * @uses Classes\Project\Leistung::get()
     *
     * @uses Classes\Project\Angebot::getOfferTemplate()
     * @uses Classes\Project\Angebot::getExistingOfferTemplate()
     * @uses Classes\Project\Angebot::getOfferItems()
     *
     * @uses Classes\Project\Zeit::get()
     * @uses Classes\Project\Leistung::get()
     */
    protected static $getRoutes = [
        "/order-items/{id}/table" => [\Src\Classes\Project\Zeit::class, "empty"],
        "/order-items/{id}/all" => [\Src\Classes\Project\Auftrag::class, "getOrderItems"],
        "/order-items/{id}/time/{itemId}" => [\Src\Classes\Project\Zeit::class, "get"],
        "/order-items/{id}/service/{itemId}" => [\Src\Classes\Project\Leistung::class, "get"],
        "/order-items/{id}/invoice" => [\Src\Classes\Project\Auftrag::class, "getInvoicePostenTableAjax"],

        "/order-items/offer/template/{customerId}" => [\Src\Classes\Project\Angebot::class, "getOfferTemplate"],
        "/order-items/offer/{offerId}/edit" => [\Src\Classes\Project\Angebot::class, "getExistingOfferTemplate"],
        "/order-items/offer/{id}/all" => [\Src\Classes\Project\Angebot::class, "getOfferItems"],

        "/order-items/times/{itemId}" => [\Src\Classes\Project\Zeit::class, "get"],
        "/order-items/services/{itemId}" => [\Src\Classes\Project\Leistung::class, "get"],
    ];

    /**
     * @uses Classes\Project\Zeit::add()
     * @uses Classes\Project\Leistung::add()
     * @uses Classes\Project\Zeit::addToOffer()
     * @uses Classes\Project\Leistung::addToOffer()
     * @uses Classes\Project\Posten::addFiles()
     */
    protected static $postRoutes = [
        "/order-items/{id}/times" => [\Src\Classes\Project\Zeit::class, "add"],
        "/order-items/{id}/services" => [\Src\Classes\Project\Leistung::class, "add"],
        /* {type}: time/service/product aus der Postentabelle (invoiceItems.ts), für die Zuordnung egal */
        "/order-items/{type}/{itemId}/add-files" => [\Src\Classes\Project\Posten::class, "addFiles"],

        "/order-items/offer/{id}/times" => [\Src\Classes\Project\Zeit::class, "addToOffer"],
        "/order-items/offer/{id}/services" => [\Src\Classes\Project\Leistung::class, "addToOffer"],
    ];

    /**
     * @uses Classes\Project\Zeit::update()
     * @uses Classes\Project\Leistung::update()
     * @uses Classes\Project\Zeit::updateInOffer()
     * @uses Classes\Project\Leistung::updateInOffer()
     * @uses Classes\Project\Posten::updateOrderPositions()
     * @uses Classes\Project\Posten::updateOfferPositions()
     */
    protected static $putRoutes = [
        "/order-items/{id}/times/{itemId}" => [\Src\Classes\Project\Zeit::class, "update"],
        "/order-items/{id}/services/{itemId}" => [\Src\Classes\Project\Leistung::class, "update"],

        "/order-items/offer/{id}/times/{itemId}" => [\Src\Classes\Project\Zeit::class, "updateInOffer"],
        "/order-items/offer/{id}/services/{itemId}" => [\Src\Classes\Project\Leistung::class, "updateInOffer"],

        "/order-items/{id}/positions" => [\Src\Classes\Project\Posten::class, "updateOrderPositions"],
        "/order-items/offer/{id}/positions" => [\Src\Classes\Project\Posten::class, "updateOfferPositions"],
    ];

    /**
     * @uses Classes\Project\Posten::delete()
     */
    protected static $deleteRoutes = [
        "/order-items/time/{itemId}" => [\Src\Classes\Project\Posten::class, "delete"],
        "/order-items/service/{itemId}" => [\Src\Classes\Project\Posten::class, "delete"],
        "/order-items/posten/{itemId}" => [\Src\Classes\Project\Posten::class, "delete"],
    ];
}
