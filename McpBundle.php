<?php

namespace KimaiPlugin\McpBundle;

use App\Plugin\PluginInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class McpBundle extends Bundle implements PluginInterface
{
    public function getPath(): string
    {
        return \dirname(__DIR__) . '/McpBundle';
    }
}
