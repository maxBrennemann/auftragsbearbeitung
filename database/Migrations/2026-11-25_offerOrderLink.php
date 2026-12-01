<?php

/**
 * Verknüpft ein angenommenes Angebot mit dem daraus angelegten Auftrag (bisher stand das nur als
 * Text im Verlauf). Die Auftragsbestätigung nennt damit das zugrunde liegende Angebot.
 *
 * accepted_group_id hält die angenommene Variante fest (NULL, wenn das Angebot keine Varianten hat).
 * Bestehende Verknüpfungen werden aus dem Verlaufseintrag "Aus Angebot #<id> erstellt" übernommen.
 */
return new class () {
    private $queries = [
        "ALTER TABLE `offer` ADD `order_id` INT NULL AFTER `customer_id`, ADD `accepted_group_id` INT NULL AFTER `order_id`, ADD INDEX `order_id` (`order_id`);",
        "UPDATE offer o
            JOIN history h ON h.`type` = 5 AND h.alternative_text LIKE CONCAT('Aus Angebot #', o.id, ' erstellt%')
            SET o.order_id = h.orderid
            WHERE o.order_id IS NULL;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
