<?php

date_default_timezone_set('Europe/Berlin');
define('ROOT', realpath(__DIR__ . '/../') . '/');

/* TCPDF 7 lädt Schriften nur als JSON-Definitionen; tc-lib-pdf-font liefert sie nicht mit (target/fonts wird per "make fonts" erzeugt), daher liegen die Core-Fonts im Repo */
define('K_PATH_FONTS', ROOT . 'src/Classes/Pdf/fonts/');

require_once ROOT . "vendor/autoload.php";
use Symfony\Component\Dotenv\Dotenv;

$dotenv = new Dotenv();
$dotenv->load(ROOT . ".env");

use Src\Classes\Project\Config;
Config::load(ROOT . "src/config.php");

/* TCPDF 7 liest und schreibt lokal nur in erlaubten Verzeichnissen (Temp, Arbeitsverzeichnis, ...); unter PHP-FPM ist
 * das Arbeitsverzeichnis public/, daher Uploads (Logo) und generierte PDFs freigeben. Muss vor dem Laden von TCPDF stehen. */
define('K_ALLOWED_PATHS', array_values(array_filter([
    ...array_values(Config::getGroup("paths.uploadDir")),
    Config::get("paths.generatedDir"),
], "is_string")));
Config::loadLanguages();

require_once ROOT . "src/global-functions.php";
