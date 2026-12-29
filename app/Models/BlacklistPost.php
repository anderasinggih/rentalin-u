<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'branch_id', 'source', 'author_name', 'author_role', 'author_branch',
    'subject_name', 'subject_phone', 'body', 'external_id',
])]
class BlacklistPost extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(BlacklistAttachment::class)->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(BlacklistComment::class)->orderBy('created_at')->orderBy('id');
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
            'external_id' => $this->external_id,
            'author_name' => $this->author_name,
            'author_role' => $this->author_role,
            'author_branch' => $this->author_branch,
            'subject_name' => $this->subject_name,
            'subject_phone' => $this->subject_phone,
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
            'attachments' => $this->attachments->map(fn (BlacklistAttachment $a) => $a->toApiArray())->values()->all(),
            'comments' => $this->comments->map(fn (BlacklistComment $c) => $c->toApiArray())->values()->all(),
        ];
    }
}
