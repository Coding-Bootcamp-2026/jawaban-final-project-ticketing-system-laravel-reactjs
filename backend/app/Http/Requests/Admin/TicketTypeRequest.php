<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TicketTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'price' => ['required', 'integer', 'min:0'],
            'quota' => ['required', 'integer', 'min:1'],
        ];

        // event_id hanya diisi saat membuat jenis tiket baru (POST).
        // Saat update, jenis tiket tidak bisa dipindah ke event lain.
        if ($this->isMethod('post')) {
            $rules['event_id'] = ['required', 'exists:events,id'];
        }

        return $rules;
    }

    /**
     * Validasi tambahan setelah rules di atas:
     * kuota tidak boleh lebih kecil dari tiket yang sudah terjual.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $ticketType = $this->route('ticket_type'); // null saat POST

                if ($ticketType && (int) $this->input('quota') < $ticketType->sold) {
                    $validator->errors()->add(
                        'quota',
                        "Kuota tidak boleh kurang dari tiket yang sudah terjual ({$ticketType->sold})."
                    );
                }
            },
        ];
    }
}
