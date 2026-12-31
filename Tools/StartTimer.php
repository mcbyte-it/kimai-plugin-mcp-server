<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Configuration\SystemConfiguration;
use App\Entity\Project;
use App\Entity\Timesheet;
use App\Repository\TimesheetRepository;
use App\Timesheet\TimesheetService;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Security\CurrentUser;

/**
 * TimesheetService stops the oldest running entries when a new one starts, governed by
 * timesheet.active_entries.hard_limit. Several agent sessions can share one user, so this tool
 * refuses to let that happen to an entry on another project unless told to.
 */
final class StartTimer implements ToolInterface
{
    public function __construct(
        private readonly TimesheetService $timesheetService,
        private readonly TimesheetRepository $timesheetRepository,
        private readonly SystemConfiguration $configuration,
        private readonly TagApplier $tagApplier,
        private readonly DateTimeParser $dateTimeParser,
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
        return 'Start tracking time on a project and activity. Remember the ID returned under "started": '
            . 'stop_timer needs it. When the kind of work changes, stop your own entry by ID, then call '
            . 'this again. If the configured concurrent-timer limit is reached, Kimai stops the oldest '
            . 'running entry; this is refused when that entry is on a different project, because it '
            . 'may belong to another session, unless you pass "force". The response lists entries it '
            . 'stopped under "stopped" and other entries that keep running under "still_running". Put '
            . 'a short factual note in "description" saying what you are doing.';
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
                'force' => ['type' => 'boolean', 'description' => 'Start even if that stops a running entry on a different project. Only use this when the user agrees or that entry is your own.'],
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

        if (($arguments['force'] ?? false) !== true) {
            $foreign = $this->findForeignEntriesToBeStopped($previouslyRunning, $project);

            if ($foreign !== []) {
                return $this->refuse($foreign);
            }
        }

        $timesheet = $this->timesheetService->createNewTimesheet($user);
        $this->timesheetService->prepareNewTimesheet($timesheet);
        $timesheet->setProject($project);
        $timesheet->setActivity($activity);

        if (isset($arguments['description'])) {
            $timesheet->setDescription((string) $arguments['description']);
        }

        if (isset($arguments['begin'])) {
            $timesheet->setBegin($this->dateTimeParser->parse((string) $arguments['begin'], $user, 'begin'));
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

    /**
     * Predicts which entries TimesheetService::stopActiveEntries() would stop, and returns those
     * on another project. It stops the oldest entries first, until the limit is respected.
     *
     * @param array<Timesheet> $running newest first
     * @return array<Timesheet>
     */
    private function findForeignEntriesToBeStopped(array $running, Project $project): array
    {
        $excess = \count($running) + 1 - $this->configuration->getTimesheetActiveEntriesHardLimit();

        if ($excess <= 0) {
            return [];
        }

        return array_values(array_filter(
            \array_slice(array_reverse($running), 0, $excess),
            static fn (Timesheet $entry): bool => $entry->getProject()?->getId() !== $project->getId()
        ));
    }

    /**
     * @param array<Timesheet> $entries
     */
    private function refuse(array $entries): ToolResult
    {
        $list = array_map(static fn (Timesheet $entry): string => \sprintf(
            '#%d on project "%s" (%s), running since %s',
            (int) $entry->getId(),
            (string) $entry->getProject()?->getName(),
            (string) $entry->getActivity()?->getName(),
            (string) $entry->getBegin()?->format(\DateTimeInterface::ATOM)
        ), $entries);

        return ToolResult::error(\sprintf(
            'Nothing was started, because the concurrent-timer limit is reached and starting would stop '
                . 'a timer on a different project: %s. It may belong to another session. If it is your '
                . 'own, stop it by ID first. Otherwise ask the user before calling start_timer again '
                . 'with "force": true.',
            implode('; ', $list)
        ));
    }
}
