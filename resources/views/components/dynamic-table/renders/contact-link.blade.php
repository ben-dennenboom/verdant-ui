@if ($href)
    <a href="{{ $href }}" class="v:text-inherit v:no-underline v:hover:underline">{{ $value }}</a>
@else
    {{ $value }}
@endif
