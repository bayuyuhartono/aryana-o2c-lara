<button type="button" class="btn btn-error btn-soft btn-sm" onclick="document.getElementById('{{ $id }}').showModal()">{{ $trigger }}</button>

<dialog id="{{ $id }}" class="modal" aria-labelledby="{{ $id }}-title">
    <div class="modal-box">
        <h3 id="{{ $id }}-title" class="text-lg font-bold">{{ $title }}</h3>
        <form method="POST" action="{{ $action }}">
            @csrf
            <fieldset class="fieldset">
                <label class="fieldset-legend" for="{{ $field }}">{{ __('Reason') }}</label>
                <textarea id="{{ $field }}" name="{{ $field }}" maxlength="2000" class="textarea w-full" @required($required)></textarea>
            </fieldset>
            <div class="modal-action">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-error">{{ $trigger }}</button>
            </div>
        </form>
    </div>
</dialog>
