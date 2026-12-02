<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * A circular shown in the portals: a usage policy, a notice or a general
 * announcement. Managed from the admin panel (admin/announcements).
 */
class Announcement extends Model
{
    public const CATEGORIES = ['policy', 'notice', 'announcement'];
    public const TONES = ['info', 'success', 'warning', 'danger'];
    public const AUDIENCES = ['students', 'teachers', 'all'];

    /** Default Font Awesome icon per tone when the admin leaves the icon empty. */
    public const TONE_ICONS = [
        'info' => 'fa-circle-info',
        'success' => 'fa-circle-check',
        'warning' => 'fa-triangle-exclamation',
        'danger' => 'fa-circle-exclamation',
    ];

    protected const CACHE_KEY = 'portal_announcements_v1';

    protected $fillable = [
        'title_ar', 'title_en', 'body_ar', 'body_en',
        'category', 'tone', 'icon', 'audience',
        'show_on_register', 'is_pinned', 'starts_at', 'ends_at',
        'sort', 'status',
    ];

    protected $casts = [
        'show_on_register' => 'boolean',
        'is_pinned' => 'boolean',
        'status' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::flushCache());
        static::deleted(fn () => static::flushCache());
    }

    /* ── Scopes ─────────────────────────────────────────────────────────── */

    /** Enabled and inside its optional publishing window. */
    public function scopeLive(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now));
    }

    public function scopeFor(Builder $query, string $audience): Builder
    {
        return $query->whereIn('audience', [$audience, 'all']);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_pinned')->orderBy('sort')->orderByDesc('id');
    }

    /* ── Cached readers (safe before the migration has run) ─────────────── */

    /** Everything a portal user should see, cached briefly. */
    public static function forPortal(string $audience): Collection
    {
        return static::remember("{$audience}", fn () => static::live()->for($audience)->ordered()->get());
    }

    /** Usage policies shown on the student registration page. */
    public static function forRegister(): Collection
    {
        return static::remember('register', fn () => static::live()
            ->where('show_on_register', true)->for('students')->ordered()->get());
    }

    protected static function remember(string $key, \Closure $query): Collection
    {
        return rescue(
            fn () => Cache::remember(static::CACHE_KEY.":{$key}", now()->addMinutes(10), $query),
            collect(),
            false
        );
    }

    public static function flushCache(): void
    {
        foreach (['students', 'teachers', 'all', 'register'] as $key) {
            Cache::forget(static::CACHE_KEY.":{$key}");
        }
    }

    /* ── Presentation helpers ───────────────────────────────────────────── */

    public function getTitleAttribute(): string
    {
        return app()->getLocale() === 'en' && $this->title_en ? $this->title_en : $this->title_ar;
    }

    public function getBodyAttribute(): ?string
    {
        return app()->getLocale() === 'en' && $this->body_en ? $this->body_en : $this->body_ar;
    }

    public function getIconClassAttribute(): string
    {
        $icon = trim((string) $this->icon);

        // Accept "fa-wifi", "fa-solid fa-wifi" or "wifi".
        if ($icon === '') {
            return 'fa-solid '.(self::TONE_ICONS[$this->tone] ?? 'fa-bullhorn');
        }
        if (str_contains($icon, ' ')) {
            return $icon;
        }

        return 'fa-solid '.(str_starts_with($icon, 'fa-') ? $icon : 'fa-'.$icon);
    }

    /** Hue utility class from portal.css matching the tone. */
    public function getHueClassAttribute(): string
    {
        return match ($this->tone) {
            'success' => 'hue-emerald',
            'warning' => 'hue-amber',
            'danger' => 'hue-red',
            default => 'hue-blue',
        };
    }

    /** Key that changes whenever the item is edited — the portal marks it "new" again. */
    public function getSeenKeyAttribute(): string
    {
        return $this->id.'.'.optional($this->updated_at)->timestamp;
    }
}
