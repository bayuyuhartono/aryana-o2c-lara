@php
    $user ??= null;
    $showRole ??= true;
    $currentRoleId = $user?->roles->first()?->id;
@endphp

<div class="grid gap-x-6 md:grid-cols-2">
    <x-ui.field name="name" :label="__('Name')" :value="$user?->name" required autocomplete="name" />
    <x-ui.field name="email" :label="__('Email')" type="email" :value="$user?->email" required autocomplete="off" />

    <x-ui.field
        name="password"
        :label="__('Password')"
        type="password"
        autocomplete="new-password"
        :required="$user === null"
        :hint="$user ? __('Leave empty to keep the current password.') : null"
    />
    <x-ui.field name="password_confirmation" :label="__('Confirm password')" type="password" autocomplete="new-password" :required="$user === null" />

    @if ($showRole)
        <fieldset class="fieldset">
            <label class="fieldset-legend" for="role_id">{{ __('Role') }}</label>
            <select id="role_id" name="role_id" required @class(['select w-full', 'select-error' => $errors->has('role_id')])>
                <option value="" disabled @selected(! old('role_id', $currentRoleId))>{{ __('Choose a role') }}</option>
                @foreach ($roles as $role)
                    @php($isAssignable = in_array($role->id, $assignableRoleIds, true) || $currentRoleId === $role->id)
                    <option
                        value="{{ $role->id }}"
                        @selected((int) old('role_id', $currentRoleId) === $role->id)
                        @disabled(! $isAssignable)
                        @unless ($isAssignable) title="{{ __('You do not have this permission') }}" @endunless
                    >{{ $role->label() }}{{ $isAssignable ? '' : ' ('.__('You do not have this permission').')' }}</option>
                @endforeach
            </select>
            @error('role_id')
                <p class="label text-error">{{ $message }}</p>
            @enderror
        </fieldset>
    @endif
</div>
