<?php

namespace App\Domains\Shared\Support;

use App\Domains\Access\Enums\DefaultRole;
use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Models\TaxRate;
use App\Domains\Shared\Print\CompanyProfile;
use Closure;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Checks that the environment is ready to run the application in production. Every check is independent
 * and reports a name, a pass/fail flag and a short detail. The environment inputs (PHP version, loaded
 * extensions, writable paths) can be replaced, so every check can be tested without changing the machine.
 */
class PreflightRunner
{
    public const string MINIMUM_PHP = '8.5.0';

    public const string MINIMUM_MYSQL = '8.0';

    public const string MINIMUM_MARIADB = '10.3';

    public const array REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'bcmath', 'gd', 'zip', 'xml', 'intl'];

    /**
     * @param  Closure(string): bool|null  $extensionLoaded
     * @param  array<string, string>|null  $writablePaths  label => path
     * @param  string|null  $databaseVersion  what the server reports, replaced only to test the version check
     */
    public function __construct(
        private readonly string $phpVersion = PHP_VERSION,
        private readonly ?Closure $extensionLoaded = null,
        private readonly ?array $writablePaths = null,
        private readonly ?string $databaseVersion = null,
    ) {}

    /**
     * @return list<PreflightCheck>
     */
    public function run(): array
    {
        return [
            $this->phpVersion(),
            ...$this->extensions(),
            $this->appKey(),
            $this->debugOff(),
            $this->httpsUrl(),
            ...$this->writable(),
            ...$this->database(),
            $this->taxRates(),
            $this->roles(),
            $this->superAdminPassword(),
            $this->companyLetterhead(),
        ];
    }

    private function phpVersion(): PreflightCheck
    {
        return new PreflightCheck('PHP version >= '.self::MINIMUM_PHP, version_compare($this->phpVersion, self::MINIMUM_PHP, '>='), $this->phpVersion);
    }

    /**
     * @return list<PreflightCheck>
     */
    private function extensions(): array
    {
        $loaded = $this->extensionLoaded ?? extension_loaded(...);

        return array_map(fn (string $extension): PreflightCheck => new PreflightCheck("PHP extension {$extension}", $loaded($extension)), self::REQUIRED_EXTENSIONS);
    }

    private function appKey(): PreflightCheck
    {
        return new PreflightCheck('APP_KEY is set', filled(config('app.key')));
    }

    private function debugOff(): PreflightCheck
    {
        if (! app()->isProduction()) {
            return new PreflightCheck('APP_DEBUG is false', true, 'skipped, not production');
        }

        return new PreflightCheck('APP_DEBUG is false', config('app.debug') === false);
    }

    private function httpsUrl(): PreflightCheck
    {
        if (! app()->isProduction()) {
            return new PreflightCheck('APP_URL uses HTTPS', true, 'skipped, not production');
        }

        return new PreflightCheck('APP_URL uses HTTPS', str_starts_with((string) config('app.url'), 'https://'), (string) config('app.url'));
    }

    /**
     * @return list<PreflightCheck>
     */
    private function writable(): array
    {
        $paths = $this->writablePaths ?? ['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')];

        return array_map(
            fn (string $label, string $path): PreflightCheck => new PreflightCheck("{$label} is writable", is_dir($path) && is_writable($path)),
            array_keys($paths),
            array_values($paths),
        );
    }

    /**
     * Connection, server version and pending migrations. Stops after a failed connection, because the
     * remaining database checks cannot run.
     *
     * @return list<PreflightCheck>
     */
    private function database(): array
    {
        try {
            DB::connection()->getPdo();
            $version = $this->databaseVersion ?? (string) DB::selectOne('SELECT VERSION() AS version')->version;
        } catch (Throwable $exception) {
            return [new PreflightCheck('Database connection', false, $exception->getMessage())];
        }

        $isMariaDb = str_contains(strtolower($version), 'mariadb');
        $minimum = $isMariaDb ? self::MINIMUM_MARIADB : self::MINIMUM_MYSQL;
        $number = (string) preg_replace('/^(\d+(?:\.\d+)*).*$/', '$1', $version);
        $pending = $this->pendingMigrations();

        return [
            new PreflightCheck('Database connection', true),
            new PreflightCheck(($isMariaDb ? 'MariaDB' : 'MySQL')." server >= {$minimum}", version_compare($number, $minimum, '>='), $version),
            new PreflightCheck('No pending migrations', $pending === [], $pending === [] ? '' : count($pending).' pending: '.implode(', ', array_slice($pending, 0, 3))),
        ];
    }

    /**
     * @return list<string>
     */
    private function pendingMigrations(): array
    {
        $migrator = app('migrator');
        $repository = $migrator->getRepository();

        if (! $repository->repositoryExists()) {
            return ['migrations table missing'];
        }

        $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));

        return array_values(array_diff($files, $repository->getRan()));
    }

    private function taxRates(): PreflightCheck
    {
        try {
            $missing = array_values(array_filter(
                array_map(fn (TaxType $type): string => $type->value, TaxType::cases()),
                fn (string $type): bool => ! TaxRate::query()->where('tax_type', $type)->exists(),
            ));
        } catch (Throwable) {
            return new PreflightCheck('Tax rates are seeded', false, 'cannot read tax rates');
        }

        return new PreflightCheck('Tax rates are seeded', $missing === [], $missing === [] ? '' : 'missing: '.implode(', ', $missing));
    }

    private function roles(): PreflightCheck
    {
        try {
            $existing = Role::query()->pluck('name')->all();
        } catch (Throwable) {
            return new PreflightCheck('Roles are seeded', false, 'cannot read roles');
        }

        $missing = array_values(array_diff(array_map(fn (DefaultRole $role): string => $role->value, DefaultRole::cases()), $existing));

        return new PreflightCheck('Roles are seeded', $missing === [], $missing === [] ? '' : 'missing: '.implode(', ', $missing));
    }

    /**
     * The printed letterhead must not carry the built-in dummy company or logo. In production that fails;
     * elsewhere it is only a note, because development and demos use the dummy data on purpose.
     */
    private function companyLetterhead(): PreflightCheck
    {
        $dummy = CompanyProfile::dummyFields();
        $name = 'Company letterhead is not dummy data';

        if ($dummy === []) {
            return new PreflightCheck($name, true);
        }

        $detail = 'dummy data: '.implode(', ', $dummy);

        return app()->isProduction() ? new PreflightCheck($name, false, $detail) : new PreflightCheck($name, true, $detail.'; replace before go-live');
    }

    private function superAdminPassword(): PreflightCheck
    {
        if (! app()->isProduction()) {
            return new PreflightCheck('SUPER_ADMIN_PASSWORD is set', true, 'skipped, not production');
        }

        return new PreflightCheck('SUPER_ADMIN_PASSWORD is set', filled(config('app.super_admin.password')));
    }
}
