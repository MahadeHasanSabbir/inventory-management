<?php

namespace App\Models;

use App\Enums\LeadStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message from the public site's contact form. Platform data, handled in
 * the admin panel.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $company_name
 * @property string|null $phone
 * @property string $message
 * @property string $locale
 * @property LeadStatus $status
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class Lead extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class,
        ];
    }
}
