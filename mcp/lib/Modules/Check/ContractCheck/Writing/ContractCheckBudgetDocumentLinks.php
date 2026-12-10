<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckFiles;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;

/** MCP confirmation-plan adapter for exact cross-app document references. */
final class ContractCheckBudgetDocumentLinks
{
	public function __construct(
		private ContractCheckAccess $access,
		private ContractCheckFiles $files,
		private ContractCheckNativeServices $native,
	) {
	}

	public function linkSnapshot(array $arguments, string $uid, bool $lock): array
	{
		$this->assertSupported();
		$this->access->requireManager($uid);
		$this->requireSourceFileVisible($arguments, $uid);
		$preview = $this->native->budgetDocumentLinks()->previewLink(
			(int)$arguments['contractId'],
			(int)$arguments['contractDocumentId'],
			(int)$arguments['budgetWorkspaceId'],
			(int)$arguments['budgetDocumentId'],
			isset($arguments['allocationId']) ? (int)$arguments['allocationId'] : null,
			(string)$arguments['requestKey'],
			$uid,
		);
		return [
			'target' => array_intersect_key($preview, array_fill_keys([
				'contractId', 'contractDocumentId', 'budgetWorkspaceId', 'budgetDocumentId', 'allocationId',
			], true)),
			'after' => ['requestKey' => $preview['requestKey'], 'previewHash' => $preview['previewHash']],
			'meta' => ['amountCopied' => false, 'ledgerMovementCreated' => false],
		];
	}

	public function linkApply(array $state, string $uid): array
	{
		$target = $state['target'];
		$this->requireSourceFileVisible($target, $uid);
		$result = $this->native->budgetDocumentLinks()->confirmLink(
			(int)$target['contractId'],
			(int)$target['contractDocumentId'],
			(int)$target['budgetWorkspaceId'],
			(int)$target['budgetDocumentId'],
			isset($target['allocationId']) ? (int)$target['allocationId'] : null,
			(string)$state['after']['requestKey'],
			(string)$state['after']['previewHash'],
			$uid,
		);
		return ['link' => $result['link']];
	}

	public function detachSnapshot(array $arguments, string $uid, bool $lock): array
	{
		$this->assertSupported();
		$this->access->requireManager($uid);
		$link = $this->native->budgetDocumentLinks()->readLink((int)$arguments['linkId'], $uid)['link'];
		$this->files->requireVisibleFile($uid, $this->native->budgetDocumentLinks()->sourceFileIdForActor((int)$arguments['linkId'], $uid));
		$preview = $this->native->budgetDocumentLinks()->previewDetach(
			(int)$arguments['linkId'], (string)$arguments['reason'], (string)$arguments['requestKey'], $uid,
		);
		return [
			'target' => $link,
			'before' => ['state' => $link['state'], 'revision' => $link['revision']],
			'after' => ['state' => 'detached', 'reason' => $preview['reason'],
				'requestKey' => $preview['requestKey'], 'previewHash' => $preview['previewHash']],
			'meta' => ['amountCopied' => false, 'ledgerMovementCreated' => false],
		];
	}

	public function detachApply(array $state, string $uid): array
	{
		$linkId = (int)$state['target']['id'];
		$this->files->requireVisibleFile($uid, $this->native->budgetDocumentLinks()->sourceFileIdForActor($linkId, $uid));
		$result = $this->native->budgetDocumentLinks()->detach(
			$linkId,
			(string)$state['after']['reason'],
			(string)$state['after']['requestKey'],
			(string)$state['after']['previewHash'],
			$uid,
		);
		return ['link' => $result['link']];
	}

	public function authorizeLink(array $arguments, string $uid, array $refs): void
	{
		$this->assertSupported();
		$this->access->requireManager($uid);
		if (isset($refs['contractcheck_budget_document_link_id'])) {
			$link = $this->native->budgetDocumentLinks()->readLink((int)$refs['contractcheck_budget_document_link_id'], $uid)['link'];
			$this->files->requireVisibleFile($uid, $this->native->budgetDocumentLinks()->sourceFileIdForActor((int)$refs['contractcheck_budget_document_link_id'], $uid));
			if ((int)$link['contractId'] !== (int)$arguments['contractId']
				|| (int)$link['contractDocumentId'] !== (int)$arguments['contractDocumentId']
				|| (int)$link['budgetWorkspaceId'] !== (int)$arguments['budgetWorkspaceId']
				|| (int)$link['budgetDocumentId'] !== (int)$arguments['budgetDocumentId']
				|| (int)($link['allocationId'] ?? 0) !== (int)($arguments['allocationId'] ?? 0)) {
				throw new ToolFailure(ToolFailure::NOT_FOUND);
			}
			return;
		}
		$this->requireSourceFileVisible($arguments, $uid);
		$this->native->budgetDocumentLinks()->previewLink(
			(int)$arguments['contractId'], (int)$arguments['contractDocumentId'],
			(int)$arguments['budgetWorkspaceId'], (int)$arguments['budgetDocumentId'],
			isset($arguments['allocationId']) ? (int)$arguments['allocationId'] : null,
			(string)$arguments['requestKey'], $uid,
		);
	}

	public function authorizeDetach(array $arguments, string $uid, array $refs): void
	{
		$this->assertSupported();
		$this->access->requireManager($uid);
		$linkId = (int)($refs['contractcheck_budget_document_link_id'] ?? $arguments['linkId']);
		$link = $this->native->budgetDocumentLinks()->readLink($linkId, $uid)['link'];
		$this->files->requireVisibleFile($uid, $this->native->budgetDocumentLinks()->sourceFileIdForActor($linkId, $uid));
		if ($linkId !== (int)$arguments['linkId']) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
	}

	public function linkReferences(array $result): array
	{
		$link = $result['link'] ?? [];
		if (!is_int($link['id'] ?? null) || $link['id'] < 1
			|| !is_int($link['contractId'] ?? null) || $link['contractId'] < 1
			|| !is_int($link['contractDocumentId'] ?? null) || $link['contractDocumentId'] < 1) {
			throw new \LogicException('ContractCheck returned invalid BudgetCheck relationship IDs.');
		}
		return [
			'contractcheck_budget_document_link_id' => $link['id'],
			'contractcheck_contract_id' => $link['contractId'],
			'contractcheck_document_id' => $link['contractDocumentId'],
		];
	}

	private function assertSupported(): void
	{
		if (!$this->native->supportsBudgetDocumentLinks()) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
	}

	private function requireSourceFileVisible(array $arguments, string $uid): void
	{
		try {
			$document = $this->native->documentMapper()->find((int)$arguments['contractDocumentId'])->toArray();
		} catch (\Throwable $failure) {
			if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
				throw new ToolFailure(ToolFailure::NOT_FOUND);
			}
			throw $failure;
		}
		if ((int)($document['contractId'] ?? 0) !== (int)$arguments['contractId']) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		$this->files->requireVisibleFile($uid, (int)$document['fileId']);
	}
}
