<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The authenticated back-office user, rebuilt from a verified access token.
 * Accounts live in the gateway; this service stores no passwords.
 */
final class StaffUser implements UserInterface
{
    public const ROLES = ['ADMIN', 'RECRUITER', 'HIRING_MANAGER', 'SERVICE_MATCHING'];

    /** @param list<string> $roles gateway roles, e.g. ["RECRUITER"] */
    public function __construct(
        private readonly string $id,
        private readonly string $email,
        private readonly array $roles,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return '' !== $this->id ? $this->id : throw new \LogicException('Empty user id');
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /** @return list<string> Symfony roles: ROLE_ADMIN, ROLE_RECRUITER, ROLE_HIRING_MANAGER */
    public function getRoles(): array
    {
        $roles = array_map(static fn (string $r) => 'ROLE_'.$r, array_values(array_intersect($this->roles, self::ROLES)));

        return [] === $roles ? ['ROLE_NONE'] : $roles;
    }

    public function hasRole(string $role): bool
    {
        return \in_array($role, $this->roles, true);
    }

    /** A hiring manager without a recruiting role only sees the offers they own. */
    public function isManagerOnly(): bool
    {
        return $this->hasRole('HIRING_MANAGER') && !$this->hasRole('RECRUITER') && !$this->hasRole('ADMIN');
    }

    public function isRecruiterOrAdmin(): bool
    {
        return $this->hasRole('RECRUITER') || $this->hasRole('ADMIN');
    }

    public function eraseCredentials(): void
    {
    }
}
