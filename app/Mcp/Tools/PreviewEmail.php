<?php

namespace App\Mcp\Tools;

use App\Mcp\DraftRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\URL;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('preview_email')]
#[Description('Returns a preview link for one draft, so the person can see the email. Send the draft_id from an earlier reply. The link is for the person: give it to them as it is. An unknown draft_id is refused.')]
class PreviewEmail extends Tool
{
    public function handle(Request $request): Response
    {
        $draftId = $request->get('draft_id');
        if (($draft = DraftRules::findDraft($draftId)) === null) {
            return DraftRules::noDraft($draftId);
        }

        // A link only, never HTML: the preview is for the person, and the AI never handles markup.
        return Response::json(['ok' => true, 'draft_id' => $draft->id,
            'preview_url' => URL::temporarySignedRoute('agent.preview', now()->addDay(), ['draft' => $draft->id])]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'draft_id' => $schema->integer()->description('The draft to preview, as returned by add_block or start_from_template.')->required(),
        ];
    }
}
