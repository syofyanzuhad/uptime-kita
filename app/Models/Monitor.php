<?php

namespace App\Models;

use App\Services\MaintenanceWindowService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use Spatie\Tags\HasTags;
use Spatie\UptimeMonitor\Models\Monitor as SpatieMonitor;
use Spatie\Url\Url;

class Monitor extends SpatieMonitor
{
    use HasFactory, HasTags;

    protected $casts = [
        'uptime_check_enabled' => 'boolean',
        'certificate_check_enabled' => 'boolean',
        'uptime_last_check_date' => 'datetime',
        'uptime_status_last_change_date' => 'datetime',
        'uptime_check_failed_event_fired_on_date' => 'datetime',
        'certificate_expiration_date' => 'datetime',
        'domain_expiration_check_enabled' => 'boolean',
        'domain_expiration_date' => 'datetime',
        'expected_status_code' => 'integer',
        'max_response_time' => 'integer',
        'check_locations' => 'array',
        'notification_settings' => 'array',
        'maintenance_windows' => 'array',
        'maintenance_starts_at' => 'datetime',
        'maintenance_ends_at' => 'datetime',
        'is_in_maintenance' => 'boolean',
        'transient_failures_count' => 'integer',
        'confirmation_delay_seconds' => 'integer',
        'confirmation_retries' => 'integer',
    ];

    protected $guarded = [];

    protected $appends = ['raw_url', 'formatted_page_views'];

    public function scopeEnabled($query)
    {
        return $query
            ->where('uptime_check_enabled', true);
    }

    /**
     * Scope for public listings with lightweight column selection.
     */
    public function scopeForPublicList($query)
    {
        return $query->select([
            'monitors.id',
            'monitors.url',
            'monitors.display_name',
            'monitors.uptime_status',
            'monitors.uptime_check_enabled',
            'monitors.uptime_check_interval_in_minutes',
            'monitors.uptime_last_check_date',
            'monitors.uptime_status_last_change_date',
            'monitors.is_public',
            'monitors.page_views_count',
            'monitors.created_at',
        ])->where('monitors.is_public', true);
    }

    /**
     * Scope for user monitor listings with lightweight column selection.
     */
    public function scopeForUserList($query)
    {
        return $query->select([
            'monitors.id',
            'monitors.url',
            'monitors.display_name',
            'monitors.uptime_status',
            'monitors.uptime_check_enabled',
            'monitors.certificate_check_enabled',
            'monitors.certificate_status',
            'monitors.certificate_expiration_date',
            'monitors.domain_expiration_check_enabled',
            'monitors.domain_expiration_date',
            'monitors.uptime_check_interval_in_minutes',
            'monitors.uptime_last_check_date',
            'monitors.uptime_status_last_change_date',
            'monitors.is_public',
            'monitors.created_at',
        ]);
    }

    public function getUrlAttribute(): ?Url
    {
        if (! isset($this->attributes['url'])) {
            return null;
        }

        return Url::fromString($this->attributes['url']);
    }

    public function getFaviconAttribute(): ?string
    {
        return $this->url ? "https://s2.googleusercontent.com/s2/favicons?domain={$this->url->getHost()}&sz=32" : null;
    }

    public function getRawUrlAttribute(): string
    {
        return (string) ($this->attributes['url'] ?? '');
    }

    public function getIsSubscribedAttribute(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        // return cache()->remember("is_subscribed_{$this->id}_" . auth()->id(), 60, function () {
        // Gunakan koleksi jika relasi sudah dimuat (eager loaded)
        if ($this->relationLoaded('users')) {
            return $this->users->contains('id', auth()->id());
        }

        // Fallback query jika relasi belum dimuat
        // Check directly in pivot table to avoid issues with global scopes
        return \DB::table('user_monitor')
            ->where('monitor_id', $this->id)
            ->where('user_id', auth()->id())
            ->exists();
        // });
    }

    public function getIsPinnedAttribute(): bool
    {
        if (! auth()->check()) {
            return false;
        }

        // Use cache for pinned status
        return cache()->remember("is_pinned_{$this->id}_".auth()->id(), 300, function () {
            // Use collection if relation is already loaded (eager loaded)
            if ($this->relationLoaded('users')) {
                $userPivot = $this->users->firstWhere('id', auth()->id())?->pivot;

                return $userPivot ? (bool) $userPivot->is_pinned : false;
            }

            // Fallback query if relation is not loaded
            // Check directly in pivot table to avoid issues with global scopes
            $pivot = \DB::table('user_monitor')
                ->where('monitor_id', $this->id)
                ->where('user_id', auth()->id())
                ->first();

            return $pivot ? (bool) $pivot->is_pinned : false;
        });
    }

