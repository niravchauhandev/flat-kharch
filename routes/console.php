<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('meal:lock lunch')->dailyAt('10:00')->timezone('Asia/Kolkata');
Schedule::command('meal:lock dinner')->dailyAt('18:00')->timezone('Asia/Kolkata');
Schedule::command('tiffin:remind')->dailyAt('20:00')->timezone('Asia/Kolkata');
Schedule::command('tiffin:remind --urgent')->dailyAt('20:30')->timezone('Asia/Kolkata');
Schedule::command('tiffin:lock')->dailyAt('21:00')->timezone('Asia/Kolkata');
Schedule::command('chores:remind')->dailyAt('20:00')->timezone('Asia/Kolkata');
Schedule::command('chores:remind --urgent')->dailyAt('22:00')->timezone('Asia/Kolkata');
Schedule::command('chores:enforce-fines')->dailyAt('23:00')->timezone('Asia/Kolkata');
Schedule::command('chores:rotate-wheel')->dailyAt('00:00')->timezone('Asia/Kolkata');
Schedule::command('bills:generate-monthly')->monthlyOn(1, '00:01')->timezone('Asia/Kolkata');
Schedule::command('bills:remind')->dailyAt('09:30')->timezone('Asia/Kolkata');
