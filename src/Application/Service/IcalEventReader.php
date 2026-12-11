<?php
declare(strict_types=1);
namespace App\Application\Service;

use App\Domain\Model\TimeSlot;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class IcalEventReader
{
    public function overlaps(string $text, TimeSlot $slot): bool
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        $lines = explode("\n", preg_replace("/\n[ \t]/", '', $text));
        if (array_shift($lines) !== 'BEGIN:VCALENDAR' || array_pop($lines) !== 'END:VCALENDAR') {
            throw new RuntimeException('Enveloppe VCALENDAR invalide.');
        }
        $stack = [];
        $event = [];
        $busy = false;
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            if (!str_contains($line, ':')) {
                throw new RuntimeException('Propriété iCal invalide.');
            }
            [$property, $value] = explode(':', $line, 2);
            $parts = explode(';', $property);
            $key = strtoupper(array_shift($parts));
            if ($key === 'BEGIN') {
                $stack[] = strtoupper($value);
                continue;
            }
            if ($key === 'END') {
                if (array_pop($stack) !== strtoupper($value)) {
                    throw new RuntimeException('Composant iCal mal fermé.');
                }
                if ($value === 'VEVENT' && $stack === []) {
                    $busy = $this->eventOverlaps($event, $slot) || $busy;
                    $event = [];
                }
                continue;
            }
            if ($stack === ['VEVENT']) {
                $event[$key] = [$value, $parts];
            }
        }
        if ($stack !== []) {
            throw new RuntimeException('Composant iCal incomplet.');
        }
        return $busy;
    }

    private function eventOverlaps(array $event, TimeSlot $slot): bool
    {
        if (($event['STATUS'][0] ?? '') === 'CANCELLED' || ($event['TRANSP'][0] ?? '') === 'TRANSPARENT') {
            return false;
        }
        foreach (['RRULE','RDATE','EXRULE','RECURRENCE-ID','DURATION'] as $unsupported) {
            if (isset($event[$unsupported])) {
                throw new RuntimeException('Propriété iCal non prise en charge : '.$unsupported);
            }
        }
        if (!isset($event['DTSTART'])) {
            throw new RuntimeException('Début d’événement absent.');
        }
        $zone = $slot->startTime->getTimezone();
        $start = $this->date($event['DTSTART'], $zone);
        if (isset($event['DTEND'])) {
            $end = $this->date($event['DTEND'], $zone);
            if ($end <= $start) {
                throw new RuntimeException('Fin d’événement invalide.');
            }
        } elseif (strlen($event['DTSTART'][0]) === 8) {
            $end = $start->modify('+1 day');
        } else {
            return false; // Événement ponctuel, sans durée.
        }
        return $start < $slot->endTime && $end > $slot->startTime;
    }

    private function date(array $property, DateTimeZone $zone): DateTimeImmutable
    {
        [$value, $params] = $property;
        foreach ($params as $param) {
            if (str_starts_with(strtoupper($param), 'TZID=')) {
                try {
                    $zone = new DateTimeZone(trim(substr($param, 5), '"'));
                } catch (\Exception $error) {
                    throw new RuntimeException('Fuseau iCal inconnu.', 0, $error);
                }
            }
        }
        if (str_ends_with($value, 'Z')) {
            $zone = new DateTimeZone('UTC');
            $value = substr($value, 0, -1);
        }
        $format = strlen($value) === 8 ? 'Ymd' : 'Ymd\THis';
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value, $zone);
        if (!$date || $date->format($format) !== $value) {
            throw new RuntimeException('Date iCal invalide.');
        }
        return $date;
    }
}
