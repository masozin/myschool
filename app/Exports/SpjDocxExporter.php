<?php

namespace App\Exports;

use App\Models\Sekolah;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;

/**
 * Ekspor dokumen SPJ BOS ke Word (.docx) — pendamping
 * versi PDF: datanya berasal dari susunan yang sama
 * (KelolaBosController::dataKwitansi /
 * dataTandaTerima / dataDokumenBarang) sehingga angka
 * dan nama dijamin sama; bedanya berkas Word bisa
 * diedit lagi. Susunan dibangun dari tabel & teks
 * Word asli mengikuti tata letak PDF semirip mungkin,
 * bukan salinan piksel-per-piksel.
 */
class SpjDocxExporter
{
  public function __construct(private ?Sekolah $sekolah)
  {
    Settings::setOutputEscapingEnabled(true);
  }

  /** Bersihkan teks agar aman untuk XML Word. */
  private function bersih(mixed $nilai): string
  {
    if ($nilai === null || !is_scalar($nilai)) {
      return '';
    }
    $teks = (string) $nilai;
    if (!mb_check_encoding($teks, 'UTF-8')) {
      $teks = @mb_convert_encoding($teks, 'UTF-8', 'UTF-8') ?: '';
    }
    $teks = preg_replace(
      '/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
      '',
      $teks
    ) ?? '';

    return trim(str_replace(["\r\n", "\r"], "\n", $teks));
  }

  private function rp(mixed $nilai): string
  {
    return number_format((float) $nilai, 0, ',', '.');
  }

  private function namaSekolah(): string
  {
    return $this->bersih(
      $this->sekolah?->detailTerbaru?->nama_sekolah
        ?? ($this->sekolah ? 'Sekolah #' . $this->sekolah->id : '')
    );
  }

  /** Simpan PhpWord ke storage/app/public/exports. */
  private function simpan(PhpWord $dokumen, string $namaBerkas): string
  {
    $path = storage_path('app/public/exports/' . $namaBerkas);
    if (!is_dir(dirname($path))) {
      mkdir(dirname($path), 0755, true);
    }
    IOFactory::createWriter($dokumen, 'Word2007')->save($path);

    return 'exports/' . $namaBerkas;
  }

  // ── Kwitansi ────────────────────────────────────────

  /**
   * Satu berkas Word berisi daftar kwitansi (satu grup
   * atau massal) — A4 portrait, tiap kwitansi dalam
   * bingkai tabel seperti PDF-nya, pisah halaman.
   *
   * @param array $daftarKwitansi hasil daftarKwitansiGrup()
   */
  public function kwitansi(array $daftarKwitansi, string $namaBerkas): string
  {
    $word = new PhpWord();
    $word->setDefaultFontName('Arial');
    $word->setDefaultFontSize(11);
    $word->addTableStyle('BingkaiKwitansi', [
      'borderSize' => 12,
      'borderColor' => '000000',
      'cellMargin' => 110,
    ]);
    $word->addTableStyle('TanpaBatas', [
      'borderSize' => 0,
      'borderColor' => 'FFFFFF',
      'cellMargin' => 30,
    ]);

    $section = $word->addSection([
      'pageWidth' => 11906,
      'pageHeight' => 16838,
      'marginTop' => 1020,
      'marginBottom' => 1020,
      'marginLeft' => 907,
      'marginRight' => 907,
    ]);

    $namaSekolah = $this->namaSekolah();
    $terakhir = count($daftarKwitansi) - 1;
    foreach (array_values($daftarKwitansi) as $i => $k) {
      $this->satuKwitansi($section, $k, $namaSekolah);
      if ($i < $terakhir) {
        $section->addPageBreak();
      }
    }

    return $this->simpan($word, $namaBerkas);
  }

