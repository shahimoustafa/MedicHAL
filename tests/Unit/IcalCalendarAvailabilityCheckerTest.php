<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Application\Service\IcalCalendarAvailabilityChecker;
use App\Domain\Model\TimeSlot;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class IcalCalendarAvailabilityCheckerTest extends TestCase
{
    private IcalCalendarAvailabilityChecker $checker;

    protected function setUp(): void
    {
        $this->checker = new IcalCalendarAvailabilityChecker();
    }

    public function testUtcEventIsComparedAsAnAbsoluteTime(): void
    {
        $calendar = $this->calendar("DTSTART:20261125T090000Z\r\nDTEND:20261125T093000Z");

        self::assertTrue($this->checker->calendarTextHasConflict($calendar, $this->slot()));
    }

    public function testTzidEventOverlappingTheSlotIsDetected(): void
    {
        $calendar = $this->calendar("DTSTART;TZID=Europe/Paris:20261125T100000\r\nDTEND;TZID=Europe/Paris:20261125T103000");

        self::assertTrue($this->checker->calendarTextHasConflict($calendar, $this->slot()));
    }

    public function testMalformedCalendarIsRejectedInsteadOfTreatedAsFree(): void
    {
        $this->expectException(RuntimeException::class);
        $this->checker->calendarTextHasConflict('BEGIN:VCALENDAR', $this->slot());
    }

    public function testUnknownTimeZoneRejectsTheFeed(): void
    {
        $calendar = $this->calendar("DTSTART;TZID=Unknown/Zone:20261125T100000\r\nDTEND;TZID=Unknown/Zone:20261125T103000");

        $this->expectException(RuntimeException::class);
        $this->checker->calendarTextHasConflict($calendar, $this->slot());
    }

    public function testUnavailableConfiguredCalendarIsRejected(): void
    {
        $previousConfig = getenv('ICAL_CALENDARS_JSON');
        putenv('ICAL_CALENDARS_JSON=' . json_encode(['pract-1' => 'Z:\\missing-calendar.ics'], JSON_THROW_ON_ERROR));
        try {
            $this->expectException(RuntimeException::class);
            $this->checker->hasConflict('pract-1', $this->slot());
        } finally {
            if ($previousConfig === false) {
                putenv('ICAL_CALENDARS_JSON');
            } else {
                putenv('ICAL_CALENDARS_JSON=' . $previousConfig);
            }
        }
    }

    public function testEmptyCalendarConfigurationKeepsBookingAvailable(): void
    {
        $previous = getenv('ICAL_CALENDARS_JSON');
        try {
            foreach (['[]', '{}', '{"pract-1":null}', '{"pract-1":""}'] as $configuration) {
                putenv('ICAL_CALENDARS_JSON='.$configuration);
                self::assertFalse($this->checker->hasConflict('pract-1', $this->slot()));
            }
        } finally {
            putenv($previous === false ? 'ICAL_CALENDARS_JSON' : 'ICAL_CALENDARS_JSON='.$previous);
        }
    }

    public function testLocalFileUrlRemainsAccepted(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ical');
        $previous = getenv('ICAL_CALENDARS_JSON');
        try {
            file_put_contents($path, $this->calendar("DTSTART:20261125T090000Z\r\nDTEND:20261125T093000Z"));
            putenv('ICAL_CALENDARS_JSON='.json_encode(['pract-1'=>'file:///'.$path], JSON_THROW_ON_ERROR));
            self::assertTrue($this->checker->hasConflict('pract-1', $this->slot()));
        } finally {
            putenv($previous === false ? 'ICAL_CALENDARS_JSON' : 'ICAL_CALENDARS_JSON='.$previous);
            unlink($path);
        }
    }

    private function slot(): TimeSlot
    {
        return new TimeSlot(
            new DateTimeImmutable('2026-11-25T10:00:00+01:00'),
            new DateTimeImmutable('2026-11-25T10:30:00+01:00')
        );
    }

    private function calendar(string $eventDates): string
    {
        return "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\n{$eventDates}\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    }
}
