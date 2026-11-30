<?php

namespace App\Exports;

use App\Services\ButirSoalImportService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

class ButirSoalTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        $sheets = [];
        foreach (ButirSoalImportService::SHEETS as $title => $type) {
            $headings = match ($type) {
                'PG', 'PG_KOMPLEKS' => ['No Soal', 'Soal', 'PilA', 'PilB', 'PilC', 'PilD', 'PilE', 'Jawaban', 'file1', 'file2', 'fileA', 'fileB', 'fileC', 'fileD', 'fileE'],
                'BENAR_SALAH' => ['No Soal', 'Soal', 'Pernyataan1', 'Kunci1', 'Pernyataan2', 'Kunci2', 'Pernyataan3', 'Kunci3', 'Pernyataan4', 'Kunci4', 'Pernyataan5', 'Kunci5', 'file1', 'file2'],
                'MENJODOHKAN' => ['No Soal', 'Soal', 'Kiri1', 'Kanan1', 'Kiri2', 'Kanan2', 'Kiri3', 'Kanan3', 'Kiri4', 'Kanan4', 'Kiri5', 'Kanan5', 'file1', 'file2'],
                'ISIAN_SINGKAT' => ['No Soal', 'Soal', 'Jawaban', 'file1', 'file2'],
                'ESAI' => ['No Soal', 'Soal', 'Rubrik', 'file1', 'file2'],
            };
            $sheets[] = new class($title, $headings) implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
            {
                public function __construct(private string $name, private array $columns) {}

                public function array(): array
                {
                    return [];
                }

                public function headings(): array
                {
                    return $this->columns;
                }

                public function title(): string
                {
                    return $this->name;
                }
            };
        }

        return $sheets;
    }
}
