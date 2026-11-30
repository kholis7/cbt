@extends('layouts.portal')

@section('title', ($record->exists ? 'Edit' : 'Tambah').' '.$configuration['title'])

@section('content')
    <form action="{{ $record->exists ? route('portal.master-data.update', ['dataset' => $dataset, 'record' => $record->getKey()]) : route('portal.master-data.store', ['dataset' => $dataset]) }}" method="POST" class="mx-auto max-w-3xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($record->exists)
            @method('PUT')
        @endif

        @foreach ($configuration['fields'] as $field)
            @php($value = old($field['name'], $record->getAttribute($field['name'])))
            <div>
                @if (($field['type'] ?? null) === 'checkbox')
                    <input type="hidden" name="{{ $field['name'] }}" value="0">
                    <label class="flex items-center gap-2 text-sm font-medium">
                        <input type="checkbox" name="{{ $field['name'] }}" value="1" @checked((bool) $value)
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-600">
                        {{ $field['label'] }}
                    </label>
                @else
                    <label for="{{ $field['name'] }}" class="mb-1.5 block text-sm font-semibold">{{ $field['label'] }}</label>
                    @if (($field['type'] ?? null) === 'select')
                        <select id="{{ $field['name'] }}" name="{{ $field['name'] }}" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                            <option value="">Pilih {{ strtolower($field['label']) }}</option>
                            @foreach ($options[$field['name']] as $option)
                                <option value="{{ $option->id }}" @selected((string) $value === (string) $option->id)>{{ $option->nama }}</option>
                            @endforeach
                        </select>
                    @elseif (($field['type'] ?? null) === 'textarea')
                        <textarea id="{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">{{ $value }}</textarea>
                    @else
                        <input id="{{ $field['name'] }}" name="{{ $field['name'] }}" type="{{ $field['type'] ?? 'text' }}" value="{{ $value }}"
                            @if (($field['type'] ?? null) === 'number') min="1" @endif
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm focus:border-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-600/20">
                    @endif
                @endif
                @error($field['name'])<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        @endforeach

        <div class="flex justify-end gap-3 border-t border-slate-100 pt-4">
            <a href="{{ route('portal.master-data.index', ['dataset' => $dataset]) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold hover:bg-slate-50">Batal</a>
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Simpan</button>
        </div>
    </form>
@endsection
