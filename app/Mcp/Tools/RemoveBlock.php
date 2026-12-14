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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('remove_block')]
#[Description('Deletes one block from a draft. Send the draft_id and the block_id to remove. The footer cannot be removed. A removed block\'s id is never used again. If you are refused, nothing changes and the error tells you what would pass.')]
#[IsDestructive]
class RemoveBlock extends Tool
{
    public function handle(Request $request, EmailEngine $engine): Response
    {
        $draftId = $request->get('draft_id');
        $blockId = (string) $request->get('block_id');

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

        array_splice($nodes, $index, 1);

        if ($refused = DraftRules::check($engine, $draft, $nodes)) {
            return $refused;
        }

        // next_block is left alone, so this block's id is never handed out again.
        $draft->nodes = DraftRules::forEngine($nodes);
        $draft->save();

        return DraftRules::saved($draft, ['removed' => $blockId]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'draft_id' => $schema->integer()->description('The draft the block is in.')->required(),
            'block_id' => $schema->string()->description('The block to remove, for example b3.')->required(),
        ];
    }
}
