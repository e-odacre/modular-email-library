<?php

namespace App\Mcp\Tools;

use App\Services\EmailEngine;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('describe_component')]
#[Description('Returns the fields of one block (type, whether required, length limits) and the variants you may choose. Call this before add_block for that block. Anything not listed here, such as colours or spacing, will be refused.')]
#[IsReadOnly]
class DescribeComponent extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $id = (string) $request->get('id');
        $allowed = config('email.agent_components');

        if (! in_array($id, $allowed, true)) {
            return Response::error(json_encode(['ok' => false, 'errors' => [[
                'path' => 'id',
                'rule' => 'component-allowed',
                'message' => "Component {$id} is not one you may use",
                'expected' => $allowed,
            ]]], JSON_UNESCAPED_SLASHES));
        }

        $component = collect($engine->request(['operation' => 'inventory'])['components'])
            ->firstWhere('id', $id);

        // Fields and variant names only. Settings (colours, spacing) stay with the brand.
        return Response::json([
            'id' => $id,
            'name' => $component['name'] ?? $id,
            'fields' => collect($component['fields'] ?? [])
                ->map(fn (array|string $spec): array => is_string($spec) ? ['type' => $spec] : $spec)
                ->all(),
            'variants' => collect($component['variants'] ?? [])
                ->map(fn (array $variant): string => $variant['description'] ?? '')
                ->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()
                ->description('A block id from list_components, for example content/button.')
                ->required(),
        ];
    }
}
