<?php

namespace Database\Seeders;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\Complainant;
use App\Models\Respondent;
use App\Models\Role;
use App\Models\User;
use App\Models\Victim;
use App\Services\CaseDeadlineService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Click-through demo data: 2 supervisors, 5 investigators, 42 cases
 * (12 active across alert buckets + 30 FIR-submitted across 3 realistic profiles).
 *
 * Deliberately NOT wired into DatabaseSeeder — run it on purpose:
 *
 *     php artisan db:seed --class=DemoDataSeeder
 *
 * Every case it creates carries a DEMO- docket number so seeded records can
 * never be mistaken for real CHR casework, and so it cannot collide with
 * anything docketed by hand.
 *
 * Re-running is a no-op for demo cases once present (staff passwords are
 * synced to DEMO_PASSWORD in local/testing). To rebuild demo cases:
 *
 *     php artisan tinker --execute="App\Models\CaseModel::withTrashed()
 *         ->where('docket_no', 'like', 'DEMO-VIII-%')->forceDelete();"
 *     php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'password123';

    private const DOCKET_PREFIX = 'DEMO-VIII-';

    /**
     * The office the demo data belongs to.
     *
     * Supervisors hold no caseload, so they keep the default rating.
     *
     * @var list<array{username: string, first: string, last: string}>
     */
    private const SUPERVISORS = [
        ['username' => 'talonzo', 'first' => 'Teresita', 'last' => 'Alonzo'],
        ['username' => 'epadilla', 'first' => 'Ernesto', 'last' => 'Padilla'],
    ];

    /**
     * Ratings are spread so that ranking by Workload Capacity Score is
     * visibly not the same as ranking by caseload: with these values the
     * heaviest-loaded investigator is not the highest-scoring one, and the
     * (2 - P_i) factor is what makes the difference.
     *
     * @var list<array{username: string, first: string, last: string, rating: float}>
     */
    private const INVESTIGATORS = [
        ['username' => 'abautista', 'first' => 'Ana Marie', 'last' => 'Bautista', 'rating' => 1.0],
        ['username' => 'rtan', 'first' => 'Rogelio', 'last' => 'Tan', 'rating' => 0.5],
        ['username' => 'clim', 'first' => 'Cristina', 'last' => 'Lim', 'rating' => 0.9],
        ['username' => 'focampo', 'first' => 'Ferdinand', 'last' => 'Ocampo', 'rating' => 0.4],
        ['username' => 'mserrano', 'first' => 'Maribel', 'last' => 'Serrano', 'rating' => 0.7],
    ];

    /**
     * The 15 cases, written out rather than randomised so the alert buckets
     * are deterministic and reviewable.
     *
     * docketed    - days before today the case was docketed
     * rop / fir   - days after docketing the submission actually happened,
     *               or null if it never did
     * caseload    - index into INVESTIGATORS; the spread is deliberately
     *               uneven (5/4/3/2/1) so workload balancing has something
     *               to show later
     *
     * @var list<array<string, mixed>>
     */
    private const CASES = [
        // ---------------------------------------------------------- OVERDUE
        [
            'bucket' => 'OVERDUE', 'caseload' => 0, 'docketed' => 210,
            'title' => 'Alleged unlawful arrest of farmers in Burauen',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 4,
            'rop' => 12, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'OVERDUE', 'caseload' => 0, 'docketed' => 165,
            'title' => 'Reported maltreatment of detainees, Ormoc City Jail',
            'source' => 'Referral', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 5,
            'rop' => 20, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 3, 'respondents' => 2,
        ],
        [
            'bucket' => 'OVERDUE', 'caseload' => 1, 'docketed' => 140,
            'title' => 'Complaint on demolition without notice, Tacloban City',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_FOR_REVIEW, 'weight' => 3,
            'rop' => 9, 'fir' => null, 'recipient' => null,
            'complainants' => 2, 'victims' => 2, 'respondents' => 1,
        ],
        [
            // Nothing submitted at all: overdue on every deadline at once.
            'bucket' => 'OVERDUE', 'caseload' => 2, 'docketed' => 128,
            'title' => 'Alleged harassment of fisherfolk, Guiuan',
            'source' => 'Media report', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 2,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 1, 'respondents' => 1,
        ],

        // --------------------------------------------------------- DUE SOON
        [
            'bucket' => 'DUE SOON', 'caseload' => 0, 'docketed' => 118,
            'title' => 'Alleged excessive force during checkpoint, Palo',
            'source' => 'Referral', 'status' => CaseModel::STATUS_FOR_REVIEW, 'weight' => 3,
            'rop' => 10, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 1, 'respondents' => 2,
        ],
        [
            // No complainant: opened on the Commission's own initiative.
            'bucket' => 'DUE SOON', 'caseload' => 1, 'docketed' => 113,
            'title' => 'Reported enforced disappearance, Catbalogan',
            'source' => 'Media report', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 5,
            'rop' => 15, 'fir' => null, 'recipient' => null,
            'complainants' => 0, 'victims' => 1, 'respondents' => 2,
        ],
        [
            'bucket' => 'DUE SOON', 'caseload' => 2, 'docketed' => 110,
            'title' => 'Complaint on custodial abuse, Calbayog',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 4,
            'rop' => 12, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            // Due soon on the ROP rather than the FIR: the 30-day mark is
            // days away and nothing has been filed against it yet.
            'bucket' => 'DUE SOON', 'caseload' => 3, 'docketed' => 24,
            'title' => 'Alleged illegal eviction of IP families, Samar',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_DOCKETED, 'weight' => 3,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 2, 'victims' => 3, 'respondents' => 1,
        ],

        // --------------------------------------------------------- ON TRACK
        [
            // On track on the binding deadlines, but its 60th day is within
            // the fortnight — the case to test the torture-case RORP rule
            // against once a case-type field exists.
            'bucket' => 'ON TRACK', 'caseload' => 0, 'docketed' => 52,
            'title' => 'Reported red-tagging of student leaders, Tacloban City',
            'source' => 'Referral', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 2,
            'rop' => 14, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 1, 'docketed' => 14,
            'title' => 'Complaint on denial of medical attention in detention, Baybay',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_UNDER_INVESTIGATION, 'weight' => 3,
            'rop' => 9, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 1, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 2, 'docketed' => 6,
            'title' => 'Alleged verbal abuse by barangay officials, Basey',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_DOCKETED, 'weight' => 1,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 0, 'victims' => 1, 'respondents' => 1,
        ],
        [
            'bucket' => 'ON TRACK', 'caseload' => 3, 'docketed' => 2,
            'title' => 'Reported labour rights violation, Isabel',
            'source' => 'Referral', 'status' => CaseModel::STATUS_DOCKETED, 'weight' => 2,
            'rop' => null, 'fir' => null, 'recipient' => null,
            'complainants' => 1, 'victims' => 2, 'respondents' => 1,
        ],

        // ------------------------------------ FIR-SUBMITTED: PROFILE 1 (Quick / Routine: 10 cases)
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 12, 'days_to_fir' => 14,
            'title' => 'Complaint on abrupt market-stall eviction notice, Palo',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 1, 'torture' => false,
            'rop' => 6, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 26, 'days_to_fir' => 18,
            'title' => 'Alleged verbal intimidation during barangay mediation, Basey',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 1, 'torture' => false,
            'rop' => 7, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 41, 'days_to_fir' => 22,
            'title' => 'Report on withheld barangay clearance affecting employment, Alangalang',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 2, 'torture' => false,
            'rop' => 8, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 58, 'days_to_fir' => 11,
            'title' => 'Complaint on arbitrary curfew detention of commuter, Tanauan',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 1, 'torture' => false,
            'rop' => 5, 'recipient' => 'Regional Director',
            'complainants' => 0, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 74, 'days_to_fir' => 25,
            'title' => 'Reported school-enrollment refusal of indigent pupil, Carigara',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 2, 'torture' => false,
            'rop' => 9, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 1, 'fir_ago' => 19, 'days_to_fir' => 16,
            'title' => 'Complaint on refusal of emergency triage care, Dulag',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 1, 'torture' => false,
            'rop' => 6, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 1, 'fir_ago' => 63, 'days_to_fir' => 20,
            'title' => 'Alleged confiscation of fishing gear without receipt, Guiuan',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 2, 'torture' => false,
            'rop' => 8, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 2, 'fir_ago' => 33, 'days_to_fir' => 12,
            'title' => 'Reported discriminatory denial of senior-citizen aid, Abuyog',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 1, 'torture' => false,
            'rop' => 5, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 3, 'fir_ago' => 49, 'days_to_fir' => 24,
            'title' => 'Complaint on workplace retaliation after wage inquiry, Isabel',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 2, 'torture' => false,
            'rop' => 10, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 4, 'fir_ago' => 85, 'days_to_fir' => 19,
            'title' => 'Alleged unlawful seizure of tricycle license, Naval',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 1, 'torture' => false,
            'rop' => 7, 'recipient' => 'Regional Director',
            'complainants' => 0, 'victims' => 1, 'respondents' => 1, 'snapshot' => false,
        ],

        // ------------------------------------ FIR-SUBMITTED: PROFILE 2 (Standard Field: 10 cases)
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 15, 'days_to_fir' => 68,
            'title' => 'Complaint on warrantless checkpoint detention, Sogod',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 14, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 2, 'respondents' => 1, 'snapshot' => true, 'import_default' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 38, 'days_to_fir' => 84,
            'title' => 'Reported harassment of tenant farmers during harvest, Burauen',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 16, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 2, 'respondents' => 2, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 66, 'days_to_fir' => 58,
            'title' => 'Complaint on inadequate medical care in municipal lockup, Baybay',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 12, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 2, 'snapshot' => true, 'import_default' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 92, 'days_to_fir' => 76,
            'title' => 'Alleged intimidation of community journalists covering rally, Tacloban City',
            'source' => 'Media report', 'status' => CaseModel::STATUS_FOR_REVIEW, 'weight' => 3, 'torture' => false,
            'rop' => 15, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 2, 'respondents' => 2, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 118, 'days_to_fir' => 91,
            'title' => 'Reported obstruction of legal counsel visit in detention, Ormoc City',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => null,
            'rop' => 18, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 2, 'snapshot' => false,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 1, 'fir_ago' => 22, 'days_to_fir' => 96,
            'title' => 'Complaint on unlawful search of residence, Maasin',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 11, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 2, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 1, 'fir_ago' => 78, 'days_to_fir' => 62,
            'title' => 'Alleged arbitrary closure of coastal landing for small fishers, Borongan',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 13, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 2, 'respondents' => 2, 'snapshot' => true, 'import_default' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 2, 'fir_ago' => 45, 'days_to_fir' => 72,
            'title' => 'Reported threats against local union organizers, Hilongos',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 14, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 2, 'respondents' => 1, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 3, 'fir_ago' => 88, 'days_to_fir' => 81,
            'title' => 'Complaint on improper handling of juvenile suspect in custody, Catarman',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 10, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 1, 'respondents' => 2, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 4, 'fir_ago' => 104, 'days_to_fir' => 88,
            'title' => 'Reported child rights violation in temporary shelter, Naval',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 3, 'torture' => false,
            'rop' => 9, 'recipient' => 'Regional Director',
            'complainants' => 2, 'victims' => 1, 'respondents' => 1, 'snapshot' => false,
        ],

        // ------------------------------------ FIR-SUBMITTED: PROFILE 3 (Complex / Protracted >120d: 10 cases)
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 8, 'days_to_fir' => 148,
            'title' => 'Alleged torture of suspect in custody, Borongan',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5, 'torture' => true,
            'rop' => 15, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 3, 'respondents' => 3, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 31, 'days_to_fir' => 165,
            'title' => 'Violent dispersal of agrarian reform claimants, Kananga',
            'source' => 'Media report', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5, 'torture' => false,
            'rop' => 21, 'recipient' => 'Commission en Banc',
            'complainants' => 2, 'victims' => 4, 'respondents' => 3, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 54, 'days_to_fir' => 136,
            'title' => 'Alleged custodial torture and coerced statement, Tacloban City',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5, 'torture' => true,
            'rop' => 19, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 2, 'respondents' => 3, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 79, 'days_to_fir' => 178,
            'title' => 'Multi-family coastal demolition without relocation plan, Guiuan',
            'source' => 'Walk-in', 'status' => CaseModel::STATUS_FOR_REVIEW, 'weight' => 4, 'torture' => false,
            'rop' => 24, 'recipient' => 'Regional Director',
            'complainants' => 2, 'victims' => 4, 'respondents' => 2, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 0, 'fir_ago' => 112, 'days_to_fir' => 142,
            'title' => 'Reported excessive force during joint anti-crime raid, Calbayog',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 4, 'torture' => null,
            'rop' => 17, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 3, 'respondents' => 3, 'snapshot' => false,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 1, 'fir_ago' => 18, 'days_to_fir' => 154,
            'title' => 'Alleged enforced disappearance and illegal detention, Catbalogan',
            'source' => 'Media report', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5, 'torture' => true,
            'rop' => 20, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 2, 'respondents' => 4, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 2, 'fir_ago' => 42, 'days_to_fir' => 132,
            'title' => 'Reported prolonged solitary confinement of detainees, Catarman',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 4, 'torture' => true,
            'rop' => 16, 'recipient' => 'Regional Director',
            'complainants' => 1, 'victims' => 3, 'respondents' => 2, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 2, 'fir_ago' => 95, 'days_to_fir' => 189,
            'title' => 'Displacement of indigenous families from ancestral clearing, Samar',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5, 'torture' => false,
            'rop' => 25, 'recipient' => 'Commission en Banc',
            'complainants' => 2, 'victims' => 5, 'respondents' => 2, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 3, 'fir_ago' => 61, 'days_to_fir' => 145,
            'title' => 'Coordinated harassment of rural health workers, Northern Samar',
            'source' => 'Endorsement', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 4, 'torture' => false,
            'rop' => 18, 'recipient' => 'Commission en Banc',
            'complainants' => 2, 'victims' => 3, 'respondents' => 3, 'snapshot' => true,
        ],
        [
            'bucket' => 'CLOSED', 'caseload' => 4, 'fir_ago' => 126, 'days_to_fir' => 160,
            'title' => 'Reported custodial maltreatment across multiple cells, Ormoc City',
            'source' => 'Referral', 'status' => CaseModel::STATUS_CLOSED, 'weight' => 5, 'torture' => true,
            'rop' => 22, 'recipient' => 'Commission en Banc',
            'complainants' => 1, 'victims' => 4, 'respondents' => 3, 'snapshot' => true,
        ],
    ];

    /**
     * Classify a timeline into one of the four demo buckets.
     *
     * This was a placeholder for the real alert logic; that logic now exists,
     * so this is a label for it rather than a second copy of it. The rule it
     * used to state — a deadline binds only while its submission is
     * outstanding, and the 60th day is excluded for want of a case-type field —
     * moved wholesale into CaseDeadlineService and is documented there.
     *
     * Keeping the method means the seeder, its summary table and its tests
     * still agree on what "overdue" means, and that DemoDataSeederTest doubles
     * as a check that the service agrees with the seeded spread.
     */
    public static function bucketFor(CaseTimeline $timeline, ?CarbonImmutable $today = null): string
    {
        $status = (new CaseDeadlineService)->caseStatusFor($timeline, $today);

        return match ($status) {
            CaseDeadlineService::STATUS_OVERDUE => 'OVERDUE',
            CaseDeadlineService::STATUS_DUE_SOON => 'DUE SOON',
            CaseDeadlineService::STATUS_ON_TRACK => 'ON TRACK',
            // STATUS_SUBMITTED, or null for a timeline with no date of docket —
            // neither of which the seeder can produce, both of which mean there
            // is no outstanding deadline to report.
            default => 'CLOSED',
        };
    }

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'Seeding demo accounts is refused outside local/testing (APP_ENV='.app()->environment().').'
            );
        }

        $this->call(RoleSeeder::class);

        $credentials = [];
        $supervisors = $this->staff(self::SUPERVISORS, Role::SUPERVISOR, $credentials);
        $investigators = $this->staff(self::INVESTIGATORS, Role::INVESTIGATOR, $credentials);

        $this->say('Demo staff ready: '.count($supervisors).' supervisors, '
            .count($investigators).' investigators.');

        if ($credentials) {
            $this->command?->table(['username', 'password'], $credentials);
            $this->command?->warn('Local/testing demo accounts only — password is "'.self::DEMO_PASSWORD.'".');
        }

        if ($this->alreadySeeded()) {
            $this->say('Demo cases already present — skipping. Delete the DEMO- '
                .'cases first if you want them rebuilt.', 'warn');

            return;
        }

        $today = CarbonImmutable::today();

        foreach (self::CASES as $index => $blueprint) {
            $this->createCase($blueprint, $index + 1, $today, $investigators);
        }

        $this->say('Seeded '.count(self::CASES).' demo cases.');
        $this->summarise();
    }

    /**
     * Create the demo staff, reusing any account that already exists.
     *
     * @param  list<array{username: string, first: string, last: string, rating?: float}>  $people
     * @param  list<array{0: string, 1: string}>  $credentials  Accumulates [username, password] for demo accounts.
     * @return list<User>
     */
    private function staff(array $people, string $roleName, array &$credentials): array
    {
        return array_map(function (array $person) use ($roleName, &$credentials) {
            $existing = User::where('username', $person['username'])->first();
            $credentials[] = [$person['username'], self::DEMO_PASSWORD];

            if ($existing) {
                $existing->update([
                    'performance_rating' => $person['rating'] ?? 1.0,
                    'password' => self::DEMO_PASSWORD,
                ]);

                return $existing;
            }

            return User::factory()->withRole($roleName)->create([
                'username' => $person['username'],
                'first_name' => $person['first'],
                'last_name' => $person['last'],
                'performance_rating' => $person['rating'] ?? 1.0,
                'password' => self::DEMO_PASSWORD,
            ]);
        }, $people);
    }

    /**
     * Has a previous run already put demo cases in this database?
     */
    private function alreadySeeded(): bool
    {
        return CaseModel::withTrashed()
            ->where('docket_no', 'like', self::DOCKET_PREFIX.'%')
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $blueprint
     * @param  list<User>  $investigators
     */
    private function createCase(array $blueprint, int $sequence, CarbonImmutable $today, array $investigators): void
    {
        $hasFir = array_key_exists('days_to_fir', $blueprint);
        if ($hasFir) {
            // Clamp FIR date inside the current calendar year so default YTD Case profiles always populate.
            $firAgo = min($blueprint['fir_ago'], max(0, $today->dayOfYear - 1));
            $firSubmittedOn = $today->subDays($firAgo);
            $docketedOn = $firSubmittedOn->subDays($blueprint['days_to_fir']);
            $firDaysAfterDocket = $blueprint['days_to_fir'];
        } else {
            $docketedOn = $today->subDays($blueprint['docketed']);
            $firDaysAfterDocket = $blueprint['fir'] ?? null;
        }

        $case = CaseModel::factory()
            ->assignedTo($investigators[$blueprint['caseload']])
            ->create([
                'docket_no' => sprintf('%s%d-%04d', self::DOCKET_PREFIX, $docketedOn->year, $sequence),
                'case_title' => $blueprint['title'],
                'incident_details' => $this->incidentDetails($blueprint['title'], $docketedOn),
                'source_info' => $blueprint['source'],
                'status' => $blueprint['status'],
                'complexity_weight' => $blueprint['weight'],
                'is_torture_case' => array_key_exists('torture', $blueprint) ? $blueprint['torture'] : false,
            ]);
        if ($blueprint['import_default'] ?? false) {
            $case->complexity_defaulted_on_import = true;
            $case->save();
        }

        $timelineFactory = CaseTimeline::factory()->docketedOn($docketedOn);

        if ($blueprint['rop'] !== null) {
            $timelineFactory = $timelineFactory->ropSubmitted($blueprint['rop']);
        }

        if ($firDaysAfterDocket !== null) {
            $timelineFactory = $timelineFactory->firSubmitted($firDaysAfterDocket, $blueprint['recipient']);
        }

        $timeline = $timelineFactory->create(['case_id' => $case->id]);
        if ($firDaysAfterDocket !== null && ($blueprint['snapshot'] ?? false)) {
            $timeline->fir_snapshot_complexity = (int) $blueprint['weight'];
            $timeline->fir_snapshot_victims_count = (int) $blueprint['victims'];
            $timeline->fir_snapshot_respondents_count = (int) $blueprint['respondents'];
            $timeline->fir_snapshot_complainants_count = (int) $blueprint['complainants'];
            $timeline->save();
        }

        Complainant::factory()->count($blueprint['complainants'])->create(['case_id' => $case->id]);
        Victim::factory()->count($blueprint['victims'])->create(['case_id' => $case->id]);
        Respondent::factory()->count($blueprint['respondents'])->create(['case_id' => $case->id]);
    }

    /**
     * A short narrative so the matrix has something to read, tied to the
     * case title and the date it was docketed.
     */
    private function incidentDetails(string $title, CarbonImmutable $docketedOn): string
    {
        return sprintf(
            'PLACEHOLDER DEMO NARRATIVE. %s. The incident was reported to the regional '
            .'office on %s and docketed the same day. Statements were taken from the '
            .'parties named below. This text is sample data for demonstration only and '
            .'does not describe a real incident.',
            $title,
            $docketedOn->format('j F Y')
        );
    }

    /**
     * Print the bucket spread so the alert-logic work has a reference.
     */
    private function summarise(): void
    {
        if (! $this->command) {
            return;
        }

        $today = CarbonImmutable::today();

        $rows = CaseModel::with(['timeline', 'investigator'])
            ->where('docket_no', 'like', self::DOCKET_PREFIX.'%')
            ->orderBy('id')
            ->get()
            ->map(function (CaseModel $case) use ($today) {
                $timeline = $case->timeline;

                return [
                    self::bucketFor($timeline, $today),
                    $case->docket_no,
                    $case->investigator?->full_name ?? '—',
                    $timeline?->date_submission_rop ? 'filed' : '—',
                    $this->relativeDays($timeline?->extension_30_days, $today),
                    $this->relativeDays($timeline?->submission_60th_day, $today),
                    $this->relativeDays($timeline?->submission_120th_day, $today),
                    $timeline?->date_fir_submitted?->format('d M Y') ?? '—',
                ];
            })
            ->sortBy(fn (array $row) => array_search($row[0], ['OVERDUE', 'DUE SOON', 'ON TRACK', 'CLOSED'], true))
            ->values()
            ->all();

        $this->command->newLine();
        $this->command->table(
            ['Bucket', 'Docket', 'Investigator', 'ROP', '30th day', '60th day', '120th day', 'FIR filed'],
            $rows
        );
        $this->command->line('  Deadline columns show days from today: -n = passed, +n = upcoming.');
        $this->command->line('  The 60th day is shown but not classified — it binds torture cases only,');
        $this->command->line('  and no case-type field exists yet to identify them.');

        $this->summariseWorkload();
    }

    /**
     * Print the Workload Capacity Score for each investigator.
     *
     * Ordered by score, which is deliberately not the same order as either
     * case count or complexity sum — that difference is the (2 - P_i) factor
     * doing its job.
     */
    private function summariseWorkload(): void
    {
        $rows = User::query()
            ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
            ->withCount(['cases as active_cases_count' => fn ($query) => $query->active()])
            ->withSum(['cases as active_complexity_sum' => fn ($query) => $query->active()], 'complexity_weight')
            ->get()
            ->sortBy(fn (User $investigator) => $investigator->workloadCapacityScore())
            ->map(fn (User $investigator) => [
                $investigator->full_name,
                $investigator->active_cases_count,
                $investigator->active_complexity_sum ?? 0,
                number_format($investigator->performance_rating, 1),
                number_format($investigator->workloadCapacityScore(), 1),
            ])
            ->values()
            ->all();

        $this->command->newLine();
        $this->command->table(
            ['Investigator', 'Active cases', 'Complexity (sum C)', 'Rating (P)', 'WCS'],
            $rows
        );
        $this->command->line('  WCS = sum(C_j) x (2 - P_i) over active cases. Lowest is suggested next.');
    }

    private function relativeDays(mixed $deadline, CarbonImmutable $today): string
    {
        if (! $deadline) {
            return '—';
        }

        $days = $today->diffInDays(CarbonImmutable::parse($deadline), false);

        return sprintf('%+d d', $days);
    }

    private function say(string $message, string $level = 'info'): void
    {
        $this->command?->{$level}($message);
    }
}
