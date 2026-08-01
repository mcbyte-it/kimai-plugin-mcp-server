<?php

namespace KimaiPlugin\McpBundle\Mcp;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('kimai.mcp_tool')]
interface ToolInterface
{
    /**
     * Machine name, snake_case, stable — this is what the agent calls.
     */
    public function getName(): string;

    /**
     * Written for the model, not for a developer. State what the tool does, when to
     * reach for it, and anything the model would otherwise get wrong.
     */
    public function getDescription(): string;

    /**
     * JSON Schema for the arguments. Published via tools/list AND enforced by
     * SchemaValidator, so there is exactly one definition of the contract.
     *
     * @return array<string, mixed>
     */
    public function getInputSchema(): array;

    /**
     * @param array<string, mixed> $arguments already validated against getInputSchema()
     */
    public function execute(array $arguments): ToolResult;
}
