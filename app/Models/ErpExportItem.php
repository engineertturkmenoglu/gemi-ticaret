<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record that has left for the ERP. Its presence is what stops the same invoice or cost line going twice.
 *
 * @property int $id
 * @property int $company_id
 * @property int $erp_export_id
 * @property string $subject_type
 * @property int $subject_id
 * @property-read ErpExport $export
 */
class ErpExportItem extends Model
{
    use BelongsToCompany;

    protected $guarded = ['*'];

    /**
     * @return BelongsTo<ErpExport, $this>
     */
    public function export(): BelongsTo
    {
        return $this->belongsTo(ErpExport::class, 'erp_export_id');
    }
}
