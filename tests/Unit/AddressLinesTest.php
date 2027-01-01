<?php

use PHPUnit\Framework\TestCase;
use Src\Classes\Pdf\TransactionPdf\TransactionPDF;
use Src\Classes\Project\Kunde;

/**
 * Empfängerblock der Belege (TransactionPDF::getAddressLines()), ohne Datenbank: Kunde wird gemockt,
 * das PDF ohne Konstruktor erzeugt.
 */
final class AddressLinesTest extends TestCase
{
    /**
     * @param array<int, array<mixed>> $altNames
     * @return list<string>
     */
    private function lines(string $company, string $prename, string $surname, string $zusatz, array $altNames = []): array
    {
        $customer = $this->createStub(Kunde::class);
        $customer->method("getFirmenname")->willReturn($company);
        $customer->method("getVorname")->willReturn($prename);
        $customer->method("getNachname")->willReturn($surname);
        $customer->method("getName")->willReturn("$prename $surname");
        $customer->method("getZusatz")->willReturn($zusatz);
        $customer->method("getStrasse")->willReturn("Industriestraße");
        $customer->method("getHausnummer")->willReturn("12a");
        $customer->method("getPostleitzahl")->willReturn("80331");
        $customer->method("getOrt")->willReturn("München");

        $reflection = new ReflectionClass(TransactionPDF::class);
        $pdf = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty("customer")->setValue($pdf, $customer);

        /** @var list<string> */
        return $reflection->getMethod("getAddressLines")->invoke($pdf, $altNames);
    }

    public function testZusatzBetweenNamesAndStreet(): void
    {
        self::assertSame(
            ["Musterbau GmbH", "Erika Muster", "z. Hd. Buchhaltung", "Industriestraße 12a", "80331 München"],
            $this->lines("Musterbau GmbH", "Erika", "Muster", "z. Hd. Buchhaltung"),
        );
    }

    public function testEmptyZusatzKeepsPreviousLines(): void
    {
        self::assertSame(
            ["Musterbau GmbH", "Erika Muster", "Industriestraße 12a", "80331 München"],
            $this->lines("Musterbau GmbH", "Erika", "Muster", "  "),
        );
    }

    public function testZusatzAlsoWithAlternativeNames(): void
    {
        self::assertSame(
            ["Kopfzeile 1", "Kopfzeile 2", "Hinterhaus", "Industriestraße 12a", "80331 München"],
            $this->lines("Musterbau GmbH", "Erika", "Muster", "Hinterhaus", [["text" => "Kopfzeile 1"], ["text" => "Kopfzeile 2"]]),
        );
    }
}
