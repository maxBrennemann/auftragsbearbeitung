<?php

namespace Src\Classes\Controller;

use MaxBrennemann\PhpUtilities\DBAccess;
use Src\Classes\Link;
use Src\Classes\Project\Config;

class FileController
{
    public static function getPath(string $resourceName): ?string
    {
        $baseDir = Config::get('paths.uploadDir.default');
        $subDir1 = substr($resourceName, 0, 2);
        $subDir2 = substr($resourceName, 2, 2);

        $filePath = $baseDir . $subDir1 . '/' . $subDir2 . '/' . $resourceName;

        if (file_exists($filePath)) {
            return $filePath;
        }

        return null;
    }

    /**
     * removes the physical file and its `dateien` row once no
     * junction table (order/product/vehicle/line-item) references it anymore
     */
    public static function deleteIfUnused(int $fileId): void
    {
        $junctionTables = [
            "dateien_auftraege" => "id_datei",
            "dateien_produkte" => "id_datei",
            "dateien_fahrzeuge" => "id_datei",
            "dateien_posten" => "id_file",
        ];

        foreach ($junctionTables as $table => $column) {
            $result = DBAccess::selectQuery("SELECT COUNT(*) AS count FROM $table WHERE $column = :fileId", [
                "fileId" => $fileId,
            ]);

            if ((int) $result[0]["count"] > 0) {
                return;
            }
        }

        $file = DBAccess::selectQuery("SELECT dateiname FROM dateien WHERE id = :fileId", [
            "fileId" => $fileId,
        ]);

        if (count($file) > 0) {
            $filePath = FileController::getPath($file[0]["dateiname"]);
            if ($filePath !== null) {
                unlink($filePath);
            }
        }

        DBAccess::deleteQuery("DELETE FROM dateien WHERE id = :fileId", [
            "fileId" => $fileId,
        ]);
    }

    /**
     * Datei-Zelle für Dateitabellen (Auftrag, Produkt): Vorschaubild bzw. Datei-Symbol und Name als Link.
     */
    public static function renderTableCell(string $storedName, string $originalName): string
    {
        $filePath = self::getPath($storedName);
        $isImage = $filePath !== null
            && @exif_imagetype($filePath) !== false
            && @getimagesize($filePath) !== false;

        return TemplateController::getTemplate("tableFile", [
            "f" => [
                "type" => $isImage ? "image" : "file",
                "link" => Link::getUploadResourceLink($storedName, $originalName),
                "alt" => $originalName,
                "name" => $originalName,
                "file" => $storedName,
            ],
        ]);
    }

    /**
     * Uploaddatum „07.01.2026, 10:43“: bricht bei Platzmangel nur zwischen Datum und Uhrzeit um.
     */
    public static function renderDateCell(string $date): string
    {
        return implode(" ", array_map(
            fn (string $part) => "<span class=\"whitespace-nowrap\">" . htmlspecialchars($part, ENT_QUOTES) . "</span>",
            preg_split("/(?<=,) /", $date) ?: [$date]
        ));
    }

    /**
     * Gemeinsame Spaltenstile für Dateitabellen (TableGenerator-Optionen).
     *
     * @return array{styles: array<string, mixed>}
     */
    public static function tableOptions(): array
    {
        return [
            "styles" => [
                "table" => [
                    "className" => ["w-full"],
                ],
                "key" => [
                    "Datei" => ["min-w-40"],
                    "Typ" => ["whitespace-nowrap"],
                    // umbrechen nur, wenn der Dateibereich (#showFilePrev, @container) schmal ist
                    "Uploaddatum" => ["whitespace-nowrap", "@max-lg:whitespace-normal"],
                    "Aktionen" => ["text-right"],
                ],
            ],
        ];
    }
}
