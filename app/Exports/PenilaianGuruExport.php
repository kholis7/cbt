<?php

namespace App\Exports;

use App\Models\UjianPeserta;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class PenilaianGuruExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private readonly Collection $attempts) {}

    public function collection(): Collection
    {
        return $this->attempts;
    }

    public function headings(): array
    {
        return [
            'No Peserta',
            'Nama Siswa',
            'Kelas',
            'Mata Pelajaran',
            'Jenis Ujian',
            'Selesai Pada',
            'Lama Pengerjaan (menit)',
            'Benar',
            'Salah',
            'Nilai Otomatis',
            'Nilai Esai',
            'Nilai Akhir',
        ];
    }

    /** @param UjianPeserta $attempt */
    public function map($attempt): array
    {
        $answers = $attempt->jawaban;
        $hasEssay = $answers->contains(fn ($answer) => $answer->butirSoal?->tipe_soal === 'ESAI');

        return [
            $attempt->siswa->no_peserta,
            $attempt->siswa->nama,
            $attempt->siswa->kelas?->nama,
            $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel,
            $attempt->jadwal->jenisUjian->nama,
            $attempt->selesai_pada?->format('Y-m-d H:i:s'),
            $attempt->mulai_pada && $attempt->selesai_pada
                ? (int) $attempt->mulai_pada->diffInMinutes($attempt->selesai_pada)
                : null,
            $answers->where('is_benar', true)->count(),
            $answers->where('is_benar', false)->count(),
            $attempt->nilai_otomatis,
            $hasEssay ? $attempt->nilai_esai : null,
            $attempt->nilai_akhir,
        ];
    }
}
