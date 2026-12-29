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
    $prompt = self::aturan($mapel)
      . "Rapikan dua teks berikut menjadi kalimat rapor yang alami, hangat, dan mudah dipahami orang tua, "
      . "tanpa mengubah makna dan tanpa menambah capaian yang tidak tertulis. "
      . "Teks tertinggi maksimal 35 kata, teks terendah maksimal 30 kata, "
      . "tiap teks maksimal dua kalimat pendek. Jangan menyebut nama siswa. "
      // Aturan kata per tingkat (keputusan pemilik 2026-12-12):
      // beberapa pilihan kata per tingkat, tetapi perbedaan
      // antar tingkat harus selalu terasa dan tidak tertukar.
      . "Teks tertinggi memuat tingkat capaian siswa; pertahankan tingkatnya persis dan "
      . "awali kalimat dengan salah satu pilihan kata sesuai tingkatnya:\n"
      . "- istimewa: 'Sangat terampil', 'Menonjol dalam', atau 'Luar biasa cakap'\n"
      . "- sangat baik: 'Sudah sangat baik dalam', 'Terampil', atau 'Percaya diri dalam'\n"
      . "- baik: 'Sudah baik dalam', 'Mampu', atau 'Dapat'\n"
      . "- cukup: 'Mulai mampu', 'Cukup mampu', atau 'Berangsur mampu'\n"
      . "- perlu peningkatan: 'Mulai menunjukkan perkembangan dalam' atau 'Sedang berlatih untuk'\n"
      . "Jangan memakai kata tingkat yang lebih tinggi atau lebih rendah dari tingkat aslinya. "
      . "Teks terendah adalah hal yang masih perlu penguatan; awali dengan 'Perlu terus didampingi dalam' "
      . "atau 'Masih perlu penguatan dalam', dengan nada menyemangati. "
      . "Bila suatu teks kosong, kembalikan kosong.\n"
      . "Jawab HANYA JSON persis bentuk ini: {\"tertinggi\": \"...\", \"terendah\": \"...\"}\n\n"
      . 'Tertinggi: ' . ($tertinggi !== '' ? $tertinggi : '(kosong)') . "\n"
      . 'Terendah: ' . ($terendah !== '' ? $terendah : '(kosong)');

    try {
      $teks = self::minta($kunci, $model, $prompt, 2048, true);
    } catch (RuntimeException $e) {
      // Uji koneksi (tanpa mode JSON) diterima tetapi rapikan
      // pernah ditolak Google (2026-12-12): beda permintaannya
      // yang paling mencolok adalah responseMimeType JSON, jadi
      // bila ditolak 400 coba sekali lagi tanpa mode JSON —
      // promptnya sudah meminta JSON, jawabannya dibaca apa
      // adanya di bawah.
      if ($e->getCode() !== 400) {
        throw $e;
      }
      $teks = self::minta($kunci, $model, $prompt, 2048);
    }
    // Jawaban tanpa mode JSON bisa terbungkus pagar kode atau
    // didahului kalimat pengantar; ambil objek JSON-nya saja.
    $bersih = trim($teks);
    if (preg_match('/\{.*\}/s', $bersih, $cocok)) {
      $bersih = $cocok[0];
    }
    $data = json_decode($bersih, true);
    if (!is_array($data)) {
      throw new RuntimeException('Jawaban AI tidak terbaca. Coba lagi.');
    }

    return [
      'tertinggi' => TeksCapaian::bersihkanKalimat((string) ($data['tertinggi'] ?? '')),
      'terendah' => TeksCapaian::bersihkanKalimat((string) ($data['terendah'] ?? '')),
    ];
  }

  private static function aturan(string $mapel): string
  {
    return "Anda membantu guru SD Indonesia menulis deskripsi capaian kompetensi pada rapor Kurikulum Merdeka.\n"
      . "Mata pelajaran: {$mapel}.\n";
  }

  /**
   * Rapikan deskripsi banyak siswa sekaligus (keputusan
   * pemilik 2026-12-12), dikirim per kelompok 8 siswa agar
   * jawaban tidak terpotong. $items: id => [tertinggi,
   * terendah]. Mengembalikan id => [tertinggi, terendah]
   * hanya untuk yang berhasil dijawab AI.
   */
  public static function rapikanBanyak(
    string $kunci,
    string $model,
    string $mapel,
    array $items
  ): array {
    $hasil = [];
    foreach (array_chunk($items, 8, true) as $kelompok) {
      $daftar = '';
      foreach ($kelompok as $id => $pasangan) {
        $daftar .= "ID {$id}\n"
          . 'Tertinggi: ' . ($pasangan[0] !== '' ? $pasangan[0] : '(kosong)') . "\n"
          . 'Terendah: ' . ($pasangan[1] !== '' ? $pasangan[1] : '(kosong)') . "\n\n";
      }
      $prompt = self::aturan($mapel)
        . "Rapikan teks deskripsi tiap siswa berikut menjadi kalimat rapor yang alami, hangat, "
        . "dan mudah dipahami orang tua, tanpa mengubah makna dan tanpa menambah capaian yang "
        . "tidak tertulis. Teks tertinggi maksimal 35 kata, teks terendah maksimal 30 kata, "
        . "tiap teks maksimal dua kalimat pendek. Jangan menyebut nama siswa. "
        . "Teks tertinggi memuat tingkat capaian; pertahankan tingkatnya persis dan awali dengan "
        . "salah satu pilihan kata sesuai tingkatnya:\n"
        . "- istimewa: 'Sangat terampil', 'Menonjol dalam', atau 'Luar biasa cakap'\n"
        . "- sangat baik: 'Sudah sangat baik dalam', 'Terampil', atau 'Percaya diri dalam'\n"
        . "- baik: 'Sudah baik dalam', 'Mampu', atau 'Dapat'\n"
        . "- cukup: 'Mulai mampu', 'Cukup mampu', atau 'Berangsur mampu'\n"
        . "- perlu peningkatan: 'Mulai menunjukkan perkembangan dalam' atau 'Sedang berlatih untuk'\n"
        . "Jangan memakai kata tingkat lain. Teks terendah awali 'Perlu terus didampingi dalam' "
        . "atau 'Masih perlu penguatan dalam', nada menyemangati. Bila teks kosong, kembalikan kosong.\n"
        . "Jawab HANYA JSON array persis bentuk ini: "
        . "[{\"id\": 1, \"tertinggi\": \"...\", \"terendah\": \"...\"}]\n\n"
        . $daftar;
      try {
        $teks = self::minta($kunci, $model, $prompt, 4096, true);
      } catch (RuntimeException) {
        $teks = self::minta($kunci, $model, $prompt, 4096, false);
      }
      $data = json_decode(trim($teks), true);
      if (!is_array($data)) {
        continue;
      }
      foreach ($data as $baris) {
        if (!is_array($baris) || !isset($baris['id'], $items[(int) $baris['id']])) {
          continue;
        }
        $hasil[(int) $baris['id']] = [
          TeksCapaian::bersihkanKalimat((string) ($baris['tertinggi'] ?? '')),
          TeksCapaian::bersihkanKalimat((string) ($baris['terendah'] ?? '')),
        ];
      }
    }

    return $hasil;
  }

  /** Rapikan satu narasi deskripsi kokurikuler. */
  public static function rapikanNarasiKoku(string $kunci, string $model, string $teks): string
  {
    $prompt = "Anda membantu guru SD Indonesia menulis deskripsi kokurikuler pada rapor Kurikulum Merdeka.\n"
      . "Susun ulang teks berikut menjadi narasi rapor yang hidup, alami, hangat, dan mudah "
      . "dipahami orang tua: ubah susunan dan pilihan katanya, gabungkan kalimat yang berulang "
      . "pola 'Pada dimensi...' menjadi alur yang mengalir, jangan sekadar menyalin teks aslinya. "
      . "Isi tidak berubah: tingkat perkembangan tiap dimensi tetap persis, "
      . "tanpa menambah hal yang tidak tertulis dan tanpa memangkas isi: sebutkan semua dimensi, "
      . "subdimensi, dan kegiatan yang tertulis. Tanpa batas jumlah kata. "
      . "Jangan menyebut nama siswa.\n"
      . "Jawab HANYA JSON persis bentuk ini: {\"teks\": \"...\"}\n\n"
      . 'Teks: ' . $teks;
    try {
      $jawab = self::minta($kunci, $model, $prompt, 2048, true);
    } catch (RuntimeException $e) {
      if ($e->getCode() !== 400) {
        throw $e;
      }
      $jawab = self::minta($kunci, $model, $prompt, 2048);
    }
    $bersih = trim($jawab);
    if (preg_match('/\{.*\}/s', $bersih, $cocok)) {
      $bersih = $cocok[0];
    }
    $data = json_decode($bersih, true);
    if (!is_array($data)) {
      throw new RuntimeException('Jawaban AI tidak terbaca. Coba lagi.');
    }

    return TeksCapaian::bersihkanKalimat((string) ($data['teks'] ?? ''));
  }

  /** Rapikan narasi koku banyak siswa, per kelompok 8. $items: id => teks. */
  public static function rapikanNarasiKokuBanyak(string $kunci, string $model, array $items): array
  {
    $hasil = [];
    foreach (array_chunk($items, 8, true) as $kelompok) {
      $daftar = '';
      foreach ($kelompok as $id => $teks) {
        $daftar .= "ID {$id}\nTeks: {$teks}\n\n";
      }
      $prompt = "Anda membantu guru SD Indonesia menulis deskripsi kokurikuler pada rapor Kurikulum Merdeka.\n"
        . "Susun ulang teks tiap siswa berikut menjadi narasi rapor yang hidup, alami, hangat, dan mudah "
        . "dipahami orang tua: ubah susunan dan pilihan katanya, gabungkan kalimat yang berulang "
        . "pola 'Pada dimensi...' menjadi alur yang mengalir, jangan sekadar menyalin teks aslinya. "
        . "Isi tidak berubah: tingkat perkembangan tiap dimensi tetap persis, "
        . "tanpa menambah hal yang tidak tertulis dan tanpa memangkas isi: sebutkan semua dimensi, "
        . "subdimensi, dan kegiatan yang tertulis. Tanpa batas jumlah kata. Jangan menyebut nama siswa.\n"
        . "Jawab HANYA JSON array persis bentuk ini: [{\"id\": 1, \"teks\": \"...\"}]\n\n"
        . $daftar;
      try {
        $jawab = self::minta($kunci, $model, $prompt, 4096, true);
      } catch (RuntimeException) {
        $jawab = self::minta($kunci, $model, $prompt, 4096, false);
      }
      $data = json_decode(trim($jawab), true);
      if (!is_array($data)) {
        continue;
      }
      foreach ($data as $baris) {
        if (!is_array($baris) || !isset($baris['id'], $items[(int) $baris['id']])) {
          continue;
        }
        $teks = TeksCapaian::bersihkanKalimat((string) ($baris['teks'] ?? ''));
        if ($teks !== '') {
          $hasil[(int) $baris['id']] = $teks;
        }
      }
    }

    return $hasil;
  }

  /** Aturan bersama AI Catatan Wali Kelas (keputusan pemilik 2026-12-13). */
  private static function aturanCatatanWali(): string
  {
    return "Anda membantu wali kelas SD Indonesia menulis Catatan Wali Kelas pada rapor Kurikulum Merdeka.\n"
      . "Tulis catatan 40-50 kata, 2-3 kalimat, nada hangat dan memotivasi sesuai tingkat kelas, "
      . "mudah dipahami orang tua. Jangan menyebut nama siswa.\n"
      . "HANYA gunakan fakta yang diberikan di bawah: dilarang mengarang sifat, sikap, kejadian, "
      . "atau prestasi di luar data dan pesan khusus wali kelas. Kalimat penyemangat umum boleh. "
      . "Saran perbaikan harus menunjuk fakta nyata dari data (mis. mapel yang perlu penguatan "
      . "atau ketidakhadiran), bukan tuduhan sifat.\n"
      . "Bila ada pesan khusus wali kelas, itu fakta PRIORITAS TERTINGGI: olah menjadi kalimat "
      . "halus dengan kata sendiri, jangan menyalinnya mentah, dan jangan bertentangan dengan data.\n"
      . "Bila ada catatan manual wali kelas, rapikan dan poles catatan itu menjadi catatan akhir "
      . "tanpa mengubah maknanya, tetap selaras dengan fakta dan pesan khusus. "
      . "Bila catatan manual kosong, susun catatan baru dari fakta dan pesan khusus.\n";
  }

  /**
   * Susun/rapikan satu Catatan Wali Kelas dari fakta siswa.
   * $fakta: daftar baris fakta tanpa nama siswa.
   */
  public static function susunCatatanWali(
    string $kunci,
    string $model,
    string $fakta,
    string $catatanManual,
    string $pesanKhusus
  ): string {
    $prompt = self::aturanCatatanWali()
      . "Jawab HANYA JSON persis bentuk ini: {\"teks\": \"...\"}\n\n"
      . "Fakta siswa:\n" . $fakta . "\n"
      . 'Pesan khusus wali kelas: ' . ($pesanKhusus !== '' ? $pesanKhusus : '(tidak ada)') . "\n"
      . 'Catatan manual wali kelas: ' . ($catatanManual !== '' ? $catatanManual : '(kosong)');
    try {
      $jawab = self::minta($kunci, $model, $prompt, 2048, true);
    } catch (RuntimeException $e) {
      if ($e->getCode() !== 400) {
        throw $e;
      }
      $jawab = self::minta($kunci, $model, $prompt, 2048);
    }
    $bersih = trim($jawab);
    if (preg_match('/\{.*\}/s', $bersih, $cocok)) {
      $bersih = $cocok[0];
    }
    $data = json_decode($bersih, true);
    if (!is_array($data)) {
      throw new RuntimeException('Jawaban AI tidak terbaca. Coba lagi.');
    }

    return TeksCapaian::bersihkanKalimat((string) ($data['teks'] ?? ''));
  }

  /**
   * Susun/rapikan Catatan Wali Kelas banyak siswa, per
   * kelompok 8. $items: id => [fakta, catatanManual, pesanKhusus].
   */
  public static function susunCatatanWaliBanyak(string $kunci, string $model, array $items): array
  {
    $hasil = [];
    foreach (array_chunk($items, 8, true) as $kelompok) {
      $daftar = '';
      foreach ($kelompok as $id => $isi) {
        $daftar .= "ID {$id}\nFakta siswa:\n" . $isi[0] . "\n"
          . 'Pesan khusus wali kelas: ' . ($isi[2] !== '' ? $isi[2] : '(tidak ada)') . "\n"
          . 'Catatan manual wali kelas: ' . ($isi[1] !== '' ? $isi[1] : '(kosong)') . "\n\n";
      }
      $prompt = self::aturanCatatanWali()
        . "Susun catatan tiap siswa berikut dengan aturan yang sama.\n"
        . "Jawab HANYA JSON array persis bentuk ini: [{\"id\": 1, \"teks\": \"...\"}]\n\n"
        . $daftar;
      try {
        $jawab = self::minta($kunci, $model, $prompt, 4096, true);
      } catch (RuntimeException) {
        $jawab = self::minta($kunci, $model, $prompt, 4096, false);
      }
      $bersih = trim($jawab);
      if (preg_match('/\[.*\]/s', $bersih, $cocok)) {
        $bersih = $cocok[0];
      }
      $data = json_decode($bersih, true);
      if (!is_array($data)) {
        continue;
      }
      foreach ($data as $baris) {
        if (!is_array($baris) || !isset($baris['id'], $items[(int) $baris['id']])) {
          continue;
        }
        $teks = TeksCapaian::bersihkanKalimat((string) ($baris['teks'] ?? ''));
        if ($teks !== '') {
          $hasil[(int) $baris['id']] = $teks;
        }
      }
    }

    return $hasil;
  }

  /**
   * Susun draf Tujuan Pembelajaran (TP) dari satu elemen
   * Capaian Pembelajaran resmi untuk Perangkat
   * Pembelajaran. Hasilnya draf bercentang di halaman guru,
   * tidak langsung tersimpan. Yang dikirim hanya teks CP
   * dan nama mata pelajaran, tanpa nama siswa.
   *
   * @return array<int, string> Daftar teks TP.
   */
  public static function susunTpDariCp(
    string $kunci,
    string $model,
    string $mapel,
    string $fase,
    string $elemen,
    string $teksCp,
    int $tingkat
  ): array {
    $prompt = "Anda membantu guru SD Indonesia menyusun Alur Tujuan Pembelajaran (ATP) Kurikulum Merdeka.\n"
      . "Mata pelajaran: {$mapel}. Fase {$fase}, kelas {$tingkat} SD.\n"
      . "Elemen: {$elemen}.\n"
      . "Capaian Pembelajaran resmi elemen ini:\n{$teksCp}\n\n"
      . "Pecah CP di atas menjadi 3 sampai 6 Tujuan Pembelajaran yang berurutan "
      . "dari yang paling dasar ke yang lebih kompleks, khusus untuk kelas {$tingkat}. "
      . "Tiap TP satu frasa kompetensi dan konten, ditulis huruf kecil, langsung "
      . "kata kerja operasionalnya, tanpa awalan peserta didik atau siswa mampu, "
      . "maksimal 160 karakter, tanpa tanda titik di akhir. "
      . "Jangan menambah materi di luar CP dan jangan menyebut nama siswa.\n"
      . "Jawab HANYA JSON persis bentuk ini: {\"tp\": [\"...\", \"...\"]}";

    try {
      $teks = self::minta($kunci, $model, $prompt, 2048, true);
    } catch (RuntimeException $e) {
      if ($e->getCode() !== 400) {
        throw $e;
      }
      $teks = self::minta($kunci, $model, $prompt, 2048);
    }
    $bersih = trim($teks);
    if (preg_match('/\{.*\}/s', $bersih, $cocok)) {
      $bersih = $cocok[0];
    }
    $data = json_decode($bersih, true);
    if (!is_array($data) || !isset($data['tp']) || !is_array($data['tp'])) {
      throw new RuntimeException('Jawaban AI tidak terbaca. Coba lagi.');
    }

    $hasil = [];
    foreach ($data['tp'] as $tp) {
      $tp = TeksCapaian::bersihkan((string) $tp);
      if ($tp !== '') {
        $hasil[] = mb_substr($tp, 0, 160);
      }
    }
    if ($hasil === []) {
      throw new RuntimeException('AI tidak memberi draf TP yang terbaca. Coba lagi.');
    }

    return array_slice($hasil, 0, 8);
  }

  /**
   * Susun draf rencana pembelajaran mendalam dari satu TP
   * untuk Perangkat Pembelajaran tahap 2. Hasilnya draf
   * di halaman guru, tidak langsung tersimpan; guru
   * mengubah lalu menyimpannya sendiri. Yang dikirim
   * hanya teks CP, teks TP, dan nama mata pelajaran,
   * tanpa nama siswa.
   *
   * @return array{tujuan: string, profil_lulusan: string,
   *   kegiatan_awal: string, kegiatan_inti: string,
   *   kegiatan_penutup: string, asesmen_bentuk: string,
   *   asesmen_teks: string, rubrik: string}
   */
  public static function susunRencanaDariTp(
    string $kunci,
    string $model,
    string $mapel,
    string $fase,
    int $tingkat,
    string $elemen,
    string $teksCp,
    string $teksTp,
    int $alokasiJam
  ): array {
    $prompt = "Anda membantu guru SD Indonesia menyusun rencana pembelajaran mendalam "
      . "Kurikulum Merdeka untuk satu Tujuan Pembelajaran.\n"
      . "Mata pelajaran: {$mapel}. Fase {$fase}, kelas {$tingkat} SD.\n"
      . ($elemen !== '' ? "Elemen: {$elemen}.\n" : '')
      . ($teksCp !== '' ? "Capaian Pembelajaran resmi elemen ini:\n{$teksCp}\n" : '')
      . "Tujuan Pembelajaran: {$teksTp}\n"
      . ($alokasiJam > 0 ? "Alokasi waktu: {$alokasiJam} jam pelajaran.\n" : '')
      . "\nSusun rencana yang berkesadaran, bermakna, dan menggembirakan, "
      . "sesuai usia kelas {$tingkat} SD, memakai bahan dan alat yang wajar ada di sekolah dasar. "
      . "Jangan menambah materi di luar TP dan jangan menyebut nama siswa.\n"
      . "Isi tiap bagian:\n"
      . "- tujuan: satu dua kalimat tujuan pembelajaran dari TP di atas.\n"
      . "- profil_lulusan: dimensi profil lulusan yang paling terkait, sebutkan namanya saja, "
      . "dipisah koma, pilih dari keimanan dan ketakwaan, kewargaan, penalaran kritis, "
      . "kreativitas, kolaborasi, kemandirian, kesehatan, komunikasi.\n"
      . "- kegiatan_awal: langkah pembuka bernomor, termasuk apersepsi dan penyampaian tujuan.\n"
      . "- kegiatan_inti: langkah inti bernomor, siswa aktif mengalami, menalar, dan "
      . "menerapkan, guru memfasilitasi.\n"
      . "- kegiatan_penutup: langkah penutup bernomor, termasuk refleksi dan simpulan.\n"
      . "- asesmen_bentuk: bentuk asesmen sumatif yang cocok, misalnya tes tertulis, "
      . "unjuk kerja, proyek, portofolio, atau observasi.\n"
      . "- asesmen_teks: uraian singkat asesmennya, apa yang dikerjakan siswa dan dinilai.\n"
      . "- rubrik: rubrik sederhana per aspek dengan tingkat capaian, ditulis baris per aspek.\n"
      . "Tiap bagian ringkas, langsung dapat dipakai guru.\n"
      . "Jawab HANYA JSON persis bentuk ini: {\"tujuan\": \"...\", \"profil_lulusan\": \"...\", "
      . "\"kegiatan_awal\": \"...\", \"kegiatan_inti\": \"...\", \"kegiatan_penutup\": \"...\", "
      . "\"asesmen_bentuk\": \"...\", \"asesmen_teks\": \"...\", \"rubrik\": \"...\"}";

    try {
      $teks = self::minta($kunci, $model, $prompt, 4096, true);
    } catch (RuntimeException $e) {
      if ($e->getCode() !== 400) {
        throw $e;
      }
      $teks = self::minta($kunci, $model, $prompt, 4096);
    }
    $bersih = trim($teks);
    if (preg_match('/\{.*\}/s', $bersih, $cocok)) {
      $bersih = $cocok[0];
    }
    $data = json_decode($bersih, true);
    if (!is_array($data)) {
      throw new RuntimeException('Jawaban AI tidak terbaca. Coba lagi.');
    }

    $hasil = [];
    foreach ([
      'tujuan' => 2000, 'profil_lulusan' => 500,
      'kegiatan_awal' => 5000, 'kegiatan_inti' => 5000,
      'kegiatan_penutup' => 5000, 'asesmen_bentuk' => 120,
      'asesmen_teks' => 5000, 'rubrik' => 5000,
    ] as $kolom => $maks) {
      $hasil[$kolom] = mb_substr(trim((string) ($data[$kolom] ?? '')), 0, $maks);
    }
    if (implode('', $hasil) === '') {
      throw new RuntimeException('AI tidak memberi draf rencana yang terbaca. Coba lagi.');
    }

    return $hasil;
  }

  private static function minta(
    string $kunci,
    string $model,
    string $prompt,
    int $maksToken,
    bool $json = false
  ): string {
    $model = trim($model) !== '' ? trim($model) : 'gemini-3.5-flash-lite';
    $isi = [
      'contents' => [['parts' => [['text' => $prompt]]]],
      'generationConfig' => ['maxOutputTokens' => $maksToken, 'temperature' => 0.3],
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
        'Kunci API atau nama model AI tidak diterima Google (' . $resp->status() . '). Periksa di Pengaturan AI.'
        . ($pesanGoogle !== '' ? ' Pesan Google: ' . $pesanGoogle : ''),
        $resp->status()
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
