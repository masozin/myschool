<?php

namespace App\Console\Commands;

use App\Models\BackupOtomatis;
use App\Support\BackupOtomatisRunner;
use Illuminate\Console\Command;

/**
 * Backup otomatis ke Google Drive sesuai jadwal di halaman
 * Backup Data. Dijalankan penjadwal tiap menit (routes/
 * console.php); perintah ini sendiri yang memutuskan apakah
 * jadwal sudah jatuh tempo. Di hosting, pasang satu cron
 * cPanel: php artisan schedule:run tiap menit.
 *
 *   php artisan backup:otomatis          (hormati jadwal)
 *   php artisan backup:otomatis --paksa  (jalan sekarang)
 */
class BackupOtomatisCommand extends Command
{
  protected $signature = 'backup:otomatis {--paksa : Jalankan sekarang tanpa menunggu jadwal}';

  protected $description = 'Backup otomatis database ke Google Drive sesuai jadwal pengaturan';

  public function handle(): int
  {
    $pengaturan = BackupOtomatis::ambil();
    if (!$this->option('paksa') && !BackupOtomatisRunner::jatuhTempo($pengaturan)) {
      return self::SUCCESS;
    }
    [$sukses, $pesan] = BackupOtomatisRunner::jalankan($pengaturan, !$this->option('paksa'));
    $sukses ? $this->info($pesan) : $this->error($pesan);
    return $sukses ? self::SUCCESS : self::FAILURE;
  }
}
