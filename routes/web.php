<?php

use Illuminate\Support\Facades\Route;
use Luinuxscl\LnxOAuth\Livewire\Clients\Index as ClientsIndex;

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::livewire('api-clients', ClientsIndex::class)->name('lnx-oauth.clients')->menu([
        'label' => 'lnx-oauth::oauth.menu.clients',
        'icon' => 'key',
        'audiences' => ['root'],
        'auto' => true,
    ]);
});
