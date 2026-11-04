<?php

declare(strict_types=1);

namespace Beziworld\Geis\Enums;

/**
 * Label formats of GET /api/Shipment/Label.
 *
 * ZPL and EPL require a resolution (200 or 300 dpi); PDF requires a
 * position on the sheet.
 */
enum LabelFormat: string
{
    case Pdf = 'PDF';
    case PdfO = 'PDFO';
    case Zpl = 'ZPL';
    case Epl = 'EPL';
    case Bmp = 'BMP';

    public function needsResolution(): bool
    {
        return $this === self::Zpl || $this === self::Epl;
    }

    public function needsPosition(): bool
    {
        return $this === self::Pdf;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf, self::PdfO => 'application/pdf',
            self::Bmp => 'image/bmp',
            self::Zpl, self::Epl => 'text/plain',
        };
    }

    public function extension(): string
    {
        return match ($this) {
            self::Pdf, self::PdfO => 'pdf',
            self::Bmp => 'bmp',
            self::Zpl => 'zpl',
            self::Epl => 'epl',
        };
    }
}
