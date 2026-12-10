<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;

/** Confirmed native serialized-asset loan/return, separate from quantity-tracked loans. */
final class InventoryCheckAssetLoans
{
	public function __construct(
		private InventoryCheckAccess $access,
		private InventoryCheckNativeServices $native,
	) {
	}

	public function loanSnapshot(array $args, string $uid, bool $lock): array
	{
		$this->access->assertAssetAccess($uid);
		$assetKey = $this->assetKey($args);
		$revision = $this->revision($args);
		$asset = InventoryCheckErrors::run(fn (): array => $this->native->assets()->read($uid, $assetKey));
		if ((int)$asset['revision'] !== $revision) { throw new ToolFailure(ToolFailure::CONFLICT); }
		$preview = InventoryCheckErrors::run(fn (): array => $this->native->assets()->previewLoan(
			$uid, $assetKey, $revision, $args['borrower'], $args['dueOn'] ?? null,
		));
		return ['target' => ['assetKey' => $assetKey, 'assetId' => (int)$asset['id'], 'name' => (string)$asset['name']],
			'before' => ['revision' => $revision, 'owners' => $asset['owners'], 'custody' => $asset['custody']],
			'after' => ['borrower' => $preview['borrower'], 'borrowerName' => $preview['borrowerName'], 'dueOn' => $preview['dueOn'],
				'previewHash' => $preview['previewHash'], 'stockMovementCreated' => false]];
	}

	public function loanApply(array $state, string $uid): array
	{
		$asset = $state['target'];
		$revision = (int)$state['before']['revision'];
		$after = $state['after'];
		$result = InventoryCheckErrors::run(fn (): array => $this->native->assets()->loan(
			$uid, (string)$asset['assetKey'], $revision, $after['borrower'], $after['dueOn'], (string)$after['previewHash'],
		));
		return ['loan' => $result['loan'], 'asset' => ['id' => (int)$result['id'], 'assetKey' => (string)$result['assetKey'],
			'revision' => (int)$result['revision'], 'owners' => $result['owners'], 'custody' => $result['custody']],
			'stockMovementCreated' => false];
	}

	public function returnSnapshot(array $args, string $uid, bool $lock): array
	{
		$this->access->assertAssetAccess($uid);
		$loanId = $this->id($args, 'loanId');
		$assetKey = $this->assetKey($args);
		$revision = $this->revision($args);
		$preview = InventoryCheckErrors::run(fn (): array => $this->native->assets()->previewReturnLoan($uid, $loanId, $revision));
		if (!hash_equals($assetKey, (string)$preview['asset']['assetKey'])
			|| (int)$preview['loan']['assetId'] !== (int)$preview['asset']['id']) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		return ['target' => ['loanId' => $loanId, 'assetKey' => $assetKey, 'assetId' => (int)$preview['asset']['id']],
			'before' => ['revision' => $revision, 'loan' => $preview['loan'], 'custody' => $preview['asset']['custody']],
			'after' => ['state' => 'returned', 'previewHash' => $preview['previewHash'], 'stockMovementCreated' => false]];
	}

	public function returnApply(array $state, string $uid): array
	{
		$result = InventoryCheckErrors::run(fn (): array => $this->native->assets()->returnLoan(
			$uid, (int)$state['target']['loanId'], (int)$state['before']['revision'], (string)$state['after']['previewHash'],
		));
		return ['loan' => $result['loan'], 'asset' => ['id' => (int)$result['id'], 'assetKey' => (string)$result['assetKey'],
			'revision' => (int)$result['revision'], 'owners' => $result['owners'], 'custody' => $result['custody']],
			'stockMovementCreated' => false];
	}

	public function authorizeLoan(array $args, string $uid, array $refs): void
	{
		$this->access->assertAssetAccess($uid);
		$key = $this->assetKey($args);
		if (isset($refs['inventorycheck_asset_loan_id'])) {
			$loan = InventoryCheckErrors::run(fn (): array => $this->native->assets()->readLoan($uid, (int)$refs['inventorycheck_asset_loan_id']));
			if (!hash_equals($key, (string)($loan['asset']['assetKey'] ?? ''))) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
			return;
		}
		InventoryCheckErrors::run(fn (): array => $this->native->assets()->read($uid, $key));
	}

	public function authorizeReturn(array $args, string $uid, array $refs): void
	{
		$this->access->assertAssetAccess($uid);
		$loanId = isset($refs['inventorycheck_asset_loan_id']) ? (int)$refs['inventorycheck_asset_loan_id'] : $this->id($args, 'loanId');
		if ($loanId !== $this->id($args, 'loanId')) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
		$loan = InventoryCheckErrors::run(fn (): array => $this->native->assets()->readLoan($uid, $loanId));
		if (!hash_equals($this->assetKey($args), (string)($loan['asset']['assetKey'] ?? ''))) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
	}

	public function loanReferences(array $result): array
	{
		$loan = $result['loan'] ?? [];
		$asset = $result['asset'] ?? [];
		if (!is_int($loan['id'] ?? null) || $loan['id'] < 1 || !is_int($asset['id'] ?? null) || $asset['id'] < 1) {
			throw new \LogicException('InventoryCheck returned invalid asset loan IDs.');
		}
		return ['inventorycheck_asset_loan_id' => $loan['id'], 'inventorycheck_asset_id' => $asset['id']];
	}

	private function assetKey(array $args): string
	{
		$key = $args['assetKey'] ?? null;
		if (!is_string($key) || preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) { throw new \InvalidArgumentException('assetKey is invalid.'); }
		return $key;
	}

	private function revision(array $args): int
	{
		$value = $args['expectedRevision'] ?? null;
		if (!is_int($value) || $value < 1) { throw new \InvalidArgumentException('expectedRevision must be positive.'); }
		return $value;
	}

	private function id(array $args, string $field): int
	{
		$value = $args[$field] ?? null;
		if (!is_int($value) || $value < 1) { throw new \InvalidArgumentException($field . ' must be positive.'); }
		return $value;
	}
}
