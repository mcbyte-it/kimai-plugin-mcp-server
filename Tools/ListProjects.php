<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Project;
use App\Repository\ProjectRepository;
use App\Repository\Query\ProjectQuery;
use App\Repository\Query\VisibilityInterface;
use App\Utils\SearchTerm;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Search\NarrowingTerm;
use KimaiPlugin\McpBundle\Security\CurrentUser;

final class ListProjects implements ToolInterface
{
    public function __construct(
        private readonly ProjectRepository $repository,
        private readonly EntityResolver $resolver,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser
    ) {
    }

    public function getName(): string
    {
        return 'list_projects';
    }

    public function getDescription(): string
    {
        return 'List Kimai projects visible to you, optionally narrowed to one customer. Use this to '
            . 'find the project to bill time against, or to check whether a project already exists. '
            . 'Project names are not unique across customers, so pass "customer" when you know it.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'customer' => ['type' => ['integer', 'string'], 'description' => 'Customer ID or name. Only projects of this customer are returned.'],
                'term' => ['type' => 'string', 'description' => 'Filter projects whose name, number, comment or order number contains this text — a match may not appear in the name shown.'],
                'visible' => ['type' => 'boolean', 'description' => 'true (default) returns only active projects; false returns archived ones too.'],
                'limit' => ['type' => 'integer', 'description' => 'Maximum number of projects to return. Default 50.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $query = new ProjectQuery();
        $query->setCurrentUser($this->currentUser->get());
        $query->setVisibility(($arguments['visible'] ?? true) === false ? VisibilityInterface::SHOW_BOTH : VisibilityInterface::SHOW_VISIBLE);
        $limit = max(1, min(500, (int) ($arguments['limit'] ?? 50)));
        $query->setPageSize($limit);

        if (isset($arguments['customer'])) {
            /** @var int|string $needle */
            $needle = $arguments['customer'];
            $query->setCustomers([$this->resolver->resolveCustomer($needle)]);
        }

        if (isset($arguments['term']) && \is_string($arguments['term']) && $arguments['term'] !== '') {
            $query->setSearchTerm(new SearchTerm(NarrowingTerm::sanitize($arguments['term'])));
        }

        /** @var array<Project> $projects */
        $projects = $this->repository->getProjectsForQuery($query);
        // ProjectRepository exposes no result-limiting mechanism, so the advertised
        // "limit" is enforced here rather than at the query.
        $projects = \array_slice($projects, 0, $limit);
        $formatted = array_map($this->formatter->project(...), $projects);

        return ToolResult::success(['projects' => $formatted, 'count' => \count($formatted)]);
    }
}
