<?php

use Symfony\Component\Console\Command\Command;

it('declares only command classes that exist, as a venusian-tool package', function () {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['type'])->toBe('venusian-tool');

    foreach ($manifest['extra']['venusian']['commands'] as $class) {
        expect(class_exists($class))->toBeTrue($class)
            ->and(is_subclass_of($class, Command::class))->toBeTrue($class);
    }
});

it('is on the 0.11 line, which venusian install:sdk requires as venusian/build:^0.11', function () {
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['version'])->toMatch('/^0\.11\.\d+$/');
});
