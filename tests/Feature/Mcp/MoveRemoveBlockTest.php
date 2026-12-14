<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\AddBlock;
use App\Mcp\Tools\MoveBlock;
use App\Mcp\Tools\RemoveBlock;
use App\Models\EmailDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoveRemoveBlockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Spring sale']]);
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/text', 'data' => ['text' => 'Everything is 20% off.']]);
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/button', 'data' => ['label' => 'Shop now', 'href' => 'https://sanecotec.com/shop']]);
    }

    private function ids(): array
    {
        return array_column(EmailDraft::first()->nodes, 'id');
    }

    public function test_a_block_moves_in_front_of_its_new_neighbour(): void
    {
        EmailServer::tool(MoveBlock::class, ['draft_id' => 1, 'block_id' => 'b3', 'before' => 'b1'])
            ->assertOk()
            ->assertName('move_block')
            ->assertDescription('Moves one block to a new spot in a draft. Send the draft_id, the block_id to move, and before: the id of the block it should go in front of (use footer to move it to the end). The footer itself cannot be moved. If you are refused, nothing changes and the error tells you what would pass.');

        $this->assertSame(['b3', 'b1', 'b2', 'footer'], $this->ids());
    }

    public function test_before_footer_means_the_end(): void
    {
        EmailServer::tool(MoveBlock::class, ['draft_id' => 1, 'block_id' => 'b1', 'before' => 'footer'])->assertOk();

        $this->assertSame(['b2', 'b3', 'b1', 'footer'], $this->ids());
    }

    public function test_the_footer_cannot_be_moved(): void
    {
        EmailServer::tool(MoveBlock::class, ['draft_id' => 1, 'block_id' => 'footer', 'before' => 'b1'])
            ->assertHasErrors()
            ->assertSee('footer-fixed');

        $this->assertSame(['b1', 'b2', 'b3', 'footer'], $this->ids());
    }

    public function test_move_refuses_unknown_blocks_and_itself(): void
    {
        EmailServer::tool(MoveBlock::class, ['draft_id' => 1, 'block_id' => 'b9', 'before' => 'b1'])->assertHasErrors()->assertSee('block-exists');
        EmailServer::tool(MoveBlock::class, ['draft_id' => 1, 'block_id' => 'b1', 'before' => 'b9'])->assertHasErrors()->assertSee(['block-exists', '"path":"before"']);
        EmailServer::tool(MoveBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'before' => 'b2'])->assertHasErrors()->assertSee('move-target');

        $this->assertSame(['b1', 'b2', 'b3', 'footer'], $this->ids());
    }

    public function test_a_block_can_be_removed_and_its_id_is_never_reused(): void
    {
        EmailServer::tool(RemoveBlock::class, ['draft_id' => 1, 'block_id' => 'b3'])
            ->assertOk()
            ->assertName('remove_block')
            ->assertDescription('Deletes one block from a draft. Send the draft_id and the block_id to remove. The footer cannot be removed. A removed block\'s id is never used again. If you are refused, nothing changes and the error tells you what would pass.')
            ->assertSee('"removed":"b3"');
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'layout/divider', 'data' => []])
            ->assertSee('"block_id":"b4"');

        $this->assertSame(['b1', 'b2', 'b4', 'footer'], $this->ids());
    }

    public function test_the_footer_cannot_be_removed(): void
    {
        EmailServer::tool(RemoveBlock::class, ['draft_id' => 1, 'block_id' => 'footer'])
            ->assertHasErrors()
            ->assertSee('footer-fixed');

        $this->assertSame(['b1', 'b2', 'b3', 'footer'], $this->ids());
    }

    public function test_remove_refuses_unknown_drafts_and_blocks(): void
    {
        EmailServer::tool(RemoveBlock::class, ['draft_id' => 5, 'block_id' => 'b1'])->assertHasErrors()->assertSee('draft-exists');
        EmailServer::tool(RemoveBlock::class, ['draft_id' => 1, 'block_id' => 'b9'])->assertHasErrors()->assertSee('block-exists');
    }
}
