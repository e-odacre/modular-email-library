<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\AddBlock;
use App\Mcp\Tools\ListTemplates;
use App\Mcp\Tools\StartFromTemplate;
use App\Models\EmailDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_the_templates_with_their_blocks(): void
    {
        EmailServer::tool(ListTemplates::class)
            ->assertOk()
            ->assertName('list_templates')
            ->assertDescription('Returns the templates you can start a draft from, each with its id, name, description and blocks. Call this before start_from_template. A template is only a starting point: you can change, move or remove any block afterwards.')
            ->assertSee(['"id":"sale"', '"id":"newsletter"', '"id":"welcome"', 'commerce/product-card']);
    }

    public function test_every_template_uses_only_allowed_blocks_and_never_its_own_footer(): void
    {
        foreach (config('email.agent_templates') as $id => $template) {
            foreach ($template['blocks'] as $block) {
                $this->assertContains($block['component'], config('email.agent_components'), "template {$id}");
                $this->assertNotSame('email/footer', $block['component'], "template {$id}");
            }
        }
    }

    public function test_every_template_starts_a_draft_that_passes_every_rule(): void
    {
        foreach (array_keys(config('email.agent_templates')) as $id) {
            EmailServer::tool(StartFromTemplate::class, ['template' => $id])->assertOk();
        }

        $this->assertSame(count(config('email.agent_templates')), EmailDraft::count());
    }

    public function test_a_template_draft_has_permanent_ids_and_the_footer_last(): void
    {
        EmailServer::tool(StartFromTemplate::class, ['template' => 'sale'])
            ->assertOk()
            ->assertName('start_from_template')
            ->assertDescription('Creates a new draft from one template. Send the template id from list_templates. The reply gives the draft_id and block ids (like b1) to use with the other tools. The template\'s text is sample text: replace it to fit the request. If you are refused, nothing is created.')
            ->assertSee(['"draft_id":1', '"template":"sale"']);

        $draft = EmailDraft::first();
        $this->assertSame(['b1', 'b2', 'b3', 'b4', 'footer'], array_column($draft->nodes, 'id'));
        $this->assertSame('Sale draft', $draft->title);

        EmailServer::tool(AddBlock::class, ['draft_id' => 1, 'component' => 'layout/divider', 'data' => []])
            ->assertSee('"block_id":"b5"');
    }

    public function test_it_refuses_an_unknown_template(): void
    {
        EmailServer::tool(StartFromTemplate::class, ['template' => 'black-friday'])
            ->assertHasErrors()
            ->assertSee(['template-exists', 'sale', 'newsletter', 'welcome']);

        $this->assertSame(0, EmailDraft::count());
    }

    public function test_a_template_with_an_off_list_block_is_refused(): void
    {
        config(['email.agent_templates.sneaky' => ['name' => 'Sneaky', 'description' => '', 'blocks' => [
            ['component' => 'content/rich-text', 'data' => ['html' => '<b>hi</b>']],
        ]]]);

        EmailServer::tool(StartFromTemplate::class, ['template' => 'sneaky'])
            ->assertHasErrors()
            ->assertSee('template-blocks');

        $this->assertSame(0, EmailDraft::count());
    }
}
