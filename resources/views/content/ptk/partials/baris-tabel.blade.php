          @foreach ($daftarPtk as $ptk)
            <tr class="baris-ptk {{ $ptk->tampil_awal ? '' : 'd-none' }}"
              data-kelompok="{{ $ptk->kelompok_tab }}" data-cari="{{ $ptk->teks_cari }}">
              <td class="kolom-nomor">{{ $loop->iteration }}</td>
              <td class="kolom-nama">
                <div class="d-flex align-items-center gap-2">
                  @if ($ptk->photo)
                    <img src="{{ route('ptk.foto', $ptk->id) }}" alt="" class="rounded-circle flex-shrink-0"
                      style="width:38px;height:38px;object-fit:cover">
                  @endif
                  @if (!$ptk->photo)
                    <span class="flex-shrink-0"
                      style="width:38px;height:38px;border-radius:50%;background:{{ $ptk->warna_avatar }};color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem">{{ $ptk->inisial }}</span>
                  @endif
                  <div class="ptk-nama-teks">
                    <span class="fw-medium">{{ $ptk->nama_lengkap ?: $ptk->nama_ptk }}</span><br>
                    <small class="text-muted">{{ $ptk->nip ?: '-' }}<span class="d-md-none"> &middot; {{ $ptk->jenis_kelamin ?: '-' }}</span></small>
                  </div>
                </div>
              </td>
              <td class="kolom-jk">{{ $ptk->jenis_kelamin ?: '-' }}</td>
              <td class="kolom-jabatan">
                <span class="badge bg-label-primary">{{ $ptk->jabatan ?: '-' }}</span>
                @foreach ((array) $ptk->peran_tambahan as $peran)
                  <span class="badge bg-label-info">{{ $peran }}</span>
                @endforeach
                <br>
                @if ($ptk->status === 'tidak_aktif')
                  <span class="badge bg-label-secondary mt-1">Tidak Aktif</span>
                @endif
                @if ($ptk->status === 'pensiun')
                  <span class="badge bg-label-warning mt-1">Pensiun</span>
                @endif
                @if ($ptk->status === 'aktif' || !$ptk->status)
                  <span class="badge bg-label-success mt-1">Aktif</span>
                @endif
                @if ($ptk->status !== 'aktif' && $ptk->tanggal_keluar)
                  <br><small class="text-muted">Keluar: {{ \Illuminate\Support\Carbon::parse($ptk->tanggal_keluar)->format('d/m/Y') }}</small>
                @endif
              </td>
              @if ($isAdmin)
                <td class="kolom-sekolah">
                  @if ($ptk->sekolah)
                    {{ $ptk->sekolah->detailTerbaru->nama_sekolah ?? $ptk->sekolah->npsn }}
                    @if ($ptk->sekolah->detailTerbaru)
                      ({{ $ptk->sekolah->npsn }})
                    @endif
                  @endif
                  @if (!$ptk->sekolah)
                    -
                  @endif
                </td>
              @endif
              <td class="kolom-aksi">
                <div class="d-flex align-items-center gap-4 ptk-aksi">
                  <a class="btn btn-icon btn-text-secondary btn-sm rounded-pill edit-data"
                    href="{{ url('/ptk') }}/{{ $ptk->id }}/ubah" title="Ubah">
                    <i class="icon-base ri ri-edit-box-line icon-22px"></i>
                  </a>
                  @if ($isAdmin || !$ptk->akun_berkuasa)
                  <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill dropdown-toggle hide-arrow"
                    data-bs-toggle="dropdown" title="Aksi lain">
                    <i class="icon-base ri ri-more-2-line icon-22px"></i>
                  </button>
                  <div class="dropdown-menu dropdown-menu-end m-0">
                    <button class="dropdown-item hapus-ptk" data-id="{{ $ptk->id }}" data-name="{{ $ptk->nama_ptk }}">
                      <i class="icon-base ri ri-delete-bin-7-line icon-22px me-2"></i>Hapus
                    </button>
                    <button class="dropdown-item ubah-status" data-id="{{ $ptk->id }}" data-name="{{ $ptk->nama_ptk }}"
                      data-status="{{ $ptk->status ?? 'aktif' }}"
                      data-tanggal="{{ $ptk->tanggal_keluar ? \Illuminate\Support\Carbon::parse($ptk->tanggal_keluar)->format('Y-m-d') : '' }}">
                      <i class="icon-base ri ri-user-follow-line icon-22px me-2"></i>Ubah Status
                    </button>
                    @if ($ptk->user_id)
                      <a href="javascript:;" class="dropdown-item reset-password" data-id="{{ $ptk->id }}"
                        data-name="{{ $ptk->nama_ptk }}">
                        <i class="icon-base ri ri-lock-password-line me-2"></i> Reset Password
                      </a>
                    @endif
                    @if (!$ptk->user_id)
                      <button class="dropdown-item generate-akun" data-id="{{ $ptk->id }}" data-name="{{ $ptk->nama_ptk }}">
                        <i class="icon-base ri ri-user-add-line icon-22px me-2"></i>Generate Akun
                      </button>
                    @endif
                  </div>
                  @endif
                  @if (!$isAdmin && $ptk->akun_berkuasa)
                    <span class="small text-muted">Hanya dikelola Admin</span>
                  @endif
                </div>
              </td>
            </tr>
          @endforeach
          <tr id="ptk-kosong" class="{{ $jumlahTampil > 0 ? 'd-none' : '' }}">
            <td colspan="{{ $isAdmin ? 6 : 5 }}" class="text-center text-muted py-4" id="ptk-kosong-teks">
              Tidak ada PTK pada tab ini{{ $cari !== '' ? ' untuk pencarian "' . $cari . '"' : '' }}.
            </td>
          </tr>
