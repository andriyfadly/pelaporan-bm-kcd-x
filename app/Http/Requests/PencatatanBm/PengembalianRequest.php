<?php

namespace App\Http\Requests\PencatatanBm;

use App\Models\PencatatanBm\InventarisUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pengembalian satu baris Buku Penyaluran: banyak unit, satu Berita Acara.
 * Kepemilikan sekolah dan izin per unit dicek di controller karena unit baru
 * diketahui setelah query.
 */
class PengembalianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unit_ids' => ['required', 'array', 'min:1', 'max:500'],
            'unit_ids.*' => ['required', 'uuid', 'distinct'],
            // Lebar register tiga digit adalah minimum; penyimpanan mendukung
            // sepuluh digit. Tidak menerima rentang, pecahan, atau angka nol.
            'unit_reg' => ['nullable', 'string', 'max:10', 'regex:/^[0-9]{1,10}$/', 'not_regex:/^0+$/'],
            'kondisi' => ['required', Rule::in(array_keys(InventarisUnit::KONDISI))],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.now()->toDateString(), 'before_or_equal:'.now()->toDateString()],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
