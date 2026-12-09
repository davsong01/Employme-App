<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentOutcome;
use App\Models\AssessmentResitGrant;
use App\Models\Module;
use App\Models\Program;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AssessmentGradebookService
{
    public const VIEW = ['class_test' => 'view-class-score', 'certification' => 'view-certification-score', 'email' => 'view-email-score', 'role_play' => 'view-roleplay-score', 'crm' => 'view-crm-score'];

    private array $grants = [];

    private array $definitions = [];

    private array $prepared = [];

    private array $moduleCache = [];

    public function permissions($actor, int $programId): array
    {
        $key = get_class($actor).':'.$actor->id.':'.$programId;
        if (! isset($this->grants[$key])) {
            $this->grants[$key] = checkRoleHas(['Admin'], $actor) && (int) $actor->id === 1 ? array_merge(array_values(self::VIEW), ['view-total-score', 'result.export', 'results.destroy'])
                : ($actor->trainings()->where('program_id', $programId)->first()?->training_permissions ?? []);
        }

        return $this->grants[$key];
    }

    public function programs($actor)
    {
        abort_unless($actor && checkRoleHas(['Admin', 'Facilitator', 'Grader'], $actor), 403);

        return Program::with('scoresettings')->withCount('users as record_count')->whereIn('id', DB::table('program_user')->select('program_id'))
            ->when(! (checkRoleHas(['Admin'], $actor) && (int) $actor->id === 1), fn ($query) => $query->whereIn('id', $actor->trainings()->pluck('program_id')))
            ->orderByDesc('id')->get()->filter(fn ($program) => count(array_intersect(array_values(self::VIEW), $this->permissions($actor, $program->id))) > 0);
    }

    public function query($actor, array $filters = [])
    {
        $programs = $this->programs($actor);
        $ids = $programs->pluck('id');
        $query = Transaction::with(['user', 'program.scoresettings', 'results' => fn ($q) => $q->whereIn('program_id', $ids)])
            ->whereHas('user')->whereIn('program_id', $ids);
        if (! empty($filters['program_id'])) {
            $query->where('program_id', $filters['program_id']);
        }
        $search = $filters['search'] ?? $filters['name'] ?? null;
        if ($search) {
            $query->whereHas('user', fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%'));
        }
        $queue = $filters['queue'] ?? 'all';
        if ($queue !== 'all') {
            // Apply the state predicates once per permission set. Repeating correlated
            // subqueries for every program produces very large MySQL query plans.
            $groups = $programs->filter(fn ($program) => empty($filters['program_id']) || (int) $program->id === (int) $filters['program_id'])
                ->groupBy(fn ($program) => implode('|', array_keys(array_filter(self::VIEW, fn ($permission) => in_array($permission, $this->permissions($actor, $program->id), true)))));
            $query->where(function ($scope) use ($groups, $queue) {
                foreach ($groups as $key => $group) {
                    $categories = explode('|', $key);
                    $scope->orWhere(function ($q) use ($group, $categories, $queue) {
                        $q->whereIn('program_id', $group->pluck('id'))->where(function ($state) use ($categories, $queue) {
                            $this->filterQueue($state, $categories, $queue);
                        });
                    });
                }
                if ($groups->isEmpty()) {
                    $scope->whereRaw('1 = 0');
                }
            });
        }

        return $query->orderByDesc('program_user.id');
    }

    private function native($query, array $categories, array $statuses): void
    {
        $query->whereExists(function ($q) use ($categories, $statuses) {
            $q->selectRaw('1')->from('assessment_attempts as aa')->join('assessments as a', 'a.id', '=', 'aa.assessment_id')
                ->whereColumn('a.program_id', 'program_user.program_id')->whereColumn('aa.user_id', 'program_user.user_id')
                ->where('a.phase', 'post')->whereIn('a.category', $categories)->whereIn('aa.status', $statuses)
                ->whereNotExists(fn ($newer) => $newer->selectRaw('1')->from('assessment_attempts as newer')->whereColumn('newer.assessment_id', 'aa.assessment_id')->whereColumn('newer.user_id', 'aa.user_id')->where('newer.status', '<>', 'voided')->whereColumn('newer.attempt_number', '>', 'aa.attempt_number'));
        });
    }

    private function filterQueue($query, array $categories, string $queue): void
    {
        $native = Schema::hasTable('assessment_attempts');
        if (in_array($queue, ['resit_active', 'resit_expired'], true)) {
            if (app(AssessmentResitService::class)->ready()) {
                $query->whereExists(function ($q) use ($categories, $queue) {
                    $q->selectRaw('1')->from('assessment_resit_grants as g')->join('assessments as a', 'a.id', '=', 'g.assessment_id')
                        ->whereColumn('a.program_id', 'program_user.program_id')->whereColumn('g.user_id', 'program_user.user_id')
                        ->whereIn('a.category', $categories)->whereNull('g.consumed_at')->whereNull('g.revoked_at');
                    if ($queue === 'resit_expired') {
                        $q->whereNotNull('g.expires_at')->where('g.expires_at', '<=', now());
                    } else {
                        $q->where(fn ($date) => $date->whereNull('g.expires_at')->orWhere('g.expires_at', '>', now()));
                    }
                });
            } else {
                $query->whereRaw('1=0');
            }
            foreach (['class_test' => 'class_test', 'certification' => 'certification_test'] as $category => $prefix) {
                if (! in_array($category, $categories, true)) {
                    continue;
                }
                $query->orWhere(function ($legacy) use ($prefix, $queue) {
                    $legacy->where('training_result->'.$prefix.'_resit_status', 1);
                    if ($queue === 'resit_expired') {
                        $legacy->whereNotNull('training_result->'.$prefix.'_resit_expiry')->where('training_result->'.$prefix.'_resit_expiry', '<=', now()->toDateTimeString());
                    } else {
                        $legacy->where(fn ($date) => $date->whereNull('training_result->'.$prefix.'_resit_expiry')->orWhere('training_result->'.$prefix.'_resit_expiry', '>', now()->toDateTimeString()));
                    }
                });
            }

            return;
        }
        if ($queue === 'marked') {
            if ($native) {
                $this->native($query, $categories, ['marked']);
            } else {
                $query->whereRaw('1=0');
            }
            if (app(AssessmentOutcomeService::class)->ready()) {
                $query->orWhereExists(fn ($q) => $q->selectRaw('1')->from('assessment_outcomes as o')->join('assessments as a', 'a.id', '=', 'o.assessment_id')->join('assessment_attempts as chosen', 'chosen.id', '=', 'o.selected_attempt_id')
                    ->whereColumn('a.program_id', 'program_user.program_id')->whereColumn('o.user_id', 'program_user.user_id')->whereIn('a.category', $categories)->where('a.phase', 'post')->where('chosen.status', 'marked'));
            }
            $query->orWhereHas('results', function ($q) use ($categories) {
                $q->whereColumn('results.program_id', 'program_user.program_id')->where(function ($scores) use ($categories) {
                    $scores->whereRaw('1=0');
                    if (in_array('class_test', $categories)) {
                        $scores->orWhereNotNull('class_test_details');
                    }
                    if (in_array('certification', $categories)) {
                        $scores->orWhere('certification_test_score', '>', 0);
                    }
                });
            });
            foreach (LegacyAssessmentCatalog::OFFLINE as $category => $config) {
                if (in_array($category, $categories)) {
                    $query->orWhere('training_result->'.$config['field'], '>', 0);
                }
            }

            return;
        }
        if ($native) {
            $this->native($query, $categories, $queue === 'awaiting_marking' ? ['awaiting_marking'] : ['in_progress', 'awaiting_assessment', 'awaiting_marking']);
        } else {
            $query->whereRaw('1=0');
        }
        if (app(AssessmentOutcomeService::class)->ready()) {
            $query->orWhereExists(fn ($q) => $q->selectRaw('1')->from('assessment_outcomes as o')->join('assessments as a', 'a.id', '=', 'o.assessment_id')
                ->whereColumn('a.program_id', 'program_user.program_id')->whereColumn('o.user_id', 'program_user.user_id')
                ->whereIn('a.category', $categories)->where('a.phase', 'post')->where('o.policy', 'approved')->whereNull('o.selected_attempt_id'));
        }
        if (in_array('certification', $categories)) {
            $query->orWhereHas('results', fn ($q) => $q->whereColumn('results.program_id', 'program_user.program_id')->whereNotNull('certification_test_details')
                ->where(fn ($s) => $s->whereNull('certification_test_score')->orWhere('certification_test_score', 0))
                ->where(fn ($s) => $s->whereNull('grader')->orWhere('grader', ''))->where(fn ($s) => $s->whereNull('marked_by')->orWhere('marked_by', '')));
        }
        if ($queue !== 'incomplete') {
            return;
        }
        foreach (['class_test' => 0, 'certification' => 1] as $category => $type) {
            if (! in_array($category, $categories)) {
                continue;
            }
            $query->orWhereExists(fn ($q) => $q->selectRaw('1')->from('modules as m')->whereColumn('m.program_id', 'program_user.program_id')->where('m.type', $type)->where('m.computation_status', 1)
                ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('results as r')->whereColumn('r.module_id', 'm.id')->whereColumn('r.program_id', 'program_user.program_id')->whereColumn('r.user_id', 'program_user.user_id')));
        }
        foreach (LegacyAssessmentCatalog::OFFLINE as $category => $config) {
            if (! in_array($category, $categories)) {
                continue;
            }
            $query->orWhere(function ($q) use ($category, $config, $native) {
                $q->whereExists(fn ($s) => $s->selectRaw('1')->from('score_settings')->whereColumn('score_settings.program_id', 'program_user.program_id')->where($config['setting'], '>', 0))
                    ->where(fn ($s) => $s->whereNull('training_result->'.$config['field'])->orWhere('training_result->'.$config['field'], 0));
                if ($native) {
                    $q->whereNotExists(fn ($a) => $a->selectRaw('1')->from('assessment_attempts as aa')->join('assessments as a', 'a.id', '=', 'aa.assessment_id')->whereColumn('a.program_id', 'program_user.program_id')->whereColumn('aa.user_id', 'program_user.user_id')->where('a.category', $category)->where('aa.status', 'marked'));
                }
            });
        }
    }

    public function prime($enrolments): void
    {
        $this->prepared = [];
        $this->moduleCache = [];
        $enrolments = collect($enrolments);
        $programIds = $enrolments->pluck('program_id')->unique();
        $userIds = $enrolments->pluck('user_id')->unique();
        $assessments = Schema::hasTable('assessments') ? Assessment::whereIn('program_id', $programIds)->where('phase', 'post')->get() : collect();
        $attempts = Schema::hasTable('assessment_attempts') ? AssessmentAttempt::whereIn('assessment_id', $assessments->pluck('id'))->whereIn('user_id', $userIds)->where('status', '<>', 'voided')->get() : collect();
        $outcomes = app(AssessmentOutcomeService::class)->ready() ? AssessmentOutcome::with('selectedAttempt')->whereIn('assessment_id', $assessments->pluck('id'))->whereIn('user_id', $userIds)->get() : collect();
        $grants = app(AssessmentResitService::class)->ready() ? AssessmentResitGrant::whereIn('assessment_id', $assessments->pluck('id'))->whereIn('user_id', $userIds)->whereNull('consumed_at')->whereNull('revoked_at')->get() : collect();
        $modules = Module::whereIn('program_id', $programIds)->where('computation_status', 1)->orderBy('id')->get()->groupBy('program_id');
        foreach ($programIds as $programId) {
            $this->moduleCache[$programId] = $modules->get($programId, collect());
        }
        foreach ($enrolments as $enrolment) {
            $mapped = $assessments->where('program_id', $enrolment->program_id);
            $this->prepared[$enrolment->program_id.':'.$enrolment->user_id] = [
                $mapped->keyBy('legacy_key'),
                $attempts->whereIn('assessment_id', $mapped->pluck('id'))->where('user_id', $enrolment->user_id),
                $outcomes->whereIn('assessment_id', $mapped->pluck('id'))->where('user_id', $enrolment->user_id)->keyBy('assessment_id'),
                $grants->whereIn('assessment_id', $mapped->pluck('id'))->where('user_id', $enrolment->user_id),
            ];
        }
    }

    public function definitions(Program $program): array
    {
        if (isset($this->definitions[$program->id])) {
            return $this->definitions[$program->id];
        }
        $items = [];
        foreach (($this->moduleCache[$program->id] ?? Module::where('program_id', $program->id)->where('computation_status', 1)->orderBy('id')->get()) as $module) {
            $items[] = ['key' => 'post-module-'.$module->id, 'title' => $module->title, 'module_id' => $module->id, 'category' => $module->type === 'Class Test' ? 'class_test' : 'certification'];
        }
        foreach (LegacyAssessmentCatalog::OFFLINE as $category => $config) {
            if (($program->scoresettings?->{$config['setting']} ?? 0) > 0) {
                $items[] = ['key' => 'post-'.$category, 'title' => $config['title'], 'module_id' => null, 'category' => $category];
            }
        }

        return $this->definitions[$program->id] = $items;
    }

    /** All reads are scoped to this enrolment; no history or definition is written by a GET. */
    public function state(Transaction $enrolment): array
    {
        $program = $enrolment->program;
        if (isset($this->prepared[$program->id.':'.$enrolment->user_id])) {
            [$assessments, $attempts, $outcomes, $grants] = $this->prepared[$program->id.':'.$enrolment->user_id];
        } else {
            $assessments = Schema::hasTable('assessments') ? Assessment::where('program_id', $program->id)->where('phase', 'post')->get()->keyBy('legacy_key') : collect();
            $attempts = Schema::hasTable('assessment_attempts') ? AssessmentAttempt::whereIn('assessment_id', $assessments->pluck('id'))->where('user_id', $enrolment->user_id)->where('status', '<>', 'voided')->get() : collect();
            $outcomes = app(AssessmentOutcomeService::class)->ready() ? AssessmentOutcome::with('selectedAttempt')->whereIn('assessment_id', $assessments->pluck('id'))->where('user_id', $enrolment->user_id)->get()->keyBy('assessment_id') : collect();
            $grants = app(AssessmentResitService::class)->ready() ? AssessmentResitGrant::whereIn('assessment_id', $assessments->pluck('id'))->where('user_id', $enrolment->user_id)->whereNull('consumed_at')->whereNull('revoked_at')->get() : collect();
        }
        $rows = $enrolment->relationLoaded('results') ? $enrolment->results->where('program_id', $program->id) : $enrolment->results()->where('program_id', $program->id)->get();
        $entries = [];
        foreach ($this->definitions($program) as $definition) {
            $assessment = $assessments->get($program->id.':'.$definition['key']);
            $history = $attempts->where('assessment_id', $assessment?->id);
            $latest = $history->sortByDesc('attempt_number')->first();
            $outcome = $outcomes->get($assessment?->id);
            $selected = $outcome ? $outcome->selectedAttempt : $history->where('status', 'marked')->whereNotNull('score')->sortByDesc('attempt_number')->first();
            $score = $selected?->score;
            $status = $score !== null ? 'marked' : 'not_started';
            $legacy = false;
            if (! $outcome && ! $selected) {
                if ($definition['module_id']) {
                    $row = $rows->firstWhere('module_id', $definition['module_id']);
                    if ($row) {
                        $score = $definition['category'] === 'class_test' ? $row->class_test_score : $row->certification_test_score;
                        $known = $definition['category'] === 'class_test' ? $row->class_test_details !== null : ((float) $score > 0 || $row->grader || $row->marked_by);
                        $status = $known ? 'marked' : 'awaiting_marking';
                        if (! $known) {
                            $score = null;
                        }
                        $legacy = true;
                    }
                } else {
                    $value = $enrolment->training_result->{LegacyAssessmentCatalog::OFFLINE[$definition['category']]['field']} ?? null;
                    $score = $value > 0 ? $value : null;
                    $status = $value > 0 ? 'marked' : ($value === null ? 'not_started' : 'legacy_review');
                    $legacy = $value !== null;
                }
            }
            if ($latest && in_array($latest->status, ['in_progress', 'awaiting_assessment', 'awaiting_marking'], true)) {
                $status = $latest->status;
            }
            if ($outcome && $outcome->policy === 'approved' && ! $outcome->selected_attempt_id && $latest?->status === 'marked') {
                $status = 'awaiting_approval';
            }
            $grant = $grants->firstWhere('assessment_id', $assessment?->id);
            $legacyResit = null;
            $resitExpiresAt = $grant?->expires_at;
            $prefix = $definition['category'] === 'class_test' ? 'class_test' : ($definition['category'] === 'certification' ? 'certification_test' : null);
            if ($prefix && (int) ($enrolment->training_result->{$prefix.'_resit_status'} ?? 0) === 1) {
                $expiry = $enrolment->training_result->{$prefix.'_resit_expiry'} ?? null;
                $legacyResit = $expiry && \Carbon\Carbon::parse($expiry)->isPast() ? 'legacy_expired' : 'legacy_authorized';
                $resitExpiresAt = $expiry;
            }
            $entries[] = array_merge($definition, ['status' => $status, 'score' => $score, 'legacy' => $legacy,
                'selected_attempt_id' => $selected?->id, 'policy' => $outcome?->policy ?? 'latest',
                'resit_state' => $grant?->state ?? $legacyResit, 'resit_expires_at' => $resitExpiresAt]);
        }

        return ['entries' => collect($entries), 'complete' => count($entries) > 0 && collect($entries)->every(fn ($entry) => $entry['score'] !== null),
            'latest_submission' => $attempts->whereNotNull('submitted_at')->max('submitted_at')];
    }
}
