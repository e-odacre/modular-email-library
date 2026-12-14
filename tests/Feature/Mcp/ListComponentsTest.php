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
            ->assertSee(['email/header', 'content/heading', 'content/text', 'content/button', 'hero/standard', 'commerce/product-card', 'layout/divider', 'email/footer'])
            ->assertSee('Compliance footer')
            ->assertDontSee(['content/rich-text', 'email/fallback-content', 'layout/columns']);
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

    public function test_no_allowed_block_can_carry_nested_blocks_or_html(): void
    {
        $components = collect(app(\App\Services\EmailEngine::class)->request(['operation' => 'inventory'])['components'])
            ->whereIn('id', config('email.agent_components'));

        $this->assertCount(count(config('email.agent_components')), $components);

        foreach ($components as $component) {
            $this->assertSame([], array_values(array_intersect($this->types($component['fields'] ?? []), ['slot', 'richtext'])), "{$component['id']} can carry nested blocks or HTML");
        }
    }

    /** Every field type anywhere in a spec, however deeply nested (a list "of" slots, an object's "fields"). */
    private function types(array|string $spec): array
    {
        if (is_string($spec)) {
            return [$spec];
        }

        return collect($spec)->flatMap(fn ($value, $key): array => match (true) {
            $key === 'type' && is_string($value) => [$value],
            is_array($value) => $this->types($value),
            default => [],
        })->all();
    }
}
