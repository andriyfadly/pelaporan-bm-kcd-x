<?php

namespace App\Http\Requests\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Models\PencatatanBm\InventarisUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKondisiRequest extends FormRequest
{
    use ResolvesSekolah;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $sekolahId = $this->unit()->sekolah_id;

        $ruangRule = [
            'nullable', 'uuid',
            Rule::exists('master_data_ruang', 'id')
                ->where('sekolah_id', $sekolahId)
                ->whereNull('deleted_at'),
        ];

        $pegawaiRule = [
            'nullable', 'uuid',
            Rule::exists('master_data_pegawai', 'id')
                ->where('sekolah_id', $sekolahId)
                ->whereNull('deleted_at'),
        ];

        return [
            // Ruang/pegawai wajib milik sekolah unit (isolasi tenant di lapisan validasi).
            'kondisi' => ['required_without:items', Rule::in(array_keys(InventarisUnit::KONDISI))],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'ruang_id' => $ruangRule,
            'pegawai_id' => $pegawaiRule,
            // Acuan tidak membatasi jumlah unit per suntingan; samakan dengan
            // batas volume form (500) supaya modal edit seluruh baris tidak ditolak.
            'items' => ['sometimes', 'array', 'min:1', 'max:500'],
            'items.*.id' => ['required_with:items', 'uuid', 'exists:inventaris_unit,id'],
            'items.*.kondisi' => ['required_with:items', Rule::in(array_keys(InventarisUnit::KONDISI))],
            'items.*.keterangan' => ['nullable', 'string', 'max:1000'],
            'items.*.ruang_id' => $ruangRule,
            'items.*.pegawai_id' => $pegawaiRule,
        ];
    }

    private function unit(): InventarisUnit
    {
        $unit = $this->route('unit');
        assert($unit instanceof InventarisUnit);

        return $unit;
    }
}
