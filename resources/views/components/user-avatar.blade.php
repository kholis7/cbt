@props(['user', 'size' => 'h-9 w-9'])

@if ($user->foto_path)
    <img src="{{ asset('storage/'.$user->foto_path) }}" alt="Foto profil {{ $user->nama }}" class="{{ $size }} shrink-0 rounded-full border border-slate-200 object-cover">
@else
    <span class="{{ $size }} inline-flex shrink-0 items-center justify-center rounded-full border border-slate-200 bg-slate-100 text-slate-500" role="img" aria-label="Ikon profil default">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <circle cx="12" cy="8" r="3.25"></circle>
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 20a7 7 0 0 1 14 0"></path>
        </svg>
    </span>
@endif
