<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line on a trip's packing checklist: shared (user_id null) or one member's own. */
class PackingItem extends Model
{
    public const CATEGORIES = ['Documents', 'Clothing', 'Toiletries', 'Health', 'Electronics', 'Money', 'Gear', 'Other'];

    /** Caps so one list can't grow without limit. */
    public const MAX_PER_LIST = 80;

    protected $fillable = ['trip_id', 'user_id', 'label', 'category', 'reason', 'checked', 'claimed_by', 'added_by', 'source', 'sort'];

    protected $casts = ['checked' => 'boolean'];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function claimer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by');
    }

    public function isShared(): bool
    {
        return $this->user_id === null;
    }

    /** Shape sent to the trip page. */
    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'category' => $this->category,
            'reason' => $this->reason,
            'checked' => $this->checked,
            'shared' => $this->isShared(),
            'claimedById' => $this->claimed_by,
            'claimedBy' => $this->claimer?->name,
            'addedById' => $this->added_by,
            'ai' => $this->source === 'ai',
        ];
    }
}
