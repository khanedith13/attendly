<?php

use Illuminate\Support\Facades\Route;

// The backend is a JSON API; the React app in /frontend is the only UI.
Route::get('/', function () {
    return response()->json(['message' => 'Attendly API']);
});