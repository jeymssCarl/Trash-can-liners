<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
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
    /** @var list<string> */
    private array $new = [];

    /** @var list<string> */
    private array $obsolete = [];

    public function retireGallery(Product $product): void
    {
        foreach ($product->images()->pluck('image_path') as $path) {
            if (is_string($path) && $path !== '') {
                $this->obsolete[] = $path;
            }
        }
    }

    /**
     * Synchronize a product's explicit cover image and additional gallery images.
     *
     * Existing products with an `is_primary = true` image keep it as their cover,
     * and `is_primary = false` rows stay as additional gallery images. Reordering
     * gallery images never unintentionally alters the selected cover image.
     */
    public function sync(
        Product $product,
        mixed $coverUpload,
        ?string $coverAltText,
        array $gallery,
        array $uploads,
        string $errorPrefix = 'data',
    ): void {
        $images = $product->images()->get()->keyBy('id');
        $existingCover = $images->first(fn (ProductImage $img): bool => $img->is_primary);
        $normalizedCover = $this->extractSingleFile($coverUpload);

        // Validate that submitted saved gallery IDs belong strictly to this product.
        $keptIds = collect($gallery)->pluck('id')->filter()->map(fn ($id): int => (int) $id);
        if ($keptIds->diff($images->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                "{$errorPrefix}.gallery" => 'Reload and check the selected gallery photos.',
            ]);
        }

        // Determine if an existing saved image is being kept or promoted as the cover.
        $promotedCover = null;
        if (is_string($normalizedCover) && $normalizedCover !== '') {
            $promotedCover = $images->first(fn (ProductImage $img): bool => $img->image_path === $normalizedCover);

            if (! $promotedCover || ! Storage::disk('public')->exists($normalizedCover)) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}.cover_upload" => 'The selected cover image is unavailable. Upload a new cover image or clear it.',
                ]);
            }
        }

        // Prevent duplicate references between the cover image and additional gallery rows.
        $coverReferencePath = $promotedCover?->image_path;
        $galleryKeepIds = $keptIds->reject(fn (int $id): bool => $promotedCover !== null && $id === $promotedCover->id)->values();

        // Remove images that are neither kept in the gallery nor serving as the cover.
        foreach ($images as $id => $image) {
            $isPreservedAsCover = $promotedCover !== null && $id === $promotedCover->id;
            $isReplacedCoverRow = $normalizedCover instanceof UploadedFile && $existingCover !== null && $id === $existingCover->id;
            $isKeptInGallery = $galleryKeepIds->contains($id);

            if (! $isPreservedAsCover && ! $isReplacedCoverRow && ! $isKeptInGallery) {
                $this->obsolete[] = $image->image_path;
                $image->delete();
                $images->forget($id);
            }
        }

        // Release the unique primary_slot if a different row is becoming cover or cover was demoted to gallery.
        if ($existingCover !== null && $images->has($existingCover->id)) {
            $stayingCover = ($promotedCover !== null && $promotedCover->id === $existingCover->id)
                || ($normalizedCover instanceof UploadedFile && ! $galleryKeepIds->contains($existingCover->id));

            if (! $stayingCover) {
                $existingCover->update(['is_primary' => false]);
            }
        }

        // 1. Persist Cover Image (is_primary = true, sort_order = 0)
        $cleanCoverAlt = filled($coverAltText) ? trim($coverAltText) : null;
        $usedPaths = [];

        if ($normalizedCover instanceof UploadedFile) {
            $storedPath = $this->store($product, $normalizedCover, "{$errorPrefix}.cover_upload");
            $usedPaths[] = $storedPath;

            if ($existingCover !== null && $images->has($existingCover->id) && ! $galleryKeepIds->contains($existingCover->id)) {
                $this->obsolete[] = $existingCover->image_path;
                $existingCover->update([
                    'image_path' => $storedPath,
                    'alt_text' => $cleanCoverAlt,
                    'sort_order' => 0,
                    'is_primary' => true,
                ]);
            } else {
                $product->images()->create([
                    'image_path' => $storedPath,
                    'alt_text' => $cleanCoverAlt,
                    'sort_order' => 0,
                    'is_primary' => true,
                ]);
            }
        } elseif ($promotedCover !== null) {
            $usedPaths[] = $promotedCover->image_path;
            $promotedCover->update([
                'alt_text' => $cleanCoverAlt,
                'sort_order' => 0,
                'is_primary' => true,
            ]);
        }

        // 2. Persist Saved Additional Gallery Images (is_primary = false, sort_order = 1..N)
        $position = 1;
        foreach (array_values($gallery) as $row) {
            $rowId = isset($row['id']) ? (int) $row['id'] : null;
            if ($rowId === null || ($promotedCover !== null && $rowId === $promotedCover->id)) {
                continue;
            }

            /** @var ProductImage $image */
            $image = $images[$rowId];
            $file = $this->extractSingleFile($row['file'] ?? null);

            if ($file instanceof UploadedFile) {
                $this->obsolete[] = $image->image_path;
                $newPath = $this->store($product, $file, "{$errorPrefix}.gallery");
                $image->image_path = $newPath;
                $usedPaths[] = $newPath;
            } elseif (! is_string($file) || $file !== $image->image_path || ! Storage::disk('public')->exists($image->image_path)) {
                throw ValidationException::withMessages([
                    "{$errorPrefix}.gallery" => 'A gallery photo is unavailable. Replace it or remove its row.',
                ]);
            } else {
                if (in_array($image->image_path, $usedPaths, true) || $image->image_path === $coverReferencePath) {
                    throw ValidationException::withMessages([
                        "{$errorPrefix}.gallery" => 'Duplicate image references are not allowed.',
                    ]);
                }
                $usedPaths[] = $image->image_path;
            }

            $image->update([
                'alt_text' => filled($row['alt_text'] ?? null) ? trim((string) $row['alt_text']) : null,
                'sort_order' => $position++,
                'is_primary' => false,
            ]);
        }

        // 3. Persist Newly Uploaded Additional Gallery Images (is_primary = false)
        foreach (array_values($uploads) as $file) {
            $storedPath = $this->store($product, $file, "{$errorPrefix}.uploads");
            $product->images()->create([
                'image_path' => $storedPath,
                'sort_order' => $position++,
                'is_primary' => false,
            ]);
        }
    }

    public function validateUpload(mixed $file, string $errorKey): void
    {
        $invalid = [$errorKey => 'Use a valid JPEG, PNG or WebP image up to 2 MiB and 6,000 pixels per side.'];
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
    }

    private function extractSingleFile(mixed $raw): UploadedFile|string|null
    {
        if (is_array($raw)) {
            $raw = collect($raw)->first();
        }

        if ($raw instanceof UploadedFile) {
            return $raw;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);

            return $trimmed === '' ? null : $trimmed;
        }

        return null;
    }

    private function store(Product $product, mixed $file, string $errorKey): string
    {
        $this->validateUpload($file, $errorKey);

        /** @var UploadedFile $file */
        $bytes = $file->get();
        $type = @getimagesizefromstring($bytes)[2] ?? null;
        $extension = match ($type) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => 'jpg',
        };

        $path = "products/{$product->id}/".Str::uuid().'.'.$extension;
        $this->new[] = $path;
        try {
            $disk = Storage::disk('public');
            $stored = $disk->put($path, $bytes) && $disk->size($path) === strlen($bytes);
        } catch (Throwable) {
            $stored = false;
        }
        if (! $stored) {
            throw ValidationException::withMessages([
                $errorKey => 'The photo could not be stored. Check storage and try again.',
            ]);
        }

        return $path;
    }

    public function discardNew(): void
    {
        $this->remove(array_values(array_unique($this->new)), checkDatabaseReferences: false);
        $this->new = [];
    }

    public function discardObsolete(): void
    {
        $this->remove(array_values(array_unique($this->obsolete)), checkDatabaseReferences: true);
        $this->obsolete = [];
    }

    /**
     * @param  list<string>  $paths
     */
    private function remove(array $paths, bool $checkDatabaseReferences): void
    {
        foreach ($paths as $path) {
            if ($checkDatabaseReferences && ProductImage::query()->where('image_path', $path)->exists()) {
                continue;
            }

            try {
                retry(3, function () use ($path): void {
                    if (! Storage::disk('public')->exists($path)) {
                        return;
                    }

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
