<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;

#[Fillable(['attendance_id', 'direction', 'mime_type', 'image'])]
#[Hidden(['image'])]
class AttendanceSelfie extends Model
{
    /** Send the stored image to the browser, or 404 when there is none. */
    public static function responseFor(?int $attendanceId, string $direction): Response
    {
        $selfie = static::query()
            ->where('attendance_id', $attendanceId)
            ->where('direction', $direction)
            ->firstOrFail();

        return response($selfie->image, 200, [
            'Content-Type' => $selfie->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}