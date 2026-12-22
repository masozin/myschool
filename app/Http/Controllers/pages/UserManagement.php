<?php

namespace App\Http\Controllers\pages;

use App\Models\Ptk;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Manajemen pengguna (halaman lama contoh template, kini dijaga).
 *
 * Aturan sejak audit keamanan 2026-12-21:
 * - Rute hanya untuk Admin dan Operator Sekolah (middleware role).
 * - Admin mengelola semua pengguna.
 * - Operator hanya pengguna yang terhubung PTK di sekolahnya, dan
 *   tidak boleh menyentuh akun Admin, Kepala Sekolah, maupun
 *   Operator Sekolah (termasuk mengubah email, menghapus, reset).
 * - Membuat akun baru lewat halaman ini hanya Admin; akun guru
 *   dibuat lewat Generate Akun di modul PTK seperti biasa.
 * - Reset kata sandi menghasilkan kata sandi ACAK per akun yang
 *   ditampilkan sekali ke yang mereset, bukan kata sandi tetap.
 */
class UserManagement extends Controller
{
  private function isAdmin(): bool
  {
    return Auth::user()->hasRole('Admin');
  }

  private function sekolahAktor(): ?int
  {
    return Auth::user()->ptk->sekolah_id ?? null;
  }

  /**
   * Query pengguna dalam lingkup aktor: Admin semua, Operator hanya
   * pengguna ber-PTK di sekolahnya dan tanpa peran berkuasa.
   */
  private function queryDalamLingkup()
  {
    $query = User::query();

    if ($this->isAdmin()) {
      return $query;
    }

    $sekolahId = $this->sekolahAktor();

    return $query
      ->whereHas('ptk', fn($q) => $q
        ->where('sekolah_id', $sekolahId)
        ->whereNotIn('jabatan', Ptk::JABATAN_BERKUASA))
      ->whereDoesntHave('roles', fn($q) => $q->whereIn('name', Ptk::JABATAN_BERKUASA));
  }

  /** Boleh aktor mengubah/menghapus/mereset pengguna sasaran ini? */
  private function bolehKelola(User $sasaran): bool
  {
    if ($this->isAdmin()) {
      return true;
    }

    // Berkuasa dari jabatan, peran tambahan, ATAU peran
    // login: yang belum sinkron pun hanya Admin.
    if ($sasaran->berkuasa()) {
      return false;
    }

    $sekolahId = $this->sekolahAktor();
    $ptkSasaran = Ptk::withoutGlobalScopes()
      ->where('user_id', $sasaran->id)
      ->first();

    return $sekolahId !== null
      && $ptkSasaran !== null
      && (int) $ptkSasaran->sekolah_id === (int) $sekolahId;
  }

  private function tolak(): JsonResponse
  {
    return response()->json([
      'message' => 'Akses ditolak. Anda hanya dapat mengelola pengguna sekolah Anda, dan akun Admin/Kepala Sekolah/Operator Sekolah hanya dikelola Admin.',
    ], 403);
  }

  /**
   * Redirect to user-management view.
   */
  public function UserManagement(): View
  {
    $users = $this->queryDalamLingkup()->get();
    $userCount = $users->count();
    $verified = $users->whereNotNull('email_verified_at')->count();
    $notVerified = $users->whereNull('email_verified_at')->count();
    $usersUnique = $users->unique(['email']);
    $userDuplicates = $users->diff($usersUnique)->count();

    return view('content.laravel-example.user-management', [
      'totalUser' => $userCount,
      'verified' => $verified,
      'notVerified' => $notVerified,
      'userDuplicates' => $userDuplicates,
    ]);
  }

  /**
   * Display a listing of the resource.
   */
  public function index(Request $request): JsonResponse
  {
    $columns = [
      1 => 'id',
      2 => 'name',
      3 => 'email',
      4 => 'email_verified_at',
    ];

    $totalData = $this->queryDalamLingkup()->count();
    $totalFiltered = $totalData;

    $limit = $request->input('length');
    $start = $request->input('start');
    $order = $columns[$request->input('order.0.column')] ?? 'id';
    $dir = $request->input('order.0.dir') ?? 'desc';

    $query = $this->queryDalamLingkup();

    if (!empty($request->input('search.value'))) {
      $search = $request->input('search.value');

      $query->where(function ($q) use ($search) {
        $q->where('id', 'LIKE', "%{$search}%")
          ->orWhere('name', 'LIKE', "%{$search}%")
          ->orWhere('email', 'LIKE', "%{$search}%");
      });

      $totalFiltered = $query->count();
    }

    $users = $query->offset($start)
      ->limit($limit)
      ->orderBy($order, $dir)
      ->get();

    $data = [];
    $ids = $start;

    foreach ($users as $user) {
      $data[] = [
        'id' => $user->id,
        'fake_id' => ++$ids,
        'name' => $user->name,
        'email' => $user->email,
        'email_verified_at' => $user->email_verified_at,
      ];
    }

    return response()->json([
      'draw' => intval($request->input('draw')),
      'recordsTotal' => intval($totalData),
      'recordsFiltered' => intval($totalFiltered),
      'data' => $data,
    ]);
  }

