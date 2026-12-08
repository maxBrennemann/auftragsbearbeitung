<?php

namespace Src\Classes\Project;

use Src\Classes\Protocol;
use MaxBrennemann\PhpUtilities\DBAccess;
use MaxBrennemann\PhpUtilities\JSONResponseHandler;
use RuntimeException;

class UploadHandler
{
    private string $uploadBaseDir;

    /** @var string[] */
    private array $allowedMimeTypes = [];
    private int $maxFileSize = 25000000;
    private int $fileUploadLimit = 0;

    /** @var list<string> Gründe, warum einzelne Dateien nicht hochgeladen wurden (für die Rückmeldung) */
    private array $errors = [];

    /** lesbare Namen für die Fehlermeldung „erlaubt sind …“ */
    private const TYPE_NAMES = [
        "application/pdf" => "PDF",
        "image/png" => "PNG",
        "image/jpeg" => "JPG",
        "image/jpg" => "JPG",
        "image/webp" => "WebP",
        "image/svg+xml" => "SVG",
        "image/x-icon" => "ICO",
        "image/vnd.microsoft.icon" => "ICO",
        "application/msword" => "Word (DOC)",
        "application/vnd.openxmlformats-officedocument.wordprocessingml.document" => "Word (DOCX)",
    ];

    /**
     * @param string $uploadBaseDir
     * @param string[] $allowedMimeTypes
     * @param int $maxFileSize
     * @param int $fileUploadLimit
     */
    public function __construct(string $uploadBaseDir = "default", array $allowedMimeTypes = [
        "application/pdf",
        "image/png",
        "image/jpg",
        "image/jpeg",
        /* finfo erkennt Word-Dateien unter diesen Typen; „application/doc(x)“ gibt es nicht, Word wurde dadurch immer abgelehnt */
        "application/msword",
        "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    ], int $maxFileSize = 25000000, int $fileUploadLimit = 0)
    {
        $uploadDirectories = Config::getGroup("paths.uploadDir");
        if (!isset($uploadDirectories[$uploadBaseDir])) {
            $uploadBaseDir = Config::get("paths.uploadDir.default");
        } else {
            $uploadBaseDir = $uploadDirectories[$uploadBaseDir];
        }

        $this->uploadBaseDir = $uploadBaseDir;
        $this->allowedMimeTypes = $allowedMimeTypes;
        $this->maxFileSize = $maxFileSize;
        $this->fileUploadLimit = $fileUploadLimit;
    }

    /**
     * @param string $uploadName
     * @return list<array<string, mixed>>
     */
    /**
     * Lädt alle Dateien hoch, die die Prüfungen bestehen. Abgelehnte Dateien brechen den Upload der übrigen
     * nicht ab, ihr Grund landet in getErrors().
     *
     * @param string $uploadName
     * @return list<array<string, mixed>>
     */
    public function uploadMultiple(string $uploadName = "files"): array
    {
        $results = [];
        $this->errors = [];

        /* bei Überschreiten von post_max_size verwirft PHP den ganzen Request, $_FILES ist dann leer */
        if (!isset($_FILES[$uploadName]) || !is_array($_FILES[$uploadName]["name"] ?? null)) {
            $this->errors[] = "Es ist keine Datei angekommen. Möglicherweise ist sie zu groß (höchstens " . self::formatSize($this->maxFileSize) . ").";
            Protocol::write("upload file error", $this->errors[0], "ERROR");
            return [];
        }

        foreach ($this->normalizeFilesArray($_FILES[$uploadName]) as $file) {
            if ($this->fileUploadLimit > 0 && count($results) >= $this->fileUploadLimit) {
                $this->errors[] = "„{$file["name"]}“: Es kann nur " . ($this->fileUploadLimit === 1 ? "eine Datei" : "{$this->fileUploadLimit} Dateien") . " hochgeladen werden.";
                continue;
            }

            try {
                $results[] = $this->handleUpload($file);
            } catch (RuntimeException $e) {
                $this->errors[] = "„{$file["name"]}“: " . $e->getMessage();
                Protocol::write("upload file error", $file["name"] . ": " . $e->getMessage(), "ERROR");
            }
        }

        return $results;
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Einheitliche Antwort der Upload-Endpunkte: Fehler (422), wenn keine Datei hochgeladen wurde, sonst die
     * Dateien und ggf. die Gründe für abgelehnte Dateien („errors“), damit die Oberfläche beides anzeigen kann.
     *
     * @param list<array<string, mixed>> $files
     * @param array<string, mixed> $extra
     */
    public function sendResponse(array $files, array $extra = []): void
    {
        if (count($files) === 0) {
            /* nicht throwError(): das schreibt nur „message“, ajax (js-classes) liest bei Fehlern aber „error“ */
            $message = implode("\n", $this->errors) ?: "Es wurde keine Datei hochgeladen.";
            http_response_code(422);
            echo json_encode([
                "error" => $message,
                "message" => $message,
                "errors" => $this->errors,
            ]);
            die();
        }

        JSONResponseHandler::sendResponse([
            "status" => "success",
            "files" => $files,
            "errors" => $this->errors,
            ...$extra,
        ]);
    }

    private static function formatSize(int $bytes): string
    {
        return number_format($bytes / 1000000, 0, ",", ".") . " MB";
    }

    private function describeAllowedTypes(): string
    {
        $names = array_unique(array_map(fn($type) => self::TYPE_NAMES[$type] ?? $type, $this->allowedMimeTypes));
        return implode(", ", $names);
    }

    /**
     * @param array<string, mixed> $file
     * @throws \RuntimeException mit einer Meldung, die so in der Oberfläche angezeigt wird
     * @return array<string, mixed>
     */
    public function handleUpload(array $file): array
    {
        if ($file["error"] === UPLOAD_ERR_INI_SIZE || $file["error"] === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException("Die Datei ist zu groß für den Server.");
        }

        if ($file["error"] !== UPLOAD_ERR_OK) {
            throw new RuntimeException("Die Datei wurde nicht vollständig übertragen (Fehler {$file["error"]}).");
        }

        if ($file["size"] > $this->maxFileSize) {
            throw new RuntimeException("Die Datei ist zu groß (höchstens " . self::formatSize($this->maxFileSize) . ").");
        }

        $mimeType = self::detectMimeType($file["tmp_name"]);
        if (!in_array($mimeType, $this->allowedMimeTypes)) {
            $detected = self::TYPE_NAMES[$mimeType] ?? ($mimeType !== "" ? $mimeType : "unbekannt");
            throw new RuntimeException("Dateityp nicht erlaubt ({$detected}). Erlaubt: " . $this->describeAllowedTypes() . ".");
        }

        $hash = hash_file("sha256", $file["tmp_name"]);
        if ($hash === false) {
            throw new RuntimeException("Die Datei konnte nicht gelesen werden.");
        }
        $subDir = substr($hash, 0, 2) . "/" . substr($hash, 2, 2);
        $uploadDir = $this->uploadBaseDir . "/" . $subDir;

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            throw new RuntimeException("Der Upload-Ordner konnte nicht angelegt werden.");
        }

        $extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
        $safeFileName = $hash . ($extension ? "." . $extension : "");

        $destination = $uploadDir . "/" . $safeFileName;

        $alreadyExisted = file_exists($destination);
        if (!$alreadyExisted) {
            if (!move_uploaded_file($file["tmp_name"], $destination)) {
                throw new RuntimeException("Die Datei konnte nicht gespeichert werden.");
            }
        }

        try {
            $fileId = $this->saveToDb($safeFileName, mb_substr((string) $file["name"], 0, 255), $mimeType);
        } catch (\Throwable $e) {
            /* SQL-Details gehören ins Protokoll, nicht in die Oberfläche; eine gerade abgelegte Datei wieder entfernen */
            Protocol::write("upload file error", $file["name"] . ": " . $e->getMessage(), "ERROR");
            if (!$alreadyExisted && file_exists($destination)) {
                unlink($destination);
            }
            throw new RuntimeException("Die Datei konnte nicht gespeichert werden.");
        }

        return [
            "id" => $fileId,
            "original_name" => $file["name"],
            "saved_name" => $safeFileName,
            "mime_type" => $mimeType,
            "file_size" => $file["size"],
            "storage_path" => $subDir . "/" . $safeFileName,
            "uploaded_at" => date("Y-m-d H:i:s"),
            "already_existed" => $alreadyExisted,
        ];
    }

    private static function detectMimeType(string $filePath): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $file = $finfo->file($filePath);

        if ($file === false) {
            return "";
        }
        return $file;
    }

    private function saveToDb(string $fileName, string $originalName, string $fileType): int
    {
        $query = "INSERT INTO dateien (dateiname, originalname, typ, `date`) VALUES (:fileName, :originalName, :fileType, :date)";
        $id = DBAccess::insertQuery($query, [
            "fileName" => $fileName,
            "originalName" => $originalName,
            "fileType" => $fileType,
            "date" => date("Y-m-d H:i:s"),
        ]);

        return $id;
    }

    /**
     * @param array<string, mixed> $filesArray
     * @return list<array<string, mixed>>
     */
    private function normalizeFilesArray(array $filesArray): array
    {
        $normalized = [];
        foreach ($filesArray["name"] as $index => $name) {
            $normalized[] = [
                "name"     => $filesArray["name"][$index],
                "type"     => $filesArray["type"][$index],
                "tmp_name" => $filesArray["tmp_name"][$index],
                "error"    => $filesArray["error"][$index],
                "size"     => $filesArray["size"][$index],
            ];
        }
        return $normalized;
    }

    /**
     * @return array{deleted_count: int, deleted_files: string[]}
     */
    public static function deleteUnusedFiles(): array
    {
        $deletedFiles = [];

        $dbFiles = DBAccess::selectQuery("SELECT dateiname FROM dateien;");
        $dbFileNames = array_map(fn ($row) => $row["dateiname"], $dbFiles);
        $dbFileNames[] = ".gitkeep";

        self::deleteUnusedFilesInDirectory(Config::get('paths.uploadDir.default'), $dbFileNames, $deletedFiles);
        //self::deleteUnusedFilesInDirectory(Config::get('paths.generatedDir'), $dbFileNames, $deletedFiles);

        JSONResponseHandler::sendResponse([
            "deleted_count" => count($deletedFiles),
            "deleted_files" => $deletedFiles,
            "status" => "success",
        ]);

        return [
            "deleted_count" => count($deletedFiles),
            "deleted_files" => $deletedFiles,
        ];
    }

    /**
     * @param string $directory
     * @param array<int, string> $usedFiles
     * @param array<int, string> $deletedFiles
     * @throws \InvalidArgumentException
     * @return void
     */
    private static function deleteUnusedFilesInDirectory(string $directory, array $usedFiles, array &$deletedFiles): void
    {
        $realBase = realpath($directory);
        if (!$realBase || !is_dir($realBase)) {
            throw new \InvalidArgumentException("Invalid directory: $directory");
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }

            $fullPath = $fileInfo->getPathname();
            $filename = (string) $fileInfo->getBasename();

            if (!in_array($filename, $usedFiles)) {
                unlink($fullPath);
                $deletedFiles[] = $filename;
            }
        }
    }

