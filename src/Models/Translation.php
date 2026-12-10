<?php

namespace Barryvdh\TranslationManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $site_id
 * @property int $status
 * @property string $locale
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @method static Builder ofSite(int|string|null $siteId = null)
 * @method static Builder ofTranslatedGroup(string $group, int|string|null $siteId = null)
 */
class Translation extends Model
{
    public const STATUS_SAVED = 0;

    public const STATUS_CHANGED = 1;

    protected $table = 'ltm_translations';

    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * Rows of one site. Without a site, only rows that belong to no site.
     */
    public function scopeOfSite(Builder $query, $siteId = null): Builder
    {
        return $query->where('site_id', blank($siteId) ? null : (string) $siteId);
    }

    public function scopeOfTranslatedGroup(Builder $query, $group, $siteId = null): Builder
    {
        return $this->scopeOfSite($query, $siteId)->where('group', $group)->whereNotNull('value');
    }

    public function scopeOrderByGroupKeys(Builder $query, $ordered): Builder
    {
        if ($ordered) {
            $query->orderBy('group')->orderBy('key');
        }

        return $query;
    }

    public function scopeSelectDistinctGroup(Builder $query): Builder
    {
        return $query->select('group')->distinct();
    }

    public function getConnectionName()
    {
        return config('translation-manager.db_connection') ?: parent::getConnectionName();
    }
}
