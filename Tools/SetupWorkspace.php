<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Customer\CustomerService;
use App\Project\ProjectService;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Find-or-create the whole customer/project/activity chain in one idempotent call.
 *
 * Resolution happens before creation at every level, so the normal path cannot produce
 * duplicates. Note that project names are only unique within a customer: the same project
 * name under a different customer is a genuinely different project and will be created.
 */
final class SetupWorkspace implements ToolInterface
{
    public function __construct(
        private readonly CustomerService $customerService,
        private readonly ProjectService $projectService,
        private readonly CreateActivities $createActivities,
        private readonly EntityFormatter $formatter,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'setup_workspace';
    }

    public function getDescription(): string
    {
        return 'Prepare Kimai for tracking work on a codebase: find or create the customer, find or '
            . 'create the project under it, and ensure a set of activities exists. Idempotent and safe '
            . 'to call repeatedly — nothing is duplicated. Call this once when starting on a project '
            . 'that has no Kimai setup yet, then use start_timer. Without "activities" it creates '
            . 'Planning, Spec Writing, Implementation, Bug Fixing, Code Review and Research.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'customer' => ['type' => 'string', 'description' => 'Customer name. Created if it does not exist.'],
                'project' => ['type' => 'string', 'description' => 'Project name. Created under that customer if it does not exist.'],
                'activities' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Activity names to ensure exist on the project. Omit for the default set.',
                ],
            ],
            'required' => ['customer', 'project'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        $customerName = trim((string) $arguments['customer']);
        $projectName = trim((string) $arguments['project']);

        $customer = $this->customerService->findCustomerByName($customerName);
        $customerCreated = false;

        if ($customer !== null && !$customer->isVisible()) {
            return ToolResult::error(\sprintf(
                'An archived customer named "%s" already exists (ID %d). Un-archive it in Kimai or '
                    . 'choose a different name — an archived customer cannot be billed against.',
                $customerName,
                (int) $customer->getId()
            ));
        }

        if ($customer === null) {
            if (!$this->security->isGranted('create_customer')) {
                return ToolResult::error(\sprintf(
                    'Customer "%s" does not exist and your Kimai user may not create customers.',
                    $customerName
                ));
            }

            $customer = $this->customerService->createNewCustomer($customerName);
            $this->customerService->saveCustomer($customer);
            $customerCreated = true;
        }

        $project = $this->projectService->findProjectByName($projectName, $customer);
        $projectCreated = false;

        if ($project !== null && !$project->isVisible()) {
            return ToolResult::error(\sprintf(
                'An archived project named "%s" already exists under customer "%s" (ID %d). Un-archive '
                    . 'it in Kimai or choose a different name — an archived project cannot be billed against.',
                $projectName,
                $customer->getName(),
                (int) $project->getId()
            ));
        }

        if ($project === null) {
            if (!$this->security->isGranted('create_project')) {
                return ToolResult::error(\sprintf(
                    'Project "%s" does not exist and your Kimai user may not create projects.',
                    $projectName
                ));
            }

            $project = $this->projectService->createNewProject($customer);
            $project->setName($projectName);
            $this->projectService->saveProject($project);
            $projectCreated = true;
        }

        /** @var array<string> $activityNames */
        $activityNames = $arguments['activities'] ?? CreateActivities::DEFAULT_ACTIVITIES;

        // Only enforce the permission if something actually needs creating — otherwise a
        // repeat call with nothing left to do would fail for a role that only lacks
        // create_activity, breaking the idempotency this tool promises.
        $missing = $this->createActivities->findMissing($activityNames, $project);

        if ($missing !== [] && !$this->security->isGranted('create_activity')) {
            return ToolResult::error('Your Kimai user may not create activities, so the workspace is incomplete.');
        }

        $activities = $this->createActivities->createMissing($activityNames, $project);

        return ToolResult::success([
            'customer' => $this->formatter->customer($customer),
            'customer_created' => $customerCreated,
            'project' => $this->formatter->project($project),
            'project_created' => $projectCreated,
            'activities' => $activities,
        ]);
    }
}
