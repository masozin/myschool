<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pemanggil Gemini API untuk merapikan deskripsi rapor.
 * Kunci API milik sekolah (tingkat gratis Google AI Studio);
 * yang dikirim hanya teks deskripsi — tanpa nama siswa.
 */
class GeminiAi
{
  /** Uji kunci + model dengan permintaan sangat kecil. */
  public static function uji(string $kunci, string $model): string
  {
    $teks = self::minta($kunci, $model, 'Jawab hanya dengan kata: siap', 512);

    return trim($teks) !== '' ? trim($teks) : 'siap';
  }

  /**
   * Rapikan pasangan deskripsi capaian tertinggi/terendah.
   * Mengembalikan ['tertinggi' => ?, 'terendah' => ?];
   * bagian yang kosong tetap kosong.
   */
  public static function rapikanDeskripsi(
    string $kunci,
    string $model,
    string $mapel,
    string $tertinggi,
    string $terendah
  ): array {
    $prompt = "Anda membantu guru SD Indonesia menulis deskripsi capaian kompetensi pada rapor Kurikulum Merdeka.\n"
      . "Mata pelajaran: {$mapel}.\n"
      . "Rapikan dua teks berikut menjadi kalimat rapor yang alami, hangat, dan mudah dipahami orang tua, "
      . "tanpa mengubah makna dan tanpa menambah capaian yang tidak tertulis. "
      . "Tiap teks maksimal dua kalimat pendek. Jangan menyebut nama siswa. "
      . "Teks terendah adalah hal yang masih perlu penguatan, tulis dengan nada menyemangati. "
      . "Bila suatu teks kosong, kembalikan kosong.\n"
      . "Jawab HANYA JSON persis bentuk ini: {\"tertinggi\": \"...\", \"terendah\": \"...\"}\n\n"
      . 'Tertinggi: ' . ($tertinggi !== '' ? $tertinggi : '(kosong)') . "\n"
      . 'Terendah: ' . ($terendah !== '' ? $terendah : '(kosong)');

    $teks = self::minta($kunci, $model, $prompt, 2048, true);
    $data = json_decode(trim($teks), true);
    if (!is_array($data)) {
      throw new RuntimeException('Jawaban AI tidak terbaca. Coba lagi.');
    }

    return [
      'tertinggi' => TeksCapaian::bersihkanKalimat((string) ($data['tertinggi'] ?? '')),
      'terendah' => TeksCapaian::bersihkanKalimat((string) ($data['terendah'] ?? '')),
    ];
  }

  private static function minta(
    string $kunci,
    string $model,
    string $prompt,
    int $maksToken,
    bool $json = false
  ): string {
    $model = trim($model) !== '' ? trim($model) : 'gemini-3.8-flash';
    $isi = [
      'contents' => [['parts' => [['text' => $prompt]]]],
      'generationConfig' => ['maxOutputTokens' => $maksToken, 'temperature' => 0.4],
    ];
    if ($json) {
      $isi['generationConfig']['responseMimeType'] = 'application/json';
    }

    try {
      $resp = Http::timeout(60)
        ->withHeaders(['x-goog-api-key' => $kunci])
        ->post(
          'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent',
          $isi
        );
    } catch (\Throwable) {
      throw new RuntimeException('Tidak dapat menghubungi layanan AI. Periksa koneksi server, lalu coba lagi.');
    }

    if ($resp->status() === 429) {
      throw new RuntimeException('Kuota gratis AI sekolah ini sedang habis untuk saat ini. Coba lagi nanti, atau pakai deskripsi otomatis.');
    }
    if (in_array($resp->status(), [400, 401, 403, 404], true)) {
      $pesanGoogle = trim((string) $resp->json('error.message', ''));
      throw new RuntimeException(
        'Kunci API atau nama model AI tidak diterima Google. Periksa di Pengaturan AI.'
        . ($pesanGoogle !== '' ? ' Pesan Google: ' . $pesanGoogle : '')
      );
    }
    if (!$resp->successful()) {
      throw new RuntimeException('Layanan AI menjawab galat (' . $resp->status() . '). Coba lagi nanti.');
    }

    $teks = collect($resp->json('candidates.0.content.parts') ?? [])
      ->pluck('text')->filter()->implode('');
    if (trim($teks) === '') {
      throw new RuntimeException('AI tidak memberi jawaban. Coba lagi.');
    }

    return $teks;
  }
}
