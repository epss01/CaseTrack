<?php

namespace App\Models;

use App\Support\AuditLogIntegrity;
use App\Support\MultiValueFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class AuditLog extends Model
{
    use HasFactory;

    // Legacy constant retained so historical audit rows remain filterable.
    public const ACTION_UPDATE = 'UPDATE';

    public const ACTION_DELETE = 'DELETE';

    public const ACTION_CREATE = 'CREATE';

    public const ACTION_EDIT = 'EDIT';

    public const ACTION_PEOPLE_ADDED = 'PEOPLE_ADDED';

    public const ACTION_PEOPLE_UPDATED = 'PEOPLE_UPDATED';

    public const ACTION_PEOPLE_REMOVED = 'PEOPLE_REMOVED';

    public const ACTION_CLASSIFICATION_CHANGED = 'CLASSIFICATION_CHANGED';

    public const ACTION_TIMELINE_EDIT_ON_BEHALF = 'TIMELINE_EDIT_ON_BEHALF';

    public const ACTION_CASE_REASSIGNED = 'CASE_REASSIGNED';

    public const ACTION_PERFORMANCE_RATING_UPDATED = 'PERFORMANCE_RATING_UPDATED';

    public const ACTION_TIMELINE_UPDATE = 'TIMELINE_UPDATE';

    public const ACTION_TORTURE_EXTENSION_RECORDED = 'TORTURE_EXTENSION_RECORDED';

    public const ACTION_TORTURE_EXTENSION_REMOVED = 'TORTURE_EXTENSION_REMOVED';

    public const ACTION_TORTURE_EXTENSION_RECALCULATED = 'TORTURE_EXTENSION_RECALCULATED';

    public const ACTION_CASE_CLOSED = 'CASE_CLOSED';

    public const ACTION_CASE_REOPENED = 'CASE_REOPENED';

    // Legacy maker-checker actions retained for historical audit rows.
    public const ACTION_CLOSURE_PROPOSED = 'CLOSURE_PROPOSED';

    public const ACTION_CLOSURE_CONFIRMED = 'CLOSURE_CONFIRMED';

    public const ACTION_CLOSURE_REJECTED = 'CLOSURE_REJECTED';

    public const ACTION_EXPORTED = 'EXPORTED';

    public const ACTION_REGISTRATION_APPROVED = 'REGISTRATION_APPROVED';

    public const ACTION_REGISTRATION_REJECTED = 'REGISTRATION_REJECTED';

    public const ACTION_ACCOUNT_ACTIVATED = 'ACCOUNT_ACTIVATED';

    public const ACTION_ACCOUNT_DEACTIVATED = 'ACCOUNT_DEACTIVATED';

    public const ACTION_ACCOUNT_ROLE_CHANGED = 'ACCOUNT_ROLE_CHANGED';

    public const ACTION_ACCOUNT_PASSWORD_RESET = 'ACCOUNT_PASSWORD_RESET';

    public const ACTION_PASSWORD_CHANGED = 'PASSWORD_CHANGED';

    public const ACTION_RECOVERY_RECONCILED = 'RECOVERY_RECONCILED';

    public const ACTION_RECOVERY_WORK_QUARANTINED = 'RECOVERY_WORK_QUARANTINED';

    public const ACTION_LOGIN = 'LOGIN';

    public const ACTION_ACCOUNT_CREATED = 'ACCOUNT_CREATED';

    public const ACTION_ACCESS_DENIED = 'ACCESS_DENIED';

    public const ACTION_LOGIN_LOCKOUT = 'LOGIN_LOCKOUT';

    public const ACTION_EDIT_ON_BEHALF = 'EDIT_ON_BEHALF';

    public const ACTION_IMPORTED = 'IMPORTED';

    /** @var list<string> */
    public const ACTIONS = [
        self::ACTION_UPDATE,
        self::ACTION_DELETE,
        self::ACTION_CREATE,
        self::ACTION_EDIT,
        self::ACTION_PEOPLE_ADDED,
        self::ACTION_PEOPLE_UPDATED,
        self::ACTION_PEOPLE_REMOVED,
        self::ACTION_CLASSIFICATION_CHANGED,
        self::ACTION_TIMELINE_EDIT_ON_BEHALF,
        self::ACTION_CASE_REASSIGNED,
        self::ACTION_PERFORMANCE_RATING_UPDATED,
        self::ACTION_TIMELINE_UPDATE,
        self::ACTION_TORTURE_EXTENSION_RECORDED,
        self::ACTION_TORTURE_EXTENSION_REMOVED,
        self::ACTION_TORTURE_EXTENSION_RECALCULATED,
        self::ACTION_CASE_CLOSED,
        self::ACTION_CASE_REOPENED,
        self::ACTION_CLOSURE_PROPOSED,
        self::ACTION_CLOSURE_CONFIRMED,
        self::ACTION_CLOSURE_REJECTED,
        self::ACTION_EXPORTED,
        self::ACTION_REGISTRATION_APPROVED,
        self::ACTION_REGISTRATION_REJECTED,
        self::ACTION_ACCOUNT_ACTIVATED,
        self::ACTION_ACCOUNT_DEACTIVATED,
        self::ACTION_ACCOUNT_ROLE_CHANGED,
        self::ACTION_ACCOUNT_PASSWORD_RESET,
        self::ACTION_PASSWORD_CHANGED,
        self::ACTION_RECOVERY_RECONCILED,
        self::ACTION_RECOVERY_WORK_QUARANTINED,
        self::ACTION_LOGIN,
        self::ACTION_ACCOUNT_CREATED,
        self::ACTION_ACCESS_DENIED,
        self::ACTION_LOGIN_LOCKOUT,
        self::ACTION_EDIT_ON_BEHALF,
        self::ACTION_IMPORTED,
    ];

    const UPDATED_AT = null;

    const CREATED_AT = 'timestamp';

    protected $fillable = [
        'user_id',
        'target_user_id',
        'case_id',
        'action_performed',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'notes' => 'encrypted',
        ];
    }

    public static function record(User $user, ?CaseModel $case, string $action, ?User $target = null, ?string $notes = null): self
    {
        return DB::transaction(function () use ($user, $case, $action, $target, $notes): self {
            // Serialize chain appends via the single-row lock table so concurrent writes never fork the chain.
            $state = AuditLogIntegrity::ensureChainStateRow();
            $timestamp = now()->format('Y-m-d H:i:s');
            $prevHash = (string) $state->last_row_hash;
            $rowHash = AuditLogIntegrity::computeRowHash(
                $user->id,
                $target?->id,
                $case?->id,
                $action,
                $notes,
                $timestamp,
                $prevHash,
            );

            $log = new self([
                'user_id' => $user->id,
                'target_user_id' => $target?->id,
                'case_id' => $case?->id,
                'action_performed' => $action,
                'notes' => $notes,
            ]);
            $log->timestamp = $timestamp;
            $log->prev_hash = $prevHash;
            $log->row_hash = $rowHash;
            $log->save();

            DB::table('audit_log_chain_state')
                ->where('id', AuditLogIntegrity::CHAIN_STATE_ID)
                ->update([
                    'last_audit_id' => $log->id,
                    'last_row_hash' => $rowHash,
                ]);

            return $log;
        });
    }

    /**
     * Historical audit notes may predate the structured extension JSON format.
     *
     * @return ?array<string, mixed>
     */
    public function extensionHistoryDetails(): ?array
    {
        $details = json_decode($this->notes ?? '', true);
        if (! is_array($details) || ! is_string($details['note'] ?? null)) {
            return null;
        }
        foreach (['previous_deadline', 'deadline'] as $field) {
            if (! array_key_exists($field, $details)) {
                return null;
            }
            $date = $details[$field];
            if ($date !== null && (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)
                || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
                return null;
            }
        }

        return $details;
    }

    /**
     * @param  Builder<self>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<self>
     */
    public function scopeFilteredBy(Builder $query, array $filters): Builder
    {
        $userIds = MultiValueFilter::positiveInts($filters['user_id'] ?? null);
        $actions = MultiValueFilter::strings($filters['action'] ?? null);

        return $query
            ->when($userIds !== [], fn (Builder $q) => $q->whereIn('user_id', $userIds))
            ->when($actions !== [], fn (Builder $q) => $q->whereIn('action_performed', $actions))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('timestamp', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->whereDate('timestamp', '<=', $to));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return BelongsTo<CaseModel, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }
}