    public function getUptimeCheckIntervalInMinutesAttribute($value)
    {
        $min = AppSetting::get('uptime_minimum_check_interval', config('uptime-monitor.uptime_check.minimum_run_interval_in_minutes', 0));

        return max((int) $value, (int) $min);
    }

    // Getter for uptime_last_check_date to return 00 seconds in carbon object
    public function getUptimeLastCheckDateAttribute()
    {
        if (! $this->attributes['uptime_last_check_date']) {
            return null;
        }

        $date = Carbon::parse($this->attributes['uptime_last_check_date']);

        return $date->setSeconds(0);
    }

    public function getHostAttribute()
    {
        return $this->url->getHost();
    }

    /**
     * Get the formatted page views count (e.g., "1.2k", "5.4M").
     */
    public function getFormattedPageViewsAttribute(): string
    {
        $count = $this->page_views_count ?? 0;

        if ($count >= 1000000) {
            return round($count / 1000000, 1).'M';
        }

        if ($count >= 1000) {
            return round($count / 1000, 1).'k';
        }

        return (string) $count;
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_monitor')->withPivot('is_active', 'is_pinned');
    }

    public function statusPages()
    {
        return $this->belongsToMany(StatusPage::class, 'status_page_monitor');
    }

    public function histories()
    {
        return $this->hasMany(MonitorHistory::class);
    }

    public function domainExpirationReminders()
    {
        return $this->hasMany(MonitorDomainExpirationReminder::class);
    }

    public function latestHistory()
    {
        return $this->hasOne(MonitorHistory::class)->latest();
    }

    public function uptimes()
    {
        return $this->hasMany(MonitorUptime::class);
    }

    public function uptimesDaily()
    {
        return $this->hasMany(MonitorUptimeDaily::class)
            ->where('date', '>=', now()->subDays(90)->toDateString())
            ->orderBy('date', 'asc');
    }

    public function uptimeDaily()
    {
        return $this->hasOne(MonitorUptimeDaily::class)->whereDate('date', now()->toDateString());
    }

    public function statistics()
    {
        return $this->hasOne(MonitorStatistic::class);
    }

    public function statistic()
    {
        return $this->hasOne(MonitorStatistic::class);
    }

    /**
     * Get the incidents for the monitor.
     */
    public function incidents()
    {
        return $this->hasMany(MonitorIncident::class);
    }

    /**
     * Get recent incidents for the monitor (within last 30 days).
     */
    public function recentIncidents()
    {
        return $this->hasMany(MonitorIncident::class)
            ->recent(30)
            ->limit(10);
    }

    /**
     * Get latest incidents for the monitor (no time filter).
     */
    public function latestIncidents()
    {
        return $this->hasMany(MonitorIncident::class)
            ->orderBy('started_at', 'desc')
            ->limit(10);
    }

    /**
     * Get the performance records for the monitor.
     */
    public function performanceHourly()
    {
        return $this->hasMany(MonitorPerformanceHourly::class);
    }

    public function getTodayUptimePercentageAttribute()
    {
        return $this->uptimeDaily?->uptime_percentage ?? 0;
    }

    public function scopeActive($query)
    {
        return $query->whereHas('users', function ($query) {
            $query->where('user_monitor.is_active', true);
        });
    }

