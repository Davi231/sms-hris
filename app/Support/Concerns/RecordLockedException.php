<?php

namespace App\Support\Concerns;

use DomainException;
use Illuminate\Database\Eloquent\Model;

class RecordLockedException extends DomainException
{
    public static function for(Model $model): self
    {
        return new self(class_basename($model).' #'.$model->getKey().' terkunci; koreksi lewat adjustment atau pembukaan ulang terkendali.');
    }
}
