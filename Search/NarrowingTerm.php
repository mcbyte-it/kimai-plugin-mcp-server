<?php

namespace KimaiPlugin\McpBundle\Search;

/**
 * Sanitises a raw search needle before it is used to build an `App\Utils\SearchTerm`.
 *
 * `App\Utils\SearchTermPart` gives two characters special meaning that a plain substring
 * search must not trigger: ":" splits the term into a `field:value` pair (routed at a
 * different, usually-empty, meta-field join) and a leading "!" negates the term into a
 * `NOT LIKE`, which can silently exclude a row whose real name contains the needle (e.g.
 * needle "!Urgent Client" against a customer actually named "!Urgent Client", or needle
 * "Acme: Ltd" against a customer actually named "Acme: Ltd", would otherwise be excluded by
 * its own search term).
 *
 * Stripping both characters only ever loosens the query — the result set can grow, never
 * shrink below what a search on the untouched needle would return — so this is always safe
 * to apply, whether or not the caller does an authoritative match against the real name
 * afterwards.
 *
 * The single implementation shared by EntityResolver (which does that authoritative name
 * match) and the list_customers/list_projects/list_activities tools (which return the raw
 * DB hits directly), so the two never drift apart.
 */
final class NarrowingTerm
{
    public static function sanitize(string $needle): string
    {
        return str_replace([':', '!'], ' ', $needle);
    }
}