    public function scopeDisabled($query)
    {
        return $query->whereHas('users', function ($query) {
            $query->where('user_monitor.is_active', false);
        });
    }

    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }

    public function scopePrivate($query)
    {
        return $query->where('is_public', false);
    }

    public function scopeNotInMaintenance($query)
    {
        return $query->where(function ($q) {
            $q->where('is_in_maintenance', false)
                ->orWhereNull('is_in_maintenance');
        });
    }

    public function scopeInMaintenance($query)
    {
        return $query->where('is_in_maintenance', true);
    }

    public function scopePinned($query)
    {
        return $query->whereHas('users', function ($query) {
            $query->where('user_monitor.user_id', auth()->id())
                ->where('user_monitor.is_pinned', true);
        });
    }

    public function scopeNotPinned($query)
    {
        return $query->whereHas('users', function ($query) {
            $query->where('user_monitor.user_id', auth()->id())
                ->where('user_monitor.is_pinned', false);
        });
    }

    public function scopeSearch($query, $search)
    {
        if (! $search || mb_strlen($search) < 3) {
            return $query;
        }

        return $query->where(function ($q) use ($search) {
            $q->where('url', 'like', "%$search%")
                ->orWhere('display_name', 'like', "%$search%")
                ->orWhereRaw('REPLACE(REPLACE(url, "https://", ""), "http://", "") LIKE ?', ["%$search%"]);
        });
    }

    /**
     * Get the owner of this monitor (the first user who was attached to it)
     */
    public function getOwnerAttribute()
    {
        return $this->users()->orderBy('user_monitor.created_at', 'asc')->first();
    }

    /**
     * Check if the given user is the owner of this monitor
     */
    public function isOwnedBy(User $user): bool
    {
        $owner = $this->owner;

        return $owner && $owner->id === $user->id;
    }

    /**
     * Check if the monitor is currently in a maintenance window.
     */
    public function isInMaintenance(): bool
    {
        return app(MaintenanceWindowService::class)->isInMaintenance($this);
    }

    /**
     * Get the next scheduled maintenance window.
     */
    public function getNextMaintenanceWindow(): ?array
    {
        return app(MaintenanceWindowService::class)->getNextMaintenanceWindow($this);
    }

    /**
     * Check if a domain expiration reminder has already been sent for the given key.
     */
    public function hasDomainExpirationReminderSent(string $key): bool
    {
        return $this->domainExpirationReminders()->where('reminder_key', $key)->exists();
    }

    /**
     * Record that a domain expiration reminder was sent for the given key.
     */
    public function markDomainExpirationReminderSent(string $key): void
    {
        $this->domainExpirationReminders()->create([
            'reminder_key' => $key,
            'sent_at' => now(),
        ]);
    }

    /**
     * Remove all previously sent domain expiration reminders (e.g. after a renewal).
     */
    public function clearDomainExpirationReminders(): void
    {
        $this->domainExpirationReminders()->delete();
    }

    /**
     * Create or update history record for the current minute
     * Ensures only one history record per monitor per minute
     */
    public function createOrUpdateHistory(array $data): MonitorHistory
    {
        $now = now();
        $minuteStart = $now->copy()->setSeconds(0)->setMicroseconds(0);

        // Use updateOrCreate to ensure only one record per minute
        return $this->histories()->updateOrCreate(
            [
                'monitor_id' => $this->id,
                'created_at' => $minuteStart,
            ],
            [
                'uptime_status' => $data['uptime_status'],
                'message' => $data['message'] ?? $this->uptime_check_failure_reason,
                'response_time' => $data['response_time'] ?? null,
                'status_code' => $data['status_code'] ?? null,
                'checked_at' => $data['checked_at'] ?? $now,
                'updated_at' => $now,
            ]
        );
    }

    // boot
    protected static function boot()
    {
        parent::boot();

        // global scope based on logged in user
        static::addGlobalScope('user', function ($query) {
            if (auth()->check() && ! auth()->user()?->is_admin) {
                $query->whereHas('users', function ($query) {
                    $query->where('user_monitor.user_id', auth()->id());
                });
            }
        });
        static::addGlobalScope('enabled', function ($query) {
            $query->where('uptime_check_enabled', true);
        });

        static::created(function ($monitor) {
            // attach the current user as the owner of the private monitor
            // Only attach if there's an authenticated user
            if (auth()->id()) {
                $monitor->users()->attach(auth()->id(), [
                    'is_active' => true,
                    'is_pinned' => false,
                ]);
            }

            // remove cache
            cache()->forget('private_monitors_page_'.auth()->id().'_1');
            cache()->forget('public_monitors_authenticated_'.auth()->id().'_1');
        });

        static::deleting(function ($monitor) {
            $monitor->users()->detach();
        });
    }

    /**
     * Skip duplicate-URL lookup when updating an existing monitor whose URL has not changed.
     */
    protected static function alreadyExists(SpatieMonitor $monitor): bool
    {
        if ($monitor->exists && ! $monitor->isDirty('url')) {
            return false;
        }

        return parent::alreadyExists($monitor);
    }
}
