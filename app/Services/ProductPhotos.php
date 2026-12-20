<?php

namespace App\Services;

use App\Models\Product;
use App\Validation\CatalogRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProductPhotos
{
    private array $new = [];

    private array $obsolete = [];

    public function retireGallery(Product $product): void
    {
        // The foreign key removes gallery rows only if the parent deletion succeeds.
        $this->obsolete = $product->images->pluck('image_path')->all();
    }

    public function sync(Product $product, array $gallery, array $uploads): void
    {
        $images = $product->images->keyBy('id');
        $kept = collect($gallery)->pluck('id');
        if ($kept->diff($images->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['data.gallery' => 'Reload and check the selected photos.']);
        }

        foreach ($images as $id => $image) {
            if (! $kept->contains($id)) {
                $this->obsolete[] = $image->image_path;
                $image->delete();
            } elseif ($image->is_primary && $id !== (int) $kept->first()) {
                // Free the single primary slot before promoting another image.
                $image->update(['is_primary' => false]);
            }
        }

        foreach (array_values($gallery) as $index => $row) {
            $image = $images[$row['id']];
            if ($row['file'] instanceof UploadedFile) {
                $this->obsolete[] = $image->image_path;
                $image->image_path = $this->store($product, $row['file'], 'gallery');
            } elseif ($row['file'] !== $image->image_path || ! Storage::disk('public')->exists($image->image_path)) {
                throw ValidationException::withMessages(['data.gallery' => 'A photo is unavailable. Replace it or remove its row.']);
            }

            $image->update([
                'alt_text' => $row['alt_text'] ?? null,
                'sort_order' => $index,
                'is_primary' => $index === 0,
            ]);
        }

        foreach (array_values($uploads) as $index => $file) {
            $position = count($gallery) + $index;
            $product->images()->create([
                'image_path' => $this->store($product, $file, 'uploads'),
                'sort_order' => $position,
                'is_primary' => $position === 0,
            ]);
        }
    }

    private function store(Product $product, mixed $file, string $field): string
    {
        $invalid = ['data.'.$field => 'Use a valid JPEG, PNG or WebP image up to 2 MiB and 6,000 pixels per side.'];
        if (! $file instanceof UploadedFile || Validator::make(['image' => $file], CatalogRules::imageUpload())->fails()) {
            throw ValidationException::withMessages($invalid);
        }

        $bytes = $file->get();
        $type = @getimagesizefromstring($bytes)[2] ?? null;
        $extension = match ($type) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        $original = strtolower($file->getClientOriginalExtension());
        if (! $extension || $extension !== ($original === 'jpeg' ? 'jpg' : $original) || ! @imagecreatefromstring($bytes)) {
            throw ValidationException::withMessages($invalid);
        }

        $path = "products/{$product->id}/".Str::uuid().'.'.$extension;
        $this->new[] = $path;
        try {
            $disk = Storage::disk('public');
            $stored = $disk->put($path, $bytes) && $disk->size($path) === strlen($bytes);
        } catch (Throwable) {
            $stored = false;
        }
        if (! $stored) {
            throw ValidationException::withMessages(['data.'.$field => 'The photo could not be stored. Check storage and try again.']);
        }

        return $path;
    }

    public function discardNew(): void
    {
        $this->remove($this->new);
    }

    public function discardObsolete(): void
    {
        $this->remove($this->obsolete);
    }

    private function remove(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                retry(3, function () use ($path): void {
                    if (! Storage::disk('public')->delete($path)) {
                        throw new RuntimeException('Photo cleanup failed.');
                    }
                }, 100);
            } catch (Throwable) {
                // Never roll back a committed product or expose an internal path to the user.
                Log::warning('Product photo cleanup needs attention.', ['file' => basename($path)]);
            }
        }
    }
}
