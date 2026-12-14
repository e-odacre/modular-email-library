<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\EmailServer;
use App\Mcp\Tools\AddBlock;
use App\Mcp\Tools\PreviewEmail;
use App\Mcp\Tools\StartFromTemplate;
use App\Models\EmailDraft;
use App\Services\EmailEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PreviewEmailTest extends TestCase
{
    use RefreshDatabase;

    /** The bug this test exists for: add_block saved drafts that MJML could not render. */
    public function test_every_allowed_block_renders_on_its_own(): void
    {
        $components = collect(app(EmailEngine::class)->request(['operation' => 'inventory'])['components'])->keyBy('id');

        foreach (config('email.agent_components') as $id) {
            if ($id === 'email/footer') {
                continue;
            }
            // Sample data links to placeholder hosts; point them at the brand so this tests rendering, not the link rule.
            $json = str_replace(['https://example.com', 'https://placehold.co'], 'https://sanecotec.com', json_encode($components[$id]['previewData']['data'] ?? (object) [], JSON_UNESCAPED_SLASHES));
            EmailServer::tool(AddBlock::class, ['component' => $id, 'data' => json_decode($json, true)])->assertOk();

            $this->get($this->previewUrl(EmailDraft::latest('id')->value('id')))->assertOk()->assertSee('<html', false);
        }
    }

    public function test_every_template_renders(): void
    {
        foreach (array_keys(config('email.agent_templates')) as $id) {
            EmailServer::tool(StartFromTemplate::class, ['template' => $id])->assertOk();
            $this->get($this->previewUrl(EmailDraft::latest('id')->value('id')))->assertOk()->assertSee('<html', false);
        }
    }

    public function test_it_returns_a_link_and_never_html(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Spring sale']])->assertOk();

        EmailServer::tool(PreviewEmail::class, ['draft_id' => EmailDraft::first()->id])
            ->assertOk()
            ->assertName('preview_email')
            ->assertDescription('Returns a preview link for one draft, so the person can see the email. Send the draft_id from an earlier reply. The link is for the person: give it to them as it is. An unknown draft_id is refused.')
            ->assertSee(['"ok":true', 'agent-drafts', 'signature='])
            ->assertDontSee(['<html', 'Spring sale']);
    }

    public function test_it_refuses_an_unknown_draft(): void
    {
        EmailServer::tool(PreviewEmail::class, ['draft_id' => 999])
            ->assertHasErrors()->assertSee('draft-exists');
    }

    public function test_the_preview_page_needs_the_signed_link(): void
    {
        EmailServer::tool(AddBlock::class, ['component' => 'content/heading', 'data' => ['text' => 'Spring sale']])->assertOk();

        $this->get('/agent-drafts/'.EmailDraft::first()->id.'/preview')->assertForbidden();
        $this->get($this->previewUrl(EmailDraft::first()->id))->assertOk()->assertSee('Spring sale')
            ->assertHeader('Content-Security-Policy', "script-src 'none'");
    }

    private function previewUrl(int $draftId): string
    {
        return URL::temporarySignedRoute('agent.preview', now()->addDay(), ['draft' => $draftId]);
    }
}
