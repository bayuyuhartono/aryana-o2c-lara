<div class="dm-void">
    {{ __('VOIDED') }}
    <small>
        {{ \App\Domains\Shared\Print\PrintFormat::shortDate($voided['at']) }}
        @if (filled($voided['reason'])) · {{ __('Reason') }}: {{ $voided['reason'] }} @endif
    </small>
</div>
