<?php

/*
 * Zeiterfassung zuordnen: Kunde, Auftrag, Projekt (z. B. interne Arbeit) und Tätigkeit.
 * - time_activity: in den Einstellungen gepflegte Tätigkeiten; der Stundensatz hängt an der Tätigkeit
 *   (leer = invoice.defaultWage), is_billable ist die Vorgabe für neue Einträge.
 * - time_project: Projekte, optional mit Kunde; ohne Kunde sind es interne Projekte.
 * - user_timetracking bekommt die Zuordnung und ein eigenes "abrechenbar"-Kennzeichen.
 *   Kunde und Auftrag ohne Fremdschlüssel, weil kunde/auftrag alte Tabellen sind und dort hart gelöscht wird.
 */
return new class {

    private $queries = [
        "CREATE TABLE `time_activity` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(64) NOT NULL,
            `hourly_rate` DECIMAL(10, 2) NULL DEFAULT NULL,
            `is_billable` TINYINT(1) NOT NULL DEFAULT 1,
            `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
        "CREATE TABLE `time_project` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(128) NOT NULL,
            `customer_id` INT(11) NULL DEFAULT NULL,
            `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_customer` (`customer_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
        "ALTER TABLE `user_timetracking`
            ADD `customer_id` INT(11) NULL DEFAULT NULL AFTER `user_id`,
            ADD `order_id` INT(11) NULL DEFAULT NULL AFTER `customer_id`,
            ADD `project_id` INT(11) NULL DEFAULT NULL AFTER `order_id`,
            ADD `activity_id` INT(11) NULL DEFAULT NULL AFTER `project_id`,
            ADD `is_billable` TINYINT(1) NOT NULL DEFAULT 0 AFTER `activity_id`,
            ADD INDEX `idx_customer` (`customer_id`),
            ADD INDEX `idx_order` (`order_id`),
            ADD CONSTRAINT `fk_timetracking_project` FOREIGN KEY (`project_id`) REFERENCES `time_project` (`id`) ON DELETE SET NULL,
            ADD CONSTRAINT `fk_timetracking_activity` FOREIGN KEY (`activity_id`) REFERENCES `time_activity` (`id`) ON DELETE SET NULL;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
