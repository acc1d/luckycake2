<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

class CustomerController extends CrudController
{
    protected function modelClass(): string
    {
        return Customer::class;
    }

    protected function imageDir(): string
    {
        return 'customers';
    }

    protected function searchable(): array
    {
        return ['name', 'email', 'phone', 'city'];
    }

    protected function filterable(): array
    {
        return ['status', 'customer_type'];
    }

    protected function defaulted(): array
    {
        return ['customer_type', 'country', 'payment_terms', 'status'];
    }

    protected function rules(?Model $record): array
    {
        // Saat membuat: wajib. Saat update: boleh tidak dikirim, tapi kalau dikirim tidak boleh kosong.
        $required = $record ? ['sometimes', 'required'] : ['required'];

        return [
            'customer_type' => ['nullable', Rule::in(['Company', 'Individual'])],
            'name' => [...$required, 'string', 'max:255'],
            'company_employer' => ['nullable', 'string', 'max:255'],
            'job_position' => ['nullable', 'string', 'max:255'],
            'street' => [...$required, 'string', 'max:255'],
            'street2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'zip' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => [...$required, 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'string', 'max:255'],
            'payment_terms' => ['nullable', Rule::in(['Immediate Payment', '15 Days', '30 Days'])],
            'status' => ['nullable', Rule::in(['Active', 'Inactive'])],
            'internal_notes' => ['nullable', 'string'],
        ];
    }
}
