<?php

namespace App\Modules\Social\Models;

use App\Modules\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Page ou compte de l'organisation sur un réseau (un par réseau). Le jeton est chiffré et jamais rendu. */
class SocialAccount extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $guarded = ['id', 'organization_id'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'token_expires_at' => 'datetime'];
    }
}
