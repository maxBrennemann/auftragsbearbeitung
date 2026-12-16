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
Config::loadLanguages();

require_once ROOT . "src/global-functions.php";
