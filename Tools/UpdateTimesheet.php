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

/**
 * Corrects finished entries, mirroring the checks of Kimai's own PATCH /api/timesheets/{id}.
 */
final class UpdateTimesheet implements ToolInterface
{
    public function __construct(
        private readonly TimesheetService $timesheetService,
        private readonly TimesheetRepository $repository,
        private readonly DateTimeParser $dateTimeParser,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'update_timesheet';
    }

    public function getDescription(): string
    {
        return 'Correct the begin, end or description of a finished entry, for example one that was '
            . 'stopped too early or too late. Only the fields you pass are changed, and each one '
            . 'REPLACES the current value. Only correct entries you started yourself, or ones the user '
            . 'asked you to correct. This does not work on a running entry — use update_active_timer '
            . 'or stop_timer for that.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer', 'description' => 'ID of the finished timesheet entry.'],
                'begin' => ['type' => 'string', 'description' => 'New start time as ISO-8601. Without an offset it is read in the user\'s timezone.'],
                'end' => ['type' => 'string', 'description' => 'New end time as ISO-8601. Without an offset it is read in the user\'s timezone.'],
                'description' => ['type' => 'string', 'description' => 'Replaces the current note.'],
            ],
            'required' => ['id'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $user = $this->currentUser->get();
        $id = (int) $arguments['id'];
        $timesheet = $this->repository->find($id);

        if ($timesheet === null || $timesheet->getUser()?->getId() !== $user->getId()) {
            return ToolResult::error(\sprintf('No timesheet entry of yours found with ID %d.', $id));
        }

        if ($timesheet->isRunning()) {
            return ToolResult::error(\sprintf(
                'Entry %d is still running. Use update_active_timer to change its note, or stop_timer to end it.',
                $id
            ));
        }

        $changesTimes = isset($arguments['begin']) || isset($arguments['end']);

        if (!$changesTimes && !isset($arguments['description'])) {
            return ToolResult::error('Nothing to update — pass at least one of "begin", "end" or "description".');
        }

        // As in UpdateActiveTimer: saveTimesheet() performs no authorization of its own. This
        // refuses entries that are exported or inside a locked-down period.
        if (!$this->security->isGranted(TimesheetVoter::EDIT, $timesheet)) {
            return ToolResult::error(
                'Permission denied — you are not allowed to edit this timesheet entry, for example '
                    . 'because it was exported or falls within a locked-down period.'
            );
        }

        // Kimai's REST API silently ignores begin and end in this case; say so instead.
        if ($changesTimes && !$this->timesheetService->getActiveTrackingMode()->canUpdateTimesWithAPI()) {
            return ToolResult::error('Permission denied — the time-tracking mode configured in Kimai does not let you change begin or end times.');
        }

        // Parsed before anything is changed, so a bad value cannot leave a half-edited entry.
        $begin = isset($arguments['begin']) ? $this->dateTimeParser->parse((string) $arguments['begin'], $user, 'begin') : null;
        $end = isset($arguments['end']) ? $this->dateTimeParser->parse((string) $arguments['end'], $user, 'end') : null;

        if ($begin !== null) {
            $timesheet->setBegin($begin);
        }

        if ($end !== null) {
            $timesheet->setEnd($end);
        }

        if (isset($arguments['description'])) {
            $timesheet->setDescription((string) $arguments['description']);
        }

        // saveTimesheet() does not validate existing entries.
        $this->timesheetService->validateTimesheet($timesheet);
        $this->timesheetService->saveTimesheet($timesheet);

        return ToolResult::success(['timesheet' => $this->formatter->timesheet($timesheet)]);
    }
}
