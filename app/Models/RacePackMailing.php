<?php

namespace App\Models;

use App\Services\RacePackDescription;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RacePackMailing extends Model
{
    protected $fillable = ['confirmation_token', 'subject', 'body', 'body_is_html'];

    protected function casts(): array
    {
        return ['body_is_html' => 'boolean'];
    }

    public function bodyHtml(): string
    {
        return app(RacePackDescription::class)->render($this->body, (bool) $this->body_is_html);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(RacePackMailRecipient::class);
    }
}
