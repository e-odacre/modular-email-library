<?php

namespace App\Mcp;

use App\Models\EmailDraft;
use App\Services\EmailEngine;
use Laravel\Mcp\Response;

// The walls every draft-changing tool shares. Plain static functions: tools ask, these decide.
class DraftRules
{
    public const FOOTER = 'email/footer';

    /** A refusal in the same shape as the validator's issues, so the AI reads every error the same way. */
    public static function refuse(string $path, string $rule, string $message, string|array $expected): Response
    {
        return self::errors([compact('path', 'rule', 'message', 'expected')]);
    }

    public static function errors(array $errors): Response
    {
        return Response::error(json_encode(['ok' => false, 'errors' => $errors], JSON_UNESCAPED_SLASHES));
    }

    public static function findDraft(mixed $draftId): ?EmailDraft
    {
        return $draftId === null ? null : EmailDraft::find($draftId);
    }

    public static function noDraft(mixed $draftId): Response
    {
        return self::refuse('draft_id', 'draft-exists', "There is no draft {$draftId}", 'a draft_id returned by an earlier add_block call');
    }

    /** The position of a block by its permanent id, or null. */
    public static function indexOf(array $nodes, string $blockId): ?int
    {
        $index = array_search($blockId, array_column($nodes, 'id'), true);

        return $index === false ? null : $index;
    }

    public static function noBlock(EmailDraft $draft, string $path, string $blockId): Response
    {
        return self::refuse($path, 'block-exists', "Draft {$draft->id} has no block {$blockId}", array_column($draft->nodes, 'id'));
    }

    public static function footerFixed(string $path): Response
    {
        return self::refuse($path, 'footer-fixed', 'The footer cannot be moved or removed. It is always the last block', 'the id of any other block');
    }

    /** null when the variant is fine, otherwise the refusal. */
    public static function checkVariant(EmailEngine $engine, string $component, ?string $variant): ?Response
    {
        if ($variant === null) {
            return null;
        }
        $variants = array_keys(collect($engine->request(['operation' => 'inventory'])['components'])->firstWhere('id', $component)['variants'] ?? []);

        return in_array($variant, $variants, true) ? null
            : self::refuse('variant', 'variant-allowed', "Variant {$variant} does not exist for {$component}", $variants);
    }

    public static function isObject(mixed $data): bool
    {
        return is_array($data) && ($data === [] || ! array_is_list($data));
    }

    /**
     * Runs the stage 2 validator on the whole would-be draft. Returns the refusal, or null when every rule passes.
     * Each issue names the block by its permanent id rather than its position.
     */
    public static function check(EmailEngine $engine, EmailDraft $draft, array $nodes): ?Response
    {
        $issues = $engine->request(['operation' => 'check-draft', 'draft' => ['brand' => $draft->brand, 'nodes' => self::forEngine($nodes)]])['issues'];
        if ($issues === []) {
            return null;
        }

        return self::errors(array_map(function (array $issue) use ($nodes): array {
            $node = $nodes[$issue['block']['index'] ?? -1] ?? null;
            $issue['block'] = $node ? ['id' => $node['id'], 'component' => $node['component']] : ['id' => null, 'component' => null];

            return array_diff_key($issue, ['text' => true]);
        }, $issues));
    }

    /** JSON storage turns an empty {} into []; the engine needs every node's data as an object. */
    public static function forEngine(array $nodes): array
    {
        return array_map(fn (array $n): array => ['data' => (object) ($n['data'] ?? [])] + $n, $nodes);
    }

    /** The draft rendered to email HTML for a person to look at. The engine re-runs every rule and wraps content blocks. */
    public static function render(EmailEngine $engine, EmailDraft $draft): string
    {
        return $engine->request(['operation' => 'preview-draft', 'draft' => [
            'title' => $draft->title, 'brand' => $draft->brand, 'nodes' => self::forEngine($draft->nodes),
        ]])['html'];
    }

    /** What every successful change returns: the draft and its blocks in order. */
    public static function saved(EmailDraft $draft, array $extra = []): Response
    {
        return Response::json(['ok' => true, 'draft_id' => $draft->id, ...$extra,
            'blocks' => array_map(fn (array $n): array => ['id' => $n['id'], 'component' => $n['component']], $draft->nodes)]);
    }
}
