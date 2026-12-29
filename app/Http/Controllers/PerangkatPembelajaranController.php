<?php

namespace App\Http\Controllers;

use App\Models\AiPengaturan;
use App\Models\CapaianPembelajaran;
use App\Models\JadwalPelajaran;
use App\Models\Pengampu;
use App\Models\PerangkatMingguTidakEfektif;
use App\Models\PerangkatRencana;
use App\Models\Ptk;
use App\Models\RaporFinalisasiRombel;
use App\Models\RaporNilaiAkhir;
use App\Models\RaporPenilaian;
use App\Models\RaporTargetCapaian;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Support\GeminiAi;
use App\Support\KonteksSekolah;
use App\Support\KopSekolah;
use App\Support\MingguEfektif;
use App\Support\TeksCapaian;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Perangkat Pembelajaran: ATP, Prota, Prosem, rincian
 * minggu efektif (tahap 1), serta rencana pembelajaran
 * mendalam dan asesmen per TP (tahap 2). Satuan kerjanya
 * satu pengampu (rombel + mata pelajaran) pada semester
 * sesi. Rencana menempel pada TP bank rapor yang sama,
 * dan asesmennya dapat dijadikan penilaian sumatif
 * pengampu ini dari halaman perangkat.
 *
 * TP yang disusun di sini adalah baris bank target capaian
 * rapor yang sama (rapor_target_capaian per sekolah +
 * mapel master + tingkat + semester_ke), jadi TP ATP
 * langsung menjadi TP di Input Nilai Rapor, bukan TP
 * dobel yang terpisah. Bank itu tidak terikat tahun
 * pelajaran, sehingga TP dipakai ulang tahun berikutnya
 * dan guru menyesuaikannya bila berubah.
 *
 * Akses: guru hanya pengampunya sendiri dan hanya ia yang
 * mengubah; operator dan kepala sekolah melihat semua
 * pengampu sekolahnya; Admin melihat sekolah konteksnya.
 * Orang tua ditolak rute. Semester sesi yang terkunci
 * hanya lihat dan cetak.
 */
class PerangkatPembelajaranController extends Controller
{
  /** Daftar pengampu yang boleh dibuka pengguna. */
  public function index()
  {
    $semester = $this->semesterSesi();
    $sekolahId = KonteksSekolah::idAktif();
    $pengampu = collect();

    if ($semester && $sekolahId) {
      $query = Pengampu::with(['rombel', 'mapping.masterMapel', 'ptk'])
        ->where('sekolah_id', $sekolahId)
        ->where('semester_id', $semester->id);
      if ($this->hanyaPengampuSendiri()) {
        $query->whereIn('ptk_id', $this->ptkSaya());
      }
      $pengampu = $query->get()
        ->sortBy(fn ($p) => ($p->rombel?->nama_rombel ?? '') . $p->namaMapelTampil())
        ->values();
    }

    return view('content.perangkat-pembelajaran.index', [
      'semester' => $semester,
      'pengampu' => $pengampu,
      'sekolahId' => $sekolahId,
    ]);
  }

  /** Halaman perangkat satu pengampu: ATP, Prota, Prosem, minggu efektif. */
  public function show(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId);
    $tab = (string) $request->query('tab', 'atp');
    if (!in_array($tab, ['atp', 'prota', 'prosem', 'minggu', 'rencana'], true)) {
      $tab = 'atp';
    }

