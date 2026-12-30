<?php

namespace App\Support\Labels;

use Filament\Support\Contracts\HasLabel;

/**
 * Supported label stock. Sizes in millimetres.
 */
enum LabelFormat: string implements HasLabel
{
    /** A4 sheet, 3 × 8 labels of 70 × 37 mm. */
    case A4x24 = 'a4-24';

    /** A4 sheet, 4 × 10 labels of 52.5 × 29.7 mm. */
    case A4x40 = 'a4-40';

    /** Thermal roll, one 50 × 25 mm label per page. */
    case Roll50x25 = 'roll-50x25';

    public function getLabel(): string
    {
        return __('catalog.labels.formats.'.$this->value);
    }

    /**
     * mPDF page format: a named size or [width, height] in mm.
     *
     * @return string|array{0: float, 1: float}
     */
    public function page(): string|array
    {
        return $this === self::Roll50x25 ? [50.0, 25.0] : 'A4';
    }

    public function columns(): int
    {
        return match ($this) {
            self::A4x24 => 3,
            self::A4x40 => 4,
            self::Roll50x25 => 1,
        };
    }

    public function rows(): int
    {
        return match ($this) {
            self::A4x24 => 8,
            self::A4x40 => 10,
            self::Roll50x25 => 1,
        };
    }

    public function perPage(): int
    {
        return $this->columns() * $this->rows();
    }

    public function width(): float
    {
        return match ($this) {
            self::A4x24 => 70.0,
            self::A4x40 => 52.5,
            self::Roll50x25 => 50.0,
        };
    }

    public function height(): float
    {
        return match ($this) {
            self::A4x24 => 37.125,
            self::A4x40 => 29.7,
            self::Roll50x25 => 25.0,
        };
    }

    /**
     * mPDF barcode scale for this label size.
     */
    public function barcodeSize(): float
    {
        return $this === self::A4x24 ? 0.8 : 0.6;
    }
}
