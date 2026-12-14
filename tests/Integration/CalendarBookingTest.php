<?php
declare(strict_types=1);
namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\BookingScenario;

final class CalendarBookingTest extends TestCase
{
    public function testDisplayedSlotsExcludePersonalCalendarConflicts(): void
    {
        $case = BookingScenario::build();
        $file = tempnam(sys_get_temp_dir(), 'agenda');
        $previous = getenv('ICAL_CALENDARS_JSON');
        try {
            file_put_contents($file, "BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART:20990105T100000\nDTEND:20990105T103000\nEND:VEVENT\nEND:VCALENDAR");
            putenv('ICAL_CALENDARS_JSON='.json_encode([$case->doctor=>$file], JSON_THROW_ON_ERROR));
            $response = BookingScenario::assertStatus(200, $case->call('GET', "/api/practitioners/{$case->doctor}/slots", [], ['date'=>BookingScenario::DAY]));
            $hours = array_map(static fn(array $slot) => substr($slot['start_time'], 11, 5), $response->getData()['data']['slots'][BookingScenario::DAY]);
            self::assertNotContains('10:00', $hours);
            self::assertContains('10:30', $hours);
            BookingScenario::assertStatus(409, $case->book('10:00'));
        } finally {
            putenv($previous === false ? 'ICAL_CALENDARS_JSON' : 'ICAL_CALENDARS_JSON='.$previous);
            unlink($file);
        }
    }

    public function testRefusedRescheduleKeepsOriginalAppointment(): void
    {
        $case = BookingScenario::build();
        $appointment = BookingScenario::assertStatus(201, $case->book('09:00'))->getData()['data'];
        $route = '/api/appointments/'.$appointment->getId();
        $file = tempnam(sys_get_temp_dir(), 'agenda');
        $previous = getenv('ICAL_CALENDARS_JSON');
        try {
            file_put_contents($file, "BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART:20990105T100000\nDTEND:20990105T103000\nEND:VEVENT\nEND:VCALENDAR");
            putenv('ICAL_CALENDARS_JSON='.json_encode([$case->doctor=>$file], JSON_THROW_ON_ERROR));
            BookingScenario::assertStatus(409, $case->call('PATCH', $route.'/reschedule', ['start_time'=>BookingScenario::DAY.'T10:00']));
            $stored = BookingScenario::assertStatus(200, $case->call('GET', $route))->getData()['data'];
            self::assertSame('09:00', $stored->getStartTime()->format('H:i'));
        } finally {
            putenv($previous === false ? 'ICAL_CALENDARS_JSON' : 'ICAL_CALENDARS_JSON='.$previous);
            unlink($file);
        }
    }

    public static function calendars(): array
    {
        $event = static fn(string $fields) => "BEGIN:VCALENDAR\nBEGIN:VEVENT\n".$fields."\nEND:VEVENT\nEND:VCALENDAR";
        return [
            'chevauchement partiel'=>[$event("DTSTART:20990105T094500\nDTEND:20990105T101500"),409],
            'fin exactement au début'=>[$event("DTSTART:20990105T093000\nDTEND:20990105T100000"),201],
            'journée entière'=>[$event('DTSTART;VALUE=DATE:20990105'),409],
            'date impossible'=>[$event("DTSTART:20990230T093000\nDTEND:20990230T103000"),500],
            'repetition quotidienne en conflit'=>[$event("DTSTART:20990101T100000\nDTEND:20990101T103000\nRRULE:FREQ=DAILY"),409],
            'repetition terminee avant reservation'=>[$event("DTSTART:20990101T100000\nDTEND:20990101T103000\nRRULE:FREQ=DAILY;COUNT=2"),201],
            'repetition sans chevauchement'=>[$event("DTSTART:20990101T110000\nDTEND:20990101T113000\nRRULE:FREQ=DAILY"),201],
            'repetition hebdomadaire en conflit'=>[$event("DTSTART:20981229T100000\nDTEND:20981229T103000\nRRULE:FREQ=WEEKLY;BYDAY=MO"),409],
            'annuel sans conflit'=>[$event("DTSTART:20990101T100000\nDTEND:20990101T103000\nRRULE:FREQ=YEARLY"),201],
            'mensuel sans conflit'=>[$event("DTSTART:20990101T100000\nDTEND:20990101T103000\nRRULE:FREQ=MONTHLY"),201],
            'date ajoutee en conflit'=>[$event("DTSTART:20990101T090000\nDTEND:20990101T093000\nRDATE:20990105T100000"),409],
            'duree sans conflit'=>[$event("DTSTART:20990101T090000\nDURATION:PT30M"),201],
            'duree en conflit'=>[$event("DTSTART:20990105T100000\nDURATION:PT30M"),409],
            'exception de recurrence sans conflit'=>[$event("DTSTART:20990101T090000\nDTEND:20990101T093000\nRECURRENCE-ID:20990101T090000"),201],
            'fichier absent'=>[null,500],
        ];
    }

    #[DataProvider('calendars')]
    public function testBookingMatchesCalendarAndPersistsOnlyOnSuccess(?string $calendar, int $status): void
    {
        $case = BookingScenario::build();
        $path = sys_get_temp_dir().'/calendar-'.bin2hex(random_bytes(6)).'.ics';
        $previous = getenv('ICAL_CALENDARS_JSON');
        try {
            if ($calendar !== null) {
                file_put_contents($path, $calendar);
            }
            putenv('ICAL_CALENDARS_JSON='.json_encode([$case->doctor=>$path], JSON_THROW_ON_ERROR));
            BookingScenario::assertStatus($status, $case->book('10:00'));
            $history = $case->call('GET', '/api/patients/'.$case->patient.'/appointments');
            self::assertCount($status === 201 ? 1 : 0, $history->getData()['data']);
        } finally {
            putenv($previous === false ? 'ICAL_CALENDARS_JSON' : 'ICAL_CALENDARS_JSON='.$previous);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

