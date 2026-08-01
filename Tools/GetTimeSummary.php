<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Timesheet;
use App\Repository\TimesheetRepository;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;

/**
 * Aggregates the same TimesheetQuery result set that list_timesheets uses, rather than going
 * through TimesheetStatisticService — one data path, one set of filter semantics.
 */
final class GetTimeSummary implements ToolInterface
{
    private const MAX_ENTRIES = 5000;

    public function __construct(
        private readonly TimesheetRepository $repository,
        private readonly TimesheetQueryFactory $queryFactory,
        private readonly EntityFormatter $formatter
    ) {
    }

    public function getName(): string
    {
        return 'get_time_summary';
    }

    public function getDescription(): string
    {
        return 'Total your tracked time over a date range, grouped by project, activity or day. '
            . 'Use this to answer "how long did I spend on X" rather than listing every entry. '
            . 'Running timers are included and counted up to now.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Start of the range, as YYYY-MM-DD or ISO-8601. Applied at whole-day granularity — any time-of-day is ignored.'],
                'to' => ['type' => 'string', 'description' => 'End of the range, as YYYY-MM-DD or ISO-8601. Inclusive. Applied at whole-day granularity — any time-of-day is ignored.'],
                'group_by' => ['type' => 'string', 'enum' => ['project', 'activity', 'day'], 'description' => 'How to group the totals.'],
                'customer' => ['type' => ['integer', 'string'], 'description' => 'Customer ID or name.'],
                'project' => ['type' => ['integer', 'string'], 'description' => 'Project ID or name.'],
                'activity' => ['type' => ['integer', 'string'], 'description' => 'Activity ID or name.'],
            ],
            'required' => ['from', 'to'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $groupBy = (string) ($arguments['group_by'] ?? 'project');

        $query = $this->queryFactory->build($arguments, self::MAX_ENTRIES);
        $query->setPageSize(self::MAX_ENTRIES);
        // setMaxResults() is what actually bounds the result set — see the note in
        // TimesheetQueryFactory. Without this, the "truncated" notice below would be a lie.
        $query->setMaxResults(self::MAX_ENTRIES);

        /** @var array<Timesheet> $entries */
        $entries = $this->repository->getTimesheetsForQuery($query);

        $groups = [];
        $total = 0;

        foreach ($entries as $entry) {
            $formatted = $this->formatter->timesheet($entry);
            $minutes = (int) ($formatted['duration_minutes'] ?? 0);
            $total += $minutes;

            $key = match ($groupBy) {
                'activity' => (string) ($formatted['activity_name'] ?? 'Unassigned'),
                'day' => substr((string) ($formatted['begin'] ?? ''), 0, 10),
                default => (string) ($formatted['project_name'] ?? 'Unassigned'),
            };

            if (!\array_key_exists($key, $groups)) {
                $groups[$key] = ['key' => $key, 'minutes' => 0, 'entries' => 0];
            }

            $groups[$key]['minutes'] += $minutes;
            ++$groups[$key]['entries'];
        }

        $result = array_values($groups);
        usort($result, static fn (array $a, array $b): int => $b['minutes'] <=> $a['minutes']);

        $summary = [
            'group_by' => $groupBy,
            'from' => $arguments['from'],
            'to' => $arguments['to'],
            'groups' => $result,
            'total_minutes' => $total,
            'count' => \count($entries),
        ];

        if (\count($entries) >= self::MAX_ENTRIES) {
            $summary['truncated'] = \sprintf(
                'Only the first %d entries were summed. Narrow the date range for an accurate total.',
                self::MAX_ENTRIES
            );
        }

        return ToolResult::success($summary);
    }
}
