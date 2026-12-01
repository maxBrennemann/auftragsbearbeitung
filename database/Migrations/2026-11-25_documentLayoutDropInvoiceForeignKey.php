<?php

use MaxBrennemann\PhpUtilities\DBAccess;

/**
 * Nachzügler zu 2026-08-20_documentTextAndLayout.php: Auf Datenbanken, auf denen eine frühere
 * Fassung dieser Migration gelaufen ist, hängt an document_layout noch der FOREIGN KEY auf
 * invoice(id) und der alte UNIQUE-Index `invoice_id`. Damit scheitert jede Angebots-Zeile, deren
 * document_id (= offer.id) keiner Rechnungs-Id entspricht; die Reihenfolge von Angeboten wurde dann
 * stillschweigend nicht gespeichert.
 *
 * Beides wird nur entfernt, wenn es noch existiert, die Migration ist also auch auf bereits
 * korrekten Datenbanken unschädlich.
 */
return new class () {
    /** @var array<int, string> */
    private array $queries = [];

    public function __construct()
    {
        $foreignKeys = DBAccess::selectQuery("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_layout' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
        foreach ($foreignKeys as $foreignKey) {
            $this->queries[] = "ALTER TABLE `document_layout` DROP FOREIGN KEY `{$foreignKey["CONSTRAINT_NAME"]}`;";
        }

        $legacyIndex = DBAccess::selectQuery("SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'document_layout' AND INDEX_NAME = 'invoice_id'
            LIMIT 1");
        if (!empty($legacyIndex)) {
            $this->queries[] = "ALTER TABLE `document_layout` DROP INDEX `invoice_id`;";
        }

        /* UpgradeManager expects at least one query per migration file */
        if (empty($this->queries)) {
            $this->queries[] = "SELECT 1;";
        }
    }

    public function getQueries()
    {
        return $this->queries;
    }
};
