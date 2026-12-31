<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Timesheet;
use App\Repository\TimesheetRepository;
use App\Timesheet\TimesheetService;
use App\Voter\TimesheetVoter;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Security\CurrentUser;
use Symfony\Bundle\SecurityBundle\Security;

final class UpdateActiveTimer implements ToolInterface
{
    public function __construct(
        private readonly TimesheetService $timesheetService,
        private readonly TimesheetRepository $repository,
        private readonly TagApplier $tagApplier,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'update_active_timer';
    }

    public function getDescription(): string
    {
        return 'Refine the description or tags of a running timer, without stopping it. Pass the ID '
            . 'returned by start_timer; it is required when several timers are running. Both fields REPLACE what is there, they do not append. Use this when the '
            . 'work turns out to be different from what you first noted. This cannot change the '
            . 'project or activity — start_timer again for that.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'ID of the running entry. May be omitted only when a single timer is running.'],
                'description' => ['type' => 'string', 'description' => 'Replaces the current note.'],
                'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Replaces the current tag set. Unknown tags are created.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $running = $this->repository->getActiveEntries($this->currentUser->get());

        if ($running === []) {
            return ToolResult::error('No timer is currently running, so there is nothing to update.');
        }

        if (isset($arguments['id'])) {
            $id = (int) $arguments['id'];
            $running = array_values(array_filter(
                $running,
                static fn (Timesheet $entry): bool => $entry->getId() === $id
            ));

            if ($running === []) {
                return ToolResult::error(\sprintf('No running timer of yours found with ID %d.', $id));
            }
        } elseif (\count($running) > 1) {
            return ToolResult::error(\sprintf(
                'Several timers are running (IDs %s), and some may belong to another session. Pass the "id" of your own.',
                implode(', ', array_map(static fn (Timesheet $entry): int => (int) $entry->getId(), $running))
            ));
        }

        $timesheet = $running[0];

        // saveTimesheet() routes to TimesheetService::updateTimesheet(), which is explicitly
        // documented as NOT validating the given timesheet and performs no authorization of
        // its own. Kimai's own REST API checks this same permission (#[IsGranted('edit',
        // 'timesheet')] in TimesheetController::patchAction()) before allowing an update, e.g.
        // to refuse editing a running entry that falls inside a configured lockdown period.
        if (!$this->security->isGranted(TimesheetVoter::EDIT, $timesheet)) {
            return ToolResult::error(
                'Permission denied — you are not allowed to edit this timesheet entry, for example '
                    . 'because it falls within a locked-down period.'
            );
        }

        if (isset($arguments['description'])) {
            $timesheet->setDescription((string) $arguments['description']);
        }

        if (isset($arguments['tags'])) {
            /** @var array<string> $names */
            $names = $arguments['tags'];
            $this->tagApplier->replace($timesheet, $names);
        }

        $this->timesheetService->saveTimesheet($timesheet);

        return ToolResult::success(['timer' => $this->formatter->timesheet($timesheet)]);
    }
}
