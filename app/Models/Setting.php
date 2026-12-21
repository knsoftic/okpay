<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A setting saved from the admin panel. The value is stored encrypted with
 * APP_KEY, so the OKPAY secret key and API token are not readable in the
 * database.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'encrypted'];
    }
}
