<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Infakt')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Infakt\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Infakt\Exceptions')
    ->toExtend('Beziworld\Infakt\Exceptions\InfaktException')
    ->ignoring('Beziworld\Infakt\Exceptions\InfaktException');
