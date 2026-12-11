<?php
declare(strict_types=1);

namespace Tests\Characterization;

use Tests\Support\BookingScenario;

/** Records public API results, keeping generated IDs and audit timestamps out of the comparison. */
final class BookingLifecycle
{
    public static function observe(): array
    {
        $case = BookingScenario::build();
        $available = function () use ($case): array {
            $response = $case->call('GET', "/api/practitioners/{$case->doctor}/slots", [], ['date'=>BookingScenario::DAY]);
            $slots = BookingScenario::assertStatus(200, $response)->getData()['data']['slots'];
            return array_map(static fn(array $s) => substr($s['start_time'], 11, 5), $slots[BookingScenario::DAY]);
        };
        $result['initial_slots'] = $available();
        $result['outside_hours'] = $case->book('07:00')->getStatusCode();
        $booking = BookingScenario::assertStatus(201, $case->book('10:00'))->getData()['data'];
        $path = '/api/appointments/'.$booking->getId();
        $result['booked_status'] = $booking->getStatus()->value;
        $result['after_booking'] = $available();
        $result['double_booking'] = $case->book('10:00')->getStatusCode();
        $result['reschedule'] = $case->call('PATCH', $path.'/reschedule', ['start_time'=>BookingScenario::DAY.'T11:00'])->getStatusCode();
        $result['after_reschedule'] = $available();
        $result['cancel'] = $case->call('PATCH', $path.'/cancel', ['reason'=>'Indisponible'])->getStatusCode();
        $result['after_cancel'] = $available();
        $stored = BookingScenario::assertStatus(200, $case->call('GET', $path))->getData()['data'];
        $result['stored'] = [$stored->getStatus()->value, $stored->getCancellationReason()];
        $result['delete_patient'] = $case->call('DELETE', '/api/patients/'.$case->patient)->getStatusCode();
        $result['delete_practitioner'] = $case->call('DELETE', '/api/practitioners/'.$case->doctor)->getStatusCode();
        return $result;
    }
}
