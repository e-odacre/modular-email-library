<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\DescribeComponent;
use Tests\TestCase;

class DescribeComponentTest extends TestCase
{
    public function test_it_describes_fields_limits_and_variants_of_an_allowed_block(): void
    {
        EmailServer::tool(DescribeComponent::class, ['id' => 'content/button'])
            ->assertOk()
            ->assertName('describe_component')
            ->assertDescription('Returns the fields of one block (type, whether required, length limits) and the variants you may choose. Call this before add_block for that block. Anything not listed here, such as colours or spacing, will be refused.')
            ->assertSee(['"label"', '"maxLength":28', '"href"', '"url"', '"outline"']);
    }

    public function test_it_never_shows_settings(): void
    {
        EmailServer::tool(DescribeComponent::class, ['id' => 'content/button'])
            ->assertOk()
            ->assertDontSee(['background', 'borderColor', 'radius', 'settings']);
    }

    public function test_it_refuses_a_block_that_is_not_allowed(): void
    {
        EmailServer::tool(DescribeComponent::class, ['id' => 'content/rich-text'])
            ->assertHasErrors()
            ->assertSee(['component-allowed', 'content/rich-text', 'email/footer']);
    }
}
