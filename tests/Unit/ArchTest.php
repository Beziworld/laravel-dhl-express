<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\DhlExpress')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\DhlExpress\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\DhlExpress\Exceptions')
    ->toExtend('Beziworld\DhlExpress\Exceptions\DhlExpressException')
    ->ignoring('Beziworld\DhlExpress\Exceptions\DhlExpressException');
