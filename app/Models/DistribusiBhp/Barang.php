<?php

namespace App\Models\DistribusiBhp;

use App\Models\DistribusiBhp\Concerns\HasSumberDanaTable;
use App\Models\Master\Sekolah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Master barang BHP (`bhp_bos_barang` / `bhp_bopd_barang`).
 *
 * @property string $id
 * @property string|null $kode_barang
 * @property string $nama_barang
 * @property string|null $spesifikasi_barang_nusp
 * @property string $sekolah_id
 * @property string|null $satuan
 * @property string|null $kode_rekening_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read KodeRekening|null $kodeRekening
 * @property-read Collection<int, HargaBarang> $harga
 */
class Barang extends Model
{
    use HasFactory, HasSumberDanaTable, HasUuids;

    protected $fillable = [
        'kode_barang',
        'nama_barang',
        'spesifikasi_barang_nusp',
        'satuan',
        'kode_rekening_id',
        'sekolah_id',
    ];

    public static function suffixTabel(): string
    {
        return 'barang';
    }

    /** @return BelongsTo<KodeRekening, $this> */
    public function kodeRekening(): BelongsTo
    {
        return $this->belongsTo(KodeRekening::class, 'kode_rekening_id');
    }

    /**
     * Scope master satu sekolah; tanpa id tetap semua (admin KCD).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeMilik(Builder $query, ?string $sekolahId = null): Builder
    {
        return $query->when($sekolahId !== null && $sekolahId !== '', fn (Builder $q): Builder => $q->where('sekolah_id', $sekolahId));
    }

    /** @return BelongsTo<Sekolah, $this> */
    public function sekolah(): BelongsTo
    {
        return $this->belongsTo(Sekolah::class, 'sekolah_id');
    }

    /**
     * Riwayat harga urut tertua → terbaru, sehingga `harga->last()` selalu
     * harga terakhir yang sama dengan {@see hargaSatuanTerakhir()}.
     *
     * @return HasMany<HargaBarang, $this>
     */
    public function harga(): HasMany
    {
        return $this->hasMany(HargaBarang::class, 'barang_id')->orderBy('created_at');
    }

    /**
     * Harga master terakhir (0 bila belum ada harga). Dipakai sebagai snapshot
     * harga pada detail pengajuan agar laporan pengeluaran tidak bernilai 0.
     */
    public function hargaSatuanTerakhir(): int
    {
        $harga = $this->relationLoaded('harga')
            ? $this->harga->last()?->harga_satuan
            : $this->harga()->value('harga_satuan');

        return (int) ($harga ?? 0);
    }
}
