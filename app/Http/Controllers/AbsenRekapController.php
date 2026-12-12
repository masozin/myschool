<?php

namespace App\Http\Controllers;

use App\Models\AbsenPtk;
use App\Models\Ptk;
use App\Models\Sekolah;
use App\Support\AbsenLayanan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

/**
 * Rekap Absensi Guru (Admin/Operator Sekolah/Kepala
 * Sekolah): daftar PTK sekolah konteks beserta jam
 * masuk/pulang, jarak dari titik sekolah, status
 * ketepatan, dan tanda percobaan lokasi palsu.
 * Saringan per tanggal (semua PTK aktif, yang belum absen
 * tetap tampil) atau per bulan (baris absensi tercatat).
 * Hari libur Kalender Pendidikan / libur mingguan sekolah
 * ditandai Libur, bukan Belum Absen; catatan yang terlanjur
 * tercatat pada hari libur tetap tampil apa adanya.
 */
class AbsenRekapController extends Controller
{
  /** Sekolah konteks: Admin dari pemilih sekolah, selain itu sekolah PTK-nya. */
  private function sekolahKonteksId(): ?int
  {
    $user = Auth::user();

    if ($user->hasRole('Admin')) {
      if (request()->filled('sekolah_id')) {
        session(['admin_sekolah_id' => request()->integer('sekolah_id')]);
      }

      $sekolahId = session('admin_sekolah_id') ?? $user->ptk?->sekolah_id;

      if (!$sekolahId && Sekolah::count() === 1) {
        $sekolahId = Sekolah::value('id');
      }

      return $sekolahId ? (int) $sekolahId : null;
    }

    $sekolahId = $user->ptk?->sekolah_id;

    return $sekolahId ? (int) $sekolahId : null;
  }

  /**
   * Data rekap bersama halaman + Excel.
   * Baris: ['ptk' => Ptk, 'absen' => ?AbsenPtk,
   * 'libur' => ?string nama libur tanggal baris itu].
   */
  private function kumpulkan(Request $request): array
  {
    $sekolahId = $this->sekolahKonteksId();
    $mode = $request->get('mode') === 'bulan' ? 'bulan' : 'tanggal';

    $tanggal = Carbon::today();
    if ($request->filled('tanggal')) {
      try {
        $tanggal = Carbon::parse($request->get('tanggal'));
      } catch (\Throwable $e) {
        $tanggal = Carbon::today();
      }
    }

    $bulan = Carbon::today()->startOfMonth();
    if ($request->filled('bulan')) {
      try {
        $bulan = Carbon::parse($request->get('bulan') . '-01')->startOfMonth();
      } catch (\Throwable $e) {
        $bulan = Carbon::today()->startOfMonth();
      }
    }

    $baris = collect();

    // Peta libur rentang yang sedang disaring, untuk
    // menandai Libur (bukan Belum Absen) dan catatan
    // yang terlanjur tercatat pada hari libur.
    $petaLibur = $sekolahId
      ? AbsenLayanan::petaLibur(
        $sekolahId,
        $mode === 'bulan' ? $bulan->copy()->startOfMonth() : $tanggal->copy(),
        $mode === 'bulan' ? $bulan->copy()->endOfMonth() : $tanggal->copy()
      )
      : [];
    $liburTanggal = $petaLibur[$tanggal->format('Y-m-d')] ?? null;

    if ($sekolahId && $mode === 'tanggal') {
      $absenPerPtk = AbsenPtk::where('sekolah_id', $sekolahId)
        ->whereDate('tanggal', $tanggal)
        ->get()
        ->keyBy('ptk_id');

      $baris = Ptk::where('sekolah_id', $sekolahId)
        ->where('status', 'aktif')
        ->orderBy('nama_ptk')
        ->get()
        ->map(fn($ptk) => ['ptk' => $ptk, 'absen' => $absenPerPtk->get($ptk->id), 'libur' => $liburTanggal]);
    } elseif ($sekolahId) {
      $baris = AbsenPtk::with('ptk')
        ->where('sekolah_id', $sekolahId)
        ->whereBetween('tanggal', [$bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth()])
        ->orderBy('tanggal')
        ->get()
        ->sortBy(fn($a) => $a->tanggal->format('Y-m-d') . '|' . ($a->ptk?->nama_ptk ?? ''))
        ->values()
        ->map(fn($absen) => [
          'ptk' => $absen->ptk,
          'absen' => $absen,
          'libur' => $petaLibur[$absen->tanggal->format('Y-m-d')] ?? null,
        ]);
    }

    return [
      'sekolah' => $sekolahId ? Sekolah::with('detailTerbaru')->find($sekolahId) : null,
      'mode' => $mode,
      'tanggal' => $tanggal,
      'bulan' => $bulan,
      'baris' => $baris,
      'liburTanggal' => $mode === 'tanggal' ? $liburTanggal : null,
      'labelPeriode' => $mode === 'bulan'
        ? $bulan->translatedFormat('F Y')
        : $tanggal->translatedFormat('l, d F Y'),
    ];
  }


