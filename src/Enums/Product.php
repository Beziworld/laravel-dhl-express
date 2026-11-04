<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Enums;

/**
 * Common global DHL Express product codes.
 *
 * The products available for a lane and account are returned by
 * DhlExpressClient::rates() and products(); any other code can be passed
 * as a plain string.
 */
enum Product: string
{
    case ExpressWorldwideNonDoc = 'P';
    case ExpressWorldwideDoc = 'D';
    case ExpressWorldwideEu = 'U';
    case ExpressDomestic = 'N';
}
