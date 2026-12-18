<?php

namespace App\Http\Requests\Detections;

use Illuminate\Foundation\Http\FormRequest;

class DeleteSelectedDetectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('trash-detections');
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => 'Pilih minimal satu data deteksi yang akan dipindahkan ke sampah.',
            'ids.min' => 'Pilih minimal satu data deteksi yang akan dipindahkan ke sampah.',
            'ids.max' => 'Maksimal :max data dapat dipindahkan ke sampah sekaligus.',
            'ids.*.integer' => 'Data terpilih tidak valid.',
            'ids.*.distinct' => 'Data terpilih tidak boleh ganda.',
        ];
    }

    /** @return array<int, int> */
    public function ids(): array
    {
        return array_map('intval', $this->validated('ids'));
    }
}
