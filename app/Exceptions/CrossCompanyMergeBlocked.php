<?php

namespace App\Exceptions;

use App\Models\AssetModel;

class CrossCompanyMergeBlocked extends \Exception
{
    public function __construct(public readonly AssetModel $source)
    {
        parent::__construct(sprintf(
            'Cannot merge: source asset model "%s" has assets owned by another company.',
            $source->name ?? '#'.$source->getKey(),
        ));
    }
}
