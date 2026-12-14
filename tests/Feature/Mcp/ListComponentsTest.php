<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\ListComponents;
use Tests\TestCase;

class ListComponentsTest extends TestCase
{
    public function test_it_lists_only_the_allowed_components(): void
    {
        EmailServer::tool(ListComponents::class)
            ->assertOk()
            ->assertName('list_components')
            ->assertDescription('Returns the blocks you may use in an email, each with its id, name and description. Blocks not on this list do not exist for you and will be refused. Call this before adding any block.')
            ->assertSee(['email/header', 'content/heading', 'content/text', 'content/button', 'email/footer'])
            ->assertSee('Compliance footer')
            ->assertDontSee(['content/rich-text', 'email/fallback-content', 'hero/standard']);
    }

    public function test_a_component_leaves_the_list_when_it_leaves_the_allowlist(): void
    {
        config(['email.agent_components' => ['email/footer']]);

        EmailServer::tool(ListComponents::class)
            ->assertOk()
            ->assertSee('email/footer')
            ->assertDontSee('content/button');
    }

    public function test_it_does_not_expose_settings_or_fields(): void
    {
        EmailServer::tool(ListComponents::class)
            ->assertOk()
            ->assertDontSee('linkColor')
            ->assertDontSee('"fields"');
    }
}
