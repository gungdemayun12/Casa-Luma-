<?php

namespace App\Actions\Attendance;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\ImageManager;

class StoreSelfie
{
    /**
     * Re-encode the image to strip EXIF/metadata and store it on the private disk.
     *
     * @return array{path: string, hash: string}
     */
    public function execute(UploadedFile $file, int $employeeId): array
    {
        if ($file->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages(['selfie' => 'Ukuran selfie maksimal 5 MB.']);
        }

        $info = @getimagesize($file->getRealPath());
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages(['selfie' => 'Berkas selfie harus berupa gambar JPEG, PNG, atau WebP.']);
        }

        $encoded = ImageManager::gd()
            ->read($file->getRealPath())
            ->scaleDown(width: 1280)
            ->toJpeg(80)
            ->toString();

        $hash = hash('sha256', $encoded);
        $path = sprintf('selfies/%d/%s/%s.jpg', $employeeId, now()->format('Y/m'), Str::uuid()->toString());

        Storage::disk('local')->put($path, $encoded);

        return ['path' => $path, 'hash' => $hash];
    }
}
