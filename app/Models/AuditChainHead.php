<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tip of one audit hash chain; row-locked while appending.
 *
 * @property int $id
 * @property string $chain_key
 * @property int $last_sequence
 * @property string $last_hash
 */
class AuditChainHead extends Model
{
    public const string GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public const string PLATFORM_CHAIN = 'platform';

    public const UPDATED_AT = 'updated_at';

    public const CREATED_AT = null;

    protected $guarded = ['*'];

    public static function keyFor(?int $companyId): string
    {
        return $companyId === null ? self::PLATFORM_CHAIN : 'company:'.$companyId;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_sequence' => 'integer'];
    }
}
