<?php

namespace App\Mcp\Tools;

use App\Mcp\DraftRules;
use App\Models\EmailDraft;
use App\Services\EmailEngine;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('start_from_template')]
#[Description('Creates a new draft from one template. Send the template id from list_templates. The reply gives the draft_id and block ids (like b1) to use with the other tools. The template\'s text is sample text: replace it to fit the request. If you are refused, nothing is created.')]
class StartFromTemplate extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $id = (string) $request->get('template');
        $templates = config('email.agent_templates');
        if (! isset($templates[$id])) {
            return DraftRules::refuse('template', 'template-exists', "There is no template {$id}", array_keys($templates));
        }

        // Same walls as add_block: only allowed blocks, ids b1, b2, ..., footer born last.
        $nodes = [];
        foreach ($templates[$id]['blocks'] as $i => $block) {
            if (! in_array($block['component'], config('email.agent_components'), true) || $block['component'] === DraftRules::FOOTER) {
                return DraftRules::refuse('template', 'template-blocks', "Template {$id} uses {$block['component']}, which is not allowed", 'a template built only from list_components blocks');
            }
            $nodes[] = ['id' => 'b'.($i + 1)] + $block;
        }
        $nodes[] = ['id' => 'footer', 'component' => DraftRules::FOOTER, 'data' => []];

        $draft = new EmailDraft([
            'brand' => config('email.agent_brand'),
            'title' => $templates[$id]['name'].' draft',
            'next_block' => count($nodes),
        ]);
        if ($refused = DraftRules::check($engine, $draft, $nodes)) {
            return $refused;
        }

        $draft->nodes = DraftRules::forEngine($nodes);
        $draft->save();

        return DraftRules::saved($draft, ['template' => $id]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'template' => $schema->string()->description('A template id from list_templates, for example sale.')->required(),
        ];
    }
}
