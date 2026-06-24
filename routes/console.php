<?php

use App\Enums\WhatsAppInstanceStatus;
use App\Jobs\CheckWhatsAppInstanceStatus;
use App\Models\WhatsAppInstance;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Check WhatsApp instance status every 30 seconds
Schedule::call(function () {
    WhatsAppInstance::where('status', WhatsAppInstanceStatus::Connecting)
        ->orWhere('status', WhatsAppInstanceStatus::Active)
        ->get()
        ->each(function ($instance) {
            CheckWhatsAppInstanceStatus::dispatch($instance);
        });
})->everyThirtySeconds();