  public function create()
  {
    //
  }

  /**
   * Simpan pengguna: ubah nama/email pengguna dalam lingkup, atau
   * buat akun baru (hanya Admin).
   */
  public function store(Request $request)
  {
    $validated = $request->validate([
      'name' => 'required|string|max:255',
      'email' => 'nullable|email|max:255',
    ]);

    if ($request->id) {
      $sasaran = User::findOrFail($request->id);

      if (!$this->bolehKelola($sasaran)) {
        return $this->tolak();
      }

      if (!empty($validated['email'])
        && User::where('email', $validated['email'])->where('id', '!=', $sasaran->id)->exists()) {
        return response()->json(['message' => 'Email sudah dipakai pengguna lain.'], 422);
      }

      $sasaran->update([
        'name' => $validated['name'],
        'email' => $validated['email'] ?? $sasaran->email,
      ]);

      return response()->json('Updated');
    }

    // Akun baru lewat halaman ini hanya Admin. Operator membuat akun
    // guru lewat Generate Akun di modul PTK (terhubung data PTK).
    if (!$this->isAdmin()) {
      return $this->tolak();
    }

    if (!empty($validated['email']) && User::where('email', $validated['email'])->exists()) {
      return response()->json(['message' => 'Email sudah dipakai pengguna lain.'], 422);
    }

    User::create([
      'name' => $validated['name'],
      'email' => $validated['email'] ?? null,
      'password' => Hash::make(Str::random(16)),
    ]);

    return response()->json('Created');
  }

  public function show($id)
  {
    //
  }

  public function edit($id): JsonResponse
  {
    $user = User::findOrFail($id);

    if (!$this->bolehKelola($user)) {
      return $this->tolak();
    }

    return response()->json($user);
  }

  public function update(Request $request, $id) {}

  public function destroy($id)
  {
    $sasaran = User::findOrFail($id);

    // Akun sendiri dan akun Admin tidak dihapus lewat halaman ini.
    if ((int) $sasaran->id === (int) Auth::id() || $sasaran->hasRole('Admin')) {
      return response()->json([
        'message' => 'Akun ini tidak dapat dihapus lewat halaman pengguna.',
      ], 403);
    }

    if (!$this->bolehKelola($sasaran)) {
      return $this->tolak();
    }

    $sasaran->delete();

    return response()->json(['message' => 'Pengguna berhasil dihapus.']);
  }

  public function resetPassword(Request $request, $id)
  {
    $type = $request->query('type', 'ptk');
    $ptk = null;

    if ($type === 'sekolah') {
      // Dari tabel sekolah (halaman khusus Admin): PTK Operator
      // Sekolah di sekolah tersebut.
      if (!$this->isAdmin()) {
        return $this->tolak();
      }
      $ptk = Ptk::withoutGlobalScopes()
        ->where('sekolah_id', $id)
        ->where('jabatan', 'Operator Sekolah')
        ->first();
    } else {
      // SekolahScope membatasi Operator ke PTK sekolahnya; Admin bebas.
      $ptk = Ptk::find($id);
    }

    if (!$ptk || !$ptk->user_id) {
      return response()->json(['message' => 'Akun login tidak ditemukan untuk data ini.'], 404);
    }

    $userAkun = User::findOrFail($ptk->user_id);

    if (!$this->bolehKelola($userAkun)) {
      return response()->json([
        'message' => 'Hanya Admin yang dapat mereset akun Admin, Kepala Sekolah, dan Operator Sekolah.',
      ], 403);
    }

    // Kata sandi acak per akun, ditampilkan sekali di respons ini
    // untuk diteruskan ke pemilik akun. Bukan kata sandi tetap yang
    // bisa ditebak siapa pun.
    $newPassword = Str::random(12);

    $userAkun->update([
      'password' => Hash::make($newPassword),
    ]);

    return response()->json([
      'message' => "Password {$ptk->nama_ptk} berhasil direset. Sampaikan kata sandi baru ini ke pemilik akun.",
      'data' => ['password' => $newPassword],
    ]);
  }
}
