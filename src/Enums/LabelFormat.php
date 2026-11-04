<?php

declare(strict_types=1);

namespace Beziworld\DhlExpress\Enums;

/**
 * Label encodings of the MyDHL Shipments API.
 */
enum LabelFormat: string
{
    case Pdf = 'pdf';
    case Zpl = 'zpl';
    case Epl = 'epl';
    case Lp2 = 'lp2';

    public function isThermal(): bool
    {
        return $this !== self::Pdf;
    }

    public function mimeType(): string
    {
        return $this === self::Pdf ? 'application/pdf' : 'text/plain';
    }
}
