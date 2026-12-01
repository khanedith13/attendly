<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Registration extends Model
{
    const CREATED_AT = 'registered_at';
    const UPDATED_AT = 'updated_at';

    protected $fillable = [
        'user_id',
        'event_id',
        'qr_token',
        'status',
        'registered_at',
    ];

    protected static function booted(): void
    {
        static::creating(function (Registration $registration) {
            if (blank($registration->qr_token)) {
                $registration->qr_token = (string) Str::uuid();
            }
        });
    }
    
    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function attendance(): HasOne
    {
        return $this->hasOne(Attendance::class);
    }

    public function scopeRegistered(Builder $query): Builder
    {
        return $query->where('status', 'registered');
    }
}