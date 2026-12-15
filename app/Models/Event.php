<?php

namespace App\Models;

use App\Services\RacePackDescription;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Event extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'location', 'event_date', 'registration_opens_at', 'registration_closes_at', 'status', 'banner_path', 'size_chart_path', 'bib_prefix', 'racepack_information', 'racepack_information_is_html', 'show_racepack_announcement', 'racepack_image_paths'];

    protected static function booted(): void
    {
        static::saving(function (Event $event): void {
            if ($event->isDirty(['racepack_information', 'racepack_information_is_html', 'racepack_image_paths'])) {
                $event->racepack_announcement_revision = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'event_date' => 'datetime',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'show_racepack_announcement' => 'boolean',
            'racepack_image_paths' => 'array',
            'racepack_information_is_html' => 'boolean',
        ];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(RaceCategory::class);
    }

    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(EventPaymentAccount::class);
    }

    public function racePackMailings(): HasMany
    {
        return $this->hasMany(RacePackMailing::class);
    }

    public function isRegistrationOpen(): bool
    {
        return $this->status === 'published' && now()->between($this->registration_opens_at, $this->registration_closes_at);
    }

    public function allowsOfflineRegistration(): bool
    {
        return in_array($this->status, ['published', 'closed'], true);
    }

    public function isRegistrationUpcoming(): bool
    {
        return $this->status === 'published' && now()->isBefore($this->registration_opens_at);
    }

    public function hasPublicRacePackAnnouncement(): bool
    {
        return $this->status === 'published'
            && $this->show_racepack_announcement
            && (filled($this->racepack_information) || filled($this->racepack_image_paths));
    }

    public function racePackInformationHtml(?string $fallback = null): string
    {
        $hasInformation = filled($this->racepack_information);

        return app(RacePackDescription::class)->render(
            $hasInformation ? $this->racepack_information : $fallback,
            $hasInformation && $this->racepack_information_is_html,
        );
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
