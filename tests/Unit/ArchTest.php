<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Geis')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Geis\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Geis\Exceptions')
    ->toExtend('Beziworld\Geis\Exceptions\GeisException')
    ->ignoring('Beziworld\Geis\Exceptions\GeisException');
