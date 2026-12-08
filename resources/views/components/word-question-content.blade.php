@props(['parts', 'bankId', 'images' => []])

<span>
    @foreach ($parts as [$kind, $value])
        @if ($kind === 'text')
            {{ $value }}
        @elseif ($kind === 'math')
            {!! $value !!}
        @elseif ($kind === 'break')
            <br>
        @elseif ($kind === 'image')
            @php
                $src = isset($images[$value])
                    ? 'data:'.(str_ends_with($value, '.png') ? 'image/png' : 'image/jpeg').';base64,'.base64_encode($images[$value])
                    : (\App\Services\BankSoalMedia::resolve($bankId, $value)['url'] ?? null);
            @endphp
            @if ($src)
                <img src="{{ $src }}" alt="Gambar soal" class="inline-block h-auto max-w-full align-middle">
            @else
                <span>Gambar tidak tersedia</span>
            @endif
        @endif
    @endforeach
</span>
