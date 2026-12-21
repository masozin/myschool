<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFormulirRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole('Admin');
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            // Banner dikecilkan JavaScript sebelum dikirim; server
            // menerima sampai 10 MB sebagai pengaman lalu mengecilkan
            // lagi. Yang tersimpan tetap maks 2 MB (diperiksa pengendali).
            'banner_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240'],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date', 'after_or_equal:start_at'],
            'status' => ['required', 'in:draft,published,closed'],
            'allow_multiple_submissions' => ['boolean'],
            'require_login' => ['boolean'],
            'target_role' => ['nullable', 'string', 'in:semua,operator,guru,kepala_sekolah,murid'],
            'school_id' => ['nullable', 'integer', 'exists:tabel_sekolah,id'],
        ];
    }
}
