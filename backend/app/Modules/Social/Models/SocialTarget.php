<?php

namespace App\Modules\Social\Models;

use App\Modules\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Une publication sur un réseau : en file, en cours, publiée (avec son adresse) ou en échec (avec sa raison). */
class SocialTarget extends Model
{
    use BelongsToOrganization, HasUuids;

    public const QUEUED = 'queued';

    public const PUBLISHING = 'publishing';

    public const PUBLISHED = 'published';

    public const FAILED = 'failed';

    public $timestamps = false;

    protected $guarded = ['id', 'organization_id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }
}
