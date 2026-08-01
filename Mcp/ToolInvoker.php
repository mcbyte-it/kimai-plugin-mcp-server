<?php

namespace KimaiPlugin\McpBundle\Mcp;

use App\Security\AccessDeniedException;
use App\Validator\ValidationException;
use App\Validator\ValidationFailedException;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;
use Psr\Log\LoggerInterface;

/**
 * Validates arguments, runs the tool, and converts Kimai's exceptions into MCP tool
 * errors.
 *
 * The distinction matters: a JsonRpcException (thrown by SchemaValidator or
 * ToolRegistry) is a malformed call and propagates as a JSON-RPC error. Everything
 * caught here is a well-formed call that failed, and comes back as isError content
 * the model can read and act on.
 */
final class ToolInvoker
{
    public function __construct(
        private readonly ToolRegistry $registry,
        private readonly SchemaValidator $validator,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function invoke(string $name, array $arguments): ToolResult
    {
        $tool = $this->registry->get($name);
        $this->validator->validate($tool->getInputSchema(), $arguments, $name);

        try {
            return $tool->execute($arguments);
        } catch (ResolutionException $exception) {
            return ToolResult::error($exception->getMessage());
        } catch (ValidationFailedException $exception) {
            $messages = [];
            foreach ($exception->getViolations() as $violation) {
                $messages[] = \sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage());
            }

            return ToolResult::error(\sprintf(
                'Kimai rejected this as invalid — %s',
                $messages === [] ? $exception->getMessage() : implode('; ', $messages)
            ));
        } catch (ValidationException $exception) {
            return ToolResult::error(\sprintf('Kimai rejected this as invalid — %s', $exception->getMessage()));
        } catch (AccessDeniedException $exception) {
            return ToolResult::error(\sprintf('Permission denied — %s', $exception->getMessage()));
        } catch (\Throwable $exception) {
            $this->logger->error('MCP tool failed', ['tool' => $name, 'exception' => $exception]);

            return ToolResult::error(\sprintf('The tool "%s" failed: %s', $name, $exception->getMessage()));
        }
    }
}
