<?php

namespace App\Mcp\Tools;

use App\Mcp\DraftRules;
use App\Services\EmailEngine;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update_block')]
#[Description('Changes the fields of one block in a draft, and optionally its variant. Only send the fields you want to change; every field you don\'t send stays as it was. Use the draft_id and block_id (like b2) that add_block returned. If any rule fails, nothing changes and you get errors naming the block, the field, the rule and what would pass: fix that and call again.')]
class UpdateBlock extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $draftId = $request->get('draft_id');
        $blockId = (string) $request->get('block_id');
        $changes = $request->get('data') ?? [];
        $variant = $request->get('variant');

        $draft = DraftRules::findDraft($draftId);
        if ($draft === null) {
            return DraftRules::noDraft($draftId);
        }
        $nodes = $draft->nodes;
        $index = array_search($blockId, array_column($nodes, 'id'), true);
        if ($index === false) {
            return DraftRules::refuse('block_id', 'block-exists', "Draft {$draft->id} has no block {$blockId}", array_column($nodes, 'id'));
        }
        if (! DraftRules::isObject($changes)) {
            return DraftRules::refuse('data', 'data-shape', 'must be an object of the fields to change', 'an object such as {"label": "Shop the sale"}');
        }
        if ($refused = DraftRules::checkVariant($engine, $nodes[$index]['component'], $variant)) {
            return $refused;
        }

        // Only the fields sent change; the rest stay as they were. A field sent as null is cleared.
        $data = array_filter(array_merge($nodes[$index]['data'] ?? [], $changes), fn ($value): bool => $value !== null);
        $nodes[$index]['data'] = $data;
        if ($variant !== null) {
            $nodes[$index]['variant'] = $variant;
        }

        if ($refused = DraftRules::check($engine, $draft, $nodes)) {
            return $refused;
        }

        $draft->nodes = DraftRules::forEngine($nodes);
        $draft->save();

        return DraftRules::saved($draft, ['block_id' => $blockId]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'draft_id' => $schema->integer()->description('The draft the block is in.')->required(),
            'block_id' => $schema->string()->description('The block to change, for example b2, as returned when it was added.')->required(),
            'data' => $schema->object()->description('Only the fields to change. A field set to null is cleared.')->required(),
            'variant' => $schema->string()->description('A new variant from describe_component. Leave out to keep the current one.'),
        ];
    }
}
