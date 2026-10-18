<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// Dipakai untuk tambah (store) dan ubah (update) event
class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // pengecekan role sudah dilakukan middleware role:admin
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'venue' => ['required', 'string', 'max:255'],
            'start_at' => ['required', 'date'],
            'status' => ['required', 'in:draft,published'],
            // banner opsional: maksimal 2 MB, harus berupa gambar
            'banner' => ['nullable', 'image', 'max:2048'],
        ];
    }
}
