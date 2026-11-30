@extends('layouts.portal')

@section('title', 'Pengumuman')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="text-lg font-bold">Pengumuman Ujian</h2>
                <p class="mt-1 text-sm text-slate-500">Informasi yang ditampilkan pada portal ujian.</p>
            </div>
            <a href="{{ route('portal.announcements.create') }}" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Buat Pengumuman</a>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse ($pengumuman as $item)
                <article class="flex flex-col justify-between gap-4 p-5 sm:flex-row">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded px-2 py-0.5 text-[10px] font-bold uppercase {{ $item->prioritas === 'Penting' ? 'bg-amber-500 text-slate-950' : 'bg-blue-100 text-blue-700' }}">{{ $item->prioritas }}</span>
                            <h3 class="font-bold">{{ $item->judul }}</h3>
                        </div>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $item->isi }}</p>
                        <p class="mt-2 text-xs text-slate-400">{{ $item->penulis->nama }} · {{ $item->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <a href="{{ route('portal.announcements.edit', $item) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Edit</a>
                        <form action="{{ route('portal.announcements.destroy', $item) }}" method="POST" onsubmit="return confirm('Hapus pengumuman ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-lg border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="px-5 py-12 text-center text-sm text-slate-400">Belum ada pengumuman.</p>
            @endforelse
        </div>

        <div class="border-t border-slate-200 px-5 py-3">{{ $pengumuman->links() }}</div>
    </section>
@endsection
