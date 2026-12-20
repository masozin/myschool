<?php

namespace App\Http\Controllers;

use App\Models\MapelDapodikRef;
use App\Models\MapelMaster;
use App\Models\Sekolah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Halaman Pemetaan Mapel Dapodik (Admin + Operator Sekolah).
 *
 * Daftar mata pelajaran Dapodik (dari agen sinkron, tabel
 * tabel_mapel_dapodik_ref) dipasangkan ke master mapel MySchool:
 * pasangan disimpan sebagai kode_dapodik di master. Sesudah
 * terpetakan, sinkron pembelajaran mencocokkan lewat kode -
 * nama mapel MySchool bebas berbeda dari nama nasional Dapodik.
 */
class MapelDapodikController extends Controller
{
  private function pastikanAdmin(): void
  {
    // Pemetaan adalah pekerjaan sinkron (operator sehari-hari), bukan
    // pengubahan isi master - dibuka untuk Admin + Operator Sekolah.
    if (!Auth::user()->hasAnyRole(['Admin', 'Operator Sekolah'])) {
      abort(403, 'Anda tidak memiliki akses ke fitur ini.');
    }
  }

  /** Master yang terlihat: global (sekolah_id null) + milik sekolah terpilih. */
  private function masterTerlihat(?int $sekolahId)
  {
    return MapelMaster::where(fn ($q) => $q->whereNull('sekolah_id')
        ->orWhere('sekolah_id', $sekolahId))
      ->orderBy('nama')
      ->get(['id', 'nama', 'nama_singkat', 'kode_dapodik', 'sekolah_id']);
  }

  public function index(Request $request)
  {
    $this->pastikanAdmin();

    // Nama sekolah ada di relasi detail (nama_sekolah), bukan kolom tabel_sekolah.
    $sekolahList = Sekolah::with('detailTerbaru')->get()
      ->map(fn ($s) => (object) [
        'id'   => $s->id,
        'nama' => $s->detailTerbaru?->nama_sekolah ?? ('Sekolah #' . $s->id),
      ])
      ->sortBy('nama')
      ->values();
    $sekolahId = $request->integer('sekolah_id')
      ?: MapelDapodikRef::orderBy('sekolah_id')->value('sekolah_id')
      ?: $sekolahList->first()?->id;

    $masters = $this->masterTerlihat($sekolahId);
    $masterByKode = $masters->filter(fn ($m) => $m->kode_dapodik)
      ->keyBy(fn ($m) => (int) $m->kode_dapodik);

    // Katalog Dapodik ribuan baris: bawaan hanya yang terpakai di
    // pembelajaran; ?semua=1 menampilkan semuanya, ?cari= menyaring nama.
    $tampilSemua = $request->boolean('semua');
    $cari = trim((string) $request->query('cari', ''));
    $refs = MapelDapodikRef::where('sekolah_id', $sekolahId)
      ->when(!$tampilSemua && $cari === '', fn ($q) => $q->where('dipakai', true))
      ->when($cari !== '', fn ($q) => $q->where('nama', 'like', '%' . $cari . '%'))
      ->orderByDesc('dipakai')
      ->orderBy('nama')
      ->get()
      ->map(function ($ref) use ($masterByKode, $masters) {
        $ref->master_terpetakan = $masterByKode->get((int) $ref->kode_dapodik);
        // Guru Kelas SD/MI/SLB (400200000) bukan mata pelajaran: itu
        // wadah tugas wali kelas di Dapodik dan ditangani khusus saat
        // sinkron, jadi tidak boleh dipetakan ke master mana pun.
        $ref->tidak_perlu_petakan = (int) $ref->kode_dapodik === 400200000;
        $ref->saran_master_id = ($ref->master_terpetakan || $ref->tidak_perlu_petakan)
          ? null
          : $this->saranMaster($ref->nama, $masters);
        return $ref;
      });

    return view('content.mapel-master.dapodik',
      compact('refs', 'masters', 'sekolahList', 'sekolahId', 'tampilSemua', 'cari'));
  }

  public function petakan(Request $request)
  {
    $this->pastikanAdmin();

    $data = $request->validate([
      'sekolah_id'      => 'required|integer',
      'kode_dapodik'    => 'required|integer',
      'mapel_master_id' => 'required|integer',
    ]);

    if ((int) $data['kode_dapodik'] === 400200000) {
      return back()->with('error',
        'Guru Kelas SD/MI/SLB bukan mata pelajaran dan tidak perlu dipetakan.');
    }
    $ref = MapelDapodikRef::where('sekolah_id', $data['sekolah_id'])
      ->where('kode_dapodik', $data['kode_dapodik'])
      ->firstOrFail();
    $master = $this->masterTerlihat((int) $data['sekolah_id'])
      ->firstWhere('id', (int) $data['mapel_master_id']);
    if (!$master) {
      return back()->with('error', 'Master mapel tidak ditemukan.');
    }
    $bentrok = MapelMaster::where('kode_dapodik', $data['kode_dapodik'])
      ->where('id', '!=', $master->id)
      ->first();
    if ($bentrok) {
      return back()->with('error', 'Kode Dapodik ' . $data['kode_dapodik']
        . ' sudah dipakai master "' . $bentrok->nama . '". Lepas dulu dari sana.');
    }

    $master->update(['kode_dapodik' => (int) $data['kode_dapodik']]);

    return back()->with('success', '"' . $ref->nama . '" terpetakan ke "' . $master->nama . '".');
  }

  public function lepas(Request $request)
  {
    $this->pastikanAdmin();

    $data = $request->validate([
      'mapel_master_id' => 'required|integer',
    ]);
    $master = MapelMaster::findOrFail($data['mapel_master_id']);
    $master->update(['kode_dapodik' => null]);

    return back()->with('success', 'Pemetaan "' . $master->nama . '" dilepas.');
  }

  /**
   * Saran master untuk satu nama Dapodik: kemiripan nama sesudah
   * dinormalkan (huruf kecil, akhiran "dan Budi Pekerti" dibuang).
   * Mengembalikan id master terbaik bila cukup mirip, selain itu null.
   */
  private function saranMaster(string $namaDapodik, $masters): ?int
  {
    $target = $this->normalNama($namaDapodik);
    $terbaik = null;
    $skorTerbaik = 0;
    foreach ($masters as $m) {
      if ($m->kode_dapodik) {
        continue; // sudah terpetakan ke kode lain
      }
      $kandidat = $this->normalNama($m->nama);
      similar_text($target, $kandidat, $persen);
      if (str_contains($target, $kandidat) || str_contains($kandidat, $target)) {
        $persen = max($persen, 85);
      }
      if ($persen > $skorTerbaik) {
        $skorTerbaik = $persen;
        $terbaik = $m->id;
      }
    }

    return $skorTerbaik >= 55 ? $terbaik : null;
  }

  private function normalNama(?string $nama): string
  {
    $n = mb_strtolower(trim((string) $nama));
    $n = str_replace([',', '.'], '', $n);
    $n = preg_replace('/\s+/', ' ', $n) ?? $n;

    return trim(preg_replace('/\s+dan budi pekerti$/', '', $n) ?? $n);
  }
}
