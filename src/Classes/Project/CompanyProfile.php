<?php

namespace Src\Classes\Project;

use Src\Classes\Link;

class CompanyProfile
{

    /**
     * Summary of getCompanyDetails
     * @return array{
     * companyAddress: string|null,
     * companyBank: string|null,
     * companyBic: string|null,
     * companyCity: string|null,
     * companyCountry: string|null,
     * companyEmail: string|null,
     * companyIban: string|null,
     * companyImprint: string|null,
     * companyKontoinhaber: string|null,
     * companyName: string|null,
     * companyPhone: string|null,
     * companyUstIdNr: string|null,
     * companyWebsite: string|null,
     * companyZip: string|null}
     */
    public static function get(): array
    {
        return [
            "companyName" => Settings::get("company.name"),
            "companyAddress" => Settings::get("company.address"),
            "companyZip" => Settings::get("company.zip"),
            "companyCity" => Settings::get("company.city"),
            "companyCountry" => Settings::get("company.country"),
            "companyPhone" => Settings::get("company.phone"),
            "companyEmail" => Settings::get("company.email"),
            "companyWebsite" => Settings::get("company.website"),
            "companyImprint" => Settings::get("company.imprint"),
            "companyBank" => Settings::get("company.bank"),
            "companyIban" => Settings::get("company.IBAN"),
            "companyBic" => Settings::get("company.BIC"),
            "companyKontoinhaber" => Settings::get("company.Kontoinhaber"),
            "companyUstIdNr" => Settings::get("company.UstIdNr"),
        ];
    }

    public static function getLogo(): string
    {
        $default = ROOT . "public/assets/img/default_image.png";

        $image = Image::getLogo();
        if ($image == "") {
            return $default;
        }

        /* fehlt die Datei (z. B. Staging ohne Uploads), würde jede PDF-Erzeugung abbrechen */
        $path = Link::getFilePath($image, "upload");
        if (!is_file($path)) {
            error_log("Firmenlogo nicht gefunden: $path");
            return $default;
        }

        return $path;
    }
}
