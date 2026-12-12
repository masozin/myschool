<?php

// database/seeders/FiturSeeder.php
namespace Database\Seeders;

use App\Models\Fitur;
use Illuminate\Database\Seeder;

class FiturSeeder extends Seeder
{
  public function run(): void
  {
    $fiturs = [
      ['kode' => 'eraport',         'nama' => 'Raport Digital',      'deskripsi' => ''],
      ['kode' => 'kaldik',          'nama' => 'Kalender Pendidikan', 'deskripsi' => ''],
      ['kode' => 'jadwal-pelajaran', 'nama' => 'Jadwal Pelajaran',   'deskripsi' => ''],
      ['kode' => 'kartu-pelajar',   'nama' => 'Kartu Pelajar',       'deskripsi' => ''],
      ['kode' => 'kartu-ujian',     'nama' => 'Kartu Ujian',         'deskripsi' => ''],
      ['kode' => 'formulir',        'nama' => 'Formulir K3S',        'deskripsi' => ''],
      ['kode' => 'skl',             'nama' => 'SKL',                 'deskripsi' => ''],
      ['kode' => 'skhu',            'nama' => 'SKHU',                'deskripsi' => ''],
      ['kode' => 'dh-siswa',        'nama' => 'Daftar Hadir Siswa',  'deskripsi' => 'Lembah daftar hadir siswa'],
      ['kode' => 'elearning',       'nama' => 'E-Learning',          'deskripsi' => ''],
      ['kode' => 'modul-ajar',      'nama' => 'Modul Ajar',          'deskripsi' => ''],
      ['kode' => 'presensi',        'nama' => 'Presensi Siswa',      'deskripsi' => ''],
      ['kode' => 'sistem-point',    'nama' => 'Sistem Point',        'deskripsi' => 'Sistem point siswa'],
      ['kode' => 'surat-keluar',    'nama' => 'Surat Keluar',        'deskripsi' => 'Pengelola surat keluar: agenda, penomoran otomatis, dan arsip digital'],
      ['kode' => 'kelola-bos',      'nama' => 'Kelola BOS',          'deskripsi' => 'Cermin data ARKAS: Kertas Kerja dan BKU BOS hasil sinkronisasi dari aplikasi ARKAS sekolah'],
      ['kode' => 'absen-guru',      'nama' => 'Absen Guru',          'deskripsi' => 'Absensi PTK dari aplikasi mobile dengan lokasi (geofence titik sekolah)'],
      ['kode' => 'web-sekolah',     'nama' => 'Web Sekolah',         'deskripsi' => 'Landing page publik per sekolah: profil, sambutan, visi/misi, berita, dan galeri di /sekolah/{slug}'],
    ];

    foreach ($fiturs as $f) {
      Fitur::updateOrCreate(['kode' => $f['kode']], $f);
    }
  }
}
