<?php

namespace App\Http\Requests\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Models\PencatatanBm\InventarisUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edit satu baris barang (satu unit atau satu rentang register). Volume ikut
 * bisa diubah seperti acuan: menambah volume membuat unit baru dengan nomor
 * register berikutnya, mengurangi volume menghapus unit dengan nomor terbesar.
 */
class UpdateInventarisRequest extends FormRequest
{
    use ResolvesSekolah;

    public function authorize(): bool
    {
        $unit = $this->route('unit');

        if (! $unit instanceof InventarisUnit) {
            return false;
        }

        $sekolahPengguna = $this->resolveSekolahId($this);

        if ($sekolahPengguna !== null && $sekolahPengguna !== $unit->sekolah_id) {
            abort(404);
        }

        return true;
    }

    /**
     * Sentinel `-` bukan pilihan form; frontend mengirim string kosong untuk
     * "belum ditentukan" dan nilai itu berarti "jangan ubah kondisi".
     */
    protected function prepareForValidation(): void
    {
        if ($this->input('kondisi') === '') {
            $this->merge(['kondisi' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $unit = $this->route('unit');
        assert($unit instanceof InventarisUnit);

        return [
            'kode_barang' => ['required', 'string', 'max:100'],
            // Sama seperti modal edit acuan (`import_barang.php:744-770%%`):
            // merek, bahan, satuan, dan harga ditandai required.
            'nama_barang' => ['required', 'string', 'max:255'],
            'merk_tipe' => ['required', 'string', 'max:255'],
            'bahan' => ['required', 'string', 'max:100'],
            'satuan' => ['required', 'string', 'max:50'],
            'harga_satuan' => ['required', 'numeric', 'min:0'],
            'nilai_perolehan_unit' => ['nullable', 'numeric', 'min:0'],
            'asal_perolehan' => ['nullable', 'string', 'max:150'],
            'no_sertifikat' => ['nullable', 'string', 'max:255'],
            'tanggal_perolehan' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'volume' => ['nullable', 'integer', 'min:1', 'max:500'],
            'kondisi' => ['nullable', Rule::in(array_keys(InventarisUnit::KONDISI))],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['required', 'uuid'],
        ];
    }
}
