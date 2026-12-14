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
                    $busy = $busy || $this->eventOverlaps($event, $slot);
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
        } elseif (isset($event['DURATION'])) {
            try {
                $duration = new \DateInterval($event['DURATION'][0]);
                $end = $start->add($duration);
                if ($duration->invert || $end <= $start) {
                    throw new RuntimeException('Invalid iCal duration.');
                }
            } catch (\Exception $error) {
                throw new RuntimeException('Invalid iCal duration.', 0, $error);
            }
        } elseif (strlen($event['DTSTART'][0]) === 8) {
            $end = $start->modify('+1 day');
        } else {
            return false; // Événement ponctuel, sans durée.
        }
        if ($start < $slot->endTime && $end > $slot->startTime) {
            return true;
        }
        if (isset($event['RDATE'])) {
            foreach (explode(',', $event['RDATE'][0]) as $value) {
                $occurrence = $this->date([$value, $event['RDATE'][1]], $start->getTimezone());
                if ($occurrence < $slot->endTime && $occurrence->add($start->diff($end)) > $slot->startTime) {
                    return true;
                }
            }
        }
        return isset($event['RRULE']) && $this->recurrenceOverlaps($event['RRULE'][0], $start, $end, $slot);
    }

    private function recurrenceOverlaps(string $rule, DateTimeImmutable $start, DateTimeImmutable $end, TimeSlot $slot): bool
    {
        $options = [];
        foreach (explode(';', strtoupper($rule)) as $part) {
            if (!str_contains($part, '=')) {
                throw new RuntimeException('Regle de repetition iCal invalide.');
            }
            [$key, $value] = explode('=', $part, 2);
            if (isset($options[$key]) || $value === '') {
                throw new RuntimeException('Regle de repetition iCal invalide.');
            }
            $options[$key] = $value;
        }
        $frequency = $options['FREQ'] ?? '';
        if (!in_array($frequency, ['DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY'], true)
            || array_diff(array_keys($options), ['FREQ', 'INTERVAL', 'COUNT', 'UNTIL', 'BYDAY']) !== []
            || (isset($options['BYDAY']) && $frequency !== 'WEEKLY')) {
            throw new RuntimeException('Regle de repetition iCal non prise en charge.');
        }
        $interval = $this->positiveNumber($options['INTERVAL'] ?? '1');
        $count = isset($options['COUNT']) ? $this->positiveNumber($options['COUNT']) : null;
        $until = isset($options['UNTIL']) ? $this->date([$options['UNTIL'], []], $start->getTimezone()) : null;
        $weekdays = null;
        if (isset($options['BYDAY'])) {
            $weekdays = explode(',', $options['BYDAY']);
            if (array_diff($weekdays, ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU']) !== []) {
                throw new RuntimeException('Jours de repetition iCal invalides.');
            }
        }

        $duration = $start->diff($end);
        $day = $start;
        $seen = 0;
        // A bounded scan prevents an untrusted feed from monopolizing a booking request.
        for ($examined = 0; $day < $slot->endTime && $examined < 100000; ++$examined, $day = $day->modify('+1 day')) {
            $days = (int) $start->setTime(12, 0)->diff($day->setTime(12, 0))->days;
            if ($frequency === 'DAILY' && $days % $interval !== 0) {
                continue;
            }
            if ($frequency === 'MONTHLY' && ((int) $day->format('j') !== (int) $start->format('j')
                || (((int) $day->format('Y') - (int) $start->format('Y')) * 12 + (int) $day->format('n') - (int) $start->format('n')) % $interval !== 0)) {
                continue;
            }
            if ($frequency === 'YEARLY' && ($day->format('md') !== $start->format('md')
                || ((int) $day->format('Y') - (int) $start->format('Y')) % $interval !== 0)) {
                continue;
            }
            if ($frequency === 'WEEKLY') {
                $weeks = intdiv($days + (int) $start->format('N') - 1, 7);
                if ($weeks % $interval !== 0
                    || !in_array(['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'][(int) $day->format('N') - 1],
                        $weekdays ?? [['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'][(int) $start->format('N') - 1]], true)) {
                    continue;
                }
            }
            if ($until !== null && $day > $until) {
                return false;
            }
            if ($count !== null && ++$seen > $count) {
                return false;
            }
            if ($day < $slot->endTime && $day->add($duration) > $slot->startTime) {
                return true;
            }
        }
        if ($examined === 100000 && $day < $slot->endTime) {
            throw new RuntimeException('Repetition iCal trop longue.');
        }
        return false;
    }

    private function positiveNumber(string $value): int
    {
        if (!preg_match('/^[1-9][0-9]{0,8}$/', $value)) {
            throw new RuntimeException('Nombre de repetitions iCal invalide.');
        }
        return (int) $value;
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
