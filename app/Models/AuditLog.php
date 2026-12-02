<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use HasFactory;

    /**
     * Actions worth tracing back to the user who performed them.
     */
    /** Legacy value retained so historical rows remain filterable. */
    public const ACTION_UPDATE = 'UPDATE';

    public const ACTION_DELETE = 'DELETE';

    /**
     * A case docketed at intake — the origin of every case record.
     */
    public const ACTION_CREATE = 'CREATE';

    /**
     * A field edit through the ordinary edit form.
     *
     * Kept apart from ACTION_CASE_REASSIGNED — a trail that cannot tell "the
     * title was corrected" from "the case changed hands" cannot say who moved
     * a case.
     */
    public const ACTION_EDIT = 'EDIT';

    public const ACTION_PEOPLE_ADDED = 'PEOPLE_ADDED';

    public const ACTION_PEOPLE_UPDATED = 'PEOPLE_UPDATED';

    public const ACTION_PEOPLE_REMOVED = 'PEOPLE_REMOVED';

    public const ACTION_CLASSIFICATION_CHANGED = 'CLASSIFICATION_CHANGED';

    public const ACTION_TIMELINE_EDIT_ON_BEHALF = 'TIMELINE_EDIT_ON_BEHALF';

    /** A supervisor moved a case to another investigator. */
    public const ACTION_CASE_REASSIGNED = 'CASE_REASSIGNED';

    /** A supervisor changed the rating used by WCS. */
    public const ACTION_PERFORMANCE_RATING_UPDATED = 'PERFORMANCE_RATING_UPDATED';

    /**
     * A statutory milestone date set or moved via Set Timeline.
     *
     * Distinct from ACTION_EDIT: the 30/60/120-day deadlines are computed off
     * these columns, so moving one moves what the system reports as overdue.
     */
    public const ACTION_TIMELINE_UPDATE = 'TIMELINE_UPDATE';

    public const ACTION_TORTURE_EXTENSION_RECORDED = 'TORTURE_EXTENSION_RECORDED';

    public const ACTION_TORTURE_EXTENSION_REMOVED = 'TORTURE_EXTENSION_REMOVED';

    public const ACTION_TORTURE_EXTENSION_RECALCULATED = 'TORTURE_EXTENSION_RECALCULATED';

    /** A case closed directly by its assigned investigator. */
    public const ACTION_CASE_CLOSED = 'CASE_CLOSED';

    /** A closed case reopened directly by its assigned investigator. */
    public const ACTION_CASE_REOPENED = 'CASE_REOPENED';

    /** Legacy maker-checker actions retained for historical audit rows. */
    public const ACTION_CLOSURE_PROPOSED = 'CLOSURE_PROPOSED';

    public const ACTION_CLOSURE_CONFIRMED = 'CLOSURE_CONFIRMED';

    public const ACTION_CLOSURE_REJECTED = 'CLOSURE_REJECTED';

    /**
     * A case listing downloaded as a file.
     *
     * The one entry here that records a read rather than a change. Case data
     * leaving the system in a file is the access question worth being able to
     * answer later; viewing the same listing in a page is not, or the trail
     * would fill with page views and stop being readable. Carries a null
     * case_id — an export spans a filtered set, not one case.
     */
    public const ACTION_EXPORTED = 'EXPORTED';

    /**
     * Admin actions on registrations and accounts. All carry a null case_id,
     * same precedent as the rating-change and export entries — none of them
     * are scoped to a case.
     *
     * Each of these carries target_user_id — who the action was taken on, not
     * just who took it. Case reassignment remains case-scoped instead.
     */
    public const ACTION_REGISTRATION_APPROVED = 'REGISTRATION_APPROVED';

    public const ACTION_REGISTRATION_REJECTED = 'REGISTRATION_REJECTED';

    public const ACTION_ACCOUNT_ACTIVATED = 'ACCOUNT_ACTIVATED';

    public const ACTION_ACCOUNT_DEACTIVATED = 'ACCOUNT_DEACTIVATED';

    public const ACTION_ACCOUNT_ROLE_CHANGED = 'ACCOUNT_ROLE_CHANGED';

    /**
     * A password reset performed outside the ordinary account flows (e.g. an
     * operator running users:rotate-password from the shell) or through the
     * account-management screen. Both paths revoke database sessions and the
     * remember-me token. Carries a null case_id and target_user_id.
     */
    public const ACTION_ACCOUNT_PASSWORD_RESET = 'ACCOUNT_PASSWORD_RESET';

    public const ACTION_RECOVERY_RECONCILED = 'RECOVERY_RECONCILED';

    public const ACTION_RECOVERY_WORK_QUARANTINED = 'RECOVERY_WORK_QUARANTINED';

    /**
     * A successful authentication — form login or a remember-me cookie
     * resuming a session without one. Fired from a Login event listener
     * (AppServiceProvider::boot()), not a controller hook, specifically so
     * the remember-me path isn't missed. target_user_id is always null: a
     * login acts on no one but the person logging in.
     */
    public const ACTION_LOGIN = 'LOGIN';

    /**
     * A new account coming into existence — public self-registration or
     * `php artisan make:admin`. Distinct from ACTION_REGISTRATION_APPROVED:
     * that's an admin's decision about an account that already exists, this
     * is the account being created in the first place, before any admin has
     * seen it. actor and target are the same user — there is no one else to
     * attribute creation to.
     */
    public const ACTION_ACCOUNT_CREATED = 'ACCOUNT_CREATED';

    /**
     * A policy or middleware denial on an authenticated request — the
     * reconnaissance-by-URL-probing case this constant exists to make
     * visible. case_id is set when the denied route resolved a CaseModel,
     * null otherwise (e.g. a non-Admin hitting /admin/*). target_user_id is
     * always null: a denial has no target, only an actor who was refused.
     */
    public const ACTION_ACCESS_DENIED = 'ACCESS_DENIED';

    /**
     * A login blocked by ThrottlesLogins' lockout (LoginController), fired
     * only when the attempted username resolves to a real approved+active
     * account. This row names the account being attacked, not the
     * attacker — audit_logs has no IP or username column, and user_id is
     * NOT NULL, so there is nowhere to attribute the source of the attempt.
     * target_user_id is always null, same reasoning as ACTION_LOGIN: a
     * lockout acts on no one but the account being guessed against.
     *
     * Deliberately partial, same reasoning as "not audited: failed logins"
     * above ACTION_LOGIN: a lockout against an unknown, pending, rejected,
     * or deactivated username resolves no user for record() to attribute
     * an entry to, so it is not recorded at all. Logging only the
     * attributable sliver would look like lockout coverage without being
     * it — this constant answers "is someone guessing at a real account's
     * password," not "how many lockouts happened."
     */
    public const ACTION_LOGIN_LOCKOUT = 'LOGIN_LOCKOUT';

    /**
     * A supervisor editing a case they are not the assigned investigator on
     * (CHR-Answers-2026-08-01, item 6). Kept apart from ACTION_EDIT, which
     * keeps meaning "the assigned investigator edited their own case" —
     * collapsing the two would hide exactly the fact this exists to record.
     * Always carries a reason in `notes`: CaseController::update() requires
     * one before this fires, so the trail can say why, not just that it
     * happened.
     */
    public const ACTION_EDIT_ON_BEHALF = 'EDIT_ON_BEHALF';

    /**
     * A bulk case import (CSV/XLSX) completing. Written once per import run,
     * case_id null — mirrors ACTION_EXPORTED, the other entry that spans a
     * set of cases rather than one. Each case the run actually creates gets
     * its own ACTION_CREATE too, exactly as if it had been docketed by hand,
     * so an imported case is traceable the same way a hand-entered one is;
     * this constant is the only record that they arrived together as one
     * batch. target_user_id is always null, same reasoning as
     * ACTION_EXPORTED: an import has no target, only an actor and a count.
     */
    public const ACTION_IMPORTED = 'IMPORTED';

    /**
     * Every action constant, in one place. RoleActions::ALL precedent — for
     * the audit log viewer's filter dropdown and its Rule::in(), so the
     * viewer's vocabulary can't silently drift from what record() accepts.
     * ACTION_UPDATE remains here only for historical rows; no writer emits it.
     *
     * @var list<string>
     */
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

    /**
     * Write an entry to the audit trail.
     *
     * The timestamp fills itself: this table has no created_at/updated_at
     * pair, only the `timestamp` column mapped above.
     *
     * $case is optional because not every action worth tracing belongs to a
     * case — changing an investigator's performance rating changes who gets
     * assigned casework, and case_id is nullable for exactly this shape of
     * entry. $target is optional for the same reason on the other side: many
     * actions (a login, an export, a denial) have no one to name but the
     * actor. $notes carries supervisor reasons, affected person IDs or classification changes.
     */
    public static function record(User $user, ?CaseModel $case, string $action, ?User $target = null, ?string $notes = null): self
    {
        return static::create([
            'user_id' => $user->id,
            'target_user_id' => $target?->id,
            'case_id' => $case?->id,
            'action_performed' => $action,
            'notes' => $notes,
        ]);
    }

    /** Historical audit notes may predate the structured extension record. */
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
     * Narrow the query to the audit log viewer's filters.
     *
     * Mirrors CaseModel::scopeFilteredBy() — one ->when() per filter, so an
     * absent filter is simply skipped rather than needing a branch.
     *
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilteredBy(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['user_id'] ?? null, fn (Builder $q, $id) => $q->where('user_id', $id))
            ->when($filters['action'] ?? null, fn (Builder $q, $action) => $q->where('action_performed', $action))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->whereDate('timestamp', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->whereDate('timestamp', '<=', $to));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function targetUser()
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function case()
    {
        return $this->belongsTo(CaseModel::class, 'case_id');
    }
}
