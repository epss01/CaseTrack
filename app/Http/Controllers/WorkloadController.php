<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePerformanceRatingRequest;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkloadController extends Controller
{
    public function __construct()
    {
        $this->middleware('submission:rating')->only('update');
    }

    public function index()
    {
        $investigators = User::query()
            ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
            // Includes deactivated investigators so any remaining active cases stay visible for reassignment.
            ->approved()
            ->withCount(['cases as active_cases_count' => fn ($query) => $query->active()])
            ->withSum(['cases as active_complexity_sum' => fn ($query) => $query->active()], 'complexity_weight')
            // COALESCE converts NULL from withSum() for zero-case investigators so NULL multiplication does not distort WCS ordering.
            ->orderByRaw('COALESCE(active_complexity_sum, 0) * (2 - performance_rating)')
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(15)
            ->withQueryString();

        return view('workload.index', ['investigators' => $investigators]);
    }

    public function update(UpdatePerformanceRatingRequest $request, User $investigator)
    {
        DB::transaction(function () use ($request, $investigator) {
            $investigator->update($request->validated());

            AuditLog::record($request->user(), null, AuditLog::ACTION_PERFORMANCE_RATING_UPDATED, $investigator);
        });

        return redirect()
            ->route('workload.index')
            ->with('status', __('Rating updated for :name.', ['name' => $investigator->full_name]));
    }
}
