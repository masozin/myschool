          @foreach ($sekolah as $s)
            <tr class="baris-sekolah" data-cari="{{ $s->teks_cari }}">
              <td class="kolom-nomor">{{ $loop->iteration }}</td>
              <td class="kolom-sekolah">
                <div class="d-flex flex-column">
                  <span class="h6 mb-0">{{ $s->detailPerSemester->nama_sekolah ?? '-' }}</span>
                  <small class="text-muted">{{ $s->npsn }}</small>
                </div>
              </td>
              <td>{{ $s->jenjang }}</td>
              <td>{{ $s->detailPerSemester->alamat_sekolah ?? '-' }}</td>
              <td>{{ $s->detailPerSemester->kepala_sekolah ?? '-' }}</td>
              <td>{{ $s->detailPerSemester->semester_id ?? '-' }}</td>
              <td>
                <div class="d-flex align-items-center gap-4">
                  <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill edit-data"
                    data-id="{{ $s->id }}" data-bs-toggle="modal" data-bs-target="#modal-form-sekolah"
                    title="Edit Sekolah">
                    <i class="icon-base ri ri-edit-box-line icon-22px"></i>
                  </button>
                  <button class="btn btn-icon btn-text-secondary btn-sm rounded-pill dropdown-toggle hide-arrow"
                    data-bs-toggle="dropdown" title="Aksi lain">
                    <i class="icon-base ri ri-more-2-line icon-22px"></i>
                  </button>
                  <div class="dropdown-menu dropdown-menu-end m-0">
                    <button class="dropdown-item hapus-sekolah" data-id="{{ $s->id }}">
                      <i class="icon-base ri ri-delete-bin-7-line me-2"></i>Hapus
                    </button>
                    <button class="dropdown-item kelola-fitur" data-id="{{ $s->id }}"
                      data-nama="{{ $s->detailPerSemester->nama_sekolah ?? '-' }}">
                      <i class="icon-base ri ri-settings-3-line me-2"></i>Kelola Fitur
                    </button>
                    @if ($s->has_operator_account)
                      <button class="dropdown-item reset-password" data-id="{{ $s->id }}" data-type="sekolah"
                        data-name="{{ $s->detailPerSemester->nama_sekolah ?? '-' }}">
                        <i class="icon-base ri ri-lock-password-line me-2"></i>Reset Password
                      </button>
                    @endif
                    @if (!$s->has_operator_account)
                      <button class="dropdown-item generate-akun" data-id="{{ $s->id }}"
                        data-name="{{ $s->detailPerSemester->nama_sekolah ?? '-' }}">
                        <i class="icon-base ri ri-user-add-line me-2"></i>Generate
                      </button>
                    @endif
                  </div>
                </div>
              </td>
            </tr>
          @endforeach
          <tr id="sekolah-kosong" class="{{ $sekolah->isEmpty() ? '' : 'd-none' }}">
            <td colspan="7" class="text-center text-muted py-4" id="sekolah-kosong-teks">
              Belum ada data sekolah.
            </td>
          </tr>
