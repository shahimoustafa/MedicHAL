<?php
declare(strict_types=1);

namespace App\Application\Service;

use App\Domain\Model\TimeSlot;
use RuntimeException;

final class IcalCalendarAvailabilityChecker
{
    public function hasConflict(string $practitionerId, TimeSlot $slot): bool
    {
        $contents = $this->calendarText($practitionerId);
        return $contents !== null && $this->calendarTextHasConflict($contents, $slot);
    }

    public function calendarText(string $practitionerId): ?string
    {
        $config = getenv('ICAL_CALENDARS_JSON');
        if ($config === false || trim($config) === '') {
            return null;
        }
        $sources = json_decode($config, true);
        if (!is_array($sources)) {
            throw new RuntimeException('Configuration iCal invalide.');
        }
        if (!array_key_exists($practitionerId, $sources) || $sources[$practitionerId] === null || $sources[$practitionerId] === '') {
            return null;
        }
        $source = $sources[$practitionerId];
        if (!is_string($source) || trim($source) === '') {
            throw new RuntimeException('Source iCal manquante.');
        }
        if (str_contains($source, '://') && !str_starts_with($source, 'https://') && !str_starts_with($source, 'file://')) {
            throw new RuntimeException('Source iCal non autorisée.');
        }
        $ctx = stream_context_create(['http'=>['timeout'=>5,'follow_location'=>0]]);
        $contents = @file_get_contents($source, false, $ctx, 0, 2097153);
        if ($contents === false || strlen($contents) > 2097152) {
            throw new RuntimeException('Calendrier iCal indisponible.');
        }
        return $contents;
    }

    public function calendarTextHasConflict(string $contents, TimeSlot $slot): bool
    {
        return (new IcalEventReader())->overlaps($contents, $slot);
    }
}
