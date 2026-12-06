<?php

use Illuminate\Support\Facades\Route;

// Application monopage : toutes les URL (sauf /api) servent l'interface.
Route::view('/{any?}', 'app')->where('any', '^(?!api|up|build|icons|sw\.js|workbox-).*$');
