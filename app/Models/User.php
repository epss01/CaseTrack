<?php

namespace App\Models;

use Closure;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\Rules\Password;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const REGISTRATION_PENDING = 'pending';

    public const REGISTRATION_APPROVED = 'approved';

    public const REGISTRATION_REJECTED = 'rejected';

    /** @return list<mixed> */
    public static function passwordRules(): array
    {
        return [
            'required',
            'string',
            'max:72',
            // Bcrypt silently truncates beyond 72 bytes, so enforce UTF-8 byte length as well as characters.
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail(__('The :attribute field must not exceed 72 bytes.'));
                }
            },
            Password::min(8)->mixedCase()->numbers()->symbols(),
            'confirmed',
        ];
    }

    /** @var list<string> */
    protected $fillable = [
        'username',
        'password',
        'first_name',
        'last_name',
        'office_region',
        'performance_rating',
        'role_id',
        'registration_status',
        'approved_by',
        'approved_at',
        'is_active',
    ];

    private ?float $workloadCapacityScore = null;

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'performance_rating' => 'float',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    public function workloadCapacityScore(): float
    {
        if ($this->workloadCapacityScore !== null) {
            return $this->workloadCapacityScore;
        }

        // array_key_exists (not ??) avoids a fallback query when withSum() legitimately returns NULL.
        $activeComplexitySum = array_key_exists('active_complexity_sum', $this->attributes)
            ? (float) ($this->attributes['active_complexity_sum'] ?? 0)
            : $this->cases()->active()->sum('complexity_weight');

        return $this->workloadCapacityScore = $activeComplexitySum * (2 - $this->performance_rating);
    }

    /** @return Attribute<string, never> */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    /** @return Attribute<uppercase-string, never> */
    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $initials = trim(
                mb_substr(trim((string) $this->first_name), 0, 1)
                .mb_substr(trim((string) $this->last_name), 0, 1)
            );

            if ($initials === '') {
                $initials = mb_substr(trim((string) ($this->full_name ?: $this->username)), 0, 2);
            }

            return mb_strtoupper($initials);
        });
    }

    public function hasRole(string ...$roleNames): bool
    {
        return in_array($this->role?->role_name, $roleNames, true);
    }

    public function isSupervisor(): bool
    {
        return $this->hasRole(Role::SUPERVISOR);
    }

    public function isInvestigator(): bool
    {
        return $this->hasRole(Role::INVESTIGATOR);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::ADMIN);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('registration_status', self::REGISTRATION_APPROVED);
    }

    /** @return BelongsTo<self, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<CaseModel, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(CaseModel::class, 'investigator_id');
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}
