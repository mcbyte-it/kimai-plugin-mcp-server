<?php

namespace KimaiPlugin\McpBundle\Mcp;

use KimaiPlugin\McpBundle\Mcp\JsonRpc\ErrorCode;
use KimaiPlugin\McpBundle\Mcp\JsonRpc\JsonRpcException;

/**
 * Validates tool arguments against the same JSON Schema array that is published
 * via tools/list, so the advertised contract and the enforced contract cannot drift.
 *
 * Supports the subset of JSON Schema this plugin uses: object/properties/required,
 * scalar and union types, enum, and typed array items.
 */
final class SchemaValidator
{
    /**
     * @param array<string, mixed> $schema
     * @param array<string, mixed> $arguments
     * @throws JsonRpcException
     */
    public function validate(array $schema, array $arguments, string $toolName): void
    {
        /** @var array<string, array<string, mixed>> $properties */
        $properties = $schema['properties'] ?? [];
        /** @var array<string> $required */
        $required = $schema['required'] ?? [];

        foreach ($required as $name) {
            if (!\array_key_exists($name, $arguments) || $arguments[$name] === null) {
                throw $this->fail($toolName, \sprintf('missing required argument "%s"', $name));
            }
        }

        foreach ($arguments as $name => $value) {
            if (!\array_key_exists($name, $properties)) {
                throw $this->fail($toolName, \sprintf('unknown argument "%s"', $name));
            }

            if ($value === null) {
                continue;
            }

            $this->validateValue($toolName, $name, $value, $properties[$name]);
        }
    }

    /**
     * @param array<string, mixed> $definition
     * @throws JsonRpcException
     */
    private function validateValue(string $toolName, string $path, mixed $value, array $definition): void
    {
        /** @var array<string> $types */
        $types = (array) ($definition['type'] ?? []);

        if ($types !== [] && !$this->matchesAnyType($value, $types)) {
            throw $this->fail($toolName, \sprintf(
                'argument "%s" must be of type %s, got %s',
                $path,
                implode('|', $types),
                get_debug_type($value)
            ));
        }

        if (\array_key_exists('enum', $definition)) {
            /** @var array<mixed> $allowed */
            $allowed = $definition['enum'];
            if (!\in_array($value, $allowed, true)) {
                throw $this->fail($toolName, \sprintf(
                    'argument "%s" must be one of: %s',
                    $path,
                    implode(', ', array_map(strval(...), $allowed))
                ));
            }
        }

        if (\is_array($value) && \array_key_exists('items', $definition)) {
            /** @var array<string, mixed> $items */
            $items = $definition['items'];
            foreach ($value as $index => $item) {
                $this->validateValue($toolName, \sprintf('%s[%s]', $path, $index), $item, $items);
            }
        }
    }

    /**
     * @param array<string> $types
     */
    private function matchesAnyType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'string' => \is_string($value),
                'integer' => \is_int($value),
                'number' => \is_int($value) || \is_float($value),
                'boolean' => \is_bool($value),
                'array' => \is_array($value) && array_is_list($value),
                'object' => \is_array($value) && !array_is_list($value),
                default => true,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    private function fail(string $toolName, string $message): JsonRpcException
    {
        return new JsonRpcException(
            ErrorCode::InvalidParams,
            \sprintf('Tool "%s": %s', $toolName, $message)
        );
    }
}
