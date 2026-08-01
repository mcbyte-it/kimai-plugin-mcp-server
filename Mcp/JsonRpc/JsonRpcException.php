<?php

namespace KimaiPlugin\McpBundle\Mcp\JsonRpc;

final class JsonRpcException extends \RuntimeException
{
    public function __construct(public readonly ErrorCode $errorCode, string $message)
    {
        parent::__construct($message, $errorCode->value);
    }
}
