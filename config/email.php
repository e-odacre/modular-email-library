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

    // Starting points for the AI, built only from agent_components. The footer is added by start_from_template.
    // Sample text is meant to be replaced; every link stays on the brand's allowed hosts.
    'agent_templates' => [
        'sale' => [
            'name' => 'Sale',
            'description' => 'A sale announcement: hero with offer and button, a featured product, a closing line and button.',
            'blocks' => [
                ['component' => 'hero/standard', 'data' => [
                    'eyebrow' => 'Spring sale',
                    'headline' => 'Up to 30% off',
                    'description' => 'Our best sellers, for one week only.',
                    'cta' => ['label' => 'Shop the sale', 'href' => 'https://sanecotec.com/sale'],
                    'image' => ['src' => 'https://sanecotec.com/images/sale.jpg', 'alt' => 'Best-selling products on a table'],
                ]],
                ['component' => 'commerce/product-card', 'data' => ['product' => [
                    'name' => 'Featured product',
                    'description' => 'One line on why people love it.',
                    'price' => '$49',
                    'image' => ['src' => 'https://sanecotec.com/images/product.jpg', 'alt' => 'The featured product'],
                    'url' => 'https://sanecotec.com/products/featured',
                ]]],
                ['component' => 'content/text', 'data' => ['text' => 'The sale ends Sunday at midnight.']],
                ['component' => 'content/button', 'data' => ['label' => 'See everything on sale', 'href' => 'https://sanecotec.com/sale']],
            ],
        ],
        'newsletter' => [
            'name' => 'Newsletter',
            'description' => 'A simple newsletter: logo bar, a heading, two short stories split by a divider, and a button.',
            'blocks' => [
                ['component' => 'email/header', 'data' => []],
                ['component' => 'content/heading', 'data' => ['text' => 'This month at Sanecotec']],
                ['component' => 'content/text', 'data' => ['text' => 'First story: a short paragraph.']],
                ['component' => 'layout/divider', 'data' => []],
                ['component' => 'content/text', 'data' => ['text' => 'Second story: a short paragraph.']],
                ['component' => 'content/button', 'data' => ['label' => 'Read more', 'href' => 'https://sanecotec.com/blog']],
            ],
        ],
        'welcome' => [
            'name' => 'Welcome',
            'description' => 'A welcome email for new subscribers: logo bar, a greeting, what to expect, and a button to start shopping.',
            'blocks' => [
                ['component' => 'email/header', 'data' => []],
                ['component' => 'content/heading', 'data' => ['text' => 'Welcome to Sanecotec']],
                ['component' => 'content/text', 'data' => ['text' => 'Thanks for joining. Here is what to expect from us.']],
                ['component' => 'content/button', 'data' => ['label' => 'Start shopping', 'href' => 'https://sanecotec.com']],
            ],
        ],
    ],
];
