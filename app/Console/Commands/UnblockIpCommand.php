<?php

namespace App\Console\Commands;

use App\Support\Security\IpBlocklist;
use Illuminate\Console\Command;

/**
 * The way back in for an admin whose own address got blocked.
 */
class UnblockIpCommand extends Command
{
    protected $signature = 'app:unblock-ip {ip : The address that should get in again}';

    protected $description = 'Lift every block that covers an IP address';

    public function handle(): int
    {
        $ip = (string) $this->argument('ip');

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $this->components->error("{$ip} is not an IP address.");

            return self::FAILURE;
        }

        $blocks = IpBlocklist::unblock($ip);

        $this->components->info($blocks->isEmpty() ? "{$ip} was not blocked." : 'Lifted: '.$blocks->pluck('address')->implode(', '));

        return self::SUCCESS;
    }
}
