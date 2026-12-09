<div class="dm-letterhead">
    <strong>{{ $company['name'] }}</strong><br>
    {{ $company['address'] }}<br>
    @if ($company['phone'] !== '' || $company['email'] !== '')
        {{ trim(($company['phone'] !== '' ? __('Phone').' '.$company['phone'] : '').'  '.($company['email'] !== '' ? $company['email'] : '')) }}<br>
    @endif
    @if ($company['npwp'] !== '')
        {{ __('NPWP') }} {{ $company['npwp'] }}
    @endif
</div>
