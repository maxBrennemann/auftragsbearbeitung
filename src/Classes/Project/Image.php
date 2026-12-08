<?php

namespace Src\Classes\Project;

use InvalidArgumentException;
use Src\Classes\Link;
use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;

class Image
{
    private int $imageId = 0;
    private string $url = "";

    public function __construct(int $id)
    {
        if ($id <= 0) {
            throw new InvalidArgumentException("Id $id is not a valid image id.");
        }

        $fileData = DBAccess::selectQuery("SELECT dateiname FROM dateien WHERE id = :id", [
            "id" => $id,
        ]);

        $fileName = $fileData["0"]["dateiname"];

        $this->url = Link::getResourcesShortLink($fileName, "upload");
        $this->imageId = $id;
    }

    public function getImageId(): int
    {
        return $this->imageId;
    }

    public function getImageURL(): string
    {
        return $this->url;
    }

    /**
     * Platzhalterbild für Einträge ohne eigenes Bild. Ohne Datenbankeintrag, deshalb am Konstruktor vorbei
     * (der wirft bei IDs <= 0).
     */
    public static function setDefault(): Image
    {
        $img = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $img->url = Link::getDefaultImage();
        return $img;
    }

    public static function getLogo(): string
    {
        $logoId = Settings::get("company.logoId");

        if ($logoId == null) {
            return "";
        }

        $query = "SELECT dateiname FROM dateien WHERE id = :id";
        $data = DBAccess::selectQuery($query, [
            "id" => $logoId,
        ]);

        return $data[0]["dateiname"] ?? "";
    }

    public static function addLogo(): void
    {
        $uploadHandler = new UploadHandler("default", [
            "image/png",
            "image/jpg",
            "image/jpeg",
        ], 25000000, 1);
        $fileData = $uploadHandler->uploadMultiple();

        if (count($fileData) == 0) {
            $uploadHandler->sendResponse([]);
        }

        $logoId = (int) $fileData[0]["id"];
        Settings::set("company.logoId", $logoId);

        $uploadHandler->sendResponse($fileData, [
            "logoId" => $fileData[0]["id"],
            "file" => Link::getResourcesShortLink($fileData[0]["saved_name"], "upload"),
        ]);
    }

    public static function addFavicon(): void
    {
        /* nur Formate, die GD unten auch verarbeiten kann; ICO/SVG wurden früher angenommen und scheiterten danach */
        $uploadHandler = new UploadHandler("default", [
            "image/png",
            "image/jpg",
            "image/jpeg",
            "image/webp",
        ], 25000000, 1);
        $fileData = $uploadHandler->uploadMultiple();

        if (count($fileData) == 0) {
            $uploadHandler->sendResponse([]);
        }

        $uploadedFile = Config::get("paths.uploadDir.default") . $fileData[0]["storage_path"];
        $targetDir = ROOT . "public/assets/img/";

        $src = match ($fileData[0]["mime_type"]) {
            "image/jpeg", "image/jpg" => imagecreatefromjpeg($uploadedFile),
            "image/png" => imagecreatefrompng($uploadedFile),
            "image/webp" => imagecreatefromwebp($uploadedFile),
            default => false,
        };

        if ($src === false) {
            JSONResponseHandler::throwError(422, "Das Bild konnte nicht gelesen werden.");
        }

        $process = function ($src, $size, $destPath) {
            $new = imagecreatetruecolor($size, $size);

            imagealphablending($new, false);
            imagesavealpha($new, true);

            $width = imagesx($src);
            $height = imagesy($src);

            imagecopyresampled($new, $src, 0, 0, 0, 0, $size, $size, $width, $height);
            imagepng($new, $destPath, 9);
            /* kein imagedestroy(): seit PHP 8.0 ohne Wirkung, seit 8.5 veraltet (Warnung landete sonst in der JSON-Antwort) */
        };

        try {
            $process($src, 32,  $targetDir . "favicon.png");
            $process($src, 32,  $targetDir . "favicon.ico");
            $process($src, 180, $targetDir . "apple-touch-icon.png");
        } catch (\Throwable $e) {
            JSONResponseHandler::throwError(500, "Das Favicon konnte nicht erzeugt werden.");
        }

        /* „file“ zeigt die Einstellungsseite als neue Vorschau an */
        $uploadHandler->sendResponse($fileData, [
            "file" => Link::getResourcesShortLink("favicon.png", "img") . "?" . time(),
        ]);
    }

    public static function deleteLogo(): void
    {
        $logoId = Settings::get("company.logoId");
        if ($logoId) {
            DBAccess::deleteQuery("DELETE FROM dateien WHERE id = :id", [
                "id" => $logoId,
            ]);
            Settings::set("company.logoId", null);
        }

        JSONResponseHandler::sendResponse(["status" => "success"]);
    }

    public static function deleteFavicon(): void
    {
        $targetDir = ROOT . "public/assets/img/";
        $defaults = [
            "favicon.png" => "default_favicon.png",
            "favicon.ico" => "default_favicon.ico",
            "apple-touch-icon.png" => "default_apple_touch_icon.png",
        ];

        foreach ($defaults as $file => $default) {
            $src = $targetDir . $default;
            $dest = $targetDir . $file;
            if (is_file($src)) {
                copy($src, $dest);
            }
        }

        JSONResponseHandler::sendResponse(["status" => "success"]);
    }
}
