@extends('layouts.portal')

@section('title', 'Pratinjau Impor Word')

@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-bold">Pratinjau Impor Word</h1>
            <p class="text-sm text-slate-600">{{ $bank->kode_bank }} · {{ count($preview['questions']) }} soal pilihan ganda siap ditambahkan</p>
        </div>
        <a class="text-sm font-semibold text-blue-700 hover:underline" href="{{ route('portal.question-banks.questions.index', ['bankSoal' => $bank->id, 'tambah' => 1]) }}#tambah-soal">Kembali ke Tambah Soal</a>
    </div>

    @if ($preview['errors'])
        <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-bold">Perbaiki dokumen Word, lalu unggah ulang.</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">
                @foreach ($preview['errors'] as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="space-y-4">
        @foreach ($preview['questions'] as $question)
            <article class="rounded-xl border border-slate-200 bg-white p-4 text-sm">
                <h2 class="mb-2 font-bold">Soal {{ $question['number'] }}</h2>
                <div><x-word-question-content :parts="$question['content'][0]" :bank-id="$bank->id" :images="$preview['images']" /></div>
                <ol class="mt-3 list-[upper-alpha] space-y-2 pl-5">
                    @foreach (array_slice($question['content'], 1) as $choice)
                        <li><x-word-question-content :parts="$choice" :bank-id="$bank->id" :images="$preview['images']" /></li>
                    @endforeach
                </ol>
                <p class="mt-3 font-semibold text-emerald-700">Kunci {{ chr(65 + $question['key']) }}</p>
            </article>
        @endforeach
    </div>

    @if ($token)
        <form method="POST" action="{{ route('portal.question-banks.questions.word.confirm', $bank->id) }}" class="mt-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button class="rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white">Tambahkan Soal ke Bank</button>
        </form>
    @endif
@endsection
