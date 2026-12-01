<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'ticket_prefix',
        'color',
        'start_date',
        'end_date',
        'pinned_date',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'pinned_date' => 'datetime',
    ];

    public function getIsPinnedAttribute(): bool
    {
        return ! is_null($this->pinned_date);
    }

    public function pin(): void
    {
        $this->update(['pinned_date' => now()]);
    }

    public function unpin(): void
    {
        $this->update(['pinned_date' => null]);
    }

    public function ticketStatuses(): HasMany
    {
        return $this->hasMany(TicketStatus::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withTimestamps();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')
            ->withTimestamps();
    }

    public function epics(): HasMany
    {
        return $this->hasMany(Epic::class);
    }

    public function ticketCategories(): HasMany
    {
        return $this->hasMany(TicketCategory::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ProjectNote::class);
    }

    public function getRemainingDaysAttribute()
    {
        if (! $this->end_date) {
            return null;
        }

        $today = Carbon::today();
        $endDate = Carbon::parse($this->end_date);

        if ($today->gt($endDate)) {
            return 0;
        }

        return $today->diffInDays($endDate);
    }

    public function getProgressPercentageAttribute(): float
    {
        return app(\App\Services\ProjectProgressService::class)->percentage($this);
    }

    /**
     * Warna teks yang kontras untuk badge berlatar $this->color.
     */
    public function getBadgeTextColorAttribute(): string
    {
        return static::contrastTextColor($this->color);
    }

    /**
     * Hitung warna teks (gelap/terang) dari sebuah warna hex.
     */
    public static function contrastTextColor(?string $color, string $dark = '#1F2937', string $light = '#FFFFFF'): string
    {
        $hex = static::normalizeHexColor($color);

        if ($hex === null) {
            return $light;
        }

        [$r, $g, $b] = array_map(
            static fn (string $chunk): int => (int) hexdec($chunk),
            str_split(ltrim($hex, '#'), 2),
        );

        $brightness = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;

        return $brightness > 155 ? $dark : $light;
    }

    /**
     * Normalisasi warna ke format #RRGGBB, atau null bila tidak valid.
     */
    public static function normalizeHexColor(?string $color): ?string
    {
        if (! is_string($color)) {
            return null;
        }

        $color = trim($color);

        if ($color === '') {
            return null;
        }

        if (! str_starts_with($color, '#')) {
            $color = '#'.$color;
        }

        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $color, $matches)) {
            return '#'.$matches[1].$matches[1].$matches[2].$matches[2].$matches[3].$matches[3];
        }

        return preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : null;
    }

    public function externalAccess(): HasOne
    {
        return $this->hasOne(ExternalAccess::class);
    }

    public function generateExternalAccess()
    {
        $this->externalAccess()?->delete();

        return ExternalAccess::generateForProject($this->id);
    }
}
