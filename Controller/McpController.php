<?php

namespace KimaiPlugin\McpBundle\Controller;

use KimaiPlugin\McpBundle\Mcp\JsonRpc\ErrorCode;
use KimaiPlugin\McpBundle\Mcp\Server;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MCP Streamable HTTP endpoint.
 *
 * Stateless by design: no Mcp-Session-Id is issued, which the specification permits and which
 * matches Kimai's stateless API firewall. Responses are plain JSON rather than SSE — also
 * permitted — because no tool here streams progress or pushes messages.
 */
final class McpController extends AbstractController
{
    public function __construct(private readonly Server $server)
    {
    }

    public function endpoint(Request $request): Response
    {
        if ($request->getMethod() !== Request::METHOD_POST) {
            return new JsonResponse(
                ['error' => 'This MCP endpoint only supports POST. It issues no SSE stream and holds no sessions.'],
                Response::HTTP_METHOD_NOT_ALLOWED,
                ['Allow' => 'POST']
            );
        }

        $protocolVersion = $request->headers->get('MCP-Protocol-Version');
        if ($protocolVersion !== null && !Server::supportsProtocolVersion($protocolVersion)) {
            return $this->error(
                ErrorCode::InvalidRequest,
                \sprintf(
                    'Unsupported MCP-Protocol-Version "%s". Supported: %s.',
                    $protocolVersion,
                    implode(', ', Server::SUPPORTED_PROTOCOL_VERSIONS)
                )
            );
        }

        try {
            /** @var mixed $message */
            $message = json_decode((string) $request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            return $this->error(ErrorCode::ParseError, \sprintf('Invalid JSON: %s', $exception->getMessage()));
        }

        if (!\is_array($message) || array_is_list($message)) {
            return $this->error(ErrorCode::InvalidRequest, 'Expected a single JSON-RPC message object. Batches are not supported.');
        }

        /** @var array<string, mixed> $message */
        $response = $this->server->handle($message);

        if ($response === null) {
            return new Response(null, Response::HTTP_ACCEPTED);
        }

        return new JsonResponse($response);
    }

    private function error(ErrorCode $code, string $message): JsonResponse
    {
        return new JsonResponse(
            ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => $code->value, 'message' => $message]],
            Response::HTTP_BAD_REQUEST
        );
    }
}
