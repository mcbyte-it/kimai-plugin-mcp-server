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

final class StopTimer implements ToolInterface
{
    public function __construct(
        private readonly TimesheetService $timesheetService,
        private readonly TimesheetRepository $repository,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'stop_timer';
    }

    public function getDescription(): string
    {
        return 'Stop the timer that is currently running. Call this when the work ends. To move to a '
            . 'different kind of work you do not need this — call start_timer again, which stops the '
            . 'current entry for you.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'Timesheet entry ID. Omit to stop whatever is currently running.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $user = $this->currentUser->get();

        if (isset($arguments['id'])) {
            $timesheet = $this->repository->find((int) $arguments['id']);

            if ($timesheet === null || $timesheet->getUser()?->getId() !== $user->getId()) {
                return ToolResult::error(\sprintf('No timesheet entry of yours found with ID %d.', (int) $arguments['id']));
            }
        } else {
            $running = $this->repository->getActiveEntries($user);

            if ($running === []) {
                return ToolResult::error('No timer is currently running, so there is nothing to stop.');
            }

            $timesheet = $running[0];
        }

        // stopTimesheet() performs no authorization of its own. Kimai's own REST API checks
        // this same permission (#[IsGranted('stop', 'timesheet')] in
        // TimesheetController::stopAction()) before allowing a stop, e.g. to refuse stopping
        // an entry that falls inside a configured lockdown period.
        if (!$this->security->isGranted(TimesheetVoter::STOP, $timesheet)) {
            return ToolResult::error(
                'Permission denied — you are not allowed to stop this timesheet entry, for example '
                    . 'because it falls within a locked-down period.'
            );
        }

        // stopTimesheet() returns early for an already-stopped entry, so repeating this is a no-op.
        $this->timesheetService->stopTimesheet($timesheet);

        return ToolResult::success(['timer' => $this->formatter->timesheet($timesheet)]);
    }
}
