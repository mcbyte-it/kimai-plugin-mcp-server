<?php

namespace KimaiPlugin\McpBundle\Mcp;

use KimaiPlugin\McpBundle\Mcp\JsonRpc\ErrorCode;
use KimaiPlugin\McpBundle\Mcp\JsonRpc\JsonRpcException;

/**
 * MCP protocol dispatch. Deliberately knows nothing about Kimai — everything
 * domain-specific lives behind ToolInvoker.
 */
final class Server
{
    public const SERVER_NAME = 'kimai-mcp';
    public const LATEST_PROTOCOL_VERSION = '2025-11-25';

    /**
     * Assumed when a client sends no MCP-Protocol-Version header, as the specification requires.
     */
    public const DEFAULT_PROTOCOL_VERSION = '2025-03-26';

    public const SUPPORTED_PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const INSTRUCTIONS = 'Kimai time tracking. Use these tools to track your own working time as you work.

Tracking loop:
1. When you begin a task, call start_timer with the project and the activity matching what
   you are about to do (for example Planning, Spec Writing, Implementation, Bug Fixing,
   Code Review, Research).
   Remember the entry ID it returns.
2. When the nature of the work changes, stop your own entry by ID, then call start_timer with
   the new activity.
3. When the work ends, call stop_timer with your entry ID.

Rules:
- Several sessions can track time for the same user at once. Never stop or change an entry you
  did not start, unless the user asks you to.
- If start_timer refuses because it would stop a timer on another project, do not pass force
  unless the user agrees or that entry is your own.
- Call get_active_timer whenever you are unsure what is running. If elapsed_minutes looks
  implausibly large, the timer was probably left running: stop it if it is yours, otherwise
  tell the user.
- Never guess which project to bill. If a name is ambiguous the tool returns the candidates
  with their IDs — retry with an ID.
- Use setup_workspace once when starting work on a codebase that has no Kimai project yet.
  It is idempotent and safe to repeat.
- Put a short, factual note in the timer description saying what you are doing.
- Use update_timesheet to correct the begin, end or description of a finished entry. These
  tools cannot delete anything. If something else is wrong, say so rather than trying to work
  around it.';

    public function __construct(
        private readonly ToolRegistry $registry,
        private readonly ToolInvoker $invoker,
        private readonly string $serverVersion
    ) {
    }

    public static function supportsProtocolVersion(string $version): bool
    {
        return \in_array($version, self::SUPPORTED_PROTOCOL_VERSIONS, true);
    }

    /**
     * @param array<string, mixed> $message
     * @return array<string, mixed>|null null when the message was a notification
     */
    public function handle(array $message): ?array
    {
        $id = $message['id'] ?? null;
        $isNotification = !\array_key_exists('id', $message);

        try {
            if (($message['jsonrpc'] ?? null) !== '2.0') {
                throw new JsonRpcException(ErrorCode::InvalidRequest, 'Missing or invalid "jsonrpc" member, expected "2.0".');
            }

            $method = $message['method'] ?? null;
            if (!\is_string($method) || $method === '') {
                throw new JsonRpcException(ErrorCode::InvalidRequest, 'Missing or invalid "method" member.');
            }

            // A present-but-malformed "params" is rejected rather than silently coerced to
            // an empty object, so a caller is told its request was wrong instead of getting
            // a plausible-looking response to something it did not ask for.
            // An empty JSON object decodes to [], which array_is_list() also reports as a
            // list, so only a NON-EMPTY list is treated as the wrong shape.
            if (\array_key_exists('params', $message) && $message['params'] !== null
                && (!\is_array($message['params'])
                    || ($message['params'] !== [] && array_is_list($message['params'])))) {
                throw new JsonRpcException(ErrorCode::InvalidParams, 'The "params" member must be an object.');
            }

            /** @var array<string, mixed> $params */
            $params = \is_array($message['params'] ?? null) ? $message['params'] : [];

            if ($isNotification) {
                // Notifications are acknowledged at the transport layer; there is nothing to return.
                return null;
            }

            $result = match ($method) {
                'initialize' => $this->initialize($params),
                'ping' => [],
                'tools/list' => $this->listTools($params),
                'tools/call' => $this->callTool($params),
                default => throw new JsonRpcException(ErrorCode::MethodNotFound, \sprintf('Unknown method: %s', $method)),
            };

            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
        } catch (JsonRpcException $exception) {
            if ($isNotification) {
                return null;
            }

            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => $exception->errorCode->value, 'message' => $exception->getMessage()],
            ];
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;
        $version = \is_string($requested) && self::supportsProtocolVersion($requested)
            ? $requested
            : self::LATEST_PROTOCOL_VERSION;

        return [
            'protocolVersion' => $version,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => self::SERVER_NAME, 'version' => $this->serverVersion],
            'instructions' => self::INSTRUCTIONS,
        ];
    }

    /**
     * All tools are returned in a single page, so this server never issues a nextCursor.
     * That makes every cursor a client could send invalid by definition, and the
     * specification requires an unrecognised cursor to be rejected with Invalid params
     * rather than silently ignored.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     * @throws JsonRpcException
     */
    private function listTools(array $params): array
    {
        if (($params['cursor'] ?? null) !== null) {
            throw new JsonRpcException(
                ErrorCode::InvalidParams,
                'Invalid cursor: this server returns every tool in one page and never issues a nextCursor, so no cursor value is valid.'
            );
        }

        $tools = [];

        foreach ($this->registry->all() as $tool) {
            $tools[] = [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'inputSchema' => $this->encodableSchema($tool->getInputSchema()),
            ];
        }

        return ['tools' => $tools];
    }

    /**
     * JSON Schema requires "properties" to be an object. PHP encodes an empty array as [],
     * which strict MCP clients reject with "expected record, received array", so a tool
     * that takes no arguments would break the whole tools/list response. Tools keep
     * returning plain arrays for SchemaValidator; only the wire format is corrected here.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function encodableSchema(array $schema): array
    {
        if (($schema['properties'] ?? null) === []) {
            $schema['properties'] = new \stdClass();
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     * @throws JsonRpcException
     */
    private function callTool(array $params): array
    {
        $name = $params['name'] ?? null;
        if (!\is_string($name) || $name === '') {
            throw new JsonRpcException(ErrorCode::InvalidParams, 'Missing tool name in "params.name".');
        }

        // Same reasoning as "params": a malformed "arguments" is reported, not coerced to
        // empty, which would otherwise run the tool with no arguments at all.
        if (\array_key_exists('arguments', $params) && $params['arguments'] !== null
            && (!\is_array($params['arguments'])
                || ($params['arguments'] !== [] && array_is_list($params['arguments'])))) {
            throw new JsonRpcException(ErrorCode::InvalidParams, 'The "arguments" member must be an object.');
        }

        /** @var array<string, mixed> $arguments */
        $arguments = \is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        return $this->invoker->invoke($name, $arguments)->toArray();
    }
}
