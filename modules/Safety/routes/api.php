<?php

use Illuminate\Support\Facades\Route;
use Modules\Safety\Http\AlarmsController;
use Modules\Safety\Http\EventsController;
use Modules\Safety\Http\NetworksController;
use Modules\Safety\Http\SettingsController;
use Modules\Safety\Http\StatusesController;
use Modules\Safety\Http\WhatsAppWebhookController;
use Modules\Safety\Outings\IdentityPassController;
use Modules\Safety\Outings\OutingsController;

$ulid = '[0-9A-Za-z]{26}'; // Laravel stores ULIDs lowercase

Route::middleware('auth:sanctum')->group(function () use ($ulid) {
    Route::get('safety/networks', [NetworksController::class, 'index']);
    Route::get('me/identity-pass', [IdentityPassController::class, 'show'])->middleware('throttle:20,1');
    Route::post('outings/{id}/sync', [OutingsController::class, 'sync'])->where('id', $ulid)->middleware('throttle:30,1');
    Route::get('safety/settings', [SettingsController::class, 'show']);
    Route::match(['post', 'patch'], 'safety/settings', [SettingsController::class, 'update']); // POST too: the app sends only GET and POST
    Route::post('safety/{id}/statuses', [StatusesController::class, 'store'])->where('id', $ulid)->middleware('throttle:30,1');
    Route::get('safety/{id}/statuses', [StatusesController::class, 'index'])->where('id', $ulid);
    Route::post('safety/{id}/events', [EventsController::class, 'store'])->where('id', $ulid)->middleware('throttle:60,1');
    Route::get('safety/{id}/events', [EventsController::class, 'index'])->where('id', $ulid);
    Route::get('safety/{id}/alarms', [AlarmsController::class, 'index'])->where('id', $ulid);
});

// Meta's webhook: no session, signed with the app secret instead.
Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:120,1');
