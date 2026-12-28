<?php

return new class {

    private $queries = [
        "CREATE TABLE IF NOT EXISTS `login_attempts` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `attempt_key` CHAR(64) NOT NULL,
            `attempted_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `attempt_key_time` (`attempt_key`, `attempted_at`)
        ) ENGINE = InnoDB;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
