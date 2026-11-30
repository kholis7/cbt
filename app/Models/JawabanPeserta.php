<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JawabanPeserta extends Model
{
    protected $table = 'jawaban_peserta';

    protected $fillable = [
        'ujian_peserta_id',
        'butir_soal_id',
        'jawaban_json',
        'is_ragu',
        'is_benar',
        'skor_esai',
        'catatan_guru',
    ];

    protected function casts(): array
    {
        return [
            'jawaban_json' => 'array',
            'is_ragu' => 'boolean',
            'is_benar' => 'boolean',
            'skor_esai' => 'decimal:2',
        ];
    }

    public function ujianPeserta(): BelongsTo
    {
        return $this->belongsTo(UjianPeserta::class, 'ujian_peserta_id');
    }

    public function butirSoal(): BelongsTo
    {
        return $this->belongsTo(ButirSoal::class, 'butir_soal_id');
    }
}
