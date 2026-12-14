<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// An email being built by the AI: a brand and an ordered list of { component, data, variant? } nodes.
// The footer is always the last node; add_block inserts in front of it.
#[Fillable(['brand', 'title', 'nodes'])]
class EmailDraft extends Model
{
    protected function casts(): array
    {
        return ['nodes' => 'array'];
    }
}
