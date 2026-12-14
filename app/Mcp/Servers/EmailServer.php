<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddBlock;
use App\Mcp\Tools\DescribeComponent;
use App\Mcp\Tools\ListComponents;
use App\Mcp\Tools\ListTemplates;
use App\Mcp\Tools\MoveBlock;
use App\Mcp\Tools\PreviewEmail;
use App\Mcp\Tools\RemoveBlock;
use App\Mcp\Tools\StartFromTemplate;
use App\Mcp\Tools\UpdateBlock;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Email Builder')]
#[Version('0.0.1')]
#[Instructions('Builds marketing emails from approved components. Every change is checked by the app; a refused call returns errors that say what to fix.')]
class EmailServer extends Server
{
    protected array $tools = [
        ListComponents::class,
        DescribeComponent::class,
        ListTemplates::class,
        StartFromTemplate::class,
        AddBlock::class,
        UpdateBlock::class,
        MoveBlock::class,
        RemoveBlock::class,
        PreviewEmail::class,
    ];

    protected array $resources = [
        //
    ];

    protected array $prompts = [
        //
    ];
}
