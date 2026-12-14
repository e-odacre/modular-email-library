<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// An email being built by the AI: a brand and an ordered list of { id, component, data, variant? } nodes.
// Block ids (b1, b2, ...) never change or get reused; the footer's id is always "footer".
// The footer is always the last node; add_block inserts in front of it.
#[Fillable(['brand', 'title', 'nodes', 'next_block'])]
class EmailDraft extends Model
{
    protected function casts(): array
    {
        return ['nodes' => 'array'];
    }
}
