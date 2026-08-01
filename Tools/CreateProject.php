<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Project\ProjectService;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;
use Symfony\Bundle\SecurityBundle\Security;

final class CreateProject implements ToolInterface
{
    public function __construct(
        private readonly ProjectService $projectService,
        private readonly EntityResolver $resolver,
        private readonly EntityFormatter $formatter,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'create_project';
    }

    public function getDescription(): string
    {
        return 'Create a new Kimai project under a customer. Project names are only unique within a '
            . 'customer, so the same name may legitimately exist under several customers. To set up a '
            . 'customer, project and activities together, prefer setup_workspace.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'Project name.'],
                'customer' => ['type' => ['integer', 'string'], 'description' => 'Customer ID or name that owns this project.'],
                'order_number' => ['type' => 'string', 'description' => 'Optional order or reference number.'],
                'start' => ['type' => 'string', 'description' => 'Optional project start date, YYYY-MM-DD.'],
                'end' => ['type' => 'string', 'description' => 'Optional project end date, YYYY-MM-DD.'],
            ],
            'required' => ['name', 'customer'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        if (!$this->security->isGranted('create_project')) {
            return ToolResult::error('Permission denied — your Kimai user may not create projects.');
        }

        /** @var int|string $customerNeedle */
        $customerNeedle = $arguments['customer'];
        $customer = $this->resolver->resolveCustomer($customerNeedle);

        $project = $this->projectService->createNewProject($customer);
        $project->setName((string) $arguments['name']);

        if (isset($arguments['order_number'])) {
            $project->setOrderNumber((string) $arguments['order_number']);
        }
        if (isset($arguments['start'])) {
            $project->setStart($this->parseDate((string) $arguments['start'], 'start'));
        }
        if (isset($arguments['end'])) {
            $project->setEnd($this->parseDate((string) $arguments['end'], 'end'));
        }

        $this->projectService->saveProject($project);

        return ToolResult::success(['project' => $this->formatter->project($project)]);
    }

    private function parseDate(string $value, string $field): \DateTime
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $value);

        if ($date === false) {
            throw new ResolutionException(\sprintf('Could not understand the date "%s" for "%s". Use YYYY-MM-DD.', $value, $field));
        }

        return $date;
    }
}
