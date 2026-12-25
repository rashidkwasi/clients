<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;
use App\Services\MonthlyBillingService;

Schedule::call(function () {
    $result = app(MonthlyBillingService::class)->billClientsMonthly();

    // Optional: log the run so you have a trail
    \Illuminate\Support\Facades\Log::info('Monthly billing run', $result);
})->name('monthly-billing')
    ->monthlyOn(1, '00:05');
