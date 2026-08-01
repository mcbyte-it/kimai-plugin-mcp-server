<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Activity\ActivityService;
use App\Entity\Activity;
use App\Entity\Project;
use KimaiPlugin\McpBundle\Mcp\EntityFormatter;
use KimaiPlugin\McpBundle\Mcp\ToolInterface;
use KimaiPlugin\McpBundle\Mcp\ToolResult;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;
use Symfony\Bundle\SecurityBundle\Security;

final class CreateActivities implements ToolInterface
{
    /**
     * The activity set created when setup_workspace is called without an explicit list.
     * A documented convention of this plugin, not a constraint — any names may be passed.
     */
    public const DEFAULT_ACTIVITIES = [
        'Planning',
        'Spec Writing',
        'Implementation',
        'Bug Fixing',
        'Code Review',
        'Research',
    ];

    public function __construct(
        private readonly ActivityService $activityService,
        private readonly EntityResolver $resolver,
        private readonly EntityFormatter $formatter,
        private readonly Security $security
    ) {
    }

    public function getName(): string
    {
        return 'create_activities';
    }

    public function getDescription(): string
    {
        return 'Create one or more activities in a single call, optionally attached to a project. '
            . 'Names that already exist in the same scope are skipped rather than duplicated, so this '
            . 'is safe to repeat. Use it to set up the kinds of work you will track, such as Planning, '
            . 'Implementation and Bug Fixing.';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'names' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Activity names to create.',
                ],
                'project' => [
                    'type' => ['integer', 'string'],
                    'description' => 'Project ID or name. Omit to create global activities usable with any project.',
                ],
            ],
            'required' => ['names'],
        ];
    }

    public function execute(array $arguments): ToolResult
    {
        if (!$this->security->isGranted('create_activity')) {
            return ToolResult::error('Permission denied — your Kimai user may not create activities.');
        }

        $project = null;
        if (isset($arguments['project'])) {
            /** @var int|string $needle */
            $needle = $arguments['project'];
            $project = $this->resolver->resolveProject($needle);
        }

        /** @var array<string> $names */
        $names = $arguments['names'];

        $outcome = $this->createMissing($names, $project);

        return ToolResult::success([
            'created' => $outcome['created'],
            'existing' => $outcome['existing'],
            'project_id' => $project?->getId(),
            'project_name' => $project?->getName(),
        ]);
    }

    /**
     * Shared with setup_workspace so both tools have identical skip-if-exists semantics.
     *
     * @param array<string> $names
     * @return array{created: array<array<string, mixed>>, existing: array<array<string, mixed>>}
     */
    public function createMissing(array $names, ?Project $project): array
    {
        $created = [];
        $existing = [];

        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            $found = $this->activityService->findActivityByName($name, $project);
            if ($found !== null) {
                $this->assertVisible($found, $name);
                $existing[] = $this->formatter->activity($found);
                continue;
            }

            $activity = $this->activityService->createNewActivity($project);
            $activity->setName($name);
            $this->activityService->saveActivity($activity);

            $created[] = $this->formatter->activity($activity);
        }

        return ['created' => $created, 'existing' => $existing];
    }

    /**
     * Names from the given list that do not yet exist in this scope — lets a caller such as
     * setup_workspace check "would this actually create anything?" before deciding whether
     * the create_activity permission needs to be enforced at all.
     *
     * @param array<string> $names
     * @return array<string>
     */
    public function findMissing(array $names, ?Project $project): array
    {
        $missing = [];

        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            $found = $this->activityService->findActivityByName($name, $project);
            if ($found === null) {
                $missing[] = $name;
                continue;
            }

            $this->assertVisible($found, $name);
        }

        return $missing;
    }

    /**
     * An archived activity must never be silently reported as "existing": it cannot be used
     * with start_timer (TimesheetVoter::checkActivity() refuses invisible activities), so
     * treating it as a usable match would trap the caller in a loop it cannot see the cause of.
     */
    private function assertVisible(Activity $activity, string $name): void
    {
        if (!$activity->isVisible()) {
            throw new ResolutionException(\sprintf(
                'An archived activity named "%s" already exists (ID %d). Un-archive it in Kimai or '
                    . 'choose a different name — an archived activity cannot be used to start a timer.',
                $name,
                (int) $activity->getId()
            ));
        }
    }
}
