<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Repository\TimesheetRepository;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Security\CurrentUser;

final class GetActiveTimer implements ToolInterface
{
    public function __construct(
        private readonly TimesheetRepository $repository,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser
    ) {
    }

    public function getName(): string
    {
        return 'get_active_timer';
    }

    public function getDescription(): string
    {
        return 'Show your currently running timer, if any, including elapsed_minutes. Call this '
            . 'whenever you are unsure what is being tracked, before starting a new timer, or to '
            . 'check whether a timer was left running — an implausibly large elapsed_minutes means '
            . 'it was, and you should stop it.';
    }

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => [], 'required' => []];
    }

    public function execute(array $arguments): ToolResult
    {
        $running = $this->repository->getActiveEntries($this->currentUser->get());
        $formatted = array_map($this->formatter->timesheet(...), $running);

        return ToolResult::success([
            'running' => $formatted,
            'count' => \count($formatted),
        ]);
    }
}
