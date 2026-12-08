<?php

/*
 * dateien.typ war varchar(16): längere MIME-Typen wie application/msword (18 Zeichen) oder der DOCX-Typ (71 Zeichen)
 * ließen das Speichern scheitern, Word-Dateien konnten dadurch nie hochgeladen werden.
 * originalname war auf 200 Zeichen begrenzt, lange Dateinamen scheiterten genauso.
 */
return new class {

    private $queries = [
        "ALTER TABLE dateien MODIFY typ VARCHAR(255) NOT NULL;",
        "ALTER TABLE dateien MODIFY originalname VARCHAR(255) NOT NULL;",
    ];

    public function getQueries()
    {
        return $this->queries;
    }
};
