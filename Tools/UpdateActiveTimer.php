<?php

namespace KimaiPlugin\McpBundle\Tools;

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
        return 'Refine the description or tags of the timer that is currently running, without '
            . 'stopping it. Both fields REPLACE what is there, they do not append. Use this when the '
            . 'work turns out to be different from what you first noted. This cannot change the '
            . 'project or activity — start_timer again for that.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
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
