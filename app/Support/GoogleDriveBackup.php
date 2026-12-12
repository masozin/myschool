<?php

namespace App\Support;

use App\Models\BackupOtomatis;
use Illuminate\Support\Facades\Http;

/**
 * Klien Google Drive minimal untuk backup otomatis, tanpa
 * paket tambahan (paket pembaruan hosting tidak bisa memasang
 * Composer): OAuth2 dengan refresh token milik Admin, ruang
 * lingkup drive.file — aplikasi hanya bisa melihat/mengubah
 * berkas yang dibuatnya sendiri, bukan seluruh Drive.
 */
class GoogleDriveBackup
{
  private const RUANG_LINGKUP = 'https://www.googleapis.com/auth/drive.file openid email';
  private const NAMA_FOLDER = 'MySchool Backup';

  public function __construct(private BackupOtomatis $pengaturan)
  {
  }

  /** URL persetujuan Google untuk tombol Hubungkan. */
  public function urlHubungkan(string $redirectUri, string $state): string
  {
    return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
      'client_id' => $this->pengaturan->google_client_id,
      'redirect_uri' => $redirectUri,
      'response_type' => 'code',
      'scope' => self::RUANG_LINGKUP,
      'access_type' => 'offline',
      'prompt' => 'consent',
      'state' => $state,
    ]);
  }

  /**
   * Tukar kode persetujuan menjadi refresh token + email akun.
   * Mengembalikan [refreshToken, email] atau melempar
   * RuntimeException berpesan Bahasa Indonesia.
   */
  public function tukarKode(string $kode, string $redirectUri): array
  {
    $respons = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
      'code' => $kode,
      'client_id' => $this->pengaturan->google_client_id,
      'client_secret' => $this->pengaturan->google_client_secret,
      'redirect_uri' => $redirectUri,
      'grant_type' => 'authorization_code',
    ]);
    if (!$respons->successful() || !$respons->json('refresh_token')) {
      throw new \RuntimeException('Google menolak kode persetujuan: ' . $this->pesanGalat($respons));
    }

    $email = null;
    $info = Http::withToken($respons->json('access_token'))->timeout(30)
      ->get('https://openidconnect.googleapis.com/v1/userinfo');
    if ($info->successful()) {
      $email = $info->json('email');
    }

    return [$respons->json('refresh_token'), $email];
  }

  /** Access token segar dari refresh token tersimpan. */
  private function accessToken(): string
  {
    $respons = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
      'client_id' => $this->pengaturan->google_client_id,
      'client_secret' => $this->pengaturan->google_client_secret,
      'refresh_token' => $this->pengaturan->google_refresh_token,
      'grant_type' => 'refresh_token',
    ]);
    if (!$respons->successful() || !$respons->json('access_token')) {
      throw new \RuntimeException('Gagal memperbarui akses Google Drive (mungkin izin dicabut): ' . $this->pesanGalat($respons));
    }
    return $respons->json('access_token');
  }

  /** Id folder backup; dibuat bila belum ada, lalu disimpan. */
  private function folderId(string $token): string
  {
    if (!empty($this->pengaturan->google_folder_id)) {
      return $this->pengaturan->google_folder_id;
    }
    $cari = Http::withToken($token)->timeout(30)->get('https://www.googleapis.com/drive/v3/files', [
      'q' => "name = '" . self::NAMA_FOLDER . "' and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
      'fields' => 'files(id,name)',
    ]);
    $id = $cari->successful() ? ($cari->json('files.0.id')) : null;
    if (!$id) {
      $buat = Http::withToken($token)->timeout(30)->post('https://www.googleapis.com/drive/v3/files', [
        'name' => self::NAMA_FOLDER,
        'mimeType' => 'application/vnd.google-apps.folder',
      ]);
      if (!$buat->successful() || !$buat->json('id')) {
        throw new \RuntimeException('Gagal membuat folder ' . self::NAMA_FOLDER . ' di Drive: ' . $this->pesanGalat($buat));
      }
      $id = $buat->json('id');
    }
    $this->pengaturan->update(['google_folder_id' => $id]);
    return $id;
  }

  /**
   * Unggah berkas ke folder backup (sesi resumable, potongan
   * 8 MB). Mengembalikan id berkas di Drive.
   */
  public function unggah(string $path, string $nama): string
  {
    $token = $this->accessToken();
    $folder = $this->folderId($token);
    $ukuran = filesize($path);

    $sesi = Http::withToken($token)->timeout(60)
      ->withHeaders([
        'X-Upload-Content-Type' => 'application/octet-stream',
        'X-Upload-Content-Length' => (string) $ukuran,
      ])
      ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', [
        'name' => $nama,
        'parents' => [$folder],
      ]);
    $uriSesi = $sesi->header('Location');
    if (!$sesi->successful() || !$uriSesi) {
      throw new \RuntimeException('Gagal memulai unggahan ke Drive: ' . $this->pesanGalat($sesi));
    }

    $aliran = fopen($path, 'rb');
    $terkirim = 0;
    $potongan = 8 * 1024 * 1024;
    try {
      while ($terkirim < $ukuran) {
        $isi = fread($aliran, $potongan);
        $akhir = $terkirim + strlen($isi) - 1;
        $respons = Http::timeout(300)
          ->withHeaders([
            'Content-Length' => (string) strlen($isi),
            'Content-Range' => "bytes {$terkirim}-{$akhir}/{$ukuran}",
          ])
          ->withBody($isi, 'application/octet-stream')
          ->put($uriSesi);
        if ($respons->status() === 308) {
          $terkirim = $akhir + 1;
          continue;
        }
        if ($respons->successful() && $respons->json('id')) {
          return $respons->json('id');
        }
        throw new \RuntimeException('Unggahan ke Drive gagal di tengah: ' . $this->pesanGalat($respons));
      }
    } finally {
      fclose($aliran);
    }
    throw new \RuntimeException('Unggahan ke Drive tidak selesai.');
  }

  /**
   * Terapkan retensi: simpan $simpan berkas backup terbaru di
   * folder, hapus sisanya. Mengembalikan jumlah yang dihapus.
   */
  public function terapkanRetensi(int $simpan): int
  {
    $token = $this->accessToken();
    $folder = $this->folderId($token);
    $daftar = Http::withToken($token)->timeout(60)->get('https://www.googleapis.com/drive/v3/files', [
      'q' => "'{$folder}' in parents and trashed = false and name contains 'myschool-'",
      'fields' => 'files(id,name,createdTime)',
      'orderBy' => 'createdTime desc',
      'pageSize' => 100,
    ]);
    if (!$daftar->successful()) {
      throw new \RuntimeException('Gagal membaca daftar backup di Drive: ' . $this->pesanGalat($daftar));
    }
    $berkas = $daftar->json('files') ?? [];
    $dihapus = 0;
    foreach (array_slice($berkas, max(1, $simpan)) as $b) {
      $hapus = Http::withToken($token)->timeout(60)
        ->delete('https://www.googleapis.com/drive/v3/files/' . $b['id']);
      if ($hapus->successful() || $hapus->status() === 404) {
        $dihapus++;
      }
    }
    return $dihapus;
  }

  /**
   * Daftar berkas backup di folder Drive: peta nama => id.
   * Dipakai halaman Backup Data untuk menandai riwayat yang
   * berkasnya masih ada (yang dihapus manual di Drive tidak
   * lagi muncul di sini).
   */
  public function daftarBackup(): array
  {
    $token = $this->accessToken();
    $folder = $this->folderId($token);
    $daftar = Http::withToken($token)->timeout(60)->get('https://www.googleapis.com/drive/v3/files', [
      'q' => "'{$folder}' in parents and trashed = false and name contains 'myschool-'",
      'fields' => 'files(id,name)',
      'orderBy' => 'createdTime desc',
      'pageSize' => 100,
    ]);
    if (!$daftar->successful()) {
      throw new \RuntimeException('Gagal membaca daftar backup di Drive: ' . $this->pesanGalat($daftar));
    }
    $peta = [];
    foreach ($daftar->json('files') ?? [] as $b) {
      $peta[$b['name']] = $b['id'];
    }
    return $peta;
  }

  /** Id berkas backup bernama persis $nama, atau null. */
  private function idBerkas(string $token, string $nama): ?string
  {
    $folder = $this->folderId($token);
    $aman = str_replace("'", "\\'", $nama);
    $cari = Http::withToken($token)->timeout(60)->get('https://www.googleapis.com/drive/v3/files', [
      'q' => "'{$folder}' in parents and trashed = false and name = '{$aman}'",
      'fields' => 'files(id,name)',
      'pageSize' => 1,
    ]);
    if (!$cari->successful()) {
      throw new \RuntimeException('Gagal mencari berkas di Drive: ' . $this->pesanGalat($cari));
    }
    return $cari->json('files.0.id');
  }

  /**
   * Unduh berkas backup $nama dari Drive ke $pathTujuan.
   * False bila berkasnya sudah tidak ada di Drive.
   */
  public function unduhKeBerkas(string $nama, string $pathTujuan): bool
  {
    $token = $this->accessToken();
    $id = $this->idBerkas($token, $nama);
    if (!$id) {
      return false;
    }
    $respons = Http::withToken($token)->timeout(300)
      ->sink($pathTujuan)
      ->get('https://www.googleapis.com/drive/v3/files/' . $id, ['alt' => 'media']);
    if (!$respons->successful()) {
      @unlink($pathTujuan);
      throw new \RuntimeException('Gagal mengunduh berkas dari Drive: ' . $this->pesanGalat($respons));
    }
    return true;
  }

  /**
   * Hapus berkas backup $nama dari Drive. False bila berkasnya
   * memang sudah tidak ada.
   */
  public function hapusBerkas(string $nama): bool
  {
    $token = $this->accessToken();
    $id = $this->idBerkas($token, $nama);
    if (!$id) {
      return false;
    }
    $hapus = Http::withToken($token)->timeout(60)
      ->delete('https://www.googleapis.com/drive/v3/files/' . $id);
    if (!$hapus->successful() && $hapus->status() !== 404) {
      throw new \RuntimeException('Gagal menghapus berkas di Drive: ' . $this->pesanGalat($hapus));
    }
    return true;
  }

  private function pesanGalat($respons): string
  {
    $pesan = $respons->json('error.message') ?? $respons->json('error_description') ?? $respons->json('error');
    if (is_array($pesan)) {
      $pesan = $pesan['message'] ?? json_encode($pesan);
    }
    return trim(($pesan ?: 'HTTP ' . $respons->status()) . '');
  }
}
