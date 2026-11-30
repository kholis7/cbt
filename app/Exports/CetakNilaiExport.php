<?php

namespace App\Exports;

use App\Models\JawabanPeserta;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class CetakNilaiExport implements FromCollection, WithHeadings, WithMapping
{
    public function __construct(private readonly Collection $participants) {}

    public function collection(): Collection
    {
        return $this->participants;
    }

    public function headings(): array
    {
        return [
            'No Peserta',
            'Nama Siswa',
            'Kelas',
            'Lama Pengerjaan (menit)',
            'Jawaban Benar',
            'Jawaban Salah',
            'Nilai Non-Esai',
            'Nilai Esai',
            'Total Nilai',
            'Status',
        ];
    }

    public function map($participant): array
    {
        $hasEssay = $participant->jawaban->contains(
            fn (JawabanPeserta $answer) => $answer->butirSoal?->tipe_soal === 'ESAI'
        );

        return [
            $participant->siswa->no_peserta,
            $participant->siswa->nama,
            $participant->siswa->kelas?->nama,
            $participant->mulai_pada
                ? (int) $participant->mulai_pada->diffInMinutes($participant->selesai_pada ?? now())
                : null,
            $participant->jawaban_benar_count,
            $participant->jawaban_salah_count,
            $participant->nilai_otomatis,
            $hasEssay ? $participant->nilai_esai : null,
            $participant->nilai_akhir,
            $participant->selesai_pada ? 'Selesai' : ($participant->mulai_pada ? $participant->status : 'Belum Ujian'),
        ];
    }
}
