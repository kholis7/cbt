<?php

namespace App\Exports;

use App\Models\JawabanPeserta;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class RekapNilaiExport extends DefaultValueBinder implements FromCollection, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithMapping, WithStrictNullComparison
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
            'Jawaban Benar',
            'Jawaban Salah',
            'Nilai Non-Esai',
            'Nilai Esai',
            'Total Nilai',
        ];
    }

    public function map($attempt): array
    {
        $hasEssay = $attempt->jawaban->contains(
            fn (JawabanPeserta $answer) => $answer->butirSoal?->tipe_soal === 'ESAI'
        );

        return [
            $attempt->siswa->no_peserta,
            $attempt->siswa->nama,
            $attempt->siswa->kelas?->nama,
            $attempt->jadwal->bankSoal->mataPelajaran->nama_mapel,
            $attempt->jadwal->jenisUjian->nama,
            $attempt->selesai_pada?->format('Y-m-d H:i:s'),
            $attempt->jawaban->filter(fn (JawabanPeserta $answer) => $answer->is_benar === true)->count(),
            $attempt->jawaban->filter(fn (JawabanPeserta $answer) => $answer->is_benar === false)->count(),
            $attempt->nilai_otomatis,
            $hasEssay ? $attempt->nilai_esai : null,
            $attempt->nilai_akhir,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'I' => NumberFormat::FORMAT_TEXT,
            'J' => NumberFormat::FORMAT_TEXT,
            'K' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) || ($value !== null && isset($this->columnFormats()[$cell->getColumn()]))) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
