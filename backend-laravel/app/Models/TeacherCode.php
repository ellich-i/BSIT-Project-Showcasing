<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherCode extends Model
{
    public $timestamps = false;

    protected $fillable = ['code', 'label', 'created_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    /** active, used or expired, worked out from the row itself. */
    public function state(): string
    {
        if ($this->used_at) {
            return 'used';
        }

        return $this->expires_at->isPast() ? 'expired' : 'active';
    }
}
