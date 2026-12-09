<?php

use App\Actions\Laboratoire\GestionReservations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Les réservations échues des projets encore en exploration du stock rendent leur matériel au stock.
Artisan::command('reservations:expirer', function (GestionReservations $reservations): void {
    $this->info($reservations->expirer().' réservation(s) expirée(s).');
})->purpose('Expire les réservations de stock dépassées');

Schedule::command('reservations:expirer')->hourly()->withoutOverlapping();
