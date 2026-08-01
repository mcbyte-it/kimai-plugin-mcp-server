<?php

namespace KimaiPlugin\McpBundle\Resolver;

/**
 * Thrown when a customer/project/activity name cannot be resolved to exactly one entity.
 * Always surfaced to the agent as a tool error, never as a JSON-RPC error, so it can retry.
 */
final class ResolutionException extends \RuntimeException
{
}
