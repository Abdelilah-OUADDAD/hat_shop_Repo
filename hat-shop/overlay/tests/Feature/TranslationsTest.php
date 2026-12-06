<?php

use App\Support\BusinessRuleViolation;
use Illuminate\Support\Facades\Lang;

it('has every business-error message in French, Arabic and English', function () {
    $keys = collect(array_merge(glob(app_path("Modules/*/Exceptions/*.php")), [app_path("Support/InvalidStatusTransitionException.php")]))
        ->map(fn ($file) => str_replace(['/', '.php'], ['\\', ''], 'App'.substr($file, strlen(app_path()))))
        ->filter(fn ($class) => class_exists($class) && is_subclass_of($class, BusinessRuleViolation::class))
        ->map(fn ($class) => (new ReflectionClass($class))->newInstanceWithoutConstructor()->userMessageKey())
        ->unique();

    expect($keys)->not->toBeEmpty();
    foreach (config('shop.locales') as $locale) {
        foreach ($keys as $key) {
            expect(Lang::has($key, $locale, false))->toBeTrue("Missing '{$key}' for locale '{$locale}'");
        }
    }
});
