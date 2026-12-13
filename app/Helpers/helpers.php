<?php

use App\Models\AuditLog;
use App\Models\Gym;
use App\Models\Permission;
use App\Models\Setting;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

if (! function_exists('current_gym')) {
    function current_gym(): ?Gym
    {
        $request = request();

        if ($request->attributes->has('current_gym')) {
            return $request->attributes->get('current_gym');
        }

        $user = Auth::user();

        $gym = ($user && $user->gym_id)
            ? $user->gym
            : Gym::find((int) config('app.default_gym_id', 1));

        $request->attributes->set('current_gym', $gym);

        return $gym;
    }
}

if (! function_exists('gym_exists')) {
    /**
     * Exists rule that only accepts rows of the current gym.
     */
    function gym_exists(string $table, string $column = 'id')
    {
        $rule = Rule::exists($table, $column);
        $gymId = current_gym()?->id;

        return $gymId ? $rule->where('gym_id', $gymId) : $rule;
    }
}

if (! function_exists('gym_setting')) {
    function gym_setting(string $key, mixed $default = null): mixed
    {
        $request = request();
        $resolved = $request->attributes->get('gym_settings_cache', []);

        $gym = current_gym();
        $cacheKey = ($gym ? $gym->id : 'default').':'.$key;

        if (array_key_exists($cacheKey, $resolved)) {
            return $resolved[$cacheKey];
        }

        if ($gym) {
            $setting = $gym->settings()->where('key', $key)->first();

            if ($setting && $setting->value !== null) {
                $resolved[$cacheKey] = normalize_currency_symbol($key, $setting->value);
                $request->attributes->set('gym_settings_cache', $resolved);

                return $resolved[$cacheKey];
            }

            $fallbacks = [
                'tax_percent' => $gym->tax_percent,
                'currency' => $gym->currency,
                'currency_symbol' => $gym->currency_symbol,
                'invoice_prefix' => $gym->invoice_prefix,
                'timezone' => $gym->timezone,
            ];

            if (array_key_exists($key, $fallbacks)) {
                $resolved[$cacheKey] = normalize_currency_symbol($key, $fallbacks[$key]);
                $request->attributes->set('gym_settings_cache', $resolved);

                return $resolved[$cacheKey];
            }
        }

        $configDefaults = [
            'tax_percent' => (float) config('app.gst_tax_percent', 0),
            'currency' => config('app.currency', 'INR'),
            'currency_symbol' => config('app.currency_symbol', '₹'),
            'invoice_prefix' => 'INV',
            'timezone' => config('app.default_timezone', 'Asia/Kolkata'),
        ];

        $resolved[$cacheKey] = normalize_currency_symbol($key, $default ?? ($configDefaults[$key] ?? $default));
        $request->attributes->set('gym_settings_cache', $resolved);

        return $resolved[$cacheKey];
    }
}

if (! function_exists('normalize_currency_symbol')) {
    /**
     * Repair a currency symbol that was saved with the wrong character set.
     * Example: UTF-8 rupee sign read as Windows-1252 becomes "â‚¹".
     */
    function normalize_currency_symbol(string $key, mixed $value): mixed
    {
        if ($key !== 'currency_symbol' || ! is_string($value)) {
            return $value;
        }

        return str_replace(['â‚¹', 'Ã¢â€šÂ¹'], '₹', $value);
    }
}

if (! function_exists('money')) {
    function money(float|int|string $amount, ?string $currencySymbol = null): string
    {
        $symbol = $currencySymbol ?? (string) gym_setting('currency_symbol', '₹');

        return $symbol.number_format((float) $amount, 2);
    }
}

if (! function_exists('is_saas')) {
    function is_saas(): bool
    {
        return config('app.project_mode', 'handover') === 'saas';
    }
}

if (! function_exists('saas_setting')) {
    function saas_setting(string $key, mixed $default = null): mixed
    {
        $request = request();
        $resolved = $request->attributes->get('saas_settings_cache', []);

        if (array_key_exists($key, $resolved)) {
            return $resolved[$key];
        }

        $setting = Setting::whereNull('gym_id')->where('key', 'saas_'.$key)->first();

        $resolved[$key] = normalize_currency_symbol($key, $setting ? $setting->value : $default);
        $request->attributes->set('saas_settings_cache', $resolved);

        return $resolved[$key];
    }
}

if (! function_exists('saas_owner_name')) {
    function saas_owner_name(): string
    {
        if (! is_saas()) {
            return 'JackGyms';
        }

        return (string) (saas_setting('company_name') ?: config('app.saas_owner', 'JackGyms'));
    }
}

if (! function_exists('saas_owner_logo')) {
    function saas_owner_logo(): ?string
    {
        if (! is_saas()) {
            return null;
        }

        $logo = saas_setting('logo');

        return $logo ? (string) $logo : null;
    }
}

if (! function_exists('logo_url')) {
    /**
     * Full URL for a stored logo, or null when the file is missing.
     * A missing file then shows the letter avatar instead of a broken image.
     */
    function logo_url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return Storage::disk('public')->exists($path) ? asset('storage/'.$path) : null;
    }
}

if (! function_exists('brand_name')) {
    function brand_name(): string
    {
        if (is_saas()) {
            return saas_owner_name();
        }

        return current_gym()?->name ?: config('app.name');
    }
}

if (! function_exists('brand_logo')) {
    function brand_logo(): ?string
    {
        if (is_saas()) {
            return saas_owner_logo();
        }

        return current_gym()?->logo;
    }
}

if (! function_exists('can_manage')) {
    function can_manage(string $permission): bool
    {
        return Auth::check() && Auth::user()->hasPermission($permission);
    }
}

if (! function_exists('audit_log')) {
    function audit_log(
        string $action,
        ?string $module = null,
        ?int $recordId = null,
        ?string $description = null,
        array $before = [],
        array $after = []
    ): void {
        try {
            AuditLog::create([
                'user_id' => Auth::id(),
                'gym_id' => Auth::user()?->gym_id ?? (Auth::check() ? null : current_gym()?->id),
                'action' => $action,
                'module' => $module,
                'record_id' => $recordId,
                'description' => $description,
                'ip_address' => request()->ip(),
                'user_agent' => Str::limit(request()->userAgent() ?? '', 500),
                'before_data' => $before ?: null,
                'after_data' => $after ?: null,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}

if (! function_exists('next_sequence')) {
    /**
     * Next number for one gym. The gym id is in the number, so two gyms
     * never produce the same value.
     *
     * Call this inside a database transaction. The gym row lock stops two
     * requests from taking the same number.
     */
    function next_sequence(string $model, string $column, string $prefix, ?int $gymId = null): string
    {
        $gymId = $gymId ?? current_gym()?->id ?? 0;

        DB::table('gyms')->where('id', $gymId)->lockForUpdate()->first();

        $query = in_array(SoftDeletes::class, class_uses_recursive($model), true)
            ? $model::withTrashed()
            : $model::query();

        $token = rtrim($prefix, '-').'-G'.$gymId.'-';
        $last = (clone $query)
            ->where($column, 'like', $token.'%')
            ->orderByDesc('id')
            ->value($column);

        $number = $last ? ((int) substr((string) $last, strlen($token)) + 1) : 1;

        return $token.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}

if (! function_exists('permission_list')) {
    function permission_list(): array
    {
        return Permission::orderBy('module')->orderBy('name')->get()
            ->groupBy('module')
            ->toArray();
    }
}
