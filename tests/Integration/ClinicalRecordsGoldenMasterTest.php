<?php
declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Characterization\ClinicalRecords;

final class ClinicalRecordsGoldenMasterTest extends TestCase
{
    private function reference(string $scenario): array
    {
        $file = __DIR__.'/../Characterization/clinical-records.json';
        return json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)[$scenario];
    }

    public function testCompletionPersistsAfterReload(): void
    {
        self::assertSame($this->reference('complete'), ClinicalRecords::completeAppointment());
    }

    public static function collections(): array
    {
        return [['patients'], ['practitioners']];
    }

    #[DataProvider('collections')]
    public function testDeletionPreservesTheNeighbouringRecord(string $collection): void
    {
        self::assertSame($this->reference($collection), ClinicalRecords::deleteRecord($collection));
    }
}
