<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Jetstream\HasProfilePhoto;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
  use HasApiTokens, HasRoles;

  /** Peran akun orang tua pantau Poin Siswa, terpisah dari guru. */
  public const PERAN_ORANG_TUA = 'Orang Tua';

  /**
   * Peran staf sekolah. Akun yang hanya berperan Orang
   * Tua tanpa satu pun peran ini dikunci middleware
   * OrangTuaTerbatas ke halaman pantauan anaknya saja;
   * guru yang juga orang tua tetap memakai akses
   * gurunya (peran bersifat gabungan).
   */
  public const PERAN_STAF = [
    'Admin',
    'Kepala Sekolah',
    'Operator Sekolah',
    'Guru',
    'Tata Usaha',
    'Pustakawan',
    'Bendahara',
    'Pembina Ekskul',
  ];

  /** @use HasFactory<\Database\Factories\UserFactory> */
  use HasFactory;
  use HasProfilePhoto;
  use Notifiable;
  use TwoFactorAuthenticatable;

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'name',
    'user_name',
    'email',
    'password',
    'last_login_at',
    'wajib_ganti_sandi',
    'akun_nonaktif',
    'no_hp',
  ];

  /**
   * The attributes that should be hidden for serialization.
   *
   * @var array<int, string>
   */
  protected $hidden = [
    'password',
    'remember_token',
    'two_factor_recovery_codes',
    'two_factor_secret',
  ];

  /**
   * The accessors to append to the model's array form.
   *
   * @var array<int, string>
   */
  protected $appends = [
    'profile_photo_url',
  ];

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      'email_verified_at' => 'datetime',
      'password' => 'hashed',
      'last_login_at' => 'datetime',
      'wajib_ganti_sandi' => 'boolean',
      'akun_nonaktif' => 'boolean',
    ];
  }

  protected static function booted(): void
  {
    // Kata sandi berubah lewat jalur mana pun (ganti sendiri,
    // reset operator/Admin, lupa kata sandi): semua token
    // mobile dan sesi sinkron desktop lama dicabut,
    // perangkat harus masuk lagi.
    static::updated(function (User $user) {
      if ($user->wasChanged('password')) {
        $user->tokens()->delete();
        SinkronSesiPerangkat::cabutUntukPengguna($user->id);
      }
      if ($user->wasChanged('akun_nonaktif') && $user->akun_nonaktif) {
        SinkronSesiPerangkat::cabutUntukPengguna($user->id);
      }
    });

    static::deleting(function (User $user) {
      $user->tokens()->delete();
      SinkronSesiPerangkat::cabutUntukPengguna($user->id);
    });
  }

  public function Ptk(): HasOne
  {
    return $this->hasOne(Ptk::class, 'user_id');
  }

  public function Siswa(): HasOne
  {
    return $this->hasOne(Siswa::class, 'user_id');
  }

  // Anak yang dipantau akun orang tua ini (Poin Siswa)
  public function orangTuaAnak(): HasMany
  {
    return $this->hasMany(OrangTuaAnak::class, 'user_id');
  }

  /**
   * Akun berkuasa: peran loginnya, atau jabatan/peran
   * tambahan PTK yang terhubung ke akun ini, salah satu
   * Kepala Sekolah, Operator Sekolah, atau Admin.
   * Data PTK dibaca tanpa lingkup sekolah aktor, agar
   * jabatan berkuasa di sekolah lain tetap terbaca.
   * Definisi sama dengan Ptk::berkuasa().
   */
  public function berkuasa(): bool
  {
    if ($this->hasAnyRole(Ptk::JABATAN_BERKUASA)) {
      return true;
    }

    $ptk = Ptk::withoutGlobalScopes()
      ->where('user_id', $this->id)
      ->first();

    return $ptk !== null && $ptk->berkuasaDariData();
  }

  /** Akun orang tua murni: berperan Orang Tua, tanpa peran staf. */
  public function orangTuaMurni(): bool
  {
    return $this->hasRole(self::PERAN_ORANG_TUA)
      && !$this->hasAnyRole(self::PERAN_STAF);
  }

  // Formulir K3S yang dibuat pengguna ini (sebagai Admin)
  public function formulirDibuat(): HasMany
  {
    return $this->hasMany(Formulir::class, 'created_by');
  }

  // Jawaban formulir K3S yang dikirim pengguna ini
  public function jawabanFormulir(): HasMany
  {
    return $this->hasMany(FormulirJawaban::class, 'user_id');
  }
}
