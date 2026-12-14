<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RacePackMailing extends Model
{
    protected $fillable = ['confirmation_token', 'subject', 'body'];

    public function recipients(): HasMany
    {
        return $this->hasMany(RacePackMailRecipient::class);
    }
}
