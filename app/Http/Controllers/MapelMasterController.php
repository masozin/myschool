<?php

namespace App\Http\Controllers;

use App\Models\MapelDapodikRef;
use App\Models\MapelJenjang;
use App\Models\MapelKelompok;
use App\Models\MapelMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MapelMasterController extends Controller
{
  private function isAdmin(): bool
  {
    return Auth::user()->hasRole('Admin');
  }

  // ─── INDEX ───────────────────────────────────────────────────────────────
  public function index()
  {
    if (!$this->isAdmin()) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }

    $mapelKelompok = MapelKelompok::orderBy('urutan')->get(['id', 'nama', 'jenjang_scope']);
    return view('content.mapel-master.index', compact('mapelKelompok'));
  }

  // ─── TABLE (JSON) ─────────────────────────────────────────────────────────
  public function table()
  {
    if (!$this->isAdmin()) {
      return response()->json(['message' => 'Akses ditolak.'], 403);
    }

    // Nama Dapodik per kode + saran pemetaan (nama sama persis
    // sesudah dinormalkan) dari gabungan katalog semua sekolah:
    // kode Dapodik sama di semua sekolah. Katalog ribuan baris
    // hanya dibaca kode+namanya di server, tidak dikirim utuh.
    $namaPerKode = [];
    $kodePerNama = [];
    foreach (MapelDapodikRef::get(['kode_dapodik', 'nama']) as $ref) {
      $kode = (int) $ref->kode_dapodik;
      if ($kode === 400200000) {
        continue; // Guru Kelas bukan mata pelajaran
      }
      $namaPerKode[$kode] ??= $ref->nama;
      $kodePerNama[$this->normalNama($ref->nama)] ??= $kode;
    }
    $kodeTerpakai = MapelMaster::whereNotNull('kode_dapodik')
      ->pluck('kode_dapodik')->map(fn ($k) => (int) $k)->all();

    $mapel = MapelMaster::with(['kelompok', 'mapelJenjang', 'induk'])
      ->orderBy('mapel_kelompok_id')
      ->orderBy('nama')
      ->get()
      ->map(function ($item) use ($namaPerKode, $kodePerNama, $kodeTerpakai) {
        $saranKode = null;
        if (!$item->kode_dapodik) {
          $calon = $kodePerNama[$this->normalNama($item->nama)] ?? null;
          if ($calon && !in_array($calon, $kodeTerpakai, true)) {
            $saranKode = $calon;
          }
        }

        return [
        'id'             => $item->id,
        'nama'           => $item->nama,
        'nama_singkat'   => $item->nama_singkat,
        'nama_sub_mapel' => $item->nama_sub_mapel,
        'grup_induk'     => $item->grup_induk,
        'is_gabungan'    => (bool) $item->is_gabungan,
        'induk_id'       => $item->induk_id,
        'induk_nama'     => $item->induk?->nama,
        'is_aktif'       => $item->is_aktif,
        'kelompok_id'    => $item->kelompok?->id,
        'kelompok_kode'  => $item->kelompok?->kode,
        'kelompok_nama'  => $item->kelompok?->nama,
        'jenjang'        => $item->mapelJenjang->sortBy('jenjang')->pluck('jenjang')->values(),
        'jenjang_detail' => $item->mapelJenjang
          ->sortBy('jenjang')
          ->map(fn($j) => [
            'jenjang'       => $j->jenjang,
            'kelas_mulai'   => $j->kelas_mulai,
            'kelas_selesai' => $j->kelas_selesai,
          ])
          ->values(),
        'sekolah_id'     => $item->sekolah_id,
        'kode_dapodik'   => $item->kode_dapodik ? (int) $item->kode_dapodik : null,
        'dapodik_nama'   => $item->kode_dapodik
          ? ($namaPerKode[(int) $item->kode_dapodik] ?? null) : null,
        'saran_kode'     => $saranKode,
        'saran_nama'     => $saranKode ? ($namaPerKode[$saranKode] ?? null) : null,
        ];
      });

    return response()->json($mapel);
  }

  /** Normalisasi nama untuk saran pemetaan (sama seperti halaman pemetaan). */
  private function normalNama(?string $nama): string
  {
    $n = mb_strtolower(trim((string) $nama));
    $n = str_replace([',', '.'], '', $n);
    $n = preg_replace('/\s+/', ' ', $n) ?? $n;

    return trim(preg_replace('/\s+dan budi pekerti$/', '', $n) ?? $n);
  }

  // ─── STORE ────────────────────────────────────────────────────────────────
  public function store(Request $request)
  {
    if (!$this->isAdmin()) {
      return response()->json(['message' => 'Akses ditolak.'], 403);
    }

    $request->validate([
      'mapel_kelompok_id'       => 'required|exists:tabel_mapel_kelompok,id',
      'nama'                    => 'required|string|max:100',
      'nama_singkat'            => 'nullable|string|max:20',
      'nama_sub_mapel'          => 'nullable|string|max:100',
      'grup_induk'              => 'nullable|string|max:30',
      'is_gabungan'             => 'boolean',
      'induk_id'                => 'nullable|integer|exists:tabel_mapel_master,id',
      'is_aktif'                => 'boolean',
      'jenjang'                 => 'required|array|min:1',
      'jenjang.*.jenjang'       => 'required|string|in:SD,SMP,SMA,SMK',
      'jenjang.*.kelas_mulai'   => 'required|integer|min:1|max:12',
      'jenjang.*.kelas_selesai' => 'required|integer|min:1|max:12|gte:jenjang.*.kelas_mulai',
    ]);

    $induk = null;
    if (!$request->boolean('is_gabungan') && $request->induk_id) {
      $induk = MapelMaster::find($request->induk_id);
      if (!$induk || !$induk->is_gabungan) {
        return response()->json(['message' => 'Mapel induk yang dipilih bukan mapel gabungan.'], 422);
      }
    }

    // Transaksional: master dan baris jenjangnya satu kesatuan —
    // kegagalan di tengah tidak menyisakan master tanpa jenjang
    $mapel = DB::transaction(function () use ($request) {
      $mapel = MapelMaster::create([
        'mapel_kelompok_id' => $request->mapel_kelompok_id,
        'nama'              => $request->nama,
        'nama_singkat'      => $request->nama_singkat,
        // Mapel induk bersifat netral: sub namanya selalu kosong.
        'nama_sub_mapel'    => $request->boolean('is_gabungan') ? null : $request->nama_sub_mapel,
        // Grup cabang selalu mengikuti grup induknya.
        'grup_induk'        => $induk?->grup_induk ?? $request->grup_induk,
        'is_gabungan'       => $request->boolean('is_gabungan'),
        // Master gabungan adalah induk itu sendiri — tidak
        // menunjuk induk lain.
        'induk_id'          => $request->boolean('is_gabungan') ? null : $request->induk_id,
        'is_aktif'          => $request->boolean('is_aktif', true),
      ]);

      foreach ($request->jenjang as $j) {
        $mapel->mapelJenjang()->create($j);
      }

      return $mapel;
    });

    return response()->json([
      'message' => 'Mata pelajaran berhasil ditambahkan.',
      'data'    => $mapel->load('mapelJenjang'),
    ], 201);
  }

  // ─── UPDATE ───────────────────────────────────────────────────────────────
  public function update(Request $request, MapelMaster $mapelMaster)
  {
    if (!$this->isAdmin()) {
      return response()->json(['message' => 'Akses ditolak.'], 403);
    }

    $request->validate([
      'mapel_kelompok_id'       => 'required|exists:tabel_mapel_kelompok,id',
      'nama'                    => 'required|string|max:100',
      'nama_singkat'            => 'nullable|string|max:20',
      'nama_sub_mapel'          => 'nullable|string|max:100',
      'grup_induk'              => 'nullable|string|max:30',
      'is_gabungan'             => 'boolean',
      'induk_id'                => 'nullable|integer|exists:tabel_mapel_master,id',
      'is_aktif'                => 'boolean',
      'jenjang'                 => 'required|array|min:1',
      'jenjang.*.jenjang'       => 'required|string|in:SD,SMP,SMA,SMK',
      'jenjang.*.kelas_mulai'   => 'required|integer|min:1|max:12',
      'jenjang.*.kelas_selesai' => 'required|integer|min:1|max:12|gte:jenjang.*.kelas_mulai',
    ]);

    if ($request->induk_id && (int) $request->induk_id === (int) $mapelMaster->id) {
      return response()->json(['message' => 'Mapel tidak bisa menjadi induk bagi dirinya sendiri.'], 422);
    }

    $induk = null;
    if (!$request->boolean('is_gabungan') && $request->induk_id) {
      $induk = MapelMaster::find($request->induk_id);
      if (!$induk || !$induk->is_gabungan) {
        return response()->json(['message' => 'Mapel induk yang dipilih bukan mapel gabungan.'], 422);
      }
    }

    $mapelMaster->update([
      'mapel_kelompok_id' => $request->mapel_kelompok_id,
      'nama'              => $request->nama,
      'nama_singkat'      => $request->nama_singkat,
      // Mapel induk bersifat netral: sub namanya selalu kosong.
      'nama_sub_mapel'    => $request->boolean('is_gabungan') ? null : $request->nama_sub_mapel,
      // Grup cabang selalu mengikuti grup induknya.
      'grup_induk'        => $induk?->grup_induk ?? $request->grup_induk,
      'is_gabungan'       => $request->boolean('is_gabungan'),
      'induk_id'          => $request->boolean('is_gabungan') ? null : $request->induk_id,
      'is_aktif'          => $request->boolean('is_aktif'),
    ]);

    // Grup berantai (perintah pemilik 2026-12-09): cabang
    // selalu segrup dengan induknya — mengganti nama grup di
    // mapel gabungan memperbarui seluruh cabangnya sekaligus.
    if ($mapelMaster->is_gabungan) {
      MapelMaster::where('induk_id', $mapelMaster->id)
        ->update(['grup_induk' => $mapelMaster->grup_induk]);
    }

    $mapelMaster->mapelJenjang()->delete();
    foreach ($request->jenjang as $j) {
      $mapelMaster->mapelJenjang()->create($j);
    }

    return response()->json([
      'message' => 'Mata pelajaran berhasil diperbarui.',
      'data'    => $mapelMaster->load('mapelJenjang'),
    ]);
  }

  // ─── DESTROY ─────────────────────────────────────────────────────────────
  public function destroy(MapelMaster $mapelMaster)
  {
    if (!$this->isAdmin()) {
      return response()->json(['message' => 'Akses ditolak.'], 403);
    }

    // Master yang masih dipakai mapping tidak boleh dihapus: mapping-nya
    // akan yatim dan nama mapel pada dokumen/nilai tampil kosong.
    if ($mapelMaster->mapelMapping()->exists()) {
      return response()->json([
        'message' => 'Mapel ini masih digunakan pada mapping. Hapus mapping-nya terlebih dahulu.'
      ], 422);
    }

    $mapelMaster->mapelJenjang()->delete();
    $mapelMaster->kurikulum()->detach();
    $mapelMaster->delete();

    return response()->json(['message' => 'Mata pelajaran berhasil dihapus.']);
  }
}
