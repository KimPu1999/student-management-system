<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasUuids;

    protected $table = 'tenants';
    protected $guarded = ['id'];
    protected $keyType = 'string';
    public $incrementing = false;

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
}
