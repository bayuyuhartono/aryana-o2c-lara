@props(['title', 'subtitle' => null])

<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-muted">{{ $subtitle }}</p>
        @endif
    </div>
    <div class="flex gap-2">{{ $slot }}</div>
</div>
