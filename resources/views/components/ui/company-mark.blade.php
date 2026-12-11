{{--
    Company logo and name from the letterhead settings. Without a logo file a primary box with the initials is shown.
    <x-ui.company-mark />                  sidebar header
    <x-ui.company-mark on-primary />       on the primary login panel (logo gets a white tile, text is white)
    <x-ui.company-mark on-primary hero />  large and centred, logo above the name (login brand panel)
    <x-ui.company-mark :show-name="false" />  logo only (sidebar header); the name becomes the logo's alt text
--}}
@props(['onPrimary' => false, 'showName' => true, 'hero' => false])

@php
    $company = App\Domains\Shared\Print\CompanyProfile::toArray();
    $initials = Illuminate\Support\Str::of($company['name'])->explode(' ')
        ->reject(fn (string $word): bool => $word === '' || in_array(strtoupper($word), ['PT', 'CV', 'UD'], true))
        ->take(2)->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
@endphp

<div {{ $attributes->class(['flex min-w-0 items-center', 'gap-3' => ! $hero, 'flex-col gap-6 text-center' => $hero]) }}>
    @if ($company['logo_path'] !== '')
        <img src="{{ route('company.logo') }}" alt="{{ $showName ? '' : $company['name'] }}" data-company-logo @class([
            'w-auto shrink-0 object-contain',
            'sb-logo h-8 max-w-20' => ! $onPrimary && ! $hero && $showName,
            'sb-logo h-9 max-w-40' => ! $onPrimary && ! $hero && ! $showName,
            'sb-logo h-10 max-w-20 rounded-md bg-white p-1' => $onPrimary && ! $hero,
            'h-32 max-w-80 rounded-2xl bg-white p-5 shadow-xl' => $hero,
        ]) />
    @endif

    {{-- Initials: the whole mark without a logo file, and the small mark of the collapsed sidebar (.sb-initials is shown by CSS). --}}
    @if (! $hero || $company['logo_path'] === '')
    <span data-company-initials @class([
        'flex shrink-0 items-center justify-center font-bold',
        'size-10 rounded-lg text-sm' => ! $hero,
        'size-28 rounded-2xl text-4xl shadow-xl' => $hero,
        'bg-primary text-primary-content' => ! $onPrimary,
        'bg-white text-primary' => $onPrimary,
        'sb-initials hidden' => $company['logo_path'] !== '' && ! $hero,
    ])>{{ $initials }}</span>
    @endif

    @if (! $showName && $company['logo_path'] === '')
        <span class="sr-only">{{ $company['name'] }}</span>
    @endif

    @if ($showName)
        <span @class([
            'line-clamp-2 min-w-0 leading-tight',
            'sb-label font-semibold' => ! $hero,
            'text-sm' => ! $onPrimary && ! $hero,
            'text-lg text-primary-content' => $onPrimary && ! $hero,
            'max-w-md text-3xl font-bold text-primary-content' => $hero,
        ])>{{ $company['name'] }}</span>
    @endif
</div>
