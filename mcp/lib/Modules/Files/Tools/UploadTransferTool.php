<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Files\Creation\FileExists;
use OCA\Mcp\Modules\Files\Upload\BinaryUploads;
use OCA\Mcp\Modules\Files\Upload\UploadFailure;
use OCA\Mcp\Platform\FileAccess\Nodes\NodeAccess;

abstract class UploadTransferTool implements WriteTool {
    protected const ID = ['type' => 'string', 'minLength' => 64, 'maxLength' => 64, 'description' => 'Upload ID returned by initialization.'];

    public function __construct(protected BinaryUploads $uploads) {}

    protected static function schema(array $properties, array $required): array {
        return ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false];
    }

    protected static function tool(string $name, string $description, array $properties, array $required): ToolDefinition {
        return new ToolDefinition($name, 'files', 'create', $description, self::schema($properties, $required));
    }

    public function preview(array $arguments, ToolContext $context): array {
        $state = $this->uploads->status($arguments['upload_id'], $context->userId);
        return $state + ['message' => static::definition()->description];
    }

    final public function execute(array $arguments, ToolContext $context): array {
        try {
            $data = NodeAccess::run(fn () => $this->transfer($arguments, $context->userId));
        } catch (UploadFailure $error) {
            return $error->result();
        } catch (FileExists $error) {
            return (new UploadFailure('file_exists', $error->getMessage()))->result();
        } catch (ToolFailure $error) {
            return (new UploadFailure('destination_unavailable', $error->getMessage()))->result();
        }
        $json = ToolResult::json($data);
        return $json + ['structuredContent' => $data];
    }

    abstract protected function transfer(array $arguments, string $user): array;
}
