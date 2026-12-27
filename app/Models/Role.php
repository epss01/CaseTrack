<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class Role extends Model
{
    use HasFactory;

    public const INVESTIGATOR = 'Investigator';

    public const SUPERVISOR = 'Supervisor';

    // Deliberately excluded from CASE_HANDLING; Admins never access cases.
    public const ADMIN = 'Admin';

    /** @var list<string> */
    public const CASE_HANDLING = [self::INVESTIGATOR, self::SUPERVISOR];

    /** @var list<string> */
    public const ALL = [self::INVESTIGATOR, self::SUPERVISOR, self::ADMIN];

    protected $fillable = [
        'role_name',
    ];

    public static function default(): self
    {
        return static::firstOrCreate(['role_name' => self::INVESTIGATOR]);
    }

    public static function investigatorRule(): Exists
    {
        return Rule::exists('users', 'id')->where(fn ($query) => $query->whereIn(
            'role_id',
            static::query()->where('role_name', self::INVESTIGATOR)->select('id')
        ));
    }

    public static function assignableInvestigatorRule(): Exists
    {
        return static::investigatorRule()->where(fn ($query) => $query
            ->where('is_active', true)
            ->where('registration_status', User::REGISTRATION_APPROVED));
    }

    public static function selectableRoleRule(): Exists
    {
        return Rule::exists('roles', 'id')->whereIn('role_name', self::CASE_HANDLING);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
