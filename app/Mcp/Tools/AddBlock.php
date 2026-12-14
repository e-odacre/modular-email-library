<?php

namespace App\Mcp\Tools;

use App\Models\EmailDraft;
use App\Services\EmailEngine;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('add_block')]
#[Description('Adds one block to a draft email, in front of the footer (every draft already ends with one). Leave out draft_id to start a new draft; the reply gives you the draft_id to use for every later block. If any rule fails, nothing is saved and you get errors naming the field, the rule and what would pass: fix that and call again.')]
class AddBlock extends Tool
{
    private const FOOTER = 'email/footer';

    public function handle(Request $request, EmailEngine $engine): Response
    {
        $component = (string) $request->get('component');
        $data = $request->get('data') ?? [];
        $variant = $request->get('variant');
        $draftId = $request->get('draft_id');
        $allowed = config('email.agent_components');

        // Walls that run before the validator: what may be added at all.
        if (! in_array($component, $allowed, true)) {
            return $this->refuse('component', 'component-allowed', "Component {$component} is not one you may use", $allowed);
        }
        if ($component === self::FOOTER) {
            return $this->refuse('component', 'footer-exists', 'Every draft already ends with a footer. You cannot add another', 'any other allowed block');
        }
        if (! is_array($data) || array_is_list($data) && $data !== []) {
            return $this->refuse('data', 'data-shape', 'must be an object of field values', 'an object such as {"label": "Shop now", "href": "https://..."}');
        }
        if ($variant !== null) {
            $variants = array_keys(collect($engine->request(['operation' => 'inventory'])['components'])->firstWhere('id', $component)['variants'] ?? []);
            if (! in_array($variant, $variants, true)) {
                return $this->refuse('variant', 'variant-allowed', "Variant {$variant} does not exist for {$component}", $variants);
            }
        }

        // An existing draft, or a new one that is born with its footer (always the last node).
        $draft = $draftId !== null ? EmailDraft::find($draftId) : new EmailDraft([
            'brand' => config('email.agent_brand'),
            'title' => 'Untitled draft',
            'nodes' => [['component' => self::FOOTER, 'data' => (object) []]],
        ]);
        if ($draft === null) {
            return $this->refuse('draft_id', 'draft-exists', "There is no draft {$draftId}", 'a draft_id returned by an earlier add_block call, or no draft_id to start a new draft');
        }

        $node = ['component' => $component, 'data' => (object) $data] + ($variant !== null ? ['variant' => $variant] : []);
        $nodes = $draft->nodes;
        array_splice($nodes, count($nodes) - 1, 0, [$node]);
        // JSON storage turns an empty {} into []; the validator needs every node's data as an object.
        $nodes = array_map(fn (array $n): array => ['data' => (object) $n['data']] + $n, $nodes);

        // The stage 2 validator decides. On any issue, nothing is saved.
        $issues = $engine->request(['operation' => 'check-draft', 'draft' => ['brand' => $draft->brand, 'nodes' => $nodes]])['issues'];
        if ($issues !== []) {
            return Response::error($this->json(['ok' => false, 'errors' => array_map(
                fn (array $issue): array => array_diff_key($issue, ['text' => true]),
                $issues,
            )]));
        }

        $draft->nodes = $nodes;
        $draft->save();

        return Response::json([
            'ok' => true,
            'draft_id' => $draft->id,
            'blocks' => array_map(fn (array $n, int $i): array => ['index' => $i, 'component' => $n['component']], $nodes, array_keys($nodes)),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'draft_id' => $schema->integer()
                ->description('The draft to add to, as returned by an earlier add_block call. Leave out to start a new draft.'),
            'component' => $schema->string()
                ->description('A block id from list_components, for example content/button.')
                ->required(),
            'data' => $schema->object()
                ->description('The field values, as described by describe_component.')
                ->required(),
            'variant' => $schema->string()
                ->description('One of the variants from describe_component. Leave out for the default look.'),
        ];
    }

    private function refuse(string $path, string $rule, string $message, string|array $expected): Response
    {
        return Response::error($this->json(['ok' => false, 'errors' => [compact('path', 'rule', 'message', 'expected')]]));
    }

    private function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES);
    }
}
