<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Enums\SizeUnit;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSize;
use App\Validation\CatalogRules;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductEditor
{
    /** @var list<string> */
    private const REVISION_COLUMNS = [
        'id',
        'category_id',
        'name',
        'slug',
        'sku',
        'short_description',
        'description',
        'price',
        'status',
        'is_featured',
        'sort_order',
        'created_at',
        'updated_at',
    ];

    public static function revision(Product $product): string
    {
        return hash('sha256', serialize([
            Arr::only($product->getAttributes(), self::REVISION_COLUMNS),
            $product->sizes()->get()->map->getAttributes()->all(),
            $product->specifications()->get()->map->getAttributes()->all(),
            $product->images()->get()->map->getAttributes()->all(),
        ]));
    }

    public function save(Product $product, array $data, ?string $revision = null): Product
    {
        $product->exists ? Gate::authorize('update', $product) : Gate::authorize('create', Product::class);
        $photos = new ProductPhotos;

        try {
            $saved = DB::transaction(function () use ($product, $data, $revision, $photos): Product {
                if ($product->exists) {
                    $product = Product::lockForUpdate()->findOrFail($product->id);
                    if ($revision !== null && self::revision($product) !== $revision) {
                        throw ValidationException::withMessages(['data.name' => 'This product changed. Reload before saving.']);
                    }
                }

                $values = $this->validate($product, $data, 'data');

                return $this->persistSingle($product, $values, $photos, 'data');
            });
        } catch (Throwable $error) {
            $photos->discardNew();
            $this->rethrowUniqueAsValidation($error, 'data');

            throw $error;
        }

        $photos->discardObsolete();

        return $saved->unsetRelations()->refresh();
    }

    /**
     * Atomically create multiple independent Product records in a single transaction.
     *
     * @param  array<string|int, array<string, mixed>>  $entries
     * @return list<array{Product, array<string, mixed>}>
     */
    public function saveBatch(array $entries): array
    {
        Gate::authorize('create', Product::class);

        if ($entries === []) {
            throw ValidationException::withMessages([
                'data.products' => 'Add at least one product before submitting.',
            ]);
        }

        // Pre-validate every product entry so all errors across the batch are reported at once.
        $allErrors = [];
        $validatedEntries = [];
        $seenSkus = [];

        foreach ($entries as $key => $entry) {
            $prefix = "data.products.{$key}";
            try {
                $validated = $this->validate(new Product, $entry, $prefix, checkCategoryLock: false);

                if (filled($validated['sku'] ?? null)) {
                    $normalizedSku = strtolower((string) $validated['sku']);
                    if (isset($seenSkus[$normalizedSku])) {
                        $allErrors["{$prefix}.sku"][] = 'This SKU is already used in another entry in this batch.';
                    } else {
                        $seenSkus[$normalizedSku] = $key;
                    }
                }

                // Pre-validate uploaded files before starting the DB transaction.
                $probe = new ProductPhotos;
                $coverFile = $this->extractUploadedFile($validated['cover_upload'] ?? null);
                if ($coverFile instanceof UploadedFile) {
                    $probe->validateUpload($coverFile, "{$prefix}.cover_upload");
                }
                foreach (array_values($validated['uploads'] ?? []) as $upload) {
                    $probe->validateUpload($upload, "{$prefix}.uploads");
                }

                $validatedEntries[$key] = $validated;
            } catch (ValidationException $error) {
                foreach ($error->errors() as $field => $messages) {
                    $allErrors[$field] = array_values(array_unique([...($allErrors[$field] ?? []), ...$messages]));
                }
            }
        }

        if ($allErrors !== []) {
            throw ValidationException::withMessages($allErrors);
        }

        $photos = new ProductPhotos;
        $activeKey = null;

        try {
            $created = DB::transaction(function () use ($validatedEntries, $photos, &$activeKey): array {
                $results = [];

                foreach ($validatedEntries as $key => $values) {
                    $activeKey = $key;
                    $prefix = "data.products.{$key}";

                    // Re-verify active category and generate fresh unique slug inside the transaction.
                    $category = Category::lockForUpdate()->find($values['category_id']);
                    if (! $category || ! $category->is_active) {
                        throw ValidationException::withMessages([
                            "{$prefix}.category_id" => 'Choose an active category.',
                        ]);
                    }

                    $values['slug'] = $this->slug($values['name']);
                    $product = $this->persistSingle(new Product, $values, $photos, $prefix);
                    $results[] = [$product->unsetRelations()->refresh(), $values];
                }

                return $results;
            });
        } catch (Throwable $error) {
            $photos->discardNew();
            if ($activeKey !== null) {
                $this->rethrowUniqueAsValidation($error, "data.products.{$activeKey}");
            }

            throw $error;
        }

        $photos->discardObsolete();

        return $created;
    }

    public function delete(Product $product, ?string $revision = null): bool
    {
        Gate::authorize('delete', $product);
        $photos = new ProductPhotos;

        try {
            $deleted = DB::transaction(function () use ($product, $revision, $photos): bool {
                $locked = Product::lockForUpdate()->find($product->id);
                if (! $locked || $locked->inquiryProducts()->exists()) {
                    return false;
                }
                if ($revision !== null && self::revision($locked) !== $revision) {
                    return false;
                }
                $photos->retireGallery($locked);

                return (bool) $locked->delete();
            });
        } catch (QueryException $error) {
            if ($product->inquiryProducts()->exists()) {
                return false;
            }

            throw $error;
        }

        if ($deleted) {
            $photos->discardObsolete();
        }

        return $deleted;
    }

    /**
     * Atomically delete multiple products after re-verifying existence, authorization,
     * inquiry restrictions, and snapshot revisions for every product.
     *
     * @param  array<int|string, string>  $revisionsById  [productId => expectedRevision]
     */
    public function deleteMany(array $revisionsById): int
    {
        Gate::authorize('viewAny', Product::class);

        $ids = collect(array_keys($revisionsById))
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->sort()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'selection' => 'Select at least one product to delete.',
            ]);
        }

        $photos = new ProductPhotos;

        try {
            $count = DB::transaction(function () use ($ids, $revisionsById, $photos): int {
                $locked = Product::query()
                    ->whereIn('id', $ids->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($locked->count() !== $ids->count()) {
                    throw ValidationException::withMessages([
                        'selection' => 'One or more selected products no longer exist. Review the updated list and try again.',
                    ]);
                }

                foreach ($ids as $id) {
                    /** @var Product $product */
                    $product = $locked[$id];

                    if (! Gate::allows('delete', $product) || $product->inquiryProducts()->exists()) {
                        throw ValidationException::withMessages([
                            'selection' => "\"{$product->name}\" cannot be deleted because it is protected or linked to an inquiry. No products were deleted.",
                        ]);
                    }

                    $expectedRevision = $revisionsById[$id] ?? $revisionsById[(string) $id] ?? null;
                    if ($expectedRevision !== null && self::revision($product) !== $expectedRevision) {
                        throw ValidationException::withMessages([
                            'selection' => "\"{$product->name}\" changed after the confirmation opened. Reload and review your selection before deleting.",
                        ]);
                    }
                }

                foreach ($ids as $id) {
                    /** @var Product $product */
                    $product = $locked[$id];
                    $photos->retireGallery($product);
                    $product->delete();
                }

                return $ids->count();
            });
        } catch (QueryException $error) {
            throw ValidationException::withMessages([
                'selection' => 'One or more selected products are linked to an inquiry and could not be deleted. No products were deleted.',
            ]);
        }

        $photos->discardObsolete();

        return $count;
    }

    private function persistSingle(Product $product, array $values, ProductPhotos $photos, string $errorPrefix): Product
    {
        $product->fill(Arr::except($values, [
            'slug',
            'sizes',
            'specifications',
            'cover_upload',
            'cover_alt_text',
            'gallery',
            'uploads',
        ]));
        $product->slug = $values['slug'];
        $product->save();

        $this->sizes($product, $values['sizes'], $errorPrefix);
        $this->specifications($product, $values['specifications'], $errorPrefix);
        $photos->sync(
            $product,
            $values['cover_upload'],
            $values['cover_alt_text'],
            $values['gallery'],
            $values['uploads'],
            $errorPrefix,
        );

        return $product;
    }

    private function validate(Product $product, array $data, string $errorPrefix, bool $checkCategoryLock = true): array
    {
        $data += [
            'sizes' => [],
            'specifications' => [],
            'cover_upload' => null,
            'cover_alt_text' => null,
            'gallery' => [],
            'uploads' => [],
        ];

        // Preserve existing internal SKU values when the visible SKU input is not present.
        if (array_key_exists('sku', $data)) {
            $data['sku'] = filled($data['sku']) ? trim((string) $data['sku']) : null;
        } elseif ($product->exists) {
            $data['sku'] = $product->sku;
        } else {
            $data['sku'] = null;
        }

        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }
        if (isset($data['price']) && is_string($data['price'])) {
            $data['price'] = trim($data['price']) === '' ? null : trim($data['price']);
        }
        if (isset($data['cover_alt_text']) && is_string($data['cover_alt_text'])) {
            $data['cover_alt_text'] = trim($data['cover_alt_text']) === '' ? null : trim($data['cover_alt_text']);
        }

        if (is_array($data['sizes'])) {
            foreach ($data['sizes'] as $rowKey => $row) {
                if (is_array($row) && ($row['unit'] ?? null) instanceof \BackedEnum) {
                    $data['sizes'][$rowKey]['unit'] = $row['unit']->value;
                }
            }
        }

        $data['slug'] = $product->exists ? $product->slug : $this->slug((string) ($data['name'] ?? ''));

        $rules = CatalogRules::product($product->exists ? $product : null);
        // Allow an old assignment to be retained when taking a product offline.
        $keepInactive = $product->exists
            && (string) $product->category_id === (string) ($data['category_id'] ?? '')
            && ($data['status'] ?? null) === ProductStatus::Draft->value;

        if ($keepInactive) {
            $rules['category_id'] = ['required', 'integer', Rule::exists('categories', 'id')];
        }

        $rules['status'] = ['required', Rule::enum(ProductStatus::class)];
        $rules += [
            'sizes' => ['present', 'array'],
            'sizes.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'sizes.*.width' => CatalogRules::SIZE_DIMENSION,
            'sizes.*.length' => CatalogRules::SIZE_DIMENSION,
            'sizes.*.unit' => ['required', 'string', Rule::enum(SizeUnit::class)],
            'specifications' => ['present', 'array'],
            'specifications.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'specifications.*.specification_name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'specifications.*.specification_value' => ['required', 'string', 'max:15000'],
            'cover_upload' => ['nullable'],
            'cover_alt_text' => ['nullable', 'string', 'max:255'],
            'gallery' => ['present', 'array'],
            'gallery.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'gallery.*.file' => ['required'],
            'gallery.*.alt_text' => ['nullable', 'string', 'max:255'],
            'uploads' => ['present', 'array'],
        ];

        $validator = Validator::make($data, $rules, [
            'sizes.*.width.required' => 'Enter a width.',
            'sizes.*.width.numeric' => 'Width must be a positive number.',
            'sizes.*.width.gt' => 'Width must be greater than zero.',
            'sizes.*.length.required' => 'Enter a length.',
            'sizes.*.length.numeric' => 'Length must be a positive number.',
            'sizes.*.length.gt' => 'Length must be greater than zero.',
            'sizes.*.unit.required' => 'Choose a unit.',
        ]);

        // Detect equivalent duplicate sizes within the same product (e.g. 12 x 12 in and 12.00 x 12.0 in).
        $validator->after(function ($validator) use ($data): void {
            $seen = [];
            foreach ($data['sizes'] ?? [] as $rowKey => $row) {
                if (! is_array($row)) {
                    continue;
                }
                $w = $row['width'] ?? null;
                $l = $row['length'] ?? null;
                $u = $row['unit'] ?? null;
                if ($u instanceof \BackedEnum) {
                    $u = $u->value;
                }
                if ($w === null || $w === '' || $l === null || $l === '' || $u === null || $u === '') {
                    continue;
                }
                if (! is_numeric($w) || ! is_numeric($l)) {
                    continue;
                }
                $canonical = ProductSize::canonicalKey($w, $l, (string) $u);
                if (isset($seen[$canonical])) {
                    $validator->errors()->add("sizes.{$rowKey}.width", 'Duplicate size entry. Each size must be unique for this product.');
                } else {
                    $seen[$canonical] = $rowKey;
                }
            }
        });

        if ($validator->fails()) {
            $messages = $validator->errors()->getMessages();
            $mapped = [];
            foreach ($messages as $key => $errors) {
                // Keep exact nested paths for sizes/specifications so errors appear beside the affected entry.
                if (str_starts_with($key, 'sizes.') || str_starts_with($key, 'specifications.')) {
                    $mapped["{$errorPrefix}.{$key}"] = $errors;
                } else {
                    $root = explode('.', $key)[0];
                    $mapped["{$errorPrefix}.{$root}"] = [...($mapped["{$errorPrefix}.{$root}"] ?? []), ...$errors];
                }
            }

            throw ValidationException::withMessages($mapped);
        }

        if ($checkCategoryLock) {
            $category = Category::lockForUpdate()->find($data['category_id']);
            if (! $category || (! $category->is_active && ! $keepInactive)) {
                throw ValidationException::withMessages(["{$errorPrefix}.category_id" => 'Choose an active category.']);
            }
        }

        $validated = $validator->validated();
        $validated['cover_upload'] = $data['cover_upload'];
        $validated['uploads'] = $data['uploads'];

        return $validated;
    }

    private function extractUploadedFile(mixed $raw): ?UploadedFile
    {
        if (is_array($raw)) {
            $raw = collect($raw)->first();
        }

        return $raw instanceof UploadedFile ? $raw : null;
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'product';
        }

        $slug = rtrim(substr($base, 0, 220), '-');
        for ($number = 2; Product::where('slug', $slug)->exists(); $number++) {
            $suffix = '-'.$number;
            $slug = rtrim(substr($base, 0, 220 - strlen($suffix)), '-').$suffix;
        }

        return $slug;
    }

    private function sizes(Product $product, array $rows, string $errorPrefix): void
    {
        $existing = $product->sizes()->get()->keyBy('id');
        $kept = collect($rows)->pluck('id')->filter()->map(fn ($id): int => (int) $id);
        if ($kept->diff($existing->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(["{$errorPrefix}.sizes" => 'Reload and check the product sizes.']);
        }

        foreach ($existing as $id => $size) {
            if (! $kept->contains($id)) {
                $size->delete();
            }
        }

        // Temporarily free colliding unique (width, length, unit) tuples if two saved rows swap values.
        $existing = $product->sizes()->get()->keyBy('id');
        foreach ($rows as $index => $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;
            if ($id !== null && $existing->has($id)) {
                $current = $existing[$id];
                $nextKey = ProductSize::canonicalKey($row['width'], $row['length'], $row['unit']);
                $currKey = ProductSize::canonicalKey($current->width, $current->length, $current->unit);
                if ($nextKey !== $currKey) {
                    $current->delete();
                    $existing->forget($id);
                }
            }
        }

        foreach (array_values($rows) as $position => $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;
            $size = ($id !== null && $existing->has($id))
                ? $existing[$id]
                : $product->sizes()->make();

            $size->fill([
                'width' => ProductSize::canonicalDimension((string) $row['width']),
                'length' => ProductSize::canonicalDimension((string) $row['length']),
                'unit' => $row['unit'],
                'sort_order' => $position,
            ]);
            $size->save();
        }
    }

    private function specifications(Product $product, array $rows, string $errorPrefix): void
    {
        $existing = $product->specifications()->get()->keyBy('id');
        $kept = collect($rows)->pluck('id')->filter()->map(fn ($id): int => (int) $id);
        if ($kept->diff($existing->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(["{$errorPrefix}.specifications" => 'Reload and check the specifications.']);
        }

        // Free old labels first so two rows can exchange names under the unique index.
        foreach ($existing as $id => $spec) {
            if (! $kept->contains($id)) {
                $spec->delete();
            }
        }
        foreach ($rows as $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;
            if ($id !== null && $existing->has($id) && $existing[$id]->specification_name !== $row['specification_name']) {
                $existing[$id]->update(['specification_name' => (string) Str::uuid()]);
            }
        }
        foreach (array_values($rows) as $position => $row) {
            $id = isset($row['id']) ? (int) $row['id'] : null;
            $spec = ($id !== null && $existing->has($id)) ? $existing[$id] : $product->specifications()->make();
            $spec->fill(Arr::only($row, ['specification_name', 'specification_value']));
            $spec->sort_order = $position;
            $spec->save();
        }
    }

    private function rethrowUniqueAsValidation(Throwable $error, string $errorPrefix): void
    {
        if (! $error instanceof UniqueConstraintViolationException) {
            return;
        }

        $field = match (true) {
            str_contains($error->getMessage(), 'sku') => 'sku',
            str_contains($error->getMessage(), 'product_sizes') => 'sizes',
            str_contains($error->getMessage(), 'specification_name') => 'specifications',
            default => 'name',
        };

        throw ValidationException::withMessages([
            "{$errorPrefix}.{$field}" => 'A matching value already exists. Review this field and try again.',
        ]);
    }
}
