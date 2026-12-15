<?php

/*
 * Zeiterfassung läuft serverseitig statt über localStorage (Startzeit ging bei Gerätewechsel verloren).
 * - Ein Eintrag hat einen Status: running | paused | stopped. Solange er läuft, ist stopped_at NULL.
 * - Pausen werden über Abschnitte abgebildet: user_timetracking_segment hält jeden Arbeitsabschnitt (von/bis),
 *   die Dauer eines Eintrags ist die Summe seiner Abschnitte.
 * - Bestehende Einträge bekommen genau einen Abschnitt (started_at bis stopped_at).
 * - is_pending wurde nie benutzt und entfällt.
 */
return new class {

    private $queries = [
        "ALTER TABLE `user_timetracking`
            MODIFY `stopped_at` DATETIME NULL DEFAULT NULL,
            MODIFY `duration_ms` INT(11) NOT NULL DEFAULT 0,
            MODIFY `task` VARCHAR(128) NOT NULL DEFAULT '',
            ADD `status` ENUM('running', 'paused', 'stopped') NOT NULL DEFAULT 'stopped' AFTER `stopped_at`,
            DROP COLUMN `is_pending`,
            ADD INDEX `idx_user_status` (`user_id`, `status`);",
        "CREATE TABLE `user_timetracking_segment` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `entry_id` INT(11) NOT NULL,
            `started_at` DATETIME NOT NULL,
            `stopped_at` DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_entry` (`entry_id`),
            CONSTRAINT `fk_timetracking_segment_entry` FOREIGN KEY (`entry_id`) REFERENCES `user_timetracking` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;",
        "INSERT INTO `user_timetracking_segment` (`entry_id`, `started_at`, `stopped_at`)
            SELECT `id`, `started_at`, `stopped_at` FROM `user_timetracking`;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
