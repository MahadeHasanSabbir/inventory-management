<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum HealthStatus: string implements HasColor, HasIcon, HasLabel
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Critical = 'critical';

    /**
     * How a share of something in use (CPU, memory, disk) rates.
     */
    public static function ofUsage(?float $percent): self
    {
        return match (true) {
            $percent !== null && $percent >= config('monitoring.usage.critical') => self::Critical,
            $percent !== null && $percent >= config('monitoring.usage.warning') => self::Warning,
            default => self::Ok,
        };
    }

    public function getLabel(): string
    {
        return __('monitoring.status.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Warning => 'warning',
            self::Critical => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Ok => Heroicon::OutlinedCheckCircle,
            self::Warning => Heroicon::OutlinedExclamationTriangle,
            self::Critical => Heroicon::OutlinedXCircle,
        };
    }
}
