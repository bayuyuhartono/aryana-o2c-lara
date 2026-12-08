<x-layouts.guest :title="__('Log in')">
    <form method="POST" action="{{ route('login.store') }}" class="card border border-base-300 bg-base-100">
        @csrf
        <div class="card-body gap-4">
            <h1 class="card-title">{{ __('Log in') }}</h1>

            <div>
                <x-ui.field name="email" :label="__('Email')" type="email" autocomplete="username" required autofocus />
                <x-ui.field name="password" :label="__('Password')" type="password" autocomplete="current-password" required />

                <label class="label mt-2 gap-2">
                    <input type="checkbox" name="remember" value="1" class="checkbox checkbox-sm" @checked(old('remember')) />
                    {{ __('Remember me') }}
                </label>
            </div>

            <button type="submit" class="btn btn-primary w-full">{{ __('Log in') }}</button>
        </div>
    </form>
</x-layouts.guest>