    return view('content.perangkat-pembelajaran.show', $konteks + [
      'tab' => $tab,
      'aiSiap' => AiPengaturan::ambil($konteks['pengampu']->sekolah_id)?->siap() ?? false,
    ]);
  }

  /** Tambah TP manual ke bank TP rapor. */
  public function storeTp(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $data = $request->validate([
      'teks' => ['required', 'string', 'max:160'],
      'elemen' => ['nullable', 'string', 'max:120'],
      'capaian_pembelajaran_id' => ['nullable', 'integer'],
      'semester_ke' => ['required', 'integer', 'in:1,2'],
      'alokasi_jam' => ['nullable', 'integer', 'min:0', 'max:500'],
    ]);

    $teks = TeksCapaian::bersihkan($data['teks']);
    if ($teks === '') {
      return $this->galat('Teks TP kosong sesudah dibersihkan. Tulis frasa tujuannya.');
    }
    $cp = $this->cpSah($konteks, $data['capaian_pembelajaran_id'] ?? null);
    if (($data['capaian_pembelajaran_id'] ?? null) && !$cp) {
      return $this->galat('CP yang dipilih tidak cocok dengan mata pelajaran dan fase ini.');
    }

    $tp = RaporTargetCapaian::create([
      'sekolah_id' => $konteks['pengampu']->sekolah_id,
      'mapel_master_id' => $konteks['master']->id,
      'tingkat' => $konteks['tingkat'],
      'semester_ke' => (int) $data['semester_ke'],
      'teks' => $teks,
      'elemen' => $cp?->elemen ?? ($data['elemen'] ?? null),
      'capaian_pembelajaran_id' => $cp?->id,
      'alokasi_jam' => (int) ($data['alokasi_jam'] ?? 0),
      'urutan' => $this->urutanBerikutnya($konteks, (int) $data['semester_ke']),
    ]);

    return response()->json([
      'ok' => true,
      'message' => 'TP tersimpan dan langsung tersedia di Input Nilai Rapor.',
      'tp_id' => $tp->id,
    ]);
  }

  /** Ubah teks, elemen, dan alokasi jam TP. */
  public function updateTp(Request $request, int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    if ($galat = $this->galatKunciRapor($konteks, $tp, 'mengubah TP')) {
      return $this->galat($galat);
    }
    $data = $request->validate([
      'teks' => ['required', 'string', 'max:160'],
      'elemen' => ['nullable', 'string', 'max:120'],
      'alokasi_jam' => ['nullable', 'integer', 'min:0', 'max:500'],
    ]);
    $teks = TeksCapaian::bersihkan($data['teks']);
    if ($teks === '') {
      return $this->galat('Teks TP kosong sesudah dibersihkan. Tulis frasa tujuannya.');
    }
    if ($teks !== $tp->teks
      && RaporPenilaian::where('target_id', $tp->id)->exists()) {
      return $this->galat(
        'Teks TP ini sudah dipakai penilaian sumatif, jadi tidak diubah dari sini '
        . 'agar deskripsi rapor tidak basi. Ubah lewat Kelola Target di Input Nilai Rapor; '
        . 'alokasi jam tetap dapat diubah di sini.'
      );
    }
    $tp->update([
      'teks' => $teks,
      'elemen' => ($data['elemen'] ?? null) ?: $tp->elemen,
      'alokasi_jam' => (int) ($data['alokasi_jam'] ?? $tp->alokasi_jam),
    ]);

    return response()->json(['ok' => true, 'message' => 'TP diperbarui.']);
  }

  /** Hapus TP yang belum dipakai penilaian sumatif. */
  public function destroyTp(int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    if ($galat = $this->galatKunciRapor($konteks, $tp, 'menghapus TP')) {
      return $this->galat($galat);
    }
    if (RaporPenilaian::where('target_id', $tp->id)->exists()) {
      return $this->galat(
        'TP ini sudah dipakai penilaian sumatif di Input Nilai Rapor, jadi tidak bisa dihapus. '
        . 'Hapus atau ganti penilaian pemakainya dulu.'
      );
    }
    $tp->delete();

    return response()->json(['ok' => true, 'message' => 'TP dihapus.']);
  }

  /** Pindah TP antar semester pada Prota. */
  public function pindahSemesterTp(Request $request, int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    $data = $request->validate([
      'semester_ke' => ['required', 'integer', 'in:1,2'],
    ]);
    if ((int) $data['semester_ke'] === (int) $tp->semester_ke) {
      return response()->json(['ok' => true, 'message' => 'TP sudah berada di semester itu.']);
    }
    if (RaporPenilaian::where('target_id', $tp->id)->exists()) {
      return $this->galat(
        'TP ini sudah dipakai penilaian sumatif, jadi tidak bisa dipindah semester. '
        . 'Penilaiannya akan kehilangan TP-nya.'
      );
    }
    $tp->update([
      'semester_ke' => (int) $data['semester_ke'],
      'prosem_minggu' => null,
      'urutan' => $this->urutanBerikutnya($konteks, (int) $data['semester_ke']),
    ]);

    return response()->json([
      'ok' => true,
      'message' => 'TP dipindah ke semester ' . ((int) $data['semester_ke'] === 1 ? 'Ganjil' : 'Genap') . '.',
    ]);
  }

  /** Jadwalkan TP pada minggu Prosem, atau kosongkan jadwalnya. */
  public function jadwalkanTp(Request $request, int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    $data = $request->validate([
      'minggu' => ['nullable', 'date_format:Y-m-d'],
    ]);

    if (empty($data['minggu'])) {
      $tp->update(['prosem_minggu' => null]);

      return response()->json(['ok' => true, 'message' => 'Jadwal TP dikosongkan.']);
    }

    $senin = Carbon::parse($data['minggu'])->startOfWeek(Carbon::MONDAY);
    $mingguSah = collect($konteks['mingguEfektif'][(int) $tp->semester_ke]['minggu'])
      ->first(fn ($m) => $m['mulai']->format('Y-m-d') === $senin->format('Y-m-d'));
    if (!$mingguSah) {
      return $this->galat('Minggu yang dipilih berada di luar semester TP ini.');
    }
    $tp->update(['prosem_minggu' => $senin->format('Y-m-d')]);

    return response()->json([
      'ok' => true,
      'message' => $mingguSah['efektif']
        ? 'TP terjadwal pada minggu itu.'
        : 'TP terjadwal, tetapi minggu itu tidak efektif. Periksa rincian minggu efektif.',
    ]);
  }

  /** Urutkan ulang TP satu semester sesuai daftar id kiriman. */
  public function urutanTp(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $data = $request->validate([
      'semester_ke' => ['required', 'integer', 'in:1,2'],
      'ids' => ['required', 'array'],
      'ids.*' => ['integer'],
    ]);
    $sah = $konteks['tp'][(int) $data['semester_ke']]->pluck('id')->all();
    $urutan = 0;
    foreach ($data['ids'] as $id) {
      if (!in_array((int) $id, $sah, true)) {
        continue;
      }
      RaporTargetCapaian::whereKey((int) $id)->update(['urutan' => $urutan++]);
    }

    return response()->json(['ok' => true, 'message' => 'Urutan TP tersimpan.']);
  }

  /**
   * Draf TP dari satu elemen CP memakai AI sekolah.
   * Hasilnya hanya draf bercentang di halaman guru, tidak
   * langsung tersimpan. Nama siswa tidak dikirim.
   */
  public function aiTp(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $data = $request->validate([
      'capaian_pembelajaran_id' => ['required', 'integer'],
    ]);
    $cp = $this->cpSah($konteks, (int) $data['capaian_pembelajaran_id']);
    if (!$cp) {
      return $this->galat('CP yang dipilih tidak cocok dengan mata pelajaran dan fase ini.');
    }
    if (trim((string) $cp->teks) === '' || trim((string) $cp->teks) === '-') {
      return $this->galat('Elemen ini tidak mempunyai capaian pada fase ini, jadi tidak ada yang dipecah.');
    }
    $ai = AiPengaturan::ambil($konteks['pengampu']->sekolah_id);
    if (!$ai || !$ai->siap()) {
      return $this->galat('AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator, atau tulis TP manual.');
    }

    try {
      $draf = GeminiAi::susunTpDariCp(
        $ai->kunci_api,
        $ai->model,
        $konteks['master']->nama,
        $konteks['fase'],
        trim($cp->elemen . ($cp->subelemen ? ' - ' . $cp->subelemen : '')),
        $cp->teks,
        $konteks['tingkat']
      );
    } catch (\Throwable $e) {
      return $this->galat($e->getMessage());
    }

    return response()->json([
      'ok' => true,
      'message' => 'Draf TP siap. Centang yang dipakai, sesuaikan, lalu terapkan.',
      'items' => collect($draf)->map(fn ($teks) => [
        'teks' => $teks,
        'elemen' => $cp->elemen,
        'capaian_pembelajaran_id' => $cp->id,
      ])->all(),
    ]);
  }

  /** Terapkan draf TP terpilih dari modal AI. */
  public function terapkanAiTp(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $mentah = (string) $request->input('items_json', '');
    $items = json_decode($mentah, true);
    if (!is_array($items) || $items === []) {
      return $this->galat(
        'Daftar draf terpilih tidak terbaca (diterima ' . strlen($mentah) . ' karakter). Coba lagi.'
      );
    }
    $semesterKe = (int) $request->input('semester_ke', $konteks['semesterKe']);
    if (!in_array($semesterKe, [1, 2], true)) {
      return $this->galat('Semester tujuan tidak dikenal.');
    }

    $tersimpan = 0;
    $dilewati = 0;
    $teksAda = $konteks['tp'][$semesterKe]->pluck('teks')->all();
    foreach ($items as $item) {
      $teks = TeksCapaian::bersihkan((string) ($item['teks'] ?? ''));
      if ($teks === '' || in_array($teks, $teksAda, true)) {
        $dilewati++;
        continue;
      }
      $cp = $this->cpSah($konteks, isset($item['capaian_pembelajaran_id'])
        ? (int) $item['capaian_pembelajaran_id']
        : null);
      RaporTargetCapaian::create([
        'sekolah_id' => $konteks['pengampu']->sekolah_id,
        'mapel_master_id' => $konteks['master']->id,
        'tingkat' => $konteks['tingkat'],
        'semester_ke' => $semesterKe,
        'teks' => mb_substr($teks, 0, 160),
        'elemen' => $cp?->elemen ?? (($item['elemen'] ?? null) ?: null),
        'capaian_pembelajaran_id' => $cp?->id,
        'alokasi_jam' => 0,
        'urutan' => $this->urutanBerikutnya($konteks, $semesterKe) + $tersimpan,
      ]);
      $teksAda[] = $teks;
      $tersimpan++;
    }
    if ($tersimpan === 0) {
      return $this->galat('Tidak ada draf yang diterapkan. TP yang sama persis sudah ada di bank.');
    }

    return response()->json([
      'ok' => true,
      'message' => "{$tersimpan} TP diterapkan dari draf AI"
        . ($dilewati > 0 ? " ({$dilewati} dilewati karena kosong atau sudah ada)" : '')
        . '. Atur alokasi jamnya di Prota.',
    ]);
  }

  /**
   * Simpan rencana pembelajaran satu TP. Semua bagian
   * kosong berarti rencananya dihapus, supaya tidak ada
   * rencana kosong yang tampil seolah sudah disusun.
   */
  public function storeRencana(Request $request, int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    $data = $request->validate([
      'tujuan' => ['nullable', 'string', 'max:2000'],
      'profil_lulusan' => ['nullable', 'string', 'max:500'],
      'kegiatan_awal' => ['nullable', 'string', 'max:5000'],
      'kegiatan_inti' => ['nullable', 'string', 'max:5000'],
      'kegiatan_penutup' => ['nullable', 'string', 'max:5000'],
      'asesmen_bentuk' => ['nullable', 'string', 'max:120'],
      'asesmen_teks' => ['nullable', 'string', 'max:5000'],
      'rubrik' => ['nullable', 'string', 'max:5000'],
    ]);

    $isi = [];
    foreach ([
      'tujuan', 'profil_lulusan', 'kegiatan_awal',
      'kegiatan_inti', 'kegiatan_penutup',
      'asesmen_bentuk', 'asesmen_teks', 'rubrik',
    ] as $kolom) {
      $nilai = trim((string) ($data[$kolom] ?? ''));
      $isi[$kolom] = $nilai !== '' ? $nilai : null;
    }
    if (implode('', array_map(fn ($v) => (string) $v, $isi)) === '') {
      PerangkatRencana::where('target_id', $tp->id)->delete();

      return response()->json([
        'ok' => true,
        'message' => 'Rencana dikosongkan. TP ini belum mempunyai rencana pembelajaran.',
      ]);
    }

    PerangkatRencana::updateOrCreate(
      ['target_id' => $tp->id],
      $isi + ['dibuat_oleh' => Auth::id()]
    );

    return response()->json([
      'ok' => true,
      'message' => 'Rencana pembelajaran tersimpan untuk TP ini.',
    ]);
  }

  /** Hapus rencana pembelajaran satu TP. */
  public function destroyRencana(int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    PerangkatRencana::where('target_id', $tp->id)->delete();

    return response()->json([
      'ok' => true,
      'message' => 'Rencana pembelajaran TP ini dihapus.',
    ]);
  }

  /**
   * Draf rencana pembelajaran dari satu TP memakai AI
   * sekolah. Hasilnya hanya draf di halaman guru, tidak
   * langsung tersimpan. Nama siswa tidak dikirim.
   */
  public function aiRencana(int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    $ai = AiPengaturan::ambil($konteks['pengampu']->sekolah_id);
    if (!$ai || !$ai->siap()) {
      return $this->galat('AI belum diaktifkan untuk sekolah ini. Hubungi Admin/Operator, atau tulis rencana manual.');
    }

    try {
      $draf = GeminiAi::susunRencanaDariTp(
        $ai->kunci_api,
        $ai->model,
        $konteks['master']->nama,
        $konteks['fase'],
        $konteks['tingkat'],
        (string) ($tp->elemen ?? ''),
        (string) ($tp->capaianPembelajaran?->teks ?? ''),
        $tp->teks,
        (int) $tp->alokasi_jam
      );
    } catch (\Throwable $e) {
      return $this->galat($e->getMessage());
    }

    return response()->json([
      'ok' => true,
      'message' => 'Draf rencana siap. Periksa dan ubah seperlunya, lalu simpan.',
      'rencana' => $draf,
    ]);
  }

  /**
   * Jadikan asesmen rencana TP ini penilaian sumatif
   * pengampu ini, dengan batas dan bobot pilihan guru.
   * Aturan nilai rapor tidak berubah: penilaian yang
   * terbentuk sama persis dengan penilaian yang dibuat
   * dari Input Nilai Rapor, dan sesudah itu dikelola
   * dari sana.
   */
  public function buatPenilaianDariAsesmen(Request $request, int $pengampuId, int $tpId)
  {
    $konteks = $this->konteks($pengampuId, true);
    $tp = $this->tpSah($konteks, $tpId);
    if ((int) $tp->semester_ke !== (int) $konteks['semesterKe']) {
      return $this->galat(
        'TP ini untuk semester lain, jadi penilaiannya dibuat saat semester itu berjalan. '
        . 'Rencana dan asesmennya tetap tersimpan di sini.'
      );
    }
    $rencana = PerangkatRencana::where('target_id', $tp->id)->first();
    if (!$rencana || !$rencana->asesmenTerisi()) {
      return $this->galat(
        'Asesmen TP ini belum ditulis. Isi bentuk atau uraian asesmen pada rencana, '
        . 'simpan, lalu buat penilaian sumatifnya.'
      );
    }
    if ($galat = $this->galatKunciRapor($konteks, $tp, 'membuat penilaian sumatif')) {
      return $this->galat($galat);
    }
    $pengampu = $konteks['pengampu'];
    if (RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->where('target_id', $tp->id)->exists()) {
      return $this->galat(
        'TP ini sudah mempunyai penilaian sumatif di kelas ini. '
        . 'Kelola batas, bobot, dan nilainya dari Input Nilai Rapor.'
      );
    }
    $data = $request->validate([
      'batas' => ['required', 'numeric', 'min:0', 'max:100'],
      'bobot' => ['required', 'numeric', 'min:0.01', 'max:100'],
    ]);

    RaporPenilaian::create([
      'sekolah_id' => $pengampu->sekolah_id,
      'semester_id' => $pengampu->semester_id,
      'pengampu_id' => $pengampu->id,
      'target_id' => $tp->id,
      'target_teks' => $tp->teks,
      'batas' => $data['batas'],
      'bobot' => $data['bobot'],
      'urutan' => RaporPenilaian::where('pengampu_id', $pengampu->id)->count(),
    ]);

    return response()->json([
      'ok' => true,
      'message' => 'Penilaian sumatif TP ini terbentuk. Kolom nilainya sudah ada di Input Nilai Rapor.',
    ]);
  }

  /** Tandai satu minggu tidak efektif secara manual beserta alasannya. */
  public function tandaiMingguManual(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId);
    if (!$konteks['bisaTandaiMinggu']) {
      return $this->galat('Hanya guru pengampu atau operator sekolah ini yang dapat menandai minggu.', 403);
    }
    if ($konteks['terkunci']) {
      return $this->galat('Semester ini terkunci, datanya hanya dapat dilihat dan dicetak.', 403);
    }
    $data = $request->validate([
      'semester_ke' => ['required', 'integer', 'in:1,2'],
      'tanggal_mulai' => ['required', 'date_format:Y-m-d'],
      'alasan' => ['required', 'string', 'max:255'],
    ]);
    $senin = Carbon::parse($data['tanggal_mulai'])->startOfWeek(Carbon::MONDAY);
    $sah = collect($konteks['mingguEfektif'][(int) $data['semester_ke']]['minggu'])
      ->contains(fn ($m) => $m['mulai']->format('Y-m-d') === $senin->format('Y-m-d'));
    if (!$sah) {
      return $this->galat('Minggu yang ditandai berada di luar semester itu.');
    }

    PerangkatMingguTidakEfektif::updateOrCreate(
      [
        'sekolah_id' => $konteks['pengampu']->sekolah_id,
        'tahun_pelajaran' => $konteks['semester']->tahun_pelajaran,
        'semester_ke' => (int) $data['semester_ke'],
        'tanggal_mulai' => $senin->format('Y-m-d'),
      ],
      [
        'alasan' => trim($data['alasan']),
        'dibuat_oleh' => Auth::id(),
      ]
    );

    return response()->json(['ok' => true, 'message' => 'Minggu ditandai tidak efektif.']);
  }

  /** Cabut tanda manual minggu tidak efektif. */
  public function hapusTandaMingguManual(Request $request, int $pengampuId)
  {
    $konteks = $this->konteks($pengampuId);
    if (!$konteks['bisaTandaiMinggu']) {
      return $this->galat('Hanya guru pengampu atau operator sekolah ini yang dapat menandai minggu.', 403);
    }
    if ($konteks['terkunci']) {
      return $this->galat('Semester ini terkunci, datanya hanya dapat dilihat dan dicetak.', 403);
    }
    $data = $request->validate([
      'semester_ke' => ['required', 'integer', 'in:1,2'],
      'tanggal_mulai' => ['required', 'date_format:Y-m-d'],
    ]);
    $senin = Carbon::parse($data['tanggal_mulai'])->startOfWeek(Carbon::MONDAY);
    PerangkatMingguTidakEfektif::where('sekolah_id', $konteks['pengampu']->sekolah_id)
      ->where('tahun_pelajaran', $konteks['semester']->tahun_pelajaran)
      ->where('semester_ke', (int) $data['semester_ke'])
      ->whereDate('tanggal_mulai', $senin->format('Y-m-d'))
      ->delete();

    return response()->json(['ok' => true, 'message' => 'Tanda minggu tidak efektif dicabut.']);
  }

  /**
   * Cetak PDF Prota, Prosem, rincian minggu efektif,
   * atau satu paket perangkat guru (Prota, Prosem dan
   * minggu efektif semester ini, lalu rencana
   * pembelajaran dan asesmen tiap TP semester ini).
   */
  public function cetak(Request $request, int $pengampuId, string $jenis)
  {
    if (!in_array($jenis, ['prota', 'prosem', 'minggu', 'paket'], true)) {
      abort(404);
    }
    $konteks = $this->konteks($pengampuId);
    $semesterKe = (int) $request->query('semester_ke', $konteks['semesterKe']);
    if (!in_array($semesterKe, [1, 2], true)) {
      $semesterKe = $konteks['semesterKe'];
    }

    $sekolah = Sekolah::with('detailTerbaru')->find($konteks['pengampu']->sekolah_id);
    $judul = [
      'prota' => 'Program Tahunan',
      'prosem' => 'Program Semester',
      'minggu' => 'Rincian Minggu Efektif',
      'paket' => 'Perangkat Pembelajaran',
    ][$jenis];

    $pdf = Pdf::loadView('content.perangkat-pembelajaran.cetak', $konteks + [
      'jenis' => $jenis,
      'judul' => $judul,
      'semesterKeCetak' => $semesterKe,
      'kop' => $sekolah ? KopSekolah::data($sekolah) : [],
      'kepalaSekolah' => $sekolah?->detailTerbaru?->kepala_sekolah,
      'nipKepala' => $sekolah?->detailTerbaru?->nip,
      'tanggalCetak' => Carbon::now()->locale('id')->translatedFormat('d F Y'),
      'tempatCetak' => $this->tempatCetak($sekolah),
    ])->setPaper('a4', in_array($jenis, ['minggu', 'paket'], true) ? 'portrait' : 'landscape');

    $namaBerkas = Str::slug($judul . ' ' . $konteks['master']->nama
      . ' ' . ($konteks['pengampu']->rombel?->nama_rombel ?? '')) . '.pdf';

    return $pdf->stream($namaBerkas);
  }

  /**
   * Konteks bersama halaman dan aksi satu pengampu.
   * $untukUbah true menuntut guru pengampu sendiri pada
   * semester yang tidak terkunci dan mapel bukan induk
   * payung.
   */
  private function konteks(int $pengampuId, bool $untukUbah = false): array
  {
    $semester = $this->semesterSesi();
    abort_unless($semester, 404, 'Semester aktif belum dipilih.');

    $pengampu = Pengampu::with(['rombel', 'mapping.masterMapel', 'ptk', 'semester'])
      ->findOrFail($pengampuId);
    abort_unless(
      (int) $pengampu->semester_id === (int) $semester->id,
      404,
      'Pengampu ini bukan pengampu semester yang sedang dibuka.'
    );

    $user = Auth::user();
    $sekolahKonteks = KonteksSekolah::idAktif();
    $milikSaya = in_array($pengampu->ptk_id, $this->ptkSaya(), true)
      && KonteksSekolah::sekolahIdPtk($user) === (int) $pengampu->sekolah_id;
    $bolehLihat = $milikSaya
      || ($user->hasRole('Admin') && ($sekolahKonteks === null
        || $sekolahKonteks === (int) $pengampu->sekolah_id))
      || (($user->hasAnyRole(['Operator Sekolah', 'Kepala Sekolah']))
        && $sekolahKonteks === (int) $pengampu->sekolah_id);
    abort_unless($bolehLihat, 403, 'Perangkat pembelajaran ini bukan milik sekolah Anda.');

    $master = $pengampu->mapping?->masterMapel;
    abort_unless($master, 404, 'Mata pelajaran pengampu ini belum terpetakan.');
    $tingkat = (int) ($pengampu->rombel?->tingkat ?? 1);
    $fase = $tingkat <= 2 ? 'A' : ($tingkat <= 4 ? 'B' : 'C');
    $semesterKe = strtolower((string) $semester->semester) === 'genap' ? 2 : 1;
    $terkunci = !$semester->is_active && !$semester->kunci_dibuka;
    $indukPayung = $master->indukAgama() || $master->indukSeni();
    $bisaUbah = $milikSaya && $user->hasRole('Guru') && !$terkunci && !$indukPayung;
    $bisaTandaiMinggu = $milikSaya
      || ($user->hasRole('Operator Sekolah')
        && $sekolahKonteks === (int) $pengampu->sekolah_id);

    if ($untukUbah) {
      if ($indukPayung) {
        abort(422, 'Mata pelajaran ini induk payung. Susun perangkat pada pengampu cabang agamanya atau seni yang diajarkan.');
      }
      if ($terkunci) {
        abort(403, 'Semester ini terkunci, datanya hanya dapat dilihat dan dicetak.');
      }
      abort_unless($bisaUbah, 403, 'Hanya guru pengampu mata pelajaran ini yang dapat mengubah perangkatnya.');
    }

    // CP resmi mapel ini pada fase tingkat rombel.
    $cp = collect();
    if (Schema::hasTable('capaian_pembelajaran')) {
      $cp = CapaianPembelajaran::where('mapel_master_id', $master->id)
        ->where('fase', $fase)
        ->orderBy('urutan')
        ->get();
    }

    // TP bank rapor kedua semester tahun ini, beserta
    // rencana pembelajarannya bila tabel tahap 2 sudah
    // ada. Sebelum migrasi jalan, halaman tetap terbuka
    // tanpa rencana.
    $adaRencana = Schema::hasTable('perangkat_rencana');
    $tp = [1 => collect(), 2 => collect()];
    foreach ([1, 2] as $ke) {
      $tp[$ke] = RaporTargetCapaian::with(
        $adaRencana
          ? ['capaianPembelajaran', 'rencana']
          : ['capaianPembelajaran']
      )
        ->where('sekolah_id', $pengampu->sekolah_id)
        ->where('mapel_master_id', $master->id)
        ->where('tingkat', $tingkat)
        ->where('semester_ke', $ke)
        ->orderBy('urutan')->orderBy('id')
        ->get();
    }
    $terpakaiPenilaian = RaporPenilaian::whereIn(
      'target_id',
      $tp[1]->pluck('id')->merge($tp[2]->pluck('id'))->all()
    )->pluck('target_id')->map(fn ($id) => (int) $id)->all();

    // Penilaian sumatif pengampu ini per TP, untuk tanda
    // asesmen rencana yang sudah menjadi penilaian.
    $penilaianPengampu = RaporPenilaian::where('pengampu_id', $pengampu->id)
      ->pluck('id', 'target_id')
      ->map(fn ($id) => (int) $id)
      ->all();

    // Isi rencana tiap TP untuk modal halaman perangkat.
    $rencanaTp = [];
    foreach ($tp[1]->merge($tp[2]) as $t) {
      $rencana = $t->relationLoaded('rencana') ? $t->rencana : null;
      $rencanaTp[$t->id] = [
        'teks' => $t->teks,
        'semester_ke' => (int) $t->semester_ke,
        'rencana' => $rencana ? $rencana->only([
          'tujuan', 'profil_lulusan', 'kegiatan_awal',
          'kegiatan_inti', 'kegiatan_penutup',
          'asesmen_bentuk', 'asesmen_teks', 'rubrik',
        ]) : null,
        'penilaian' => isset($penilaianPengampu[$t->id]),
      ];
    }

    // Jam pelajaran mingguan dari jadwal, dan minggu
    // efektif kedua semester.
    $jpPerHari = [1 => [], 2 => []];
    $jpPerkiraan = [1 => false, 2 => false];
    foreach ([1, 2] as $ke) {
      [$jpPerHari[$ke], $jpPerkiraan[$ke]] = $this->jpPerHari(
        $pengampu,
        $semester,
        $ke,
        $semesterKe
      );
    }
    $mingguEfektif = [];
    foreach ([1, 2] as $ke) {
      $mingguEfektif[$ke] = MingguEfektif::hitung(
        (int) $pengampu->sekolah_id,
        (string) $semester->tahun_pelajaran,
        $ke,
        $jpPerHari[$ke]
      );
    }

    // Peringatan Prosem semester sesi.
    $peringatan = [];
    $totalAlokasi = (int) $tp[$semesterKe]->sum('alokasi_jam');
    $jamTersedia = (int) $mingguEfektif[$semesterKe]['total_jam_tersedia'];
    if ($jamTersedia > 0 && $totalAlokasi > $jamTersedia) {
      $peringatan[] = "Alokasi jam TP semester ini {$totalAlokasi} jam, melebihi jam tersedia "
        . "{$jamTersedia} jam dari minggu efektif. Kurangi alokasi atau pindah TP ke semester lain.";
    }
    $belumTerjadwal = $tp[$semesterKe]->filter(fn ($t) => !$t->prosem_minggu)->count();
    if ($tp[$semesterKe]->isNotEmpty() && $belumTerjadwal > 0) {
      $peringatan[] = "{$belumTerjadwal} TP semester ini belum terjadwal pada minggu Prosem.";
    }
    $mingguTidakEfektif = collect($mingguEfektif[$semesterKe]['minggu'])
      ->filter(fn ($m) => !$m['efektif'])
      ->map(fn ($m) => $m['mulai']->format('Y-m-d'))
      ->all();
    $diMingguTidakEfektif = $tp[$semesterKe]
      ->filter(fn ($t) => $t->prosem_minggu
        && in_array($t->prosem_minggu->format('Y-m-d'), $mingguTidakEfektif, true))
      ->count();
    if ($diMingguTidakEfektif > 0) {
      $peringatan[] = "{$diMingguTidakEfektif} TP terjadwal pada minggu yang tidak efektif.";
    }
    if ($jpPerkiraan[$semesterKe]) {
      $peringatan[] = 'Jadwal pelajaran mata pelajaran ini belum ada, jadi jam tersedia belum dapat dihitung dari jadwal.';
    }

    return [
      'pengampu' => $pengampu,
      'master' => $master,
      'semester' => $semester,
      'semesterKe' => $semesterKe,
      'tingkat' => $tingkat,
      'fase' => $fase,
      'cp' => $cp,
      'tp' => $tp,
      'terpakaiPenilaian' => $terpakaiPenilaian,
      'penilaianPengampu' => $penilaianPengampu,
      'rencanaTp' => $rencanaTp,
      'mingguEfektif' => $mingguEfektif,
      'jpPerkiraan' => $jpPerkiraan,
      'peringatan' => $peringatan,
      'bisaUbah' => $bisaUbah,
      'bisaTandaiMinggu' => $bisaTandaiMinggu,
      'terkunci' => $terkunci,
      'indukPayung' => $indukPayung,
      'milikSaya' => $milikSaya,
    ];
  }

  /**
   * Jam pelajaran per hari ISO dari jadwal pengampu pada
   * semester ke-$ke. Semester lain memakai pengampu mapel
   * dan tingkat yang sama bila sudah ada; bila belum ada,
   * pola jadwal semester sesi dipakai sebagai perkiraan
   * dan ditandai.
   *
   * @return array{0: array<int, int>, 1: bool}
   */
  private function jpPerHari(
    Pengampu $pengampu,
    Semester $semesterSesi,
    int $ke,
    int $semesterKeSesi
  ): array {
    $pengampuSumber = $pengampu;
    $perkiraan = false;

    if ($ke !== $semesterKeSesi) {
      $semesterLain = Semester::where('tahun_pelajaran', $semesterSesi->tahun_pelajaran)
        ->whereRaw('LOWER(semester) = ?', [$ke === 2 ? 'genap' : 'ganjil'])
        ->first();
      $lain = null;
      if ($semesterLain) {
        $lain = Pengampu::with('rombel')
          ->where('sekolah_id', $pengampu->sekolah_id)
          ->where('semester_id', $semesterLain->id)
          ->whereHas('mapping', fn ($q) => $q->where(
            'mapel_master_id',
            $pengampu->mapping?->mapel_master_id
          ))
          ->get()
          ->first(fn ($p) => (int) ($p->rombel?->tingkat ?? 0)
            === (int) ($pengampu->rombel?->tingkat ?? 0));
      }
      if ($lain) {
        $pengampuSumber = $lain;
      } else {
        $perkiraan = true;
      }
    }

    $jp = JadwalPelajaran::where('pengampu_id', $pengampuSumber->id)
      ->where('semester_id', $pengampuSumber->semester_id)
      ->selectRaw('hari, count(*) as jml')
      ->groupBy('hari')
      ->pluck('jml', 'hari')
      ->map(fn ($jml) => (int) $jml)
      ->all();
    if ($jp === []) {
      $perkiraan = true;
    }

    return [$jp, $perkiraan];
  }

  private function semesterSesi(): ?Semester
  {
    return Semester::sessionSemester()
      ?? Semester::where('is_active', true)->first()
      ?? Semester::orderByDesc('id')->first();
  }

  /** Guru murni hanya melihat pengampunya; peran pantau melihat sekolahnya. */
  private function hanyaPengampuSendiri(): bool
  {
    $user = Auth::user();

    return !$user->hasAnyRole(['Admin', 'Operator Sekolah', 'Kepala Sekolah']);
  }

  private function ptkSaya(): array
  {
    return Ptk::where('user_id', Auth::id())->pluck('id')->all();
  }

  private function cpSah(array $konteks, ?int $cpId): ?CapaianPembelajaran
  {
    if (!$cpId) {
      return null;
    }

    return $konteks['cp']->firstWhere('id', $cpId);
  }

  private function tpSah(array $konteks, int $tpId): RaporTargetCapaian
  {
    $tp = $konteks['tp'][1]->merge($konteks['tp'][2])->firstWhere('id', $tpId);
    abort_unless($tp, 404, 'TP tidak ditemukan pada mata pelajaran dan tingkat ini.');

    return $tp;
  }

  private function urutanBerikutnya(array $konteks, int $semesterKe): int
  {
    return (int) ($konteks['tp'][$semesterKe]->max('urutan') ?? -1) + 1;
  }

  /**
   * Kunci rapor yang sama dengan modal Kelola Target:
   * TP semester sesi tidak diubah bila rombel sudah
   * finalisasi atau nilai pengampu sudah dikirim.
   * TP semester lain (rencana) bebas disusun.
   */
  private function galatKunciRapor(array $konteks, RaporTargetCapaian $tp, string $aksi): ?string
  {
    if ((int) $tp->semester_ke !== (int) $konteks['semesterKe']) {
      return null;
    }
    $pengampu = $konteks['pengampu'];
    if (RaporFinalisasiRombel::where('rombel_id', $pengampu->rombel_id)
      ->where('semester_id', $pengampu->semester_id)->exists()) {
      return "Tidak bisa {$aksi}: rombel ini sudah difinalisasi wali kelas sehingga isian rapornya terkunci.";
    }
    if (RaporNilaiAkhir::where('pengampu_id', $pengampu->id)
      ->where('status', 'final')->exists()) {
      return "Tidak bisa {$aksi}: nilai mata pelajaran ini sudah dikirim. Batalkan kirim dulu bila memang perlu.";
    }

    return null;
  }

  private function tempatCetak(?Sekolah $sekolah): string
  {
    $desa = $sekolah?->detailTerbaru?->village?->name;
    if (!$desa) {
      return '';
    }

    return Str::title(strtolower($desa));
  }

  private function galat(string $pesan, int $status = 422)
  {
    return response()->json(['ok' => false, 'message' => $pesan], $status);
  }
}
