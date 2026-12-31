<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Src\Classes\Project\InvoicedItemsLock;

final class InvoicedItemsLockTest extends TestCase
{
    public function testWithoutFinalizedInvoiceNothingIsLocked(): void
    {
        self::assertNull(InvoicedItemsLock::getViolation(0, true, true));
        self::assertNull(InvoicedItemsLock::getViolation(0, true, null, true));
        self::assertNull(InvoicedItemsLock::getViolation(0, false, true));
        self::assertNull(InvoicedItemsLock::getAddViolation(0, true));
    }

    public function testInvoicedItemCanNeitherBeChangedNorDeleted(): void
    {
        self::assertStringContainsString("nicht mehr ändern", (string) InvoicedItemsLock::getViolation(1007, true, true));
        /* auch nicht "intern machen", das würde die Rechnung ebenfalls ändern */
        self::assertStringContainsString("nicht mehr ändern", (string) InvoicedItemsLock::getViolation(1007, true, false));
        self::assertStringContainsString("nicht mehr löschen", (string) InvoicedItemsLock::getViolation(1007, true, null, true));
        self::assertStringContainsString("Nr. 1007", (string) InvoicedItemsLock::getViolation(1007, true, null, true));
    }

    public function testInternalItemStaysEditableButCannotMoveOntoTheInvoice(): void
    {
        self::assertNull(InvoicedItemsLock::getViolation(1007, false, false));
        self::assertNull(InvoicedItemsLock::getViolation(1007, false, null, true));
        self::assertNotNull(InvoicedItemsLock::getViolation(1007, false, true));
    }

    public function testOnlyInternalItemsCanBeAdded(): void
    {
        self::assertNull(InvoicedItemsLock::getAddViolation(1007, false));
        self::assertNotNull(InvoicedItemsLock::getAddViolation(1007, true));
    }

    /**
     * @return array<string, array{list<int>, list<int>, bool}>
     */
    public static function orders(): array
    {
        return [
            "unchanged" => [[1, 2], [1, 2, 3], true],
            "internal moved between locked items" => [[1, 2], [1, 3, 2], true],
            "internal moved to the front" => [[1, 2], [3, 1, 2], true],
            "locked items swapped" => [[1, 2], [2, 1, 3], false],
            "no locked items" => [[], [3, 2, 1], true],
        ];
    }

    /**
     * @param list<int> $locked
     * @param list<int> $newOrder
     */
    #[DataProvider("orders")]
    public function testRelativeOrderOfLockedItems(array $locked, array $newOrder, bool $expected): void
    {
        self::assertSame($expected, InvoicedItemsLock::keepsRelativeOrder($locked, $newOrder));
    }
}
