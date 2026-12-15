<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['registration_id', 'time_in', 'time_out'])]
class Attendance extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'time_in' => 'datetime',
            'time_out' => 'datetime',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    /** Which selfies exist. The image bytes are left out so lists stay light. */
    public function selfies(): HasMany
    {
        return $this->hasMany(AttendanceSelfie::class)
            ->select(['id', 'attendance_id', 'direction']);
    }

    public function hasSelfie(string $direction): bool
    {
        return $this->selfies->contains('direction', $direction);
    }
}