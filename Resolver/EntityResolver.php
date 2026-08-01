<?php

namespace KimaiPlugin\McpBundle\Resolver;

use App\Entity\Activity;
use App\Entity\Customer;
use App\Entity\Project;
use App\Repository\ActivityRepository;
use App\Repository\CustomerRepository;
use App\Repository\ProjectRepository;
use App\Repository\Query\ActivityQuery;
use App\Repository\Query\CustomerQuery;
use App\Repository\Query\ProjectQuery;
use App\Repository\Query\VisibilityInterface;
use App\Utils\SearchTerm;
use KimaiPlugin\McpBundle\Search\NarrowingTerm;
use KimaiPlugin\McpBundle\Security\CurrentUser;

/**
 * Resolves a customer/project/activity from either a numeric ID or a name.
 *
 * Never guesses. When a name matches more than one entity at the same tier, the caller gets
 * a ResolutionException listing every candidate with its ID, which the agent can act on.
 */
final class EntityResolver
{
    private const CANDIDATE_LIMIT = 200;

    public function __construct(
        private readonly CustomerRepository $customerRepository,
        private readonly ProjectRepository $projectRepository,
        private readonly ActivityRepository $activityRepository,
        private readonly CurrentUser $currentUser
    ) {
    }

    public function resolveCustomer(int|string $needle, bool $includeInvisible = false): Customer
    {
        if ($this->looksLikeId($needle)) {
            $customer = $this->customerRepository->find((int) $needle);
            if ($customer === null) {
                throw new ResolutionException(\sprintf('No customer found with ID %d.', (int) $needle));
            }

            return $customer;
        }

        $query = new CustomerQuery();
        $this->prepare($query, (string) $needle, $includeInvisible);

        /** @var array<Customer> $candidates */
        $candidates = $this->customerRepository->getCustomersForQuery($query);

        return $this->pickOne((string) $needle, $candidates, 'customer', '');
    }

    public function resolveProject(int|string $needle, ?Customer $customer = null, bool $includeInvisible = false): Project
    {
        if ($this->looksLikeId($needle)) {
            $project = $this->projectRepository->find((int) $needle);
            if ($project === null) {
                throw new ResolutionException(\sprintf('No project found with ID %d.', (int) $needle));
            }

            return $project;
        }

        $query = new ProjectQuery();
        $this->prepare($query, (string) $needle, $includeInvisible);
        if ($customer !== null) {
            $query->setCustomers([$customer]);
        }

        /** @var array<Project> $candidates */
        $candidates = $this->projectRepository->getProjectsForQuery($query);

        return $this->pickOne(
            (string) $needle,
            $candidates,
            'project',
            $customer === null ? '' : \sprintf(' for customer "%s"', (string) $customer->getName())
        );
    }

    public function resolveActivity(int|string $needle, ?Project $project = null, bool $includeInvisible = false): Activity
    {
        if ($this->looksLikeId($needle)) {
            $activity = $this->activityRepository->find((int) $needle);
            if ($activity === null) {
                throw new ResolutionException(\sprintf('No activity found with ID %d.', (int) $needle));
            }

            return $activity;
        }

        $query = new ActivityQuery();
        $this->prepare($query, (string) $needle, $includeInvisible);
        if ($project !== null) {
            // Activities of this project, plus global activities, which are usable everywhere.
            $query->setProjects([$project]);
        }

        /** @var array<Activity> $candidates */
        $candidates = $this->activityRepository->getActivitiesForQuery($query);

        return $this->pickOne(
            (string) $needle,
            $candidates,
            'activity',
            $project === null ? '' : \sprintf(' in project "%s"', (string) $project->getName())
        );
    }

    private function prepare(CustomerQuery|ProjectQuery|ActivityQuery $query, string $needle, bool $includeInvisible): void
    {
        $query->setCurrentUser($this->currentUser->get());
        $query->setVisibility($includeInvisible ? VisibilityInterface::SHOW_BOTH : VisibilityInterface::SHOW_VISIBLE);
        $query->setSearchTerm(new SearchTerm($this->narrowingTerm($needle)));
        $query->setPageSize(self::CANDIDATE_LIMIT);
    }

    /**
     * The DB query is only a narrowing optimisation — see the class docblock and pickOne().
     * Sanitisation is delegated to NarrowingTerm — see that class for why ":" and a leading
     * "!" must be stripped — so a looser narrowing term is always safe: the authoritative
     * match against the real name happens afterwards in pickOne().
     */
    private function narrowingTerm(string $needle): string
    {
        return NarrowingTerm::sanitize($needle);
    }

    private function looksLikeId(int|string $needle): bool
    {
        return \is_int($needle) || ctype_digit($needle);
    }

    /**
     * @template T of Customer|Project|Activity
     * @param array<T> $candidates
     * @return T
     */
    private function pickOne(string $needle, array $candidates, string $label, string $scope): object
    {
        // Kimai's search ORs the term across many fields (comment, number, email, ... — not
        // just name), so a raw DB hit does not mean the *name* contains the needle. Matching
        // here, against the name only, is the only authoritative step; everything below
        // (all three tiers, the single-survivor return, and the ambiguity listing) operates
        // exclusively on this name-filtered set so a candidate that only matched via an
        // unrelated field can never be returned, or named as an ambiguous option.
        $named = array_values(array_filter(
            $candidates,
            static fn (object $c): bool => mb_stripos((string) $c->getName(), $needle) !== false
        ));

        if ($named === []) {
            throw new ResolutionException(\sprintf('No %s found matching "%s"%s.', $label, $needle, $scope));
        }

        $exact = array_values(array_filter($named, static fn (object $c): bool => $c->getName() === $needle));
        if (\count($exact) === 1) {
            return $exact[0];
        }
        if (\count($exact) > 1) {
            throw $this->ambiguous($needle, $label, $exact);
        }

        $lowered = mb_strtolower($needle);
        $insensitive = array_values(array_filter(
            $named,
            static fn (object $c): bool => mb_strtolower((string) $c->getName()) === $lowered
        ));
        if (\count($insensitive) === 1) {
            return $insensitive[0];
        }
        if (\count($insensitive) > 1) {
            throw $this->ambiguous($needle, $label, $insensitive);
        }

        if (\count($named) === 1) {
            return $named[0];
        }

        throw $this->ambiguous($needle, $label, $named);
    }

    /**
     * @param array<Customer|Project|Activity> $matches
     */
    private function ambiguous(string $needle, string $label, array $matches): ResolutionException
    {
        $listed = \array_slice($matches, 0, 10);
        $names = implode(', ', array_map(
            static fn (object $c): string => \sprintf('%s (ID %d)', (string) $c->getName(), (int) $c->getId()),
            $listed
        ));

        $suffix = \count($matches) > \count($listed)
            ? \sprintf(' and %d more', \count($matches) - \count($listed))
            : '';

        return new ResolutionException(\sprintf(
            'The %s name "%s" is ambiguous — %d matches: %s%s. Retry using the numeric ID.',
            $label,
            $needle,
            \count($matches),
            $names,
            $suffix
        ));
    }
}
