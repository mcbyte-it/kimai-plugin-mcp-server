<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Repository\Query\CustomerQuery;
use App\Repository\Query\VisibilityInterface;
use App\Utils\SearchTerm;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Search\NarrowingTerm;
use KimaiPlugin\McpBundle\Security\CurrentUser;

final class ListCustomers implements ToolInterface
{
    public function __construct(
        private readonly CustomerRepository $repository,
        private readonly EntityFormatter $formatter,
        private readonly CurrentUser $currentUser
    ) {
    }

    public function getName(): string
    {
        return 'list_customers';
    }

    public function getDescription(): string
    {
        return 'List Kimai customers (clients) visible to you. Use this to discover which customer '
            . 'to bill work against, or to check whether a customer already exists before creating one. '
            . 'Pass "term" to filter by a substring of the name, number, or another detail such as '
            . 'company, VAT ID or contact info.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'term' => ['type' => 'string', 'description' => 'Filter customers whose name, number, comment, company, VAT ID, contact, phone, email or address contains this text — a match may not appear in the name shown.'],
                'visible' => ['type' => 'boolean', 'description' => 'true (default) returns only active customers; false returns archived ones too.'],
                'limit' => ['type' => 'integer', 'description' => 'Maximum number of customers to return. Default 50.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $query = new CustomerQuery();
        $query->setCurrentUser($this->currentUser->get());
        $query->setVisibility(($arguments['visible'] ?? true) === false ? VisibilityInterface::SHOW_BOTH : VisibilityInterface::SHOW_VISIBLE);
        $limit = max(1, min(500, (int) ($arguments['limit'] ?? 50)));
        $query->setPageSize($limit);

        if (isset($arguments['term']) && \is_string($arguments['term']) && $arguments['term'] !== '') {
            $query->setSearchTerm(new SearchTerm(NarrowingTerm::sanitize($arguments['term'])));
        }

        /** @var array<Customer> $customers */
        $customers = $this->repository->getCustomersForQuery($query);
        // CustomerRepository exposes no result-limiting mechanism, so the advertised
        // "limit" is enforced here rather than at the query.
        $customers = \array_slice($customers, 0, $limit);
        $formatted = array_map($this->formatter->customer(...), $customers);

        return ToolResult::success(['customers' => $formatted, 'count' => \count($formatted)]);
    }
}
