<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\User;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;

/**
 * Shared begin/end parsing for start_timer and update_timesheet.
 */
final class DateTimeParser
{
    /**
     * A value without an offset is read in the user's timezone. The result is always converted to
     * that timezone, because a timesheet stores the timezone name of its dates and Kimai rejects
     * a bare offset such as "+02:00" as an invalid timezone.
     */
    public function parse(string $value, User $user, string $field): \DateTime
    {
        $timezone = new \DateTimeZone($user->getTimezone());

        foreach ([\DateTimeInterface::ATOM, '!Y-m-d\TH:i:s'] as $format) {
            $date = \DateTime::createFromFormat($format, $value, $timezone);
            // PHP only warns about impossible dates such as February 31st and rolls them over.
            if ($date !== false && \DateTime::getLastErrors() === false) {
                return $date->setTimezone($timezone);
            }
        }

        throw new ResolutionException(\sprintf(
            'Could not understand the time "%s" for "%s". Use ISO-8601, e.g. 2026-08-01T09:30:00+02:00.',
            $value,
            $field
        ));
    }
}
