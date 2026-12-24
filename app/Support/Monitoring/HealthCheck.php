<?php

namespace App\Support\Monitoring;

use App\Enums\HealthStatus;

/**
 * The outcome of one check (see HealthChecks). Its label is monitoring.checks.<name>.
 */
final readonly class HealthCheck
{
    public function __construct(
        public string $name,
        public HealthStatus $status,
        public string $detail,
        /** Email about a warning too, not only when critical (see HealthAlerts). */
        public bool $alertOnWarning = false,
    ) {}
}
