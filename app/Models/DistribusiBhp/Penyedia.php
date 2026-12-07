<?php

namespace App\Models\DistribusiBhp;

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
 * @property string $sekolah_id
 * @property string $nama
 * @property string|null $alamat
 * @property string|null $telepon
 * @property string|null $email
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Penerimaan> $penerimaan
 * @property-read Sekolah|null $sekolah
 */
class Penyedia extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'bhp_penyedia';

    protected $fillable = [
        'nama',
        'sekolah_id',
        'alamat',
        'telepon',
        'email',
    ];

    /** @return HasMany<Penerimaan, $this> */
    public function penerimaan(): HasMany
    {
        return $this->hasMany(Penerimaan::class, 'penyedia_id');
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
