@props(['media', 'showMissing' => false, 'printNotice' => false, 'eager' => false])

@if ($media && $media['url'])
    <span class="block max-w-full">
        @switch($media['kind'])
            @case('image')
                <img src="{{ $media['url'] }}" alt="{{ $media['name'] }}" loading="{{ $eager ? 'eager' : 'lazy' }}" class="max-h-60 max-w-full rounded-lg object-contain">
                @break
            @case('audio')
                <audio src="{{ $media['url'] }}" controls preload="none" aria-label="{{ $media['name'] }}" class="max-w-full"></audio>
                @break
            @case('video')
                <video src="{{ $media['url'] }}" controls preload="none" playsinline aria-label="{{ $media['name'] }}" class="max-h-60 max-w-full rounded-lg"></video>
                @break
        @endswitch
        @if ($printNotice && in_array($media['kind'], ['audio', 'video'], true))
            <span class="question-print-only">Media {{ $media['kind'] }}: {{ $media['name'] }}. Putar secara terpisah.</span>
        @endif
    </span>
@elseif ($showMissing && $media)
    <span class="block break-words text-sm text-amber-800">{{ $media['name'] }} — file belum tersedia</span>
@endif
