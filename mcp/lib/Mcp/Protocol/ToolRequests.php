<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Mcp\Protocol;

use OCA\Mcp\Mcp\Tools\ToolRegistry;
use OCA\Mcp\Mcp\Diagnostics\StatusTool;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Validation\ArgumentValidationException;
use OCA\Mcp\Mcp\Diagnostics\ToolCallDiagnostics;
use InvalidArgumentException;

use OCA\Mcp\Mcp\Diagnostics\CheckOperationState;

/** Adapts tool discovery and execution to the supported protocol eras. */
final class ToolRequests {
    public function __construct(
        private ServerIdentity $identity,
        private ToolRegistry $tools,
        private ?ToolCallDiagnostics $diagnostics = null,
        private ?CheckOperationState $checkOperations = null,
    ) {}

    /** @return list<array<string, mixed>> diagnostic tool followed by the tools the user may call now */
    public function list(string $userId): array {
        $status = StatusTool::definition();
        unset($status['module'], $status['operation']);
        return [$status, ...$this->tools->list($userId)];
    }

    /**
     * @param array<string, mixed> $params
     * @param bool $modern add resultType and serverInfo _meta to the result
     * @return array{status:int, body:array<string, mixed>}
     */
    public function call(int|string $id, array $params, string $userId, bool $modern): array {
        $trace = $this->diagnostics?->begin($userId, $params['name'] ?? null, $params['arguments'] ?? []);
        try {
            $response = $this->execute($id, $params, $userId, $modern);
        } catch (\Throwable $failure) {
            if ($trace !== null) {
                $this->diagnostics?->failed($trace);
            }
            throw $failure;
        }
        if ($trace !== null) {
            $this->diagnostics?->finish($trace, $response['body']);
        }
        return $response;
    }

    /**
     * @param array<string,mixed> $params
     * @return array{status:int, body:array<string,mixed>}
     */
    private function execute(int|string $id, array $params, string $userId, bool $modern): array {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];
        if (!is_string($name) || !is_array($arguments)) {
            return JsonRpcResponse::error($id, -32602, 'Invalid params');
        }
        if ($name === ProtocolMetadata::TOOL) {
            if ($arguments === []) {
                $result = ToolResult::structured('MCP endpoint available', [
                    'serverVersion' => $this->identity->info()['version'],
                    'check' => $this->tools->checkCapabilities($userId),
                ]);
            } else {
                $operation = $arguments['check_operation_id'] ?? null;
                if ($this->checkOperations === null || array_keys($arguments) !== ['check_operation_id']
                    || !is_string($operation) || preg_match('/^[0-9a-f]{32}\.[0-9]{1,12}\.[0-9a-f]{64}$/D', $operation) !== 1) {
                    return JsonRpcResponse::error($id, -32602, 'Invalid arguments');
                }
                $result = ToolResult::structured('Check operation status', [
                    'serverVersion' => $this->identity->info()['version'],
                    'checkOperation' => $this->checkOperations->read($operation, $userId),
                ]);
            }
        } else {
            try {
                $result = $this->tools->call($name, $arguments, $userId);
            } catch (ArgumentValidationException $e) {
                if ($e->details()['rule'] !== '') {
                    $response = JsonRpcResponse::error($id, -32602, $e->clientMessage());
                    $response['body']['error']['data'] = $e->details();
                    return $response;
                }
                return JsonRpcResponse::error($id, -32602, JsonRpcResponse::safeMessage($e->getMessage()));
            } catch (InvalidArgumentException $e) {
                return JsonRpcResponse::error($id, -32602, JsonRpcResponse::safeMessage($e->getMessage()));
            }
        }
        if ($modern) {
            $result = ['resultType' => 'complete'] + $result + ['_meta' => [ProtocolMetadata::META_SERVER_INFO => $this->identity->info()]];
        }
        return JsonRpcResponse::result($id, $result);
    }
}
