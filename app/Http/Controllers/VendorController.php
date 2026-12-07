<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class VendorController extends CrudController
{
    protected function modelClass(): string
    {
        return Vendor::class;
    }

    protected function imageDir(): string
    {
        return 'vendors';
    }

    protected function searchable(): array
    {
        return ['name', 'email', 'phone', 'city'];
    }

    protected function filterable(): array
    {
        return ['status', 'vendor_type'];
    }

    protected function relations(): array
    {
        return ['parent:id,name', 'contacts:id,parent_id,name,job_position,phone,mobile,email'];
    }

    protected function defaulted(): array
    {
        return ['vendor_type', 'is_pkp', 'status'];
    }

    protected function rules(?Model $record): array
    {
        $required = $this->required($record);
        $parentRules = ['nullable', 'integer', 'exists:vendors,id'];
        if ($record) {
            $parentRules[] = Rule::notIn([$record->id]); // tidak boleh jadi induk dirinya sendiri
        }

        return [
            'vendor_type' => ['nullable', Rule::in(['Company', 'Individual'])],
            'name' => [$required, 'string', 'max:255'],
            'parent_id' => $parentRules,
            'job_position' => ['nullable', 'string', 'max:255'],
            'street' => ['nullable', 'string', 'max:255'],
            'street2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'zip' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'is_pkp' => ['nullable', 'boolean'],
            'phone' => ['nullable', 'string', 'max:50'],
            'mobile' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:20'],
            'internal_notes' => ['nullable', 'string'],
        ];
    }
}
