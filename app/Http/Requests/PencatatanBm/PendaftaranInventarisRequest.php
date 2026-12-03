<?php

namespace App\Http\Requests\PencatatanBm;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PendaftaranInventarisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Field form input manual/edit. Kontrak impor Excel ada di
     * `PendaftaranInventarisController::HEADER_ACUAN` (9 kolom, urutan
     * `template_import_inventaris.xlsx` acuan): Kode Barang, Nama Barang,
     * Merek / Type, Tanggal, Bulan Perolehan, Tahun Perolehan, Satuan, Volume,
     * Harga Satuan.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Acuan menandai kelima field ini `required` di modal manual
            // (`import_barang.php:682-706`); nama barang terisi otomatis dari
            // kode barang, jadi kosong berarti kode tidak dikenal katalog.
            'kode_barang' => ['required', 'string', 'max:100'],
            'nama_barang' => ['required', 'string', 'max:255'],
            'merk_tipe' => ['required', 'string', 'max:255'],
            'bahan' => ['required', 'string', 'max:100'],
            'no_sertifikat' => ['nullable', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:50'],
            'tanggal_perolehan' => ['required', 'date'],
            'volume' => ['required', 'integer', 'min:1', 'max:500'],
            'harga_satuan' => ['required', 'numeric', 'min:0'],
            'asal_perolehan' => ['nullable', 'string', 'max:150'],
            // Acuan memisahkan keadaan saat dibeli dari rincian kondisi per unit
            // (`import_barang.php:687`): form manual hanya memilih keadaan.
            'keadaan_perolehan' => ['required', Rule::in(['B', 'RR', 'RB'])],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'kode_barang.required' => 'Kode barang wajib diisi.',
            'nama_barang.required' => 'Nama barang wajib diisi: pilih kode barang yang ada di katalog.',
            'merk_tipe.required' => 'Merek / type wajib diisi.',
            'bahan.required' => 'Bahan / material wajib diisi.',
            'satuan.required' => 'Satuan wajib diisi.',
            'harga_satuan.required' => 'Harga satuan wajib diisi.',
            'volume.min' => 'Volume minimal 1 unit.',
            'tanggal_perolehan.required' => 'Tanggal perolehan wajib diisi: nomor register diulang tiap tahun.',
        ];
    }
}
