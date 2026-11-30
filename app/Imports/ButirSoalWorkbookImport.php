<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ButirSoalWorkbookImport implements WithMultipleSheets
{
    private array $imports = [];

    public function __construct(private array $types)
    {
        foreach ($types as $sheet => $type) {
            $this->imports[$sheet] = new ButirSoalImport;
        }
    }

    public function sheets(): array
    {
        return $this->imports;
    }

    public function rows(): Collection
    {
        return collect($this->imports)->flatMap(function (ButirSoalImport $import, string $sheet) {
            return $import->rows()->map(fn (Collection $row, int $index) => $row->merge([
                '_sheet' => $sheet,
                '_line' => $index + 2,
                '_type' => $this->types[$sheet],
            ]));
        })->values();
    }
}
