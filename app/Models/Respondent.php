<?php

namespace App\Models;

use App\Casts\EncryptedNullableInt;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Respondent extends Model
{
    use HasFactory;

    protected $fillable = [
        'case_id',
        'name',
        'age',
        'status',
        'sector',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'age' => EncryptedNullableInt::class,
            'status' => 'encrypted',
            'sector' => 'encrypted',
        ];
    }

    /** @return BelongsTo<CaseModel, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }
}
