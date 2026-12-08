<?php

use Illuminate\Support\Facades\Route;

// API uniquement : l'interface est servie par la SPA (dépôt spa/).
Route::get('/', fn () => response()->json(['application' => config('app.name'), 'api' => url('/api/v1')]));
