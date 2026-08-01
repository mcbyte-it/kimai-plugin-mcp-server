<?php

namespace KimaiPlugin\McpBundle\Mcp;

final class ToolResult
{
    /**
     * @param array<string, mixed>|null $data
     */
    private function __construct(
        private readonly ?array $data,
        private readonly string $text,
        private readonly bool $isError
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function success(array $data): self
    {
        $json = json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        return new self($data, $json === false ? '{}' : $json, false);
    }

    public static function error(string $message): self
    {
        return new self(null, $message, true);
    }

    public function isError(): bool
    {
        return $this->isError;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [
            'content' => [['type' => 'text', 'text' => $this->text]],
        ];

        if ($this->data !== null) {
            $result['structuredContent'] = $this->data;
        }

        $result['isError'] = $this->isError;

        return $result;
    }
}
