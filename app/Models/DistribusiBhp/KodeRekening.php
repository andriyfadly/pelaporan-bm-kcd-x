<?php

namespace App\Models\DistribusiBhp;

use App\Models\DistribusiBhp\Concerns\HasSumberDanaTable;
use App\Models\Master\Sekolah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $sekolah_id
 * @property string $id
 * @property string $kode
 * @property string $nama
 * @property string|null $kode_barang
 * @property string|null $uraian_kode_barang
 * @property Carbon|null $created_at
 * @property-read Sekolah|null $sekolah
 * @property Carbon|null $updated_at
 */
class KodeRekening extends Model
{
    use HasFactory, HasSumberDanaTable, HasUuids;

    protected $fillable = [
        'kode',
        'nama',
        'kode_barang',
        'uraian_kode_barang',
        'sekolah_id',
    ];

    public static function suffixTabel(): string
    {
        return 'kode_rekening';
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
}
