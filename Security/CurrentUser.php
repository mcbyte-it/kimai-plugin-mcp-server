<?php

namespace KimaiPlugin\McpBundle\Security;

use App\Entity\User;
use KimaiPlugin\McpBundle\Resolver\ResolutionException;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * The API firewall guarantees an authenticated user before any tool runs; this exists so
 * tools get a typed User without repeating the null check.
 */
final class CurrentUser
{
    public function __construct(private readonly Security $security)
    {
    }

    public function get(): User
    {
        $user = $this->security->getUser();

        if (!$user instanceof User) {
            throw new ResolutionException('No authenticated Kimai user for this request.');
        }

        return $user;
    }
}
