<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Repository\TimesheetRepository;
use App\Timesheet\TimesheetService;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;
use KimaiPlugin\McpBundle\Security\CurrentUser;

/**
 * Also serves as the "switch activity" operation: TimesheetService stops running entries when a
 * new one starts, governed by timesheet.active_entries.hard_limit. A separate switch tool would
 * only give the agent a decision it can get wrong.
 */
final class StartTimer implements ToolInterface
{
    public function __construct(
        private readonly TimesheetService $timesheetService,
        private readonly TimesheetRepository $timesheetRepository,
        private readonly TagApplier $tagApplier,
        private readonly EntityResolver $resolver,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser
    ) {
    }

    public function getName(): string
    {
        return 'start_timer';
    }

    public function getDescription(): string
    {
        return 'Start tracking time on a project and activity. This is also how you switch activity: '
            . 'Kimai stops a previously running entry only when the configured concurrent-timer limit '
            . 'requires it — call this again whenever the kind of work changes rather than stopping '
            . 'first. The response reports what was actually stopped under "stopped"; if a previous '
            . 'entry could not be stopped because the limit allows more than one concurrent timer, it '
            . 'is listed under "still_running" instead, so check that key rather than assuming the '
            . 'switch happened. Put a short factual note in "description" saying what you are doing.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'project' => ['type' => ['integer', 'string'], 'description' => 'Project ID or name to bill against.'],
                'activity' => ['type' => ['integer', 'string'], 'description' => 'Activity ID or name, e.g. "Implementation". Resolved within the project, plus global activities.'],
                'description' => ['type' => 'string', 'description' => 'Short note describing the work.'],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Tag names. Tags that do not exist yet are created.'],
                'begin' => ['type' => 'string', 'description' => 'Start time as ISO-8601. Defaults to now. Use only to correct a start you missed.'],
            ],
            'required' => ['project', 'activity'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $user = $this->currentUser->get();

        /** @var int|string $projectNeedle */
        $projectNeedle = $arguments['project'];
        $project = $this->resolver->resolveProject($projectNeedle);

        /** @var int|string $activityNeedle */
        $activityNeedle = $arguments['activity'];
        $activity = $this->resolver->resolveActivity($activityNeedle, $project);

        // Captured before saving, because saveNewTimesheet() stops them as a side effect.
        $previouslyRunning = $this->timesheetRepository->getActiveEntries($user);

        $timesheet = $this->timesheetService->createNewTimesheet($user);
        $this->timesheetService->prepareNewTimesheet($timesheet);
        $timesheet->setProject($project);
        $timesheet->setActivity($activity);

        if (isset($arguments['description'])) {
            $timesheet->setDescription((string) $arguments['description']);
        }

        if (isset($arguments['begin'])) {
            $timesheet->setBegin($this->parseBegin((string) $arguments['begin']));
        }

        if (isset($arguments['tags'])) {
            /** @var array<string> $tags */
            $tags = $arguments['tags'];
            $this->tagApplier->replace($timesheet, $tags);
        }

        $this->timesheetService->saveTimesheet($timesheet);

        // saveTimesheet() only stops as many previously-running entries as the configured
        // timesheet.active_entries.hard_limit requires (see TimesheetService::stopActiveEntries()),
        // so a previously-running entry is not guaranteed to have been stopped. Reload each one
        // from the database rather than trusting the captured object, to report the truth
        // regardless of whether the in-memory instance happens to reflect the change.
        $stopped = [];
        $stillRunning = [];

        foreach ($previouslyRunning as $entry) {
            if ($entry->getId() === $timesheet->getId()) {
                continue;
            }

            $entryId = $entry->getId();
            $reloaded = $entryId === null ? $entry : ($this->timesheetRepository->find($entryId) ?? $entry);

            if ($reloaded->getEnd() !== null) {
                $stopped[] = $this->formatter->timesheet($reloaded);
            } else {
                $stillRunning[] = $this->formatter->timesheet($reloaded);
            }
        }

        $result = [
            'started' => $this->formatter->timesheet($timesheet),
            'stopped' => $stopped,
        ];

        if ($stillRunning !== []) {
            $result['still_running'] = $stillRunning;
        }

        return ToolResult::success($result);
    }

    private function parseBegin(string $value): \DateTime
    {
        $date = \DateTime::createFromFormat(\DateTimeInterface::ATOM, $value)
            ?: \DateTime::createFromFormat('Y-m-d\TH:i:s', $value);

        if ($date === false) {
            throw new ResolutionException(\sprintf(
                'Could not understand the start time "%s". Use ISO-8601, e.g. 2026-08-01T09:30:00+02:00.',
                $value
            ));
        }

        return $date;
    }
}
