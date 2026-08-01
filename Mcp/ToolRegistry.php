<?php

namespace KimaiPlugin\McpBundle\Mcp;

use KimaiPlugin\McpBundle\Mcp\JsonRpc\ErrorCode;
use KimaiPlugin\McpBundle\Mcp\JsonRpc\JsonRpcException;

final class ToolRegistry
{
    /**
     * @var array<string, ToolInterface>|null
     */
    private ?array $indexed = null;

    /**
     * @param iterable<ToolInterface> $tools
     */
    public function __construct(private readonly iterable $tools)
    {
    }

    /**
     * @return array<string, ToolInterface> keyed by tool name, sorted by name
     */
    public function all(): array
    {
        if ($this->indexed === null) {
            $indexed = [];
            foreach ($this->tools as $tool) {
                $indexed[$tool->getName()] = $tool;
            }
            ksort($indexed);
            $this->indexed = $indexed;
        }

        return $this->indexed;
    }

    public function has(string $name): bool
    {
        return \array_key_exists($name, $this->all());
    }

    /**
     * @throws JsonRpcException when no tool with that name is registered
     */
    public function get(string $name): ToolInterface
    {
        $tools = $this->all();

        if (!\array_key_exists($name, $tools)) {
            throw new JsonRpcException(
                ErrorCode::InvalidParams,
                \sprintf('Unknown tool: %s', $name)
            );
        }

        return $tools[$name];
    }
}
