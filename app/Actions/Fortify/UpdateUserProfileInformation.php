<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\KompresGambar;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * Validate and update the given user's profile information.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'photo' => ['nullable', 'mimes:jpg,jpeg,png', 'max:1024'],
        ])->validateWithBag('updateProfileInformation');

        if (isset($input['photo'])) {
            // JANGAN pakai trait Jetstream updateProfilePhoto():
            // ia menyimpan berkas kiriman apa adanya ke disk
            // public. Foto profil diarahkan lewat kompresor
            // yang sama dengan foto PTK (encode ulang server,
            // nama acak, .jpg, folder ptk_photos); gambar yang
            // tidak bisa diproses ditolak dan foto lama utuh.
            // Kolom profile_photo_path tetap dipakai supaya
            // profile_photo_url di tampilan profil tidak berubah.
            try {
                $path = KompresGambar::simpan($input['photo'], 'ptk_photos', 1200, 82, 'jpg', 'photo');
            } catch (ValidationException $e) {
                throw $e->errorBag('updateProfileInformation');
            }
            $fotoLama = $user->profile_photo_path;
            $user->forceFill(['profile_photo_path' => $path])->save();
            if ($fotoLama && $fotoLama !== $path) {
                Storage::disk('public')->delete($fotoLama);
            }
        }

        if ($input['email'] !== $user->email &&
            $user instanceof MustVerifyEmail) {
            $this->updateVerifiedUser($user, $input);
        } else {
            $user->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
            ])->save();
        }
    }

    /**
     * Update the given verified user's profile information.
     *
     * @param  array<string, string>  $input
     */
    protected function updateVerifiedUser(User $user, array $input): void
    {
        $user->forceFill([
            'name' => $input['name'],
            'email' => $input['email'],
            'email_verified_at' => null,
        ])->save();

        $user->sendEmailVerificationNotification();
    }
}