  private function satuKwitansi($section, array $k, string $namaSekolah): void
  {
    $bingkai = $section->addTable('BingkaiKwitansi');
    $bingkai->addRow();
    $kiri = $bingkai->addCell(3330, ['valign' => 'top']);
    $kiri->addText('No. ' . $this->bersih($k['nomor'] ?? ''), ['size' => 10]);
    $kiri->addText('No. Bukti : ' . $this->bersih($k['no_bukti'] ?? '-'), ['size' => 10]);
    $tengah = $bingkai->addCell(3432, ['valign' => 'top']);
    $tengah->addText('KWITANSI', ['bold' => true, 'size' => 16], ['alignment' => Jc::CENTER]);
    $kanan = $bingkai->addCell(3330, ['valign' => 'top']);
    $kanan->addText('Kode Rekening', ['size' => 10], ['alignment' => Jc::RIGHT]);
    $kanan->addText($this->bersih($k['kode_rekening'] ?? '-'), ['size' => 10], ['alignment' => Jc::RIGHT]);

    $bingkai->addRow();
    $isi = $bingkai->addCell(10092, ['gridSpan' => 3, 'valign' => 'top']);

    $isian = $isi->addTable('TanpaBatas');
    $barisIsian = [
      ['Sudah diterima dari', 'Bendahara BOS ' . $namaSekolah, []],
      ['Sebanyak', (string) ($k['terbilang'] ?? ''), ['italic' => true]],
      ['Untuk Pembayaran', (string) ($k['uraian'] ?? ''), []],
    ];
    foreach ($barisIsian as [$label, $nilai, $gaya]) {
      $isian->addRow();
      $isian->addCell(2550, ['valign' => 'top'])->addText($label);
      $isian->addCell(200, ['valign' => 'top'])->addText(':');
      $isian->addCell(7342, ['valign' => 'top'])->addText($this->bersih($nilai), $gaya);
    }

    $bawah = $isi->addTable('TanpaBatas');
    $bawah->addRow();
    $selNominal = $bawah->addCell(5046, ['valign' => 'top']);
    $kotak = $selNominal->addTable('BingkaiKwitansi');
    $kotak->addRow();
    $kotak->addCell(3400)->addText(
      'Rp ' . $this->rp($k['total'] ?? 0) . ',-',
      ['bold' => true, 'size' => 13],
      ['alignment' => Jc::CENTER]
    );
    $selTanggal = $bawah->addCell(5046, ['valign' => 'top']);
    $selTanggal->addText('Uang tersebut telah diterima', ['size' => 10.5], ['alignment' => Jc::RIGHT]);
    $selTanggal->addText('tanggal : ' . $this->bersih($k['tanggal'] ?? '-'), ['size' => 10.5], ['alignment' => Jc::RIGHT]);

    $ttd = $isi->addTable('TanpaBatas');
    $ttd->addRow();
    foreach (['Menyetujui', 'Lunas dibayar oleh', ''] as $i => $awalan) {
      $judul = ['Kepala Sekolah,', 'Bendahara,', 'Penerima,'][$i];
      $ttd->addCell(3364, ['valign' => 'top'])->addText(
        trim($awalan . ' ' . $judul),
        ['size' => 10.5],
        ['alignment' => Jc::CENTER]
      );
    }
    $ttd->addRow();
    for ($i = 0; $i < 3; $i++) {
      $sel = $ttd->addCell(3364);
      $sel->addTextBreak(3);
    }
    $ttd->addRow();
    $selKepala = $ttd->addCell(3364, ['valign' => 'top']);
    $this->selNamaTtd($selKepala, $k['ttd']['kepala'] ?? []);
    $selBendahara = $ttd->addCell(3364, ['valign' => 'top']);
    $this->selNamaTtd($selBendahara, $k['ttd']['bendahara'] ?? []);
    $selPenerima = $ttd->addCell(3364, ['valign' => 'top']);
    $selPenerima->addText(
      $this->bersih($k['penerima'] ?? '') ?: '...................................',
      ['size' => 10.5],
      ['alignment' => Jc::CENTER]
    );
  }

  /** Sel nama penandatangan: nama bergaris bawah + NIP, atau titik-titik. */
  private function selNamaTtd($sel, array $ttd): void
  {
    $nama = $this->bersih($ttd['nama'] ?? '');
    if ($nama === '') {
      $sel->addText('...................................', ['size' => 10.5], ['alignment' => Jc::CENTER]);
      return;
    }
    $sel->addText($nama, ['bold' => true, 'underline' => 'single', 'size' => 10.5], ['alignment' => Jc::CENTER]);
    $nip = $this->bersih($ttd['nip'] ?? '');
    if ($nip !== '') {
      $sel->addText('NIP. ' . $nip, ['size' => 10.5], ['alignment' => Jc::CENTER]);
    }
  }

