<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One gateway credential of an account. Encrypted with APP_KEY, like App\Models\Setting. */
class AccountSetting extends Model
{
    protected $fillable = ['user_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'encrypted'];
    }
}
