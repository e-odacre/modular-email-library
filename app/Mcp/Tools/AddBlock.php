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

#[Name('add_block')]
#[Description('Adds one block to a draft email, in front of the footer (every draft already ends with one). Leave out draft_id to start a new draft; the reply gives you the draft_id to use for every later block. If any rule fails, nothing is saved and you get errors naming the field, the rule and what would pass: fix that and call again.')]
class AddBlock extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $component = (string) $request->get('component');
        $data = $request->get('data') ?? [];
        $variant = $request->get('variant');
        $draftId = $request->get('draft_id');
        $allowed = config('email.agent_components');

        // Walls that run before the validator: what may be added at all.
        if (! in_array($component, $allowed, true)) {
            return DraftRules::refuse('component', 'component-allowed', "Component {$component} is not one you may use", $allowed);
        }
        if ($component === DraftRules::FOOTER) {
            return DraftRules::refuse('component', 'footer-exists', 'Every draft already ends with a footer. You cannot add another', 'any other allowed block');
        }
        if (! DraftRules::isObject($data)) {
            return DraftRules::refuse('data', 'data-shape', 'must be an object of field values', 'an object such as {"label": "Shop now", "href": "https://..."}');
        }
        if ($refused = DraftRules::checkVariant($engine, $component, $variant)) {
            return $refused;
        }

        // An existing draft, or a new one that is born with its footer (always the last node).
        $draft = $draftId !== null ? DraftRules::findDraft($draftId) : new EmailDraft([
            'brand' => config('email.agent_brand'),
            'title' => 'Untitled draft',
            'nodes' => [['id' => 'footer', 'component' => DraftRules::FOOTER, 'data' => []]],
            'next_block' => 1,
        ]);
        if ($draft === null) {
            return DraftRules::noDraft($draftId);
        }

        $blockId = 'b'.($draft->next_block ?? 1);
        $node = ['id' => $blockId, 'component' => $component, 'data' => $data] + ($variant !== null ? ['variant' => $variant] : []);
        $nodes = $draft->nodes;
        array_splice($nodes, count($nodes) - 1, 0, [$node]);

        // The stage 2 validator decides. On any issue, nothing is saved.
        if ($refused = DraftRules::check($engine, $draft, $nodes)) {
            return $refused;
        }

        $draft->nodes = DraftRules::forEngine($nodes);
        $draft->next_block = ($draft->next_block ?? 1) + 1;
        $draft->save();

        return DraftRules::saved($draft, ['block_id' => $blockId]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'draft_id' => $schema->integer()
                ->description('The draft to add to, as returned by an earlier add_block call. Leave out to start a new draft.'),
            'component' => $schema->string()
                ->description('A block id from list_components, for example content/button.')
                ->required(),
            'data' => $schema->object()
                ->description('The field values, as described by describe_component.')
                ->required(),
            'variant' => $schema->string()
                ->description('One of the variants from describe_component. Leave out for the default look.'),
        ];
    }
}
