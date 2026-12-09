<?php

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\Concerns\ValidatesAttributes;

/**
 * Правила валидации из FormRequest-ов. Без перевода пользователь видит сырой ключ
 * вроде «validation.before» под полем формы.
 *
 * @return list<string>
 */
function usedValidationRules(): array
{
    $known = collect((new ReflectionClass(ValidatesAttributes::class))->getMethods())
        ->map(fn (ReflectionMethod $m) => $m->getName())
        ->filter(fn (string $name) => str_starts_with($name, 'validate') && $name !== 'validate')
        ->map(fn (string $name) => Str::snake(substr($name, 8)))
        // Правила без своего сообщения: только управляют проверкой.
        ->reject(fn (string $rule) => in_array($rule, ['nullable', 'sometimes', 'bail'], true) || str_starts_with($rule, 'exclude'))
        ->all();

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Http/Requests')));
    $used = [];

    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $source = file_get_contents($file->getPathname());
        preg_match_all("/'([a-z_]+)(?::[^']*)?'/", $source, $strings);
        preg_match_all('/Rule::([a-zA-Z]+)\(/', $source, $ruleObjects);
        $used = [...$used, ...$strings[1], ...array_map(Str::snake(...), $ruleObjects[1])];
    }

    return array_values(array_intersect($known, array_unique($used)));
}

it('у каждого правила валидации из форм есть перевод', function (string $locale) {
    $missing = collect(usedValidationRules())
        ->reject(fn (string $rule) => Lang::has("validation.$rule", $locale, false))
        ->values()
        ->all();

    expect($missing)->toBe([]);
})->with(['ru', 'tk']);