  // ── Tanda Terima ────────────────────────────────────

  /**
   * Satu berkas Word berisi daftar Tanda Terima —
   * A4 landscape, tabel penerima seperti PDF-nya,
   * pisah halaman antar dokumen.
   *
   * @param array $daftarTandaTerima hasil dataTandaTerima()
   */
  public function tandaTerima(array $daftarTandaTerima, string $namaBerkas): string
  {
    $word = new PhpWord();
    $word->setDefaultFontName('Arial');
    $word->setDefaultFontSize(11);
    $word->addTableStyle('DaftarTT', [
      'borderSize' => 6,
      'borderColor' => '000000',
      'cellMargin' => 60,
    ]);
    $word->addTableStyle('TanpaBatasTT', [
      'borderSize' => 0,
      'borderColor' => 'FFFFFF',
      'cellMargin' => 30,
    ]);
    // Tabel kop surat: tanpa garis kecuali garis
    // bawah tabel itu sendiri, agar garis kop rapat
    // ke teks (paragraf garis terpisah sesudah tabel
    // selalu menyisakan jarak di Word).
    $word->addTableStyle('KopSuratTT', [
      'borderTopSize' => 0,
      'borderLeftSize' => 0,
      'borderRightSize' => 0,
      'borderBottomSize' => 18,
      'borderBottomColor' => '000000',
      'borderInsideHSize' => 0,
      'borderInsideVSize' => 0,
      'cellMarginTop' => 0,
      'cellMarginBottom' => 0,
      'cellMarginLeft' => 30,
      'cellMarginRight' => 30,
    ]);

    $section = $word->addSection([
      'orientation' => 'landscape',
      'pageWidth' => 11906,
      'pageHeight' => 16838,
      'marginTop' => 907,
      'marginBottom' => 907,
      'marginLeft' => 794,
      'marginRight' => 794,
    ]);

    $terakhir = count($daftarTandaTerima) - 1;
    foreach (array_values($daftarTandaTerima) as $i => $t) {
      $this->satuTandaTerima($section, $t);
      if ($i < $terakhir) {
        $section->addPageBreak();
      }
    }

    return $this->simpan($word, $namaBerkas);
  }

  private function satuTandaTerima($section, array $t): void
  {
    $detail = $this->sekolah?->detailTerbaru;

    // Kop: gambar kop landscape sekolah bila ada,
    // selain itu kop teks pemerintah dari susunan
    // KopSekolah (logo Pemda di kiri, semua baris
    // rata tengah) — sama dengan cadangan di PDF.
    $kop = $t['kop'] ?? null;
    if (!empty($kop) && file_exists($kop)) {
      $section->addImage($kop, ['width' => 700, 'alignment' => Jc::CENTER]);
      $section->addText('', ['size' => 1], [
        'borderBottomSize' => 18,
        'borderBottomColor' => '000000',
        'spaceBefore' => 0,
        'spaceAfter' => 100,
      ]);
    } else {
      $tabelKop = $section->addTable('KopSuratTT');
      $tabelKop->addRow();
      $selLogo = $tabelKop->addCell(1100, ['valign' => 'center']);
      if (!empty($t['logo_pemda']) && file_exists($t['logo_pemda'])) {
        $selLogo->addImage($t['logo_pemda'], ['width' => 62]);
      }
      $selTengah = $tabelKop->addCell(13050, ['valign' => 'center']);
      $tengah = [
        'alignment' => Jc::CENTER,
        'spaceBefore' => 0,
        'spaceAfter' => 0,
        'lineHeight' => 1,
      ];
      $selTengah->addText($this->bersih($t['kop_pemerintah'] ?? 'PEMERINTAH'), ['name' => 'Times New Roman', 'bold' => true, 'size' => 11], $tengah);
      $selTengah->addText('DINAS PENDIDIKAN DAN KEBUDAYAAN', ['name' => 'Times New Roman', 'bold' => true, 'size' => 12], $tengah);
      $selTengah->addText(
        mb_strtoupper($this->bersih($t['nama_sekolah'] ?? '') ?: $this->namaSekolah()),
        ['name' => 'Times New Roman', 'bold' => true, 'size' => 14],
        $tengah
      );
      $barisNpsn = 'NPSN: ' . $this->bersih($t['npsn'] ?? $this->sekolah?->npsn ?? '-');
      if (!empty($t['akreditasi'])) {
        $barisNpsn .= '    TERAKREDITASI ' . $this->bersih($t['akreditasi']);
      }
      $selTengah->addText($barisNpsn, ['name' => 'Times New Roman', 'bold' => true, 'size' => 10], $tengah);
      $barisAlamat = '';
      if (!empty($t['alamat_kop'])) {
        $barisAlamat = 'Alamat: ' . $this->bersih($t['alamat_kop']);
        if (!empty($t['email'])) {
          $barisAlamat .= ' • Email: ' . $this->bersih($t['email']);
        }
      }
      if ($barisAlamat !== '') {
        $selTengah->addText($barisAlamat, ['name' => 'Times New Roman', 'size' => 9], $tengah);
      }
      $tabelKop->addCell(1100, ['valign' => 'center'])->addText('');
    }
    $section->addText('TANDA TERIMA', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER, 'spaceBefore' => 120]);
    $section->addText($this->bersih($t['kegiatan'] ?? ''), [], ['alignment' => Jc::CENTER, 'spaceAfter' => 160]);

