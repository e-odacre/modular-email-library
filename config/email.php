<?php

return [
    'engine_path' => base_path('email-engine'),
    'node_binary' => env('EMAIL_NODE_BINARY', 'node'),
    'timeout' => (int) env('EMAIL_RENDER_TIMEOUT', 120),
    'cache_store' => env('EMAIL_CACHE_STORE', 'file'),

    // The brand AI-built drafts belong to. Its allowed link hosts apply to every add_block call.
    'agent_brand' => env('EMAIL_AGENT_BRAND', 'sanecotec'),

    // The only components the AI may see or add, through the MCP tools.
    // Widen one line at a time, after FAILURES.md shows a block is safe.
    // No block with a slot (blocks nested inside it) or richtext field until nested blocks are checked too.
    'agent_components' => [
        'email/header',
        'content/heading',
        'content/text',
        'content/button',
        'hero/standard',
        'commerce/product-card',
        'layout/divider',
        'email/footer',
    ],
];
