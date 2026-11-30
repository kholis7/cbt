@extends('layouts.portal')

@section('title', $configuration['title'])

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @error('hapus')
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <div>
                <h2 class="text-lg font-bold">{{ $configuration['title'] }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $configuration['description'] }}</p>
            </div>
            <a href="{{ route('portal.master-data.create', ['dataset' => $dataset]) }}" class="inline-flex justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Tambah Data</a>
        </div>

        <form method="GET" action="{{ route('portal.master-data.index', ['dataset' => $dataset]) }}" class="mt-5 flex flex-col gap-3 sm:flex-row">
            <label for="cari" class="sr-only">Cari {{ strtolower($configuration['title']) }}</label>
            <input id="cari" name="cari" type="search" value="{{ $cari }}" placeholder="Cari {{ strtolower($configuration['title']) }}"
                class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
            <label for="per_halaman" class="sr-only">Jumlah data per halaman</label>
            <select id="per_halaman" name="per_halaman" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                @foreach ([10, 25, 50, 100] as $jumlah)
                    <option value="{{ $jumlah }}" @selected($perHalaman === $jumlah)>{{ $jumlah }} per halaman</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold hover:bg-slate-50">Terapkan</button>
        </form>
    </section>

    <section class="mt-5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-3">No</th>
                        @foreach ($configuration['columns'] as $column)
                            <th scope="col" class="px-4 py-3">{{ $column['label'] }}</th>
                        @endforeach
                        <th scope="col" class="px-4 py-3">Opsi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($records as $record)
                        <tr>
                            <td class="px-4 py-3 text-slate-500">{{ $records->firstItem() + $loop->index }}</td>
                            @foreach ($configuration['columns'] as $column)
                                @php($value = data_get($record, $column['attribute']))
                                <td class="px-4 py-3">
                                    @if (($column['type'] ?? null) === 'status')
                                        <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $value ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $value ? 'Aktif' : 'Tidak Aktif' }}</span>
                                    @else
                                        {{ $value ?? ($column['empty'] ?? '-') }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('portal.master-data.edit', ['dataset' => $dataset, 'record' => $record->getKey()]) }}" class="font-semibold text-blue-700 hover:underline">Edit</a>
                                    <form action="{{ route('portal.master-data.destroy', ['dataset' => $dataset, 'record' => $record->getKey()]) }}" method="POST" onsubmit="return confirm('Hapus data ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="font-semibold text-red-700 hover:underline">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($configuration['columns']) + 2 }}" class="px-4 py-12 text-center text-slate-500">Belum ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $records->links() }}</div>
    </section>
@endsection
