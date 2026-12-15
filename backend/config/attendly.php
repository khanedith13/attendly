<?php

return [

    /*
    |--------------------------------------------------------------------------
    | School email domain
    |--------------------------------------------------------------------------
    |
    | The email domain students and organizers must use to create an account.
    | It is the starting value of the "Allowed school domain" admin setting,
    | which an admin can still change later from the settings page.
    |
    */

    'school_domain' => env('SCHOOL_DOMAIN', 'usjr.edu.ph'),

    /*
    |--------------------------------------------------------------------------
    | Selfie retention
    |--------------------------------------------------------------------------
    |
    | the attendance:purge-selfies command deletes the stored images from the
    | database. The attendance records themselves are never deleted.
    |
    */

    'selfie_retention_days' => (int) env('SELFIE_RETENTION_DAYS', 90),

];