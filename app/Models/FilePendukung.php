<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FilePendukung extends Model
{
    protected $table = 'file_pendukung';

    protected $fillable = [
        'nama_file',
        'path_file',
        'tipe_file',
        'ukuran_kb',
        'kode_bank',
    ];

    protected function casts(): array
    {
        return [
            'ukuran_kb' => 'integer',
        ];
    }

    public function bankSoal(): BelongsTo
    {
        return $this->belongsTo(BankSoal::class, 'kode_bank', 'kode_bank');
    }
}
