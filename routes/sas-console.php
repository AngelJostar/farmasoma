<?php

use App\Services\ConstructionPayrollScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

Artisan::command('construction:generate-weekly-payroll-orders {--date=}', function () {
    $date = $this->option('date')
        ? CarbonImmutable::parse($this->option('date'), ConstructionPayrollScheduleService::TIMEZONE)
        : CarbonImmutable::now(ConstructionPayrollScheduleService::TIMEZONE);
    $created = app(ConstructionPayrollScheduleService::class)->generateWeeklyDueOccurrences($date);

    $this->info("{$created} ordenes de pago semanales generadas.");
})->purpose('Genera las OP semanales disponibles cada domingo y con vencimiento el viernes.');

Artisan::command('construction:generate-payroll-orders {--date=}', function () {
    $date = $this->option('date')
        ? CarbonImmutable::parse($this->option('date'), ConstructionPayrollScheduleService::TIMEZONE)
        : CarbonImmutable::now(ConstructionPayrollScheduleService::TIMEZONE);
    $created = app(ConstructionPayrollScheduleService::class)->generateDueOccurrences($date);

    $this->info("{$created} ordenes de pago recurrentes generadas.");
})->purpose('Genera las OP recurrentes que deben incorporarse a pagos vigentes.');
