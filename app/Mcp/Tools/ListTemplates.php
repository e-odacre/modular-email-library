<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_templates')]
#[Description('Returns the templates you can start a draft from, each with its id, name, description and blocks. Call this before start_from_template. A template is only a starting point: you can change, move or remove any block afterwards.')]
#[IsReadOnly]
class ListTemplates extends Tool
{
    public function handle(Request $request): Response
    {
        return Response::json(collect(config('email.agent_templates'))
            ->map(fn (array $t, string $id): array => [
                'id' => $id,
                'name' => $t['name'],
                'description' => $t['description'],
                'blocks' => [...array_column($t['blocks'], 'component'), 'email/footer'],
            ])
            ->values()
            ->all());
    }
}