    public static function migrateFiles(): void
    {
        $query = "SELECT id, dateiname FROM dateien";
        $data = DBAccess::selectQuery($query);

        foreach ($data as $fileRef) {
            $fileName = $fileRef["dateiname"];
            $fileId = $fileRef["id"];

            $adjustedName = self::adjustFileName($fileName);
            if ($adjustedName == false) {
                continue;
            }

            DBAccess::updateQuery("UPDATE dateien SET dateiname = :adjustedName WHERE id = :fileId;", [
                "adjustedName" => $adjustedName,
                "fileId" => $fileId,
            ]);
        }

        JSONResponseHandler::returnOK();
    }

    private static function adjustFileName(string $fileName): string|bool
    {
        $path = Config::get('paths.uploadDir.default');

        if (!file_exists($path . $fileName)) {
            return false;
        }

        $hash = hash_file("sha256", $path . $fileName);
        if ($hash === false) {
            return false;
        }

        $subDir = substr($hash, 0, 2) . "/" . substr($hash, 2, 2);
        $uploadDir = $path . $subDir;

        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        $extension = strtolower(pathinfo($path . $fileName, PATHINFO_EXTENSION));
        $safeFileName = $hash . ($extension ? "." . $extension : "");

        $destination = $uploadDir . "/" . $safeFileName;

        if (!file_exists($destination)) {
            rename($path . $fileName, $destination);
        }

        return $safeFileName;
    }
}
