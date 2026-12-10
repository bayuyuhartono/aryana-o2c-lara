{{--
    Company logo and name from the letterhead settings. Without a logo file a primary box with the initials is shown.
    <x-ui.company-mark />                  sidebar header
    <x-ui.company-mark on-primary />       on the primary login panel (logo gets a white tile, text is white)
--}}
@props(['onPrimary' => false, 'showName' => true])

@php
    $company = App\Domains\Shared\Print\CompanyProfile::toArray();
    $initials = Illuminate\Support\Str::of($company['name'])->explode(' ')
        ->reject(fn (string $word): bool => $word === '' || in_array(strtoupper($word), ['PT', 'CV', 'UD'], true))
        ->take(2)->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
@endphp

<div {{ $attributes->class(['flex min-w-0 items-center gap-3']) }}>
    @if ($company['logo_path'] !== '')
        <img src="{{ route('company.logo') }}" alt="" data-company-logo @class(['sb-logo h-8 w-auto max-w-20 shrink-0 object-contain', 'h-10 rounded-md bg-white p-1' => $onPrimary]) />
    @endif

    {{-- Initials: the whole mark without a logo file, and the small mark of the collapsed sidebar (.sb-initials is shown by CSS). --}}
    <span data-company-initials @class([
        'flex size-10 shrink-0 items-center justify-center rounded-lg text-sm font-bold',
        'bg-primary text-primary-content' => ! $onPrimary,
        'bg-white text-primary' => $onPrimary,
        'sb-initials hidden' => $company['logo_path'] !== '',
    ])>{{ $initials }}</span>

    @if ($showName)
        <span @class(['sb-label line-clamp-2 min-w-0 font-semibold leading-tight', 'text-sm' => ! $onPrimary, 'text-lg text-primary-content' => $onPrimary])>{{ $company['name'] }}</span>
    @endif
</div>
