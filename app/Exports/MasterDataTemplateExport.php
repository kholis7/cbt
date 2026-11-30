<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class MasterDataTemplateExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            new MasterDataTemplateSheetExport('Data_Siswa', [
                'no_peserta',
                'nama',
                'kelas',
                'sesi',
                'ruangan',
                'username',
                'password',
                'id_server',
                'status_aktif',
                'password_tampil',
                'foto',
            ]),
            new MasterDataTemplateSheetExport('Data_Guru', [
                'nip',
                'nama',
                'username',
                'password',
                'level_akses',
            ]),
            new MasterDataTemplateSheetExport('Data_Pelajaran', [
                'kode_mapel',
                'nama_mapel',
            ]),
        ];
    }
}
