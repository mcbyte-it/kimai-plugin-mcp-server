<?php

namespace KimaiPlugin\McpBundle\EventSubscriber;

use FOS\RestBundle\FOSRestBundle;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Opts the MCP endpoint out of FOSRestBundle's request listeners.
 *
 * Kimai configures FOSRestBundle with the zone `^/api/*`, which covers `/api/mcp`. Its
 * BodyListener then decodes the request body during kernel.request and throws a
 * BadRequestHttpException('Invalid json message received') for malformed JSON — rendered in
 * Kimai's REST error shape. The MCP specification instead requires a JSON-RPC error object
 * with code -32700, and McpController already produces one, but it never runs because the
 * listener aborts the request first.
 *
 * MCP is JSON-RPC, not REST: the controller reads and parses the raw body itself and returns
 * JsonResponse directly, so none of FOSRestBundle's request/view handling applies. Clearing
 * the zone attribute is the mechanism FOSRestBundle itself provides for this — every one of
 * its listeners returns early when the attribute is false.
 */
final class FosRestZoneSubscriber implements EventSubscriberInterface
{
    private const MCP_PATH = '/api/mcp';

    /**
     * @return array<string, array<int, int|string>>
     */
    public static function getSubscribedEvents(): array
    {
        // Between FOSRestBundle's ZoneMatcherListener (priority 248), which marks every
        // /api/* request as in-zone, and its BodyListener (priority 10), which is the one
        // that would reject the body before the controller sees it.
        return [KernelEvents::REQUEST => ['onKernelRequest', 100]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if ($request->getPathInfo() !== self::MCP_PATH) {
            return;
        }

        $request->attributes->set(FOSRestBundle::ZONE_ATTRIBUTE, false);
    }
}
