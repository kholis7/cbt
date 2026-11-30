<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MasterDataWorkbookImport implements WithMultipleSheets
{
    private array $sheetImports;

    public function __construct()
    {
        $this->sheetImports = [
            'Data_Siswa' => new MasterDataSheetImport,
            'Data_Guru' => new MasterDataSheetImport,
            'Data_Pelajaran' => new MasterDataSheetImport,
        ];
    }

    public function sheets(): array
    {
        return $this->sheetImports;
    }

    public function rows(): array
    {
        return array_map(
            fn (MasterDataSheetImport $sheet) => $sheet->rows()->all(),
            $this->sheetImports
        );
    }

    public function headings(): array
    {
        return array_map(
            fn (MasterDataSheetImport $sheet) => $sheet->headings(),
            $this->sheetImports
        );
    }
}
