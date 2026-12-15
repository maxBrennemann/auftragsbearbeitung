<?php

/**
 * Angebotsvarianten: ein Angebot kann Posten in Varianten gruppieren ("Variante A", "Variante B").
 * Posten ohne offer_group_id sind gemeinsame Posten und gehören zu jeder Variante. Die Varianten
 * selbst sind Einträge der Dokument-Reihenfolge (document_layout, content_type 'group'), damit sie
 * zusammen mit Texten und gemeinsamen Posten sortiert werden können.
 */
return new class () {
    private $queries = [
        "CREATE TABLE offer_group (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_id INT NOT NULL,
            title VARCHAR(128) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY offer_id (offer_id)
        );",
        "ALTER TABLE `posten` ADD `offer_group_id` INT NULL AFTER `offer_id`;",
        "ALTER TABLE `document_layout` MODIFY `content_type` ENUM('item', 'text', 'vehicle', 'group') NOT NULL;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
