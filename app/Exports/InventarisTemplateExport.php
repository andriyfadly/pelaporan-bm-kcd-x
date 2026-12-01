<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * Template impor unit inventaris dengan urutan kolom persis
 * `template_import_inventaris.xlsx` acuan (9 kolom). Berkas 11 kolom lama
 * ditolak parser supaya kolom tidak bergeser diam-diam.
 */
class InventarisTemplateExport implements FromCollection, ShouldAutoSize, WithHeadings
{
    /**
     * @param  Collection<int, array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int, 6: string, 7: int, 8: float}>  $contoh
     */
    public function __construct(private readonly Collection $contoh) {}

    public function collection(): Collection
    {
        return $this->contoh;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return [
            'Kode Barang', 'Nama Barang', 'Merek / Type', 'Tanggal',
            'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan',
        ];
    }
}
