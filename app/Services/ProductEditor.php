<?php

namespace App\Services;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Validation\CatalogRules;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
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
    public static function revision(Product $product): string
    {
        return hash('sha256', serialize([
            $product->getAttributes(),
            $product->specifications->toArray(),
            $product->images->toArray(),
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
                    if (self::revision($product) !== $revision) {
                        throw ValidationException::withMessages(['data.name' => 'This product changed. Reload before saving.']);
                    }
                }

                $values = $this->validate($product, $data);
                $product->fill(Arr::except($values, ['slug', 'specifications', 'gallery', 'uploads']));
                $product->slug = $values['slug'];
                $product->save();
                $this->specifications($product, $values['specifications']);
                $photos->sync($product, $values['gallery'], $values['uploads']);

                return $product;
            });
        } catch (Throwable $error) {
            $photos->discardNew();
            if ($error instanceof UniqueConstraintViolationException) {
                $field = match (true) {
                    str_contains($error->getMessage(), 'sku') => 'sku',
                    str_contains($error->getMessage(), 'specification_name') => 'specifications',
                    default => 'name',
                };

                throw ValidationException::withMessages(["data.$field" => 'A matching value already exists. Review this field and try again.']);
            }

            throw $error;
        }

        $photos->discardObsolete();

        return $saved->unsetRelations()->refresh();
    }

    private function validate(Product $product, array $data): array
    {
        $data += ['specifications' => [], 'gallery' => [], 'uploads' => []];
        $data['sku'] = filled($data['sku'] ?? null) ? trim($data['sku']) : null;
        $data['slug'] = $product->exists ? $product->slug : $this->slug($data['name']);
        $rules = CatalogRules::product($product->exists ? $product : null);
        // Allow an old assignment to be retained when taking a product offline.
        $keepInactive = $product->exists && (string) $product->category_id === (string) $data['category_id']
            && $data['status'] === ProductStatus::Draft->value;
        if ($keepInactive) {
            $rules['category_id'] = ['required', 'integer', Rule::exists('categories', 'id')];
        }

        $rules['status'] = ['required', Rule::enum(ProductStatus::class)];
        $rules += [
            'specifications' => ['present', 'array'],
            'specifications.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
            'specifications.*.specification_name' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'specifications.*.specification_value' => ['required', 'string', 'max:15000'],
            'gallery' => ['present', 'array'],
            'gallery.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'gallery.*.file' => ['required'],
            'gallery.*.alt_text' => ['nullable', 'string', 'max:255'],
            'uploads' => ['present', 'array'],
        ];

        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            $messages = $validator->errors()->getMessages();
            throw ValidationException::withMessages(collect($messages)->mapWithKeys(
                fn (array $errors, string $key) => ['data.'.explode('.', $key)[0] => $errors]
            )->all());
        }

        $category = Category::lockForUpdate()->find($data['category_id']);
        if (! $category || (! $category->is_active && ! $keepInactive)) {
            throw ValidationException::withMessages(['data.category_id' => 'Choose an active category.']);
        }

        return $validator->validated();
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

    private function specifications(Product $product, array $rows): void
    {
        $existing = $product->specifications->keyBy('id');
        $kept = collect($rows)->pluck('id')->filter();
        if ($kept->diff($existing->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['data.specifications' => 'Reload and check the specifications.']);
        }

        // Free old labels first so two rows can exchange names under the unique index.
        foreach ($existing as $id => $spec) {
            if (! $kept->contains($id)) {
                $spec->delete();
            }
        }
        foreach ($rows as $row) {
            if (isset($row['id']) && $existing[$row['id']]->specification_name !== $row['specification_name']) {
                $existing[$row['id']]->update(['specification_name' => (string) Str::uuid()]);
            }
        }
        foreach (array_values($rows) as $position => $row) {
            $spec = isset($row['id']) ? $existing[$row['id']] : $product->specifications()->make();
            $spec->fill(Arr::only($row, ['specification_name', 'specification_value']));
            $spec->sort_order = $position;
            $spec->save();
        }
    }

    public function delete(Product $product, string $revision): bool
    {
        Gate::authorize('delete', $product);
        $photos = new ProductPhotos;

        try {
            $deleted = DB::transaction(function () use ($product, $revision, $photos): bool {
                $locked = Product::lockForUpdate()->findOrFail($product->id);
                if ($locked->inquiryProducts()->exists() || self::revision($locked) !== $revision) {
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
}
