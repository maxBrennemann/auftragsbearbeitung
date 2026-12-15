<?php

/*
 * Zeiterfassung → Zeitposten im Auftrag.
 * posten_id zeigt auf den Zeitposten, in den ein Eintrag übernommen wurde. Solange er gesetzt ist,
 * ist der Eintrag gesperrt (nicht löschen, nicht umhängen). Wird der Posten gelöscht, setzt der
 * Fremdschlüssel posten_id zurück und der Eintrag ist wieder frei.
 */
return new class {

    private $queries = [
        "ALTER TABLE `user_timetracking`
            ADD `posten_id` INT(11) NULL DEFAULT NULL AFTER `is_billable`,
            ADD CONSTRAINT `fk_timetracking_posten` FOREIGN KEY (`posten_id`) REFERENCES `posten` (`Postennummer`) ON DELETE SET NULL;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
