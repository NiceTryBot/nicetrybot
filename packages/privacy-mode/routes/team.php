<?php

use Illuminate\Support\Facades\Route;
use NiceTry\PrivacyMode\Http\Controllers\HostnamesController;

/*
| Signed-in, under the team: {current_team}/…
*/

// No file extension: the team's real hostnames are private to its members, and a path ending in .js
// looks like a static file the Offload Assets rewrite moves to the CDN, which pulls without the
// session, gets the login page, and leaves privacy mode with no hostnames to hide.
Route::get('privacy-hostnames', HostnamesController::class)->name('privacy.hostnames');
