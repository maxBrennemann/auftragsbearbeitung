<?php

/**
 * Leistungsdatum zusätzlich als Hinweis „entspricht dem Rechnungsdatum“ statt eines konkreten
 * Tages. Bestehende Rechnungen behalten ihren Typ (date/week), ihr Ausdruck ändert sich nicht.
 */
return new class () {

    private $queries = [
        "ALTER TABLE `invoice`
            MODIFY `performance_date_type` ENUM('date','week','invoice_date') NOT NULL DEFAULT 'date';",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
