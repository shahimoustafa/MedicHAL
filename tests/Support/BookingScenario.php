<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Infrastructure\Bootstrap;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Router;
use App\Infrastructure\Http\Response;
use PHPUnit\Framework\Assert;

final class BookingScenario
{
    private Router $router;
    public string $doctor;
    public string $patient;
    public const DAY = '2099-01-05'; // Monday

    public static function build(string $opening = '09:00', string $closing = '12:00'): self
    {
        $case = new self();
        $case->router = Bootstrap::createContainer(':memory:')->get(Router::class);
        $person = ['first_name'=>'Alice', 'last_name'=>'Martin', 'phone'=>'0102030405'];
        $doctor = $case->call('POST', '/api/practitioners', $person + [
            'email'=>'doctor@example.test', 'speciality'=>'CARDIOLOGY', 'city'=>'Paris',
            'address'=>'10 rue du Test', 'zip_code'=>'75001',
        ]);
        $case->doctor = self::assertStatus(201, $doctor)->getData()['data']->getId();
        $patient = $case->call('POST', '/api/patients', $person + ['email'=>'patient@example.test']);
        $case->patient = self::assertStatus(201, $patient)->getData()['data']->getId();
        self::assertStatus(200, $case->call('POST', "/api/practitioners/{$case->doctor}/availabilities", [
            'items'=>[['day_of_week'=>1,'start_time'=>$opening,'end_time'=>$closing,'is_recurring'=>true]],
        ]));
        return $case;
    }

    public function call(string $method, string $path, array $body = [], array $query = []): Response
    {
        return $this->router->dispatch(new Request($method, $path, $query, $body));
    }

    public function book(string $hour): Response
    {
        return $this->call('POST', '/api/appointments', [
            'practitioner_id'=>$this->doctor, 'patient_id'=>$this->patient,
            'start_time'=>self::DAY.'T'.$hour, 'duration_minutes'=>30, 'reason'=>'Suivi',
        ]);
    }

    public static function assertStatus(int $expected, Response $response): Response
    {
        Assert::assertSame($expected, $response->getStatusCode(), json_encode($response->getData(), JSON_UNESCAPED_UNICODE));
        return $response;
    }
}
