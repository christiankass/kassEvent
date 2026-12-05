<?php

namespace App\Modules\Social\Models;

use App\Modules\Events\Models\Event;
use App\Modules\Tenancy\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Publication d'un événement sur un ou plusieurs réseaux, tout de suite ou programmée. */
class SocialPost extends Model
{
    use BelongsToOrganization, HasUuids;

    public const SCHEDULED = 'scheduled';

    public const PUBLISHING = 'publishing';

    public const PUBLISHED = 'published';

    /** Publiée sur une partie des réseaux seulement. */
    public const PARTIAL = 'partial';

    public const FAILED = 'failed';

    protected $guarded = ['id', 'organization_id'];

    protected $attributes = ['status' => self::SCHEDULED];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<SocialTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(SocialTarget::class);
    }
}
