<?php

namespace App\Http\Controllers;

use App\Mcp\DraftRules;
use App\Models\EmailDraft;
use App\Services\EmailEngine;
use Illuminate\Http\Response;

// The page preview_email links to. For the person, not the AI: the AI only ever sees the link.
class AgentPreviewController extends Controller
{
    public function __invoke(EmailDraft $draft, EmailEngine $engine): Response
    {
        return response(DraftRules::render($engine, $draft))
            ->header('Content-Security-Policy', "script-src 'none'");
    }
}
