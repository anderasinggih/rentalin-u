<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['blacklist_post_id', 'user_id', 'source', 'author_name', 'author_role', 'author_branch', 'body'])]
class BlacklistComment extends Model
{
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlacklistPost::class, 'blacklist_post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canBeDeletedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->isOwner() || (int) $this->user_id === (int) $user->id;
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'source' => $this->source,
            'author_name' => $this->author_name,
            'author_role' => $this->author_role,
            'author_branch' => $this->author_branch,
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
