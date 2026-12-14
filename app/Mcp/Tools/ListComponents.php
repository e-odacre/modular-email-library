<?php

namespace App\Mcp\Tools;

use App\Services\EmailEngine;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_components')]
#[Description('Returns the blocks you may use in an email, each with its id, name and description. Blocks not on this list do not exist for you and will be refused. Call this before adding any block.')]
#[IsReadOnly]
class ListComponents extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $allowed = config('email.agent_components');

        $components = collect($engine->request(['operation' => 'inventory'])['components'])
            ->filter(fn (array $c): bool => in_array($c['id'], $allowed, true))
            ->map(fn (array $c): array => [
                'id' => $c['id'],
                'name' => $c['name'] ?? $c['id'],
                'description' => $c['description'] ?? '',
            ])
            ->values()
            ->all();

        return Response::json($components);
    }
}
