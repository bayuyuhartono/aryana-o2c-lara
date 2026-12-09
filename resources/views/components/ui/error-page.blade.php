{{--
    Plain error page shared by resources/views/errors/*. It never prints the exception message or any detail,
    only a fixed, translated explanation.
    <x-ui.error-page code="404" :title="__('Page not found')" :message="__('...')" />
--}}
@props(['code', 'title', 'message'])

<x-layouts.guest :title="$title">
    <div class="card border border-base-300 bg-base-100">
        <div class="card-body items-center gap-2 p-8 text-center">
            <p class="text-5xl font-bold text-primary">{{ $code }}</p>
            <h1 class="text-xl font-semibold">{{ $title }}</h1>
            <p class="text-muted">{{ $message }}</p>
            <a href="{{ url('/') }}" class="btn btn-primary mt-4">{{ __('Back to home') }}</a>
        </div>
    </div>
</x-layouts.guest>
