<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Capaian Pembelajaran bawaan dari pusat (data bersama semua
 * sekolah, bukan data per sekolah). Isinya diisi migrasi dari
 * berkas data CP SD Fase A, B, dan C: mata pelajaran agama
 * dari Keputusan Kepala BKPDM Nomor 020 Tahun 2026 Lampiran I
 * (database/data/cp-agama-sd-020-2026.json), mata pelajaran
 * lain dari Keputusan Kepala BSKAP Nomor 046/H/KR/2025
 * Lampiran II (database/data/cp-sd-046-2025.json). Teksnya
 * persis dokumen resmi, tidak diubah sekolah.
 */
class CapaianPembelajaran extends Model
{
  protected $table = 'capaian_pembelajaran';

  protected $fillable = [
    'kode_mapel', 'nama_mapel', 'mapel_master_id', 'fase',
    'elemen', 'subelemen', 'teks', 'sumber', 'sidik_unik', 'urutan',
  ];

  protected $casts = [
    'urutan' => 'integer',
  ];

  /** Master mapel MySchool yang sepadan, bila sudah terhubung. */
  public function mapelMaster(): BelongsTo
  {
    return $this->belongsTo(MapelMaster::class, 'mapel_master_id');
  }

  /**
   * Nama mapel CP yang tersedia, urut tampil di halaman:
   * agama-agama, Pancasila, Bahasa Indonesia, Matematika,
   * Bahasa Inggris, IPAS, seni cabang, PJOK, Koding.
   */
  public static function daftarMapel(): array
  {
    return [
      'PAI' => 'Pendidikan Agama Islam dan Budi Pekerti',
      'PAK' => 'Pendidikan Agama Kristen dan Budi Pekerti',
      'PAKAT' => 'Pendidikan Agama Katolik dan Budi Pekerti',
      'PAH' => 'Pendidikan Agama Hindu dan Budi Pekerti',
      'PAB' => 'Pendidikan Agama Buddha dan Budi Pekerti',
      'PAKH' => 'Pendidikan Agama Khonghucu dan Budi Pekerti',
      'PPKN' => 'Pendidikan Pancasila',
      'BIN' => 'Bahasa Indonesia',
      'MTK' => 'Matematika',
      'BING' => 'Bahasa Inggris',
      'IPAS' => 'Ilmu Pengetahuan Alam dan Sosial',
      'SENI-MUSIK' => 'Seni Musik',
      'SENI-RUPA' => 'Seni Rupa',
      'SENI-TARI' => 'Seni Tari',
      'SENI-TEATER' => 'Seni Teater',
      'PJOK' => 'Pendidikan Jasmani, Olahraga, dan Kesehatan',
      'KKA' => 'Koding dan Kecerdasan Artifisial',
    ];
  }

  /** Fase yang memang ada CP-nya untuk mapel ini di SD. */
  public static function faseTersedia(string $kodeMapel): array
  {
    return match ($kodeMapel) {
      'BING', 'IPAS' => ['B', 'C'],
      'KKA' => ['C'],
      default => ['A', 'B', 'C'],
    };
  }
}
