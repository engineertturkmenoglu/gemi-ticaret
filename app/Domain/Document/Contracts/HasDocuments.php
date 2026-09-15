<?php

declare(strict_types=1);

namespace App\Domain\Document\Contracts;

use App\Models\Document;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A record documents can be attached to. Access to its documents follows access to the record
 * itself (DocumentPolicy asks the parent's policy for "view").
 */
interface HasDocuments
{
    /**
     * @return MorphMany<Document, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function documents(): MorphMany;
}
