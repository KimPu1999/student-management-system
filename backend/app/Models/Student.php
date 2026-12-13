<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Student extends Model
{
    use HasUuids;

    protected $table = 'students';
    // tenant_id is supplied by the trusted tenant middleware, not by client input.
    protected $guarded = ['id'];
    protected $keyType = 'string';
    public $incrementing = false;
    protected $casts = ['date_of_birth' => 'date', 'admission_date' => 'date'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
