<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Activity;
use App\Repository\ActivityRepository;
use App\Repository\Query\ActivityQuery;
use App\Repository\Query\VisibilityInterface;
use App\Utils\SearchTerm;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Search\NarrowingTerm;
use KimaiPlugin\McpBundle\Security\CurrentUser;

final class ListActivities implements ToolInterface
{
    public function __construct(
        private readonly ActivityRepository $repository,
        private readonly EntityResolver $resolver,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser
    ) {
    }

    public function getName(): string
    {
        return 'list_activities';
    }

    public function getDescription(): string
    {
        return 'List Kimai activities — the kind of work being done, such as Planning, Implementation '
            . 'or Bug Fixing. Pass "project" to see that project\'s activities. Activities with '
            . '"global": true belong to no project and can be used with any project.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'project' => ['type' => ['integer', 'string'], 'description' => 'Project ID or name. Returns that project\'s activities plus global ones.'],
                'term' => ['type' => 'string', 'description' => 'Filter activities whose name, number or comment contains this text — a match may not appear in the name shown.'],
                'visible' => ['type' => 'boolean', 'description' => 'true (default) returns only active activities; false returns archived ones too.'],
                'limit' => ['type' => 'integer', 'description' => 'Maximum number of activities to return. Default 50.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $query = new ActivityQuery();
        $query->setCurrentUser($this->currentUser->get());
        $query->setVisibility(($arguments['visible'] ?? true) === false ? VisibilityInterface::SHOW_BOTH : VisibilityInterface::SHOW_VISIBLE);
        $limit = max(1, min(500, (int) ($arguments['limit'] ?? 50)));
        $query->setPageSize($limit);

        if (isset($arguments['project'])) {
            /** @var int|string $needle */
            $needle = $arguments['project'];
            $query->setProjects([$this->resolver->resolveProject($needle)]);
        }

        if (isset($arguments['term']) && \is_string($arguments['term']) && $arguments['term'] !== '') {
            $query->setSearchTerm(new SearchTerm(NarrowingTerm::sanitize($arguments['term'])));
        }

        /** @var array<Activity> $activities */
        $activities = $this->repository->getActivitiesForQuery($query);
        // ActivityRepository exposes no result-limiting mechanism, so the advertised
        // "limit" is enforced here rather than at the query.
        $activities = \array_slice($activities, 0, $limit);
        $formatted = array_map($this->formatter->activity(...), $activities);

        return ToolResult::success(['activities' => $formatted, 'count' => \count($formatted)]);
    }
}
