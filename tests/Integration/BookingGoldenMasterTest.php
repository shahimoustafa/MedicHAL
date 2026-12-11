<?php
declare(strict_types=1);
namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Tests\Characterization\BookingLifecycle;

final class BookingGoldenMasterTest extends TestCase
{
    public function testBookingLifecycleMatchesTheInitialApplication(): void
    {
        $expected = json_decode(file_get_contents(__DIR__.'/../Characterization/booking.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($expected, BookingLifecycle::observe());
    }
}
