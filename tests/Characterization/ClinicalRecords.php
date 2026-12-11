<?php
declare(strict_types=1);

namespace Tests\Characterization;

use Tests\Support\BookingScenario;

final class ClinicalRecords
{
    public static function completeAppointment(): array
    {
        $scenario = BookingScenario::build();
        $created = BookingScenario::assertStatus(201, $scenario->book('10:00'));
        $path = '/api/appointments/'.$created->getData()['data']->getId();
        $completion = $scenario->call('PATCH', $path.'/complete');
        $saved = BookingScenario::assertStatus(200, $scenario->call('GET', $path));
        return [
            'completion_response' => $completion->getStatusCode(),
            'persisted_status' => $saved->getData()['data']->getStatus()->value,
        ];
    }

    public static function deleteRecord(string $collection): array
    {
        $scenario = BookingScenario::build();
        $isDoctor = $collection === 'practitioners';
        $base = '/api/'.$collection;
        $firstId = $isDoctor ? $scenario->doctor : $scenario->patient;
        $second = [
            'first_name' => 'Camille', 'last_name' => 'Bernard',
            'email' => 'camille@example.test', 'phone' => '0102030406',
        ];
        if ($isDoctor) {
            $second += ['speciality' => 'CARDIOLOGY', 'address' => '2 rue Test', 'city' => 'Paris', 'zip_code' => '75001'];
        }
        $created = BookingScenario::assertStatus(201, $scenario->call('POST', $base, $second));
        $secondId = $created->getData()['data']->getId();
        $removed = $scenario->call('DELETE', "$base/$firstId");
        $original = $scenario->call('GET', "$base/$firstId");
        $survivor = BookingScenario::assertStatus(200, $scenario->call('GET', "$base/$secondId"));
        return [
            'deletion_response' => $removed->getStatusCode(),
            'deleted_record_read' => $original->getStatusCode(),
            'other_record_email' => $survivor->getData()['data']->getEmail(),
        ];
    }
}
