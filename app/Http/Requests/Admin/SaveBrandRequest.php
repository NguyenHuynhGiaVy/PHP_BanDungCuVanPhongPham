<?php

namespace App\Http\Requests\Admin;

use App\Models\Brand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveBrandRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->filled('slug')) {
            return;
        }

        $brand = $this->route('brand');

        if ($brand instanceof Brand && is_string($brand->slug) && $brand->slug !== '') {
            $this->merge(['slug' => $brand->slug]);

            return;
        }

        $name = $this->input('name');

        if (! is_string($name) || trim($name) === '') {
            return;
        }

        $baseSlug = Str::slug($name);

        if ($baseSlug === '') {
            $baseSlug = 'brand-'.Str::lower(Str::random(6));
        }

        $slug = $baseSlug;
        $suffix = 2;

        while (Brand::query()
            ->where('slug', $slug)
            ->when($brand instanceof Brand, static fn ($query) => $query->whereKeyNot($brand->id))
            ->exists()) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        $this->merge(['slug' => $slug]);
    }
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('manage_categories') ?? false;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $brand = $this->route('brand');

        return [
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'required',
                'string',
                'max:180',
                Rule::unique('brands', 'slug')->ignore($brand instanceof Brand ? $brand->id : null),
            ],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'status' => ['required', 'boolean'],
        ];
    }
}
