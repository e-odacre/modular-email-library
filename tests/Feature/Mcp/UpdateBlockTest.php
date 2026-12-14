<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\AddBlock;
use App\Mcp\Tools\UpdateBlock;
use App\Models\EmailDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateBlockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Spring sale']]);
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/button', 'data' => ['label' => 'Shop now', 'href' => 'https://sanecotec.com/shop']]);
    }

    private function block(string $id): array
    {
        return collect(EmailDraft::first()->nodes)->firstWhere('id', $id);
    }

    public function test_only_the_fields_sent_change(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'data' => ['label' => 'Shop the sale']])
            ->assertOk()
            ->assertName('update_block')
            ->assertDescription('Changes the fields of one block in a draft, and optionally its variant. Only send the fields you want to change; every field you don\'t send stays as it was. Use the draft_id and block_id (like b2) that add_block returned. If any rule fails, nothing changes and you get errors naming the block, the field, the rule and what would pass: fix that and call again.');

        $this->assertSame(['label' => 'Shop the sale', 'href' => 'https://sanecotec.com/shop'], $this->block('b2')['data']);
    }

    public function test_a_failed_rule_changes_nothing(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'data' => ['href' => 'https://shop-deals.biz']])
            ->assertHasErrors()
            ->assertSee(['link-host', '"id":"b2"']);

        $this->assertSame('https://sanecotec.com/shop', $this->block('b2')['data']['href']);
    }

    public function test_a_required_field_cannot_be_cleared(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'data' => ['href' => null]])
            ->assertHasErrors()
            ->assertSee('required');
    }

    public function test_it_refuses_an_unknown_block_and_lists_the_real_ones(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b9', 'data' => ['text' => 'x']])
            ->assertHasErrors()
            ->assertSee(['block-exists', 'b1', 'b2', 'footer']);
    }

    public function test_it_refuses_an_unknown_draft(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 7, 'block_id' => 'b1', 'data' => ['text' => 'x']])
            ->assertHasErrors()
            ->assertSee('draft-exists');
    }

    public function test_it_can_change_the_variant_but_only_to_a_real_one(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'data' => [], 'variant' => 'neon'])
            ->assertHasErrors()
            ->assertSee('variant-allowed');
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'data' => [], 'variant' => 'outline'])
            ->assertOk();

        $this->assertSame('outline', $this->block('b2')['variant']);
    }

    public function test_settings_never_reach_the_draft(): void
    {
        EmailServer::tool(UpdateBlock::class, ['draft_id' => 1, 'block_id' => 'b2', 'data' => [], 'settings' => ['background' => '#ff00ff']])
            ->assertOk();

        $this->assertArrayNotHasKey('settings', $this->block('b2'));
    }
}
