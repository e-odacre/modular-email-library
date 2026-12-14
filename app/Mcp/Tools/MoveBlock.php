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

#[Name('move_block')]
#[Description('Moves one block to a new spot in a draft. Send the draft_id, the block_id to move, and before: the id of the block it should go in front of (use footer to move it to the end). The footer itself cannot be moved. If you are refused, nothing changes and the error tells you what would pass.')]
class MoveBlock extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $draftId = $request->get('draft_id');
        $blockId = (string) $request->get('block_id');
        $before = (string) $request->get('before');

        $draft = DraftRules::findDraft($draftId);
        if ($draft === null) {
            return DraftRules::noDraft($draftId);
        }
        $nodes = $draft->nodes;
        if (($index = DraftRules::indexOf($nodes, $blockId)) === null) {
            return DraftRules::noBlock($draft, 'block_id', $blockId);
        }
        if ($blockId === 'footer') {
            return DraftRules::footerFixed('block_id');
        }
        if (DraftRules::indexOf($nodes, $before) === null) {
            return DraftRules::noBlock($draft, 'before', $before);
        }
        if ($before === $blockId) {
            return DraftRules::refuse('before', 'move-target', 'A block cannot be moved before itself', 'the id of another block, or footer to move it to the end');
        }

        // Take the block out, then put it back in front of its new neighbour. "before footer" is the end.
        [$node] = array_splice($nodes, $index, 1);
        array_splice($nodes, DraftRules::indexOf($nodes, $before), 0, [$node]);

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
            'block_id' => $schema->string()->description('The block to move, for example b3.')->required(),
            'before' => $schema->string()->description('The block it should go in front of, for example b1. Use footer to move it to the end.')->required(),
        ];
    }
}
