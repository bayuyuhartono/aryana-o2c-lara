<x-layouts.auth :title="__('Log in')">
    <div>
        <h1 class="text-2xl font-bold">{{ __('Welcome back') }}</h1>
        <p class="mt-1 text-muted">{{ __('Log in to continue.') }}</p>
    </div>

    <x-ui.flash />

    @if ($errors->has('email'))
        <div role="alert" class="alert alert-error alert-soft" data-login-alert>
            <span>{{ $errors->first('email') }}</span>
        </div>
    @endif

    <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4" data-submit-lock>
        @csrf

        <fieldset class="fieldset">
            <label class="fieldset-legend" for="email">{{ __('Email') }}</label>
            <label @class(['input input-lg w-full gap-2 sm:input-md', 'input-error' => $errors->has('email')])>
                <x-ui.icon name="envelope" class="size-5 text-muted" />
                <input id="email" name="email" type="email" value="{{ is_string(old('email')) ? old('email') : '' }}" autocomplete="username" required autofocus
                    @if ($errors->has('email')) aria-invalid="true" @endif class="grow" />
            </label>
        </fieldset>

        <fieldset class="fieldset">
            <label class="fieldset-legend" for="password">{{ __('Password') }}</label>
            <label @class(['input input-lg w-full gap-2 sm:input-md', 'input-error' => $errors->has('password')])>
                <x-ui.icon name="lock-closed" class="size-5 text-muted" />
                <input id="password" name="password" type="password" autocomplete="current-password" required
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror class="grow" />
                <button type="button" class="btn btn-ghost btn-square btn-sm -mr-2 size-11 sm:size-8" data-password-toggle="password" aria-pressed="false"
                    aria-label="{{ __('Show password') }}" data-label-show="{{ __('Show password') }}" data-label-hide="{{ __('Hide password') }}">
                    <x-ui.icon name="eye" data-icon-show />
                    <x-ui.icon name="eye-slash" class="hidden" data-icon-hide />
                </button>
            </label>
            @error('password')
                <p id="password-error" class="label text-error">{{ $message }}</p>
            @enderror
        </fieldset>

        <label class="label min-h-11 gap-2">
            <input type="checkbox" name="remember" value="1" class="checkbox checkbox-sm" @checked(old('remember')) />
            {{ __('Remember me') }}
        </label>

        <button type="submit" class="btn btn-primary btn-lg w-full sm:btn-md" data-submit-button>
            <span class="loading loading-spinner loading-sm hidden" data-submit-spinner aria-hidden="true"></span>
            {{ __('Log in') }}
        </button>
    </form>
</x-layouts.auth>
