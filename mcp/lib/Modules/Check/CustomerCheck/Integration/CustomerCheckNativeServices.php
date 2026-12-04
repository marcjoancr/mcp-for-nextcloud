<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Integration;

use Closure;

/** Lazily resolves CustomerCheck's native services and mappers. */
final class CustomerCheckNativeServices {
    public const APP = 'customercheck';
    public const VERSION = '1.6.193';
    public const PROJECTCHECK_APP = 'projectcheck';
    public const PROJECTCHECK_VERSION = '2.0.108';
    public const PROJECTCHECK_WRITE_FACADE = 'OCA\\ProjectCheck\\Public\\CrmCustomerWriteFacade';
    public const PROJECTCHECK_WRITE_REQUEST = 'OCA\\ProjectCheck\\Public\\CrmCustomerWriteRequest';

    /**
     * @param Closure(string):object $resolve
     * @param Closure(string):object|null $resolvePublic
     * @param Closure(array):object|null $projectCustomerRequestFactory test seam for the optional sibling DTO
     */
    public function __construct(
        private Closure $resolve,
        private ?Closure $resolvePublic = null,
        private ?Closure $projectCustomerRequestFactory = null,
    ) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AccessControlService');
    }

    public function workspaces(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\WorkspaceAccessService');
    }

    public function companies(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CompanyService');
    }

    public function contacts(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\PersonService');
    }

    public function deals(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\DealService');
    }

    public function activities(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\ActivityService');
    }

    public function agreements(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AgreementService');
    }

    public function workspaceMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\WorkspaceMapper');
    }

    public function dealMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\DealMapper');
    }

    public function activityMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\ActivityMapper');
    }

    public function siblingWrites(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\SiblingCustomerWriteService');
    }

    public function projectCustomerWriteFacade(): object {
        return $this->resolvePublic !== null
            ? ($this->resolvePublic)(self::PROJECTCHECK_WRITE_FACADE)
            : \OCP\Server::get(self::PROJECTCHECK_WRITE_FACADE);
    }

    public function projectCustomerWriteRequest(array $data): object {
        if ($this->projectCustomerRequestFactory !== null) {
            return ($this->projectCustomerRequestFactory)($data);
        }
        if (!class_exists(self::PROJECTCHECK_WRITE_REQUEST)) {
            throw new \LogicException('The ProjectCheck customer write request DTO is unavailable.');
        }
        $requestClass = self::PROJECTCHECK_WRITE_REQUEST;
        return $requestClass::fromArray($data);
    }

    public function mailReview(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\ReviewService');
    }
}
