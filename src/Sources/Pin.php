<?php

namespace Venusian\Build\Sources;

/**
 * What a build compiles that this package names itself: the Venusian SAPI's
 * tag, and the release line every php-io-extensions extension is taken from.
 */
enum Pin: string
{
    /** The SAPI's tag on github.com/VenusianPHP/sapi. */
    case SAPI = 'v0.11.1';

    /** The line every extension is taken from: its LINE.x-dev branch, else its newest LINE tag. */
    case LINE = '0.12';
}
