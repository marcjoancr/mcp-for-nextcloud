<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Access;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Access\Guests\GuestRestrictions;
use OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\OAuth\ConnectionToolsStore;
use OCP\App\IAppManager;
use OCP\IUserManager;

/** Evaluates the module's current connection and tool-selection grant. */
final class CustomerCheckGrants {
    public function __construct(
        private GrantPolicy $policy,
        private IAppManager $apps,
        private IUserManager $users,
        private GuestRestrictions $guests,
        private ConnectionContext $connections,
        private ConnectionToolsStore $tools,
    ) {}

    public function allows(array $tool, string $uid): bool {
        $connection = $this->connections->current();
        return $this->policy->freshWithin($uid, function (GrantPolicy $fresh) use ($tool, $uid, $connection): bool {
            $selection = $this->tools->get($uid, $connection);
            $availability = new ToolAvailability($fresh, $this->apps, $this->users, $this->guests);
            return $selection !== null && in_array($tool['name'], $selection['tools'], true)
                && $fresh->canConnect($uid) && $availability->allowed($tool, $uid);
        });
    }
}
