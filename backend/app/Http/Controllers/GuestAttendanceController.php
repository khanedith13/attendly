<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuestCheckInRequest;
use App\Http\Requests\GuestCheckOutRequest;
use App\Http\Resources\AttendanceReceiptResource;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;

class GuestAttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
    ) {
    }

    public function checkIn(GuestCheckInRequest $request): JsonResponse
    {
        $attendance = $this->attendanceService->checkInGuest($request->validated());

        return response()->json([
            'message' => 'Guest attendance in has been recorded.',
            'attendance' => (new AttendanceReceiptResource($attendance))->resolve(),
        ], 201);
    }

    public function checkOut(GuestCheckOutRequest $request): JsonResponse
    {
        $attendance = $this->attendanceService->checkOutGuest($request->validated());

        return response()->json([
            'message' => 'Guest attendance out has been recorded.',
            'attendance' => (new AttendanceReceiptResource($attendance))->resolve(),
        ]);
    }
}