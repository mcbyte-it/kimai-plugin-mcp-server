<?php

namespace KimaiPlugin\McpBundle\Mcp;

use App\Entity\Activity;
use App\Entity\Customer;
use App\Entity\Project;
use App\Entity\Timesheet;

/**
 * Shapes Kimai entities into the compact structures the agent sees.
 *
 * Deliberately hand-built rather than routed through the JMS serializer used by the REST
 * API: the agent needs a small, stable vocabulary, not the API's full representation.
 */
final class EntityFormatter
{
    /**
     * @return array<string, mixed>
     */
    public function customer(Customer $customer): array
    {
        return [
            'id' => $customer->getId(),
            'name' => $customer->getName(),
            'number' => $customer->getNumber(),
            'visible' => $customer->isVisible(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function project(Project $project): array
    {
        $customer = $project->getCustomer();

        return [
            'id' => $project->getId(),
            'name' => $project->getName(),
            'number' => $project->getNumber(),
            'visible' => $project->isVisible(),
            'customer_id' => $customer?->getId(),
            'customer_name' => $customer?->getName(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function activity(Activity $activity): array
    {
        $project = $activity->getProject();

        return [
            'id' => $activity->getId(),
            'name' => $activity->getName(),
            'number' => $activity->getNumber(),
            'visible' => $activity->isVisible(),
            'global' => $activity->isGlobal(),
            'project_id' => $project?->getId(),
            'project_name' => $project?->getName(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function timesheet(Timesheet $timesheet): array
    {
        $begin = $timesheet->getBegin();
        $end = $timesheet->getEnd();
        $project = $timesheet->getProject();
        $activity = $timesheet->getActivity();

        // Computed from begin/end rather than getDuration(), which is explicitly documented
        // as unreliable for running records.
        $seconds = null;
        if ($begin !== null) {
            $until = $end ?? new \DateTime('now', $begin->getTimezone());
            $seconds = $until->getTimestamp() - $begin->getTimestamp();
        }

        return [
            'id' => $timesheet->getId(),
            'running' => $timesheet->isRunning(),
            'begin' => $begin?->format(\DateTimeInterface::ATOM),
            'end' => $end?->format(\DateTimeInterface::ATOM),
            'duration_minutes' => $seconds === null ? null : (int) floor($seconds / 60),
            'elapsed_minutes' => $timesheet->isRunning() && $seconds !== null ? (int) floor($seconds / 60) : null,
            'description' => $timesheet->getDescription(),
            // Re-indexed, because replacing tags leaves gaps that would encode as a JSON object.
            'tags' => array_values($timesheet->getTagsAsArray()),
            'project_id' => $project?->getId(),
            'project_name' => $project?->getName(),
            'customer_name' => $project?->getCustomer()?->getName(),
            'activity_id' => $activity?->getId(),
            'activity_name' => $activity?->getName(),
        ];
    }
}
