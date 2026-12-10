<?php

namespace App\Webhooks;

use RuntimeException;

/**
 * A webhook URL we will not call: not https, or pointing at a private network.
 */
final class UnsafeWebhookUrl extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self(__('api.webhook_url_errors.'.$reason));
    }
}
