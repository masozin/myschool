{{-- Spanduk selamat datang semester baru: tampil sekali per
     pengguna per semester, saat pertama kali masuk semester
     yang sedang aktif dan data sekolahnya sudah siap. Guru yang
     masih ditahan halaman sekolah belum aktif dan operator yang
     masih di halaman salin data tidak disambut lebih dulu.
     Orang tua tidak disambut. Penandanya tabel sambutan_semester;
     sebelum migrasinya jalan spanduk tidak tampil. --}}
@auth
  @php
    $sambutanSemester = null;
    $penggunaSambutan = auth()->user();
    if (!$penggunaSambutan->orangTuaMurni()
      && !request()->routeIs('sekolah.belum-aktif', 'periodic.copy-form', 'periodic.copy')
      && session('semester_id')
      && \Illuminate\Support\Facades\Schema::hasTable('sambutan_semester')) {
      $semesterSambutan = \App\Models\Semester::find(session('semester_id'));
      if ($semesterSambutan && $semesterSambutan->is_active) {
        $dataSiap = true;
        if ($penggunaSambutan->ptk) {
          $statusSambutan = \App\Models\SekolahDetail::status(
            $penggunaSambutan->ptk->sekolah_id,
            (int) $semesterSambutan->id
          );
          $dataSiap = $statusSambutan['hasDetail'] && $statusSambutan['hasRombel'];
        }
        if ($dataSiap && !\App\Models\SambutanSemester::where('user_id', $penggunaSambutan->id)
          ->where('semester_id', $semesterSambutan->id)->exists()) {
          \App\Models\SambutanSemester::firstOrCreate([
            'user_id' => $penggunaSambutan->id,
            'semester_id' => $semesterSambutan->id,
          ]);
          $sambutanSemester = $semesterSambutan;
        }
      }
    }
  @endphp

  @if ($sambutanSemester)
    <style>
      @keyframes sambutan-masuk {
        from { opacity: 0; transform: translateY(-14px) scale(0.99); }
        to { opacity: 1; transform: translateY(0) scale(1); }
      }
      @keyframes sambutan-ikon {
        0%, 100% { transform: rotate(0deg) scale(1); }
        25% { transform: rotate(-10deg) scale(1.12); }
        55% { transform: rotate(8deg) scale(1.12); }
        80% { transform: rotate(-4deg) scale(1.05); }
      }
      .sambutan-semester {
        animation: sambutan-masuk 0.55s ease-out both;
        transition: opacity 0.3s ease, transform 0.3s ease;
      }
      .sambutan-semester .sambutan-ikon {
        display: inline-flex;
        animation: sambutan-ikon 1.1s ease-in-out 0.25s 2;
        transform-origin: 70% 80%;
      }
      .sambutan-semester.sambutan-tutup {
        opacity: 0;
        transform: translateY(-8px);
      }
      @media (prefers-reduced-motion: reduce) {
        .sambutan-semester,
        .sambutan-semester .sambutan-ikon {
          animation: none;
        }
      }
    </style>
    <div class="alert alert-primary d-flex align-items-center gap-3 mb-4 sambutan-semester"
      role="alert" id="sambutan-semester">
      <span class="sambutan-ikon">
        <i class="icon-base ri ri-sparkling-line icon-28px"></i>
      </span>
      <span class="flex-grow-1">
        <strong>Selamat datang di Semester {{ $sambutanSemester->semester }}
          {{ $sambutanSemester->tahun_pelajaran }}!</strong>
        <span class="d-block small">
          Semester baru, semangat baru. Semoga pembelajaran semester ini berjalan lancar
          untuk Bapak/Ibu dan anak-anak.
        </span>
      </span>
      <button type="button" class="btn-close" aria-label="Tutup sambutan"
        onclick="var el=document.getElementById('sambutan-semester');el.classList.add('sambutan-tutup');setTimeout(function(){el.remove();},320);"></button>
    </div>
  @endif
@endauth
