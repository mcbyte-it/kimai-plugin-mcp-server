<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Timesheet;
use App\Repository\TimesheetRepository;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;

final class ListTimesheets implements ToolInterface
{
    public function __construct(
        private readonly TimesheetRepository $repository,
        private readonly TimesheetQueryFactory $queryFactory,
        private readonly EntityFormatter $formatter
    ) {
    }

    public function getName(): string
    {
        return 'list_timesheets';
    }

    public function getDescription(): string
    {
        return 'List your own recorded time entries, newest first, optionally filtered by date range, '
            . 'customer, project or activity. Use this to answer questions about what was worked on '
            . 'and for how long. For totals rather than individual entries, use get_time_summary.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'from' => ['type' => 'string', 'description' => 'Earliest date, as YYYY-MM-DD or ISO-8601. Applied at whole-day granularity — any time-of-day is ignored.'],
                'to' => ['type' => 'string', 'description' => 'Latest date, as YYYY-MM-DD or ISO-8601. Inclusive. Applied at whole-day granularity — any time-of-day is ignored.'],
                'customer' => ['type' => ['integer', 'string'], 'description' => 'Customer ID or name.'],
                'project' => ['type' => ['integer', 'string'], 'description' => 'Project ID or name.'],
                'activity' => ['type' => ['integer', 'string'], 'description' => 'Activity ID or name.'],
                'limit' => ['type' => 'integer', 'description' => 'Maximum number of entries to return. Default 50.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $query = $this->queryFactory->build($arguments);

        /** @var array<Timesheet> $entries */
        $entries = $this->repository->getTimesheetsForQuery($query);
        $formatted = array_map($this->formatter->timesheet(...), $entries);

        $totalMinutes = array_sum(array_map(
            static fn (array $entry): int => (int) ($entry['duration_minutes'] ?? 0),
            $formatted
        ));

        return ToolResult::success([
            'timesheets' => $formatted,
            'count' => \count($formatted),
            'total_minutes' => $totalMinutes,
        ]);
    }
}
