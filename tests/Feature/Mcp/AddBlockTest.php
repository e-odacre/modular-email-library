<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\AddBlock;
use App\Models\EmailDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddBlockTest extends TestCase
{
    use RefreshDatabase;

    private const BUTTON = ['label' => 'Shop now', 'href' => 'https://sanecotec.com/shop'];

    private function components(EmailDraft $draft): array
    {
        return array_column($draft->fresh()->nodes, 'component');
    }

    public function test_a_new_draft_is_born_with_its_footer_and_the_block_goes_in_front(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/button', 'data' => self::BUTTON])
            ->assertOk()
            ->assertName('add_block')
            ->assertDescription('Adds one block to a draft email, in front of the footer (every draft already ends with one). Leave out draft_id to start a new draft; the reply gives you the draft_id to use for every later block. If any rule fails, nothing is saved and you get errors naming the field, the rule and what would pass: fix that and call again.')
            ->assertSee('"draft_id":1');

        $this->assertSame(['content/button', 'email/footer'], $this->components(EmailDraft::first()));
    }

    public function test_every_later_block_goes_in_front_of_the_footer(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Spring sale']]);
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/button', 'data' => self::BUTTON, 'variant' => 'outline'])
            ->assertOk();

        $draft = EmailDraft::first();
        $this->assertSame(['content/heading', 'content/button', 'email/footer'], $this->components($draft));
        $this->assertSame('outline', $draft->nodes[1]['variant']);
    }

    public function test_a_failed_rule_is_refused_with_structured_errors_and_nothing_is_saved(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/button', 'data' => ['label' => 'Shop', 'href' => 'https://shop-deals.biz']])
            ->assertHasErrors()
            ->assertSee(['link-host', 'data.href', 'sanecotec.com']);

        $this->assertSame(0, EmailDraft::count());
    }

    public function test_a_refusal_leaves_an_existing_draft_unchanged(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Hi']]);
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/button', 'data' => ['label' => str_repeat('x', 40), 'href' => 'https://sanecotec.com']])
            ->assertHasErrors()
            ->assertSee('data.label');

        $this->assertSame(['content/heading', 'email/footer'], $this->components(EmailDraft::first()));
    }

    public function test_it_refuses_a_block_that_is_not_allowed(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/rich-text', 'data' => ['html' => '<b>hi</b>']])
            ->assertHasErrors()
            ->assertSee('component-allowed');

        $this->assertSame(0, EmailDraft::count());
    }

    public function test_it_refuses_a_second_footer(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'email/footer', 'data' => []])
            ->assertHasErrors()
            ->assertSee('footer-exists');
    }

    public function test_it_refuses_an_unknown_variant(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/button', 'data' => self::BUTTON, 'variant' => 'neon'])
            ->assertHasErrors()
            ->assertSee(['variant-allowed', 'outline']);
    }

    public function test_it_refuses_an_unknown_draft(): void
    {
        EmailServer::tool(AddBlock::class, ['draft_id' => 99, 'component' => 'content/button', 'data' => self::BUTTON])
            ->assertHasErrors()
            ->assertSee('draft-exists');
    }

    public function test_settings_never_reach_the_draft(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/button', 'data' => self::BUTTON, 'settings' => ['background' => '#ff00ff']])
            ->assertOk();

        $this->assertArrayNotHasKey('settings', EmailDraft::first()->nodes[0]);
    }

    public function test_the_new_blocks_can_be_added(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'hero/standard', 'data' => ['headline' => 'Spring sale']])->assertOk();
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'layout/divider', 'data' => [], 'variant' => 'dashed'])->assertOk();

        $this->assertSame(['hero/standard', 'layout/divider', 'email/footer'], $this->components(EmailDraft::first()));
    }

    public function test_each_block_gets_a_permanent_id_and_errors_name_it(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Hi']])
            ->assertSee(['"block_id":"b1"', '"id":"footer"']);
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/button', 'data' => self::BUTTON])
            ->assertSee('"block_id":"b2"');
        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'content/button', 'data' => ['label' => 'Go', 'href' => 'https://shop-deals.biz']])
            ->assertHasErrors()
            ->assertSee('"block":{"id":"b3","component":"content/button"}');

        $this->assertSame(['b1', 'b2', 'footer'], array_column(EmailDraft::first()->nodes, 'id'));
    }
}
