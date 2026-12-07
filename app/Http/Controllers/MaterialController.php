<?php

namespace App\Http\Controllers;

use App\Models\Material;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class MaterialController extends CrudController
{
    protected function modelClass(): string
    {
        return Material::class;
    }

    protected function imageDir(): string
    {
        return 'materials';
    }

    protected function relations(): array
    {
        return ['vendor:id,name'];
    }

    protected function defaulted(): array
    {
        return ['product_type', 'track_inventory', 'unit', 'qty_on_hand', 'cost', 'status'];
    }

    protected function rules(?Model $record): array
    {
        $required = $this->required($record);

        return [
            'reference' => [$required, 'string', 'max:50', Rule::unique('materials', 'reference')->ignore($record?->id)],
            'name' => [$required, 'string', 'max:255'],
            'product_type' => ['nullable', 'string', 'max:50'],
            'track_inventory' => ['nullable', 'boolean'],
            'unit' => ['nullable', 'string', 'max:20'],
            'qty_on_hand' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'], // boleh kosong (mis. Air)
            'status' => ['nullable', 'string', 'max:20'],
            'internal_notes' => ['nullable', 'string'],
        ];
    }
}