    $tabel = $section->addTable('DaftarTT');
    $lebar = [480, 2400, 1500, 1500, 550, 1350, 1550, 1350, 1550, 3020];
    $kepala = ['No', 'Nama Penerima', 'Pangkat/Gol', 'NIK', 'Vol', 'Satuan (Rp)', 'Jumlah (Rp)', 'PPh (Rp)', 'Jml Diterima (Rp)', 'Tanda Tangan'];
    $rata = [Jc::CENTER, Jc::LEFT, Jc::LEFT, Jc::LEFT, Jc::CENTER, Jc::RIGHT, Jc::RIGHT, Jc::RIGHT, Jc::RIGHT, Jc::CENTER];
    $tabel->addRow();
    foreach ($kepala as $i => $judul) {
      $tabel->addCell($lebar[$i], ['valign' => 'center'])->addText(
        $judul,
        ['bold' => true, 'size' => 10],
        ['alignment' => $rata[$i]]
      );
    }
    $no = 0;
    foreach (($t['baris'] ?? []) as $r) {
      $no++;
      $nilai = [
        (string) $no,
        (string) ($r['nama'] ?? ''),
        ($r['pangkat_gol'] ?? null) ?: '-',
        ($r['nik'] ?? null) ?: '-',
        ($r['volume'] ?? null) ?: '-',
        $this->rp($r['satuan'] ?? 0),
        $this->rp($r['jumlah'] ?? 0),
        $this->rp($r['pph'] ?? 0),
        $this->rp($r['diterima'] ?? 0),
        '',
      ];
      $tabel->addRow();
      foreach ($nilai as $i => $v) {
        $tabel->addCell($lebar[$i], ['valign' => 'center'])->addText(
          $this->bersih($v),
          ['size' => 10],
          ['alignment' => $rata[$i]]
        );
      }
    }
    $tabel->addRow();
    $tabel->addCell(7780, ['gridSpan' => 6, 'valign' => 'center'])->addText(
      'JUMLAH',
      ['bold' => true, 'size' => 10],
      ['alignment' => Jc::RIGHT]
    );
    foreach (['total_jumlah', 'total_pph', 'total_diterima'] as $j => $kunciTotal) {
      $tabel->addCell($lebar[6 + $j], ['valign' => 'center'])->addText(
        $this->rp($t[$kunciTotal] ?? 0),
        ['bold' => true, 'size' => 10],
        ['alignment' => Jc::RIGHT]
      );
    }
    $tabel->addCell($lebar[9], ['valign' => 'center'])->addText('');

    // Titimangsa & tanda tangan.
    $namaDesa = $detail?->village?->name;
    $namaKecamatan = $detail?->district?->name;
    $tempat = $namaDesa
      ? ucwords(strtolower($namaDesa))
      : ($namaKecamatan ? ucwords(strtolower($namaKecamatan)) : null);
    $tanggalTtd = !empty($t['tanggal'])
      ? \Carbon\Carbon::parse($t['tanggal'])->translatedFormat('d F Y')
      : now()->translatedFormat('d F Y');

