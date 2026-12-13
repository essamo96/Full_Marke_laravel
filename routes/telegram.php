<?php

use App\Http\Controllers\Student\SecureResourceController;
use App\Http\Controllers\Student\VideoStreamController;
use App\Http\Controllers\Telegram\MiniAppController;
use App\Http\Controllers\Telegram\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('api/telegram/webhook', WebhookController::class)
    ->middleware(['telegram.webhook', 'throttle:60,1'])
    ->name('telegram.webhook');

Route::middleware(['site.locale', 'telegram.browser', 'student.verified', 'student.device-lock', 'telegram.device'])
    ->prefix('telegram')
    ->name('telegram.')
    ->group(function () {
        Route::get('web/{code}', [MiniAppController::class, 'browserByCode'])
            ->where('code', '[a-f0-9]{32}')
            ->name('web');
        Route::get('browser/{resource}', [MiniAppController::class, 'browser'])->name('browser');
        Route::get('browser-probe', [MiniAppController::class, 'browserProbe'])->name('browser.probe');
        Route::get('web-file/{resource}', [MiniAppController::class, 'file'])->name('web-file');
        Route::post('web-device', [MiniAppController::class, 'bindDevice'])->name('browser.bind');
        Route::post('web-session', [MiniAppController::class, 'pingSession'])->name('browser.session');
    });

Route::middleware(['site.locale', 'telegram.mini-app', 'telegram.device'])->prefix('telegram')->name('telegram.')->group(function () {
    Route::get('watch/{code}', [MiniAppController::class, 'watch'])
        ->where('code', '[a-f0-9]{32}')
        ->name('watch');
    Route::get('file-view/{code}', [MiniAppController::class, 'fileView'])
        ->where('code', '[a-f0-9]{32}')
        ->name('file-view');
    Route::get('player/{resource}', [MiniAppController::class, 'player'])->name('player');
    Route::get('attachment/{resource}', [MiniAppController::class, 'attachment'])->name('attachment');
    Route::get('file/{resource}', [MiniAppController::class, 'file'])->name('file');
    Route::post('device/bind', [MiniAppController::class, 'bindDevice'])->name('device.bind');
    Route::post('session/ping', [MiniAppController::class, 'pingSession'])->name('session.ping');
    Route::get('probe', [MiniAppController::class, 'probe'])->name('probe');

    Route::get('resources/{resource}/resolve', [SecureResourceController::class, 'resolve'])->name('resources.resolve');
    Route::post('videos/{resource}/start', [VideoStreamController::class, 'startSession'])->name('video.start');
    Route::post('videos/{resource}/heartbeat', [VideoStreamController::class, 'heartbeat'])->name('video.heartbeat');
    Route::get('videos/{resource}/stream', [VideoStreamController::class, 'stream'])->name('video.stream');
    Route::get('videos/{resource}/hls/master.m3u8', [VideoStreamController::class, 'hlsMaster'])->name('video.hls.master');
    Route::get('videos/{resource}/hls/key', [VideoStreamController::class, 'hlsKey'])->name('video.hls.key');
    Route::get('videos/{resource}/hls/{rendition}/index.m3u8', [VideoStreamController::class, 'hlsVariant'])
        ->whereIn('rendition', ['saver', 'low', 'high'])
        ->name('video.hls.variant');
    Route::get('videos/{resource}/hls/{rendition}/{segment}', [VideoStreamController::class, 'hlsSegment'])
        ->where(['rendition' => 'saver|low|high', 'segment' => 'seg_[0-9]{4}\\.ts'])
        ->name('video.hls.segment');
});
