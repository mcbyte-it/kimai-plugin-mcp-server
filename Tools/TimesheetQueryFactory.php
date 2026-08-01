<?php

namespace KimaiPlugin\McpBundle\Tools;

use App\Form\Model\DateRange;
use App\Repository\Query\TimesheetQuery;
use KimaiPlugin\McpBundle\Resolver\EntityResolver;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;
use KimaiPlugin\McpBundle\Security\CurrentUser;

/**
 * Shared filter parsing for list_timesheets and get_time_summary, so both tools apply
 * identical semantics and a filter bug has only one place to hide.
 */
final class TimesheetQueryFactory
{
    public function __construct(
        private readonly EntityResolver $resolver,
        private readonly CurrentUser $currentUser
    ) {
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function build(array $arguments, int $defaultLimit = 50): TimesheetQuery
    {
        $user = $this->currentUser->get();

        $query = new TimesheetQuery();
        $query->setCurrentUser($user);
        // Timers belong to the calling user. Cross-user reporting is out of scope for this plugin.
        $query->setUser($user);

        $limit = max(1, min(500, (int) ($arguments['limit'] ?? $defaultLimit)));
        // setPageSize() is pagination metadata only and is never read by
        // getTimesheetsForQuery() — setMaxResults() is what actually bounds the result set
        // (see TimesheetRepository::getQueryBuilderForQuery()).
        $query->setPageSize($limit);
        $query->setMaxResults($limit);

        $from = isset($arguments['from']) ? $this->parseDate((string) $arguments['from'], 'from') : null;
        $to = isset($arguments['to']) ? $this->parseDate((string) $arguments['to'], 'to') : null;

        if ($from !== null || $to !== null) {
            $range = new DateRange();
            if ($from !== null) {
                $range->setBegin($from);
            }
            if ($to !== null) {
                $to->setTime(23, 59, 59);
                $range->setEnd($to);
            }
            $query->setDateRange($range);
        }

        if (isset($arguments['customer'])) {
            /** @var int|string $needle */
            $needle = $arguments['customer'];
            $query->setCustomers([$this->resolver->resolveCustomer($needle, true)]);
        }

        $project = null;
        if (isset($arguments['project'])) {
            /** @var int|string $needle */
            $needle = $arguments['project'];
            $project = $this->resolver->resolveProject($needle, null, true);
            $query->setProjects([$project]);
        }

        if (isset($arguments['activity'])) {
            /** @var int|string $needle */
            $needle = $arguments['activity'];
            $query->setActivities([$this->resolver->resolveActivity($needle, $project, true)]);
        }

        return $query;
    }

    private function parseDate(string $value, string $field): \DateTime
    {
        // Deliberately strict: an unparseable date silently becoming "now" would produce
        // confidently wrong numbers, which is worse than an error the agent can react to.
        $date = \DateTime::createFromFormat('!Y-m-d', $value)
            ?: \DateTime::createFromFormat(\DateTimeInterface::ATOM, $value);

        if ($date === false) {
            throw new ResolutionException(\sprintf(
                'Could not understand the date "%s" for "%s". Use YYYY-MM-DD or a full ISO-8601 timestamp.',
                $value,
                $field
            ));
        }

        return $date;
    }
}
