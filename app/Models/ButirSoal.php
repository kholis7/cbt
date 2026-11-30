<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ButirSoal extends Model
{
    protected $table = 'butir_soal';

    protected $fillable = [
        'bank_soal_id',
        'tipe_soal',
        'pertanyaan_html',
        'gambar_soal_path',
        'media_json',
        'opsi_json',
        'kunci_jawaban_json',
        'rubrik_esai',
        'bobot_poin',
        'is_draft',
        'nomor_impor',
    ];

    protected function casts(): array
    {
        return [
            'opsi_json' => 'array',
            'media_json' => 'array',
            'kunci_jawaban_json' => 'array',
            'bobot_poin' => 'decimal:2',
            'is_draft' => 'boolean',
        ];
    }

    public function bankSoal(): BelongsTo
    {
        return $this->belongsTo(BankSoal::class, 'bank_soal_id');
    }

    public function jawabanPeserta(): HasMany
    {
        return $this->hasMany(JawabanPeserta::class, 'butir_soal_id');
    }
}
