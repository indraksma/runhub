<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RacePackMailRecipient extends Model
{
    protected $fillable = ['registration_id', 'email'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function mailing(): BelongsTo
    {
        return $this->belongsTo(RacePackMailing::class, 'race_pack_mailing_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }
}
