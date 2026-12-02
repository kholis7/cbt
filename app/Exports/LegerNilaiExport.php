<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class LegerNilaiExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithStrictNullComparison
{
    public function __construct(private readonly array $ledger) {}

    public function array(): array
    {
        ['class' => $class, 'examType' => $examType, 'students' => $students, 'subjects' => $subjects, 'scores' => $scores] = $this->ledger;
        $rows = [
            ['Leger Nilai', $class->nama],
            ['Jenis Ujian', $examType?->nama ?? '-'],
            ['No. Peserta', 'Nama Siswa', ...$subjects->pluck('kode_mapel')->all()],
        ];

        foreach ($students as $student) {
            $row = [$student->no_peserta ?? '-', $student->nama];
            foreach ($subjects as $subject) {
                $score = $scores[$student->id][$subject->id] ?? null;
                $row[] = $score === null ? '-' : (float) $score;
            }
            $rows[] = $row;
        }

        if ($subjects->isNotEmpty()) {
            $rows[] = ['Kode Mapel', 'Nama Mapel'];
            foreach ($subjects as $subject) {
                $rows[] = [$subject->kode_mapel, $subject->nama_mapel];
            }
        }

        return $rows;
    }

    public function columnFormats(): array
    {
        $formats = [];
        for ($index = 0, $count = $this->ledger['subjects']->count(); $index < $count; $index++) {
            $formats[Coordinate::stringFromColumnIndex($index + 3)] = '0.00';
        }

        return $formats;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
