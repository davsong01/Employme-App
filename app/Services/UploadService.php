<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;

class UploadService
{
    public function uploadImage($file, $folder, $width = null, $height = null)
    {
        $imageName = uniqid(9) . '.' . $file->getClientOriginalExtension();

        if (!is_dir($folder)) {
            mkdir($folder, 0755, true);
        }

        $imageFile = Image::make($file);
        if ($width !== null && $height !== null) {
            $imageFile->resize($width, $height);
        }

        $imageFile->save($folder . '/' . $imageName);

        return $imageName;
    }

    public function uploadFileToUploads($file, $type, $folder, $width = null, $height = null)
    {
        $filename = uniqid(9) . '.' . $file->getClientOriginalExtension();

        if ($type === 'image') {
            $image = Image::make($file)->resize($width, $height);
            Storage::disk('uploads')->put($folder . '/' . $filename, (string) $image->encode());
        } elseif ($type === 'booking_form') {
            $file->storeAs('bookingforms', $filename, 'uploads');
        }

        return $filename;
    }

    public function storeFileInUploadsDiskAndEncodeInDb($file, $folder, $preferredName = null)
    {
        $filename = $preferredName ?: uniqid(9) . '.' . $file->getClientOriginalExtension();
        $file->storeAs($folder . '/', $filename, 'uploads');

        return base64_encode($filename);
    }

    public function deleteImage($image): void
    {
        $path = public_path($image);
        if (file_exists($path)) {
            unlink($path);
        }
    }

    public function deleteUploadsFile($imagePath): void
    {
        $path = base_path() . $imagePath;
        if (file_exists($path)) {
            unlink($path);
        }
    }

    public function deleteAllFilesInAPublicFolder($folderName): bool
    {
        $folderPath = public_path($folderName);
        if (!File::exists($folderPath)) {
            return false;
        }

        foreach (File::files($folderPath) as $file) {
            File::delete($file);
        }

        return true;
    }
}
