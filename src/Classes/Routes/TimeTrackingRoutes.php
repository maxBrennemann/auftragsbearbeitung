<?php

namespace Src\Classes\Routes;

use MaxBrennemann\PhpUtilities\Router\Routes;

class TimeTrackingRoutes extends Routes
{
    /**
     * Feste Pfade müssen vor "/time-tracking/{id}" stehen, der Router nimmt den ersten Treffer.
     *
     * @uses \Src\Classes\Controller\TimeTrackingController::showTimeTracking()
     * @uses \Src\Classes\Controller\TimeTrackingController::showTimeTrackingOverview()
     * @uses \Src\Classes\Controller\TimeTrackingController::getEntry()
     * @uses \Src\Classes\Controller\TimeTrackingController::getActiveEntry()
     * @uses \Src\Classes\Controller\TimeTrackingController::getOptions()
     * @uses \Src\Classes\Controller\TimeTrackingController::getActivities()
     * @uses \Src\Classes\Controller\TimeTrackingController::getProjects()
     * @uses \Src\Classes\Controller\TimeTrackingController::getOrderEntries()
     * @uses \Src\Classes\Controller\TimeTrackingController::getReport()
     * @uses \Src\Classes\Controller\TimeTrackingController::getReportOptions()
     * @uses \Src\Classes\Controller\TimeTrackingController::getOpenTime()
     */
    protected static $getRoutes = [
        "/time-tracking/current-user" => [\Src\Classes\Controller\TimeTrackingController::class, "showTimeTracking"],
        "/time-tracking/overview" => [\Src\Classes\Controller\TimeTrackingController::class, "showTimeTrackingOverview"],
        "/time-tracking/active" => [\Src\Classes\Controller\TimeTrackingController::class, "getActiveEntry"],
        "/time-tracking/options" => [\Src\Classes\Controller\TimeTrackingController::class, "getOptions"],
        "/time-tracking/activities" => [\Src\Classes\Controller\TimeTrackingController::class, "getActivities"],
        "/time-tracking/projects" => [\Src\Classes\Controller\TimeTrackingController::class, "getProjects"],
        "/time-tracking/order/{orderId}" => [\Src\Classes\Controller\TimeTrackingController::class, "getOrderEntries"],
        "/time-tracking/report" => [\Src\Classes\Controller\TimeTrackingController::class, "getReport"],
        "/time-tracking/report-options" => [\Src\Classes\Controller\TimeTrackingController::class, "getReportOptions"],
        "/time-tracking/open" => [\Src\Classes\Controller\TimeTrackingController::class, "getOpenTime"],
        "/time-tracking/{id}" => [\Src\Classes\Controller\TimeTrackingController::class, "getEntry"],
    ];

    /**
     * @uses \Src\Classes\Controller\TimeTrackingController::addEntry()
     * @uses \Src\Classes\Controller\TimeTrackingController::startTimer()
     * @uses \Src\Classes\Controller\TimeTrackingController::createEntry()
     * @uses \Src\Classes\Controller\TimeTrackingController::pauseTimer()
     * @uses \Src\Classes\Controller\TimeTrackingController::resumeTimer()
     * @uses \Src\Classes\Controller\TimeTrackingController::stopTimer()
     * @uses \Src\Classes\Controller\TimeTrackingController::cancelTimer()
     * @uses \Src\Classes\Controller\TimeTrackingController::assignEntry()
     * @uses \Src\Classes\Controller\TimeTrackingController::saveActivity()
     * @uses \Src\Classes\Controller\TimeTrackingController::saveProject()
     * @uses \Src\Classes\Controller\TimeTrackingController::transferToOrder()
     */
    protected static $postRoutes = [
        "/time-tracking/add" => [\Src\Classes\Controller\TimeTrackingController::class, "addEntry"],
        "/time-tracking/start" => [\Src\Classes\Controller\TimeTrackingController::class, "startTimer"],
        "/time-tracking/entries" => [\Src\Classes\Controller\TimeTrackingController::class, "createEntry"],
        "/time-tracking/{id}/pause" => [\Src\Classes\Controller\TimeTrackingController::class, "pauseTimer"],
        "/time-tracking/{id}/resume" => [\Src\Classes\Controller\TimeTrackingController::class, "resumeTimer"],
        "/time-tracking/{id}/stop" => [\Src\Classes\Controller\TimeTrackingController::class, "stopTimer"],
        "/time-tracking/{id}/cancel" => [\Src\Classes\Controller\TimeTrackingController::class, "cancelTimer"],
        "/time-tracking/{id}/assign" => [\Src\Classes\Controller\TimeTrackingController::class, "assignEntry"],
        "/time-tracking/activities" => [\Src\Classes\Controller\TimeTrackingController::class, "saveActivity"],
        "/time-tracking/projects" => [\Src\Classes\Controller\TimeTrackingController::class, "saveProject"],
        "/time-tracking/order/{orderId}/transfer" => [\Src\Classes\Controller\TimeTrackingController::class, "transferToOrder"],
    ];

    /**
     * @uses \Src\Classes\Controller\TimeTrackingController::editEntry()
     * @uses \Src\Classes\Controller\TimeTrackingController::saveActivity()
     * @uses \Src\Classes\Controller\TimeTrackingController::saveProject()
     */
    protected static $putRoutes = [
        "/time-tracking/activities/{id}" => [\Src\Classes\Controller\TimeTrackingController::class, "saveActivity"],
        "/time-tracking/projects/{id}" => [\Src\Classes\Controller\TimeTrackingController::class, "saveProject"],
        "/time-tracking/{id}" => [\Src\Classes\Controller\TimeTrackingController::class, "editEntry"],
    ];

    /**
     * @uses \Src\Classes\Controller\TimeTrackingController::deleteEntry()
     */
    protected static $deleteRoutes = [
        "/time-tracking/{id}" => [\Src\Classes\Controller\TimeTrackingController::class, "deleteEntry"],
    ];
}
