<?php

it('keeps the shared quantity label separate from the BOM quantity label', function () {
    app()->setLocale('id');

    expect(__('Quantity'))->toBe('Jumlah')
        ->and(__('Quantity per unit'))->toBe('Takaran per unit');
});

it('defines each Indonesian translation key in only one JSON file', function () {
    $files = array_merge([lang_path('id.json')], glob(app_path('Domains/*/lang/id.json')));
    $owners = [];

    foreach ($files as $file) {
        foreach (array_keys(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)) as $key) {
            $owners[$key][] = $file;
        }
    }

    $duplicates = array_filter($owners, fn (array $paths): bool => count($paths) > 1);

    expect($duplicates)->toBe([]);
});
