<?php

namespace Src\Classes\Pdf;

use Src\Classes\Project\CompanyProfile;
use Src\Classes\Project\Config;
use TCPDF;

class PDFGenerator extends TCPDF
{
    /** @var string */
    protected $title;
    protected string $fileName;

    /** @var array<string, string> */
    protected array $companyDetails;

    protected int $pageHeight = 297;
    protected int $footerHeight = 35;
    protected int $topMargin = 25;
    protected int $bottomMargin = 25;

    public function __construct(string $title)
    {
        parent::__construct("p", "mm", "A4");
        $this->title = $title;

        $this->companyDetails = CompanyProfile::get();
    }

    public function generate(): void {}

    /**
     * @param ?string $title Optional title for the PDF, no file extension needed.
     * @return void
     */
    public function generateOutput(?string $title = null): void
    {
        if ($title == null) {
            $title = $this->fileName;
        }

        /* the title becomes the file name when the PDF is saved from the browser viewer */
        if (!str_ends_with(strtolower($title), ".pdf")) {
            $title .= ".pdf";
        }

        $this->withPdfSafeErrorHandling(function () use ($title) {
            header('Content-Type: application/pdf');
            header('X-Content-Type-Options: nosniff');

            $this->Output($title, "I");
        });
    }

    public function saveOutput(): void
    {
        $filePath = Config::get("paths.generatedDir") . $this->fileName . ".pdf";

        if (file_exists($filePath)) {
            unlink($filePath);
        }

        error_reporting(error_reporting() & ~E_DEPRECATED);

        /*
         * TCPDF::Output() closes the document and unsets every property of the object, including the
         * ones declared by our subclasses. Callers still need getTitle()/getOutputPath() afterwards
         * (e.g. to attach the saved file to a mail), so our own properties are restored after writing.
         */
        $ownProperties = $this->snapshotOwnProperties();

        $this->withPdfSafeErrorHandling(function () use ($filePath) {
            $this->Output($filePath, "F");
        });

        foreach ($ownProperties as [$property, $value]) {
            $property->setValue($this, $value);
        }
    }

    /**
     * @return array<int, array{0: \ReflectionProperty, 1: mixed}> all initialized, non-static properties
     *  declared by PDFGenerator or one of its subclasses (not by TCPDF itself)
     */
    private function snapshotOwnProperties(): array
    {
        $snapshot = [];

        for ($class = new \ReflectionObject($this); $class !== false && $class->getName() !== TCPDF::class; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                if ($property->isStatic() || $property->getDeclaringClass()->getName() !== $class->getName()) {
                    continue;
                }

                if ($property->isInitialized($this)) {
                    $snapshot[] = [$property, $property->getValue($this)];
                }
            }
        }

        return $snapshot;
    }

    public function Footer(): void
    {
        $this->SetY(-$this->bottomMargin);
        $this->SetFont('helvetica', 'I', 8);
    }

    private function withPdfSafeErrorHandling(callable $fn): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $prevReporting = error_reporting();
        error_reporting($prevReporting & ~E_DEPRECATED & ~E_USER_DEPRECATED);

        $prevHandler = set_error_handler(
            function (int $severity, string $message, string $file, int $line) use (&$prevHandler): bool {
                if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
                    return true;
                }

                if (is_callable($prevHandler)) {
                    return (bool) $prevHandler($severity, $message, $file, $line);
                }

                return false;
            }
        );

        try {
            $fn();
        } finally {
            restore_error_handler();
            error_reporting($prevReporting);
        }
    }
}
