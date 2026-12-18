<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Controller;
use App\Models\Master\KodeBarang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;

class KodeBarangController extends Controller
{
    use SearchesText;

    public function index(Request $request): Response|JsonResponse
    {
        $search = trim((string) $request->input('search', $request->input('q', '')));

        $query = KodeBarang::query()
            ->when($search, fn ($q) => $this->whereAnyLike($q, ['kode_barang', 'uraian', 'kodering_aset', 'jenis_aset'], $search))
            ->orderBy('kode_barang', 'asc');

        if ($request->wantsJson() || $request->has('ajax')) {
            return response()->json($query->limit(50)->get());
        }

        $items = $query->paginate(25)->withQueryString();

        return Inertia::render('Admin/KodeBarang/Index', [
            'items' => $items,
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode_barang' => 'required|string|max:50',
            'uraian' => 'required|string|max:255',
            'kodering_aset' => 'nullable|string|max:100',
            'jenis_aset' => 'nullable|string|max:100',
            'umur_ekonomis' => 'nullable|integer|min:0',
            'satuan' => 'nullable|string|max:50',
            'harga_standar' => 'nullable|numeric|min:0',
        ]);

        KodeBarang::updateOrCreate(
            ['kode_barang' => $validated['kode_barang']],
            $validated
        );

        return back()->with('success', 'Kode barang berhasil disimpan.');
    }

    public function destroy(KodeBarang $kodeBarang): RedirectResponse
    {
        $kodeBarang->delete();

        return back()->with('success', 'Kode barang berhasil dihapus.');
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => 'required|file|max:10240',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());

        // Acuan menerima `.xlsx` dan `.xls` (`import_kode_barang.php:26-30`).
        if (! in_array($ext, ['xlsx', 'xls'], true)) {
            return back()->with('error', 'Gagal membaca file Excel!');
        }

        $signature = (string) file_get_contents($file->getRealPath(), false, null, 0, 8);
        $validSignature = $ext === 'xlsx'
            ? str_starts_with($signature, 'PK')
            : str_starts_with($signature, "\xD0\xCF\x11\xE0");

        if (! $validSignature) {
            return back()->with('error', 'Gagal membaca file Excel!');
        }

        try {
            $rows = IOFactory::load($file->getRealPath())->getActiveSheet()->toArray();
        } catch (\Throwable) {
            return back()->with('error', 'Gagal membaca file Excel!');
        }

        $count = 0;

        DB::transaction(function () use ($rows, &$count) {
            foreach (array_slice($rows, 1) as $row) {
                $kode = trim((string) ($row[0] ?? ''));
                if ($kode === '') {
                    continue;
                }

                KodeBarang::updateOrCreate(
                    ['kode_barang' => $kode],
                    [
                        'uraian' => trim((string) ($row[1] ?? '')),
                        'kodering_aset' => trim((string) ($row[2] ?? '')) ?: null,
                        'jenis_aset' => trim((string) ($row[3] ?? '')) ?: null,
                        'umur_ekonomis' => (int) ($row[4] ?? 0),
                    ]
                );
                $count++;
            }
        });

        activity('sistem')
            ->event('import-kode-barang')
            ->withProperties([
                'ringkasan' => "Impor kode barang: {$count} baris",
                'jumlah' => $count,
            ])
            ->log('import-kode-barang');

        return back()->with('success', "Berhasil mengimpor {$count} data ke database!");
    }

}
