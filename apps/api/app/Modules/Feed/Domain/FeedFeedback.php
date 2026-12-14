<?php

declare(strict_types=1);

namespace App\Modules\Feed\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $feed_item_id
 */
final class FeedFeedback extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'feed_feedback';

    protected $guarded = [];
}
