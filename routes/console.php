<?php

use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    /** @var ClosureCommand $this */
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup otomatis ke Google Drive: diperiksa tiap menit,
// perintahnya sendiri yang memutuskan jatuh tempo atau tidak
// menurut jadwal di halaman Backup Data. Di hosting perlu
// satu cron cPanel: php artisan schedule:run (tiap menit).
Schedule::command('backup:otomatis')
  ->everyMinute()
  ->withoutOverlapping();
