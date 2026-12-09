<?php

use App\Support\Courriels\Apercus;
use Illuminate\Support\Facades\Route;

// API uniquement : l'interface est servie par la SPA (dépôt spa/).
Route::get('/', fn () => response()->json(['application' => config('app.name'), 'api' => url('/api/v1')]));

// Aperçus des e-mails (données fictives, rien n'est envoyé) : uniquement en environnement local.
if (app()->environment('local')) {
    Route::get('/dev/courriels', function () {
        $liens = collect(Apercus::tous())
            ->map(fn (array $a, string $cle) => '<li><a href="/dev/courriels/'.$cle.'">'.e($a['titre']).'</a> — <code>'.e((string) $a['message']->subject).'</code></li>')
            ->implode('');

        return response('<!doctype html><meta charset="utf-8"><title>Aperçus des e-mails</title><body style="font-family:system-ui;max-width:760px;margin:40px auto;line-height:1.7"><h1>Aperçus des e-mails EPOTracer</h1><ul>'.$liens.'</ul></body>');
    });
    Route::get('/dev/courriels/{cle}', function (string $cle) {
        $apercu = Apercus::tous()[$cle] ?? abort(404);

        return $apercu['message']->render();
    })->where('cle', '[a-z-]+');
}
