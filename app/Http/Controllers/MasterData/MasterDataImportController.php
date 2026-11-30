<?php

namespace App\Http\Controllers\MasterData;

use App\Exports\MasterDataTemplateExport;
use App\Http\Controllers\Controller;
use App\Services\MasterDataImportService;
use App\Services\StudentPhotoArchive;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Exceptions\SheetNotFoundException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MasterDataImportController extends Controller
{
    public function index(): View
    {
        return view('master-data.import.index');
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new MasterDataTemplateExport, 'template-import-data-master.xlsx');
    }

    public function store(Request $request, MasterDataImportService $importService): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required_without:foto_zip', 'nullable', 'file', 'mimes:xlsx', 'max:10240'],
            'foto_zip' => ['nullable', 'file', 'extensions:zip', 'mimes:zip', 'max:30720'],
        ]);

        if (empty($validated['file'])) {
            $counts = (new StudentPhotoArchive)->uploadStandalone($validated['foto_zip']);

            return Redirect::route('portal.master-data.import.index')->with(
                'status',
                "ZIP foto berhasil diproses: {$counts['arsip']} foto disimpan dan {$counts['dipasang']} foto siswa dipasang.",
            );
        }

        try {
            $counts = $importService->import($validated['file'], $request->user()->nama, $validated['foto_zip'] ?? null);
        } catch (SheetNotFoundException) {
            throw ValidationException::withMessages([
                'file' => 'Workbook harus memiliki sheet Data_Siswa, Data_Guru, dan Data_Pelajaran.',
            ]);
        }

        return Redirect::route('portal.master-data.import.index')
            ->with('status', sprintf(
                'Impor berhasil: %d siswa, %d guru/admin, dan %d mata pelajaran.',
                $counts['Data_Siswa'],
                $counts['Data_Guru'],
                $counts['Data_Pelajaran']
            ))
            ->with('status_siswa', sprintf(
                'Data Siswa: %d baru, %d diperbarui, %d dilewati.',
                $counts['siswa']['baru'], $counts['siswa']['diperbarui'], $counts['siswa']['dilewati']
            ));
    }
}