    $ttd = $section->addTable('TanpaBatasTT');
    $ttd->addRow();
    $ttd->addCell(7625, ['valign' => 'top'])->addText('Kepala Sekolah', [], ['alignment' => Jc::CENTER, 'spaceBefore' => 240]);
    $selKanan = $ttd->addCell(7625, ['valign' => 'top']);
    $selKanan->addText(
      ($tempat ? $this->bersih($tempat) . ', ' : '') . $tanggalTtd,
      [],
      ['alignment' => Jc::CENTER, 'spaceBefore' => 240]
    );
    $selKanan->addText('Bendahara/Penanggung Jawab Kegiatan', [], ['alignment' => Jc::CENTER]);
    $ttd->addRow();
    for ($i = 0; $i < 2; $i++) {
      $ttd->addCell(7625)->addTextBreak(3);
    }
    $ttd->addRow();
    $selKepala = $ttd->addCell(7625, ['valign' => 'top']);
    $this->selNamaTtd($selKepala, $t['ttd']['kepala'] ?? []);
    $selBendahara = $ttd->addCell(7625, ['valign' => 'top']);
    $this->selNamaTtd($selBendahara, $t['ttd']['bendahara'] ?? []);
  }

  // ── Nota Kontan ─────────────────────────────────────

  /**
   * Satu berkas Word berisi daftar Nota Kontan —
   * A5 portrait mengikuti bentuk buku nota seperti
   * PDF-nya, pisah halaman antar nota.
   *
   * @param array $daftarD hasil dataDokumenBarang()
   */
  public function nota(array $daftarD, string $namaBerkas): string
  {
    $word = new PhpWord();
    $word->setDefaultFontName('Arial');
    $word->setDefaultFontSize(9.5);
    $word->addTableStyle('DaftarNota', [
      'borderSize' => 6,
      'borderColor' => '000000',
      'cellMargin' => 50,
    ]);
    $word->addTableStyle('TanpaBatasNota', [
      'borderSize' => 0,
      'borderColor' => 'FFFFFF',
      'cellMargin' => 30,
    ]);

    $section = $word->addSection([
      'pageWidth' => 8391,
      'pageHeight' => 11906,
      'marginTop' => 454,
      'marginBottom' => 454,
      'marginLeft' => 454,
      'marginRight' => 454,
    ]);

    $terakhir = count($daftarD) - 1;
    foreach (array_values($daftarD) as $i => $d) {
      $this->satuNota($section, $d);
      if ($i < $terakhir) {
        $section->addPageBreak();
      }
    }

    return $this->simpan($word, $namaBerkas);
  }

  private function satuNota($section, array $d): void
  {
    $tglNotaPanjang = '-';
    if (!empty($d['tanggal_nota'])) {
      try {
        $tglNotaPanjang = \Carbon\Carbon::createFromFormat('d-m-Y', $d['tanggal_nota'])
          ->locale('id')->translatedFormat('l, d F Y');
      } catch (\Throwable $e) {
        $tglNotaPanjang = (string) $d['tanggal_nota'];
      }
    }

    $kepala = $section->addTable('TanpaBatasNota');
    $kepala->addRow();
    $kiri = $kepala->addCell(4116, ['valign' => 'top']);
    $kiri->addText($this->bersih($d['toko']['nama'] ?? '') ?: 'Nama Toko', ['bold' => true, 'size' => 13]);
    if (!empty($d['toko']['alamat'])) {
      $kiri->addText($this->bersih($d['toko']['alamat']), ['size' => 8.5]);
    }
    if (!empty($d['toko']['no_hp'])) {
      $kiri->addText('Telp. ' . $this->bersih($d['toko']['no_hp']));
    }
    $kiri->addText('No. Nota : ............................', [], ['spaceBefore' => 80]);
    $kiri->addText('No. Bukti : ' . $this->bersih($d['no_bukti'] ?? '-'));
    $kanan = $kepala->addCell(3367, ['valign' => 'top']);
    $kanan->addText($tglNotaPanjang, ['size' => 8.5]);
    $kanan->addText('Yth.');
    $kanan->addText($this->bersih($d['nama_sekolah'] ?? ''), ['bold' => true]);
    $kanan->addText('Alamat');
    $kanan->addText($this->bersih($d['alamat_nota'] ?? ($d['alamat_sekolah'] ?? '')), ['size' => 8.5]);

    $tabel = $section->addTable('DaftarNota');
    $lebar = [524, 1122, 3293, 1122, 1422];
    $tabel->addRow();
    foreach (['No', 'Banyak', 'Nama Barang', 'Harga', 'Jumlah'] as $i => $judul) {
      $tabel->addCell($lebar[$i], ['valign' => 'center'])->addText(
        $judul,
        ['bold' => true, 'size' => 9],
        ['alignment' => $i === 2 ? Jc::LEFT : ($i < 2 ? Jc::CENTER : Jc::RIGHT)]
      );
    }
    $no = 0;
    foreach (($d['barang'] ?? []) as $b) {
      $no++;
      $tabel->addRow();
      $tabel->addCell($lebar[0], ['valign' => 'center'])->addText((string) $no, ['size' => 9], ['alignment' => Jc::CENTER]);
      $tabel->addCell($lebar[1], ['valign' => 'center'])->addText(
        $this->bersih($b['banyaknya'] ?? '') ?: '-',
        ['size' => 9],
        ['alignment' => Jc::CENTER]
      );
      $tabel->addCell($lebar[2], ['valign' => 'center'])->addText($this->bersih($b['nama'] ?? ''), ['size' => 9]);
      $tabel->addCell($lebar[3], ['valign' => 'center'])->addText($this->rp($b['harga_satuan'] ?? 0), ['size' => 9], ['alignment' => Jc::RIGHT]);
      $tabel->addCell($lebar[4], ['valign' => 'center'])->addText($this->rp($b['jumlah'] ?? 0), ['size' => 9], ['alignment' => Jc::RIGHT]);
    }
    if (($d['ppn'] ?? 0) > 0) {
      $tabel->addRow();
      $tabel->addCell(4939, ['gridSpan' => 4, 'valign' => 'center'])->addText('Subtotal Rp', ['size' => 9], ['alignment' => Jc::RIGHT]);
      $tabel->addCell($lebar[4], ['valign' => 'center'])->addText($this->rp($d['total'] ?? 0), ['size' => 9], ['alignment' => Jc::RIGHT]);
      $tabel->addRow();
      $tabel->addCell(4939, ['gridSpan' => 4, 'valign' => 'center'])->addText('PPN Rp', ['size' => 9], ['alignment' => Jc::RIGHT]);
      $tabel->addCell($lebar[4], ['valign' => 'center'])->addText($this->rp($d['ppn'] ?? 0), ['size' => 9], ['alignment' => Jc::RIGHT]);
    }
    $tabel->addRow();
    $tabel->addCell(4939, ['gridSpan' => 4, 'valign' => 'center'])->addText('Total Rp', ['bold' => true, 'size' => 9], ['alignment' => Jc::RIGHT]);
    $tabel->addCell($lebar[4], ['valign' => 'center'])->addText(
      $this->rp(($d['total'] ?? 0) + ($d['ppn'] ?? 0)),
      ['bold' => true, 'size' => 9],
      ['alignment' => Jc::RIGHT]
    );

    $ttd = $section->addTable('TanpaBatasNota');
    $ttd->addRow();
    $ttd->addCell(2494, ['valign' => 'top'])->addText('Tanda Terima', [], ['spaceBefore' => 160]);
    $ttd->addCell(2495, ['valign' => 'top'])->addText('');
    $ttd->addCell(2494, ['valign' => 'top'])->addText('Hormat Kami', [], ['spaceBefore' => 160]);
    $ttd->addRow();
    for ($i = 0; $i < 3; $i++) {
      $ttd->addCell(2494)->addTextBreak(3);
    }
    $ttd->addRow();
    $titik = '..............................';
    $ttd->addCell(2494, ['valign' => 'top'])->addText($titik);
    $ttd->addCell(2495, ['valign' => 'top'])->addText('');
    $selPemilik = $ttd->addCell(2494, ['valign' => 'top']);
    $pemilik = $this->bersih($d['toko']['pemilik'] ?? '');
    if ($pemilik !== '') {
      $selPemilik->addText($pemilik, ['bold' => true, 'underline' => 'single']);
    } else {
      $selPemilik->addText($titik);
    }
  }
}