  /**
   * Label status satu baris rekap/Excel. Hari libur tanpa
   * catatan jam tampil Libur, bukan Belum Absen; catatan
   * yang terlanjur ada pada hari libur tetap berlabel
   * statusnya, ditambah penanda (Hari Libur).
   */
  private static function labelStatus(?AbsenPtk $absen, ?string $libur): string
  {
    $label = match (true) {
      $absen?->status === 'terlambat' => 'Terlambat',
      $absen?->status === 'tepat' => 'Tepat',
      (bool) $absen?->jam_masuk => 'Hadir',
      $libur !== null => 'Libur',
      default => 'Belum Absen',
    };

    if ($libur !== null && $absen?->jam_masuk) {
      $label .= ' (Hari Libur)';
    }

    return $label;
  }

  public function index(Request $request)
  {
    return view('content.absen-rekap.index', $this->kumpulkan($request));
  }

  /** Ekspor rekap yang sedang disaring ke Excel. */
  public function excel(Request $request)
  {
    $data = $this->kumpulkan($request);
    $namaSekolah = $data['sekolah']?->detailTerbaru?->nama_sekolah ?? 'Sekolah';

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Absensi Guru');
    $sheet->fromArray([
      ['Rekap Absensi Guru — ' . $namaSekolah],
      [$data['labelPeriode']],
      [],
      ['Tanggal', 'Nama PTK', 'Jam Masuk', 'Jarak Masuk (m)', 'Jam Pulang', 'Jarak Pulang (m)', 'Status', 'Lokasi Palsu'],
    ], null, 'A1');

    $nomorBaris = 5;
    foreach ($data['baris'] as $r) {
      $absen = $r['absen'];
      $sheet->fromArray([[
        $absen?->tanggal->format('Y-m-d') ?? $data['tanggal']->format('Y-m-d'),
        $r['ptk']?->nama_ptk ?? '-',
        $absen?->jam_masuk ? substr($absen->jam_masuk, 0, 5) : '-',
        $absen?->jarak_masuk_meter,
        $absen?->jam_pulang ? substr($absen->jam_pulang, 0, 5) : '-',
        $absen?->jarak_pulang_meter,
        self::labelStatus($absen, $r['libur'] ?? null),
        $absen?->adaLokasiPalsu() ? 'Ya' : '-',
      ]], null, 'A' . $nomorBaris);
      $nomorBaris++;
    }

    $sheet->getStyle('A4:H4')->getFont()->setBold(true);
    foreach (range('A', 'H') as $kolom) {
      $sheet->getColumnDimension($kolom)->setAutoSize(true);
    }

    $namaFile = 'rekap-absensi-guru-' . ($data['mode'] === 'bulan'
      ? $data['bulan']->format('Y-m')
      : $data['tanggal']->format('Y-m-d')) . '.xlsx';

    return response()->streamDownload(function () use ($spreadsheet) {
      $writer = new XlsxWriter($spreadsheet);
      $writer->save('php://output');
    }, $namaFile, [
      'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      'Cache-Control' => 'max-age=0',
    ]);
  }
}
