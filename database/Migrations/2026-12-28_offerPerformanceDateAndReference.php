<?php

/**
 * Angebote bekommen ein optionales Leistungsdatum (geplanter Ausführungstermin) und die
 * Anfrage-/Bestellnummer des Kunden, beides wird nur im PDF gedruckt, wenn es gesetzt ist.
 */
return new class () {
    private $queries = [
        "ALTER TABLE `offer` ADD `performance_date` DATE NULL AFTER `valid_until`, ADD `customer_reference` VARCHAR(64) NULL AFTER `performance_date`;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
