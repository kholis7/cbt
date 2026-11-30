<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Imports\HeadingRowFormatter;

class MasterDataSheetImport implements ToCollection, WithEvents, WithHeadingRow
{
    private Collection $rows;

    private array $headings = [];

    public function __construct()
    {
        $this->rows = collect();
    }

    public function collection(Collection $rows): void
    {
        $this->rows = $rows;
    }

    public function rows(): Collection
    {
        return $this->rows->map(fn (Collection $row) => $row->all());
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $worksheet = $event->sheet->getDelegate();
                $lastColumn = $worksheet->getHighestColumn(1);
                $headings = $worksheet->rangeToArray("A1:{$lastColumn}1", null, false, false)[0] ?? [];
                $this->headings = HeadingRowFormatter::format($headings);
            },
        ];
    }
}
