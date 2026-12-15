<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceSelfie;
use Illuminate\Http\Response;

class AttendanceSelfieController extends Controller
{
    /** Serve one attendance selfie to the holder of a valid signed receipt link. */
    public function show(Attendance $attendance, string $direction): Response
    {
        return AttendanceSelfie::responseFor($attendance->id, $direction);
    }
}