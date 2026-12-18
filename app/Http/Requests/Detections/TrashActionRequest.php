<?php

namespace App\Http\Requests\Detections;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pulihkan / hapus permanen isi sampah: `ids[]` terpilih atau `all=1` untuk seluruh sampah.
 * Bersama `all=1`, `node` membatasi aksi ke isi sampah node itu (mengikuti filter halaman sampah).
 */
class TrashActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('delete-detections');
    }

    public function rules(): array
    {
        return [
            'all' => ['nullable', 'boolean'],
            'node' => ['nullable', Rule::in(array_keys(config('hamapintar.nodes')))],
            'ids' => ['exclude_if:all,1', 'exclude_if:all,true', 'required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => 'Pilih minimal satu data di sampah.',
            'ids.min' => 'Pilih minimal satu data di sampah.',
            'ids.max' => 'Maksimal :max data dapat diproses sekaligus.',
            'ids.*.integer' => 'Data terpilih tidak valid.',
            'ids.*.distinct' => 'Data terpilih tidak boleh ganda.',
        ];
    }

    public function wantsAll(): bool
    {
        return $this->boolean('all');
    }

    /** Filter node untuk `all=1`; diabaikan saat memproses `ids[]` terpilih. */
    public function node(): ?string
    {
        return $this->wantsAll() ? $this->validated('node') : null;
    }

    /** @return array<int, int>|null null = seluruh isi sampah (atau seluruh isi sampah satu node) */
    public function ids(): ?array
    {
        return $this->wantsAll() ? null : array_map('intval', $this->validated('ids'));
    }
}
