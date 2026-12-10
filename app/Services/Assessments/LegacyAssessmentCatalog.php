<?php

namespace App\Services\Assessments;

use App\Models\Assessment;
use App\Models\Mocks;
use App\Models\Module;
use App\Models\Program;
use App\Models\Question;
use App\Models\Result;
use App\Models\ResultThread;
use App\Models\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Read-through compatibility layer: legacy results remain authoritative during migration. */
class LegacyAssessmentCatalog
{
    public const OFFLINE = [
        'email' => ['title' => 'Email exercise', 'setting' => 'email', 'field' => 'email_test_score'],
        'role_play' => ['title' => 'Role play', 'setting' => 'role_play', 'field' => 'roleplay_test_score'],
        'crm' => ['title' => 'CRM assessment', 'setting' => 'crm_test', 'field' => 'crm_test_score'],
    ];

    public function definitions(Program $program): Collection
    {
        $definitions = collect();
        $settings = $program->scoresettings;
        // Include disabled modules: previous submissions must remain discoverable.
        $modules = Module::where('program_id', $program->id)->withCount('questions')->orderBy('id')->get();
        $phases = $program->hasmock || Mocks::where('program_id', $program->id)->exists() ? ['pre', 'post'] : ['post'];
        foreach ($modules as $module) {
            foreach ($phases as $phase) {
                $category = $module->getRawOriginal('type') == 0 ? 'class_test' : 'certification';
                $key = $phase.'-module-'.$module->id;
                $definitions->put($key, [
                    'key' => $key, 'program_id' => $program->id, 'module_id' => $module->id,
                    'title' => $module->title, 'category' => $category, 'phase' => $phase,
                    'delivery' => 'online', 'max_score' => $category === 'class_test'
                        ? $module->questions_count : ($settings?->certification ?? 0),
                    // Publishing and eligibility are managed separately in the existing flow.
                    'published' => false,
                ]);
            }
        }
        foreach (self::OFFLINE as $category => $config) {
            $key = 'post-'.$category;
            $definitions->put($key, [
                'key' => $key, 'program_id' => $program->id, 'module_id' => null,
                'title' => $config['title'], 'category' => $category, 'phase' => 'post',
                'delivery' => 'offline', 'max_score' => $settings?->{$config['setting']} ?? 0,
                'published' => false,
            ]);
        }
        // Retain removed modules, including IDs nested in grouped class-test archives.
        $legacy = collect();
        foreach (['pre' => Mocks::class, 'post' => Result::class] as $phase => $model) {
            foreach ($model::where('program_id', $program->id)->get(['module_id', 'class_test_details', 'certification_test_details']) as $row) {
                $legacy->push(['phase' => $phase, 'id' => $row->module_id,
                    'category' => $row->certification_test_details !== null ? 'certification' : 'class_test']);
            }
        }
        foreach (ResultThread::where('program_id', $program->id)->get() as $thread) {
            $children = $this->decode($thread->class_test_details);
            if (isset($children[0]['module_id'])) {
                foreach ($children as $child) {
                    $legacy->push(['phase' => 'post', 'id' => $child['module_id'] ?? null, 'category' => 'class_test']);
                }
            } else {
                $legacy->push(['phase' => 'post', 'id' => $thread->module_id,
                    'category' => $thread->certification_test_details !== null ? 'certification' : 'class_test']);
            }
        }
        foreach ($legacy as $reference) {
            $id = $reference['id'];
            if (! $id || $modules->contains('id', $id)) {
                continue;
            }
            $key = $reference['phase'].'-module-'.$id;
            $definitions->put($key, ['key' => $key, 'program_id' => $program->id, 'module_id' => $id,
                'title' => 'Removed module #'.$id, 'category' => $reference['category'], 'phase' => $reference['phase'],
                'delivery' => 'online', 'max_score' => 0, 'published' => false, 'reference_only' => true]);
        }
        // New definitions can also be opened by their permanent assessment ID.
        if (Schema::hasTable('assessments')) {
            foreach (Assessment::where('program_id', $program->id)->get() as $assessment) {
                $key = $assessment->legacy_key ? substr($assessment->legacy_key, strlen($program->id.':')) : 'assessment-'.$assessment->id;
                if ($definitions->has($key)) {
                    $definitions[$key] = array_merge($definitions[$key], ['assessment_id' => $assessment->id]);
                } else {
                    $definitions->put($key, array_merge($assessment->toArray(), ['key' => $key, 'assessment_id' => $assessment->id]));
                }
            }
        }

        return $definitions;
    }

    /** Explicit, repeatable additive mapping; never writes results, scores, attempts or archives. */
    public function backfill(Program $program): int
    {
        $created = 0;
        foreach ($this->definitions($program) as $definition) {
            if (isset($definition['assessment_id']) || ! empty($definition['reference_only'])) {
                continue;
            }
            $attributes = collect($definition)->except(['key', 'assessment_id'])->all();
            $assessment = Assessment::firstOrCreate(['legacy_key' => $program->id.':'.$definition['key']], $attributes);
            $created += (int) $assessment->wasRecentlyCreated;
        }

        return $created;
    }

    public function records(Transaction $enrolment, array $definition): Collection
    {
        $records = collect();
        $moduleId = $definition['module_id'];
        if ($moduleId) {
            $model = $definition['phase'] === 'pre' ? Mocks::class : Result::class;
            foreach ($model::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->where('module_id', $moduleId)->orderBy('id')->get() as $row) {
                $records->push($this->legacyRecord($row->toArray(), ($definition['phase'] === 'pre' ? 'mocks:' : 'results:').$row->id));
            }
            if ($definition['phase'] === 'post') {
                foreach (ResultThread::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->orderBy('id')->get() as $thread) {
                    $children = $this->decode($thread->class_test_details);
                    if (isset($children[0]['module_id'])) {
                        foreach ($children as $index => $child) {
                            if ((int) ($child['module_id'] ?? 0) === (int) $moduleId) {
                                $records->push($this->legacyRecord($child, 'result_threads:'.$thread->id.':'.$index, true));
                            }
                        }
                    } elseif ((int) $thread->module_id === (int) $moduleId) {
                        $records->push($this->legacyRecord($thread->toArray(), 'result_threads:'.$thread->id, true));
                    }
                }
            }
        } elseif (isset(self::OFFLINE[$definition['category']])) {
            $field = self::OFFLINE[$definition['category']]['field'];
            $summary = (array) $enrolment->training_result;
            $hasNativeOffline = isset($definition['assessment_id']) && app(AssessmentResitService::class)->ready()
                && \App\Models\AssessmentAttempt::where('assessment_id', $definition['assessment_id'])->where('user_id', $enrolment->user_id)->exists();
            if (! $hasNativeOffline && array_key_exists($field, $summary) && $summary[$field] !== null) {
                $records->push([
                    'reference' => 'program_user:'.$enrolment->id.':'.$field,
                    'source_key' => 'offline:'.$enrolment->id.':'.$definition['category'],
                    'status' => 'Earlier score summary — assessment completion unverified',
                    'started_at' => null, 'submitted_at' => null, 'completed_on' => null,
                    'recorded_at' => null, 'score' => $summary[$field], 'answers' => [],
                    'feedback' => null, 'legacy' => true, 'history' => collect(),
                ]);
            }
            // Earlier deployments stored offline scores on certification rows. Keep those
            // available when no program summary exists, and always retain archived scores.
            $legacyField = $definition['category'] === 'role_play' ? 'role_play_score' : $field;
            $sources = array_key_exists($field, $summary) && $summary[$field] !== null
                ? [] : [Result::class];
            $sources[] = ResultThread::class;
            foreach ($sources as $source) {
                foreach ($source::where('program_id', $enrolment->program_id)->where('user_id', $enrolment->user_id)->orderBy('id')->get() as $row) {
                    if ($row->{$legacyField} === null) {
                        continue;
                    }
                    $records->push([
                        'reference' => $row->getTable().':'.$row->id.':'.$legacyField,
                        'status' => 'Earlier offline score snapshot — assessment completion unverified',
                        'started_at' => null, 'submitted_at' => null, 'completed_on' => null,
                        'recorded_at' => null, 'score' => $row->{$legacyField}, 'answers' => [],
                        'feedback' => null, 'legacy' => true, 'history' => collect(),
                    ]);
                }
            }
        }
        if (isset($definition['assessment_id']) && Schema::hasTable('assessment_attempts')) {
            foreach (Assessment::findOrFail($definition['assessment_id'])->attempts()->with('scoreChanges')->where('user_id', $enrolment->user_id)->orderBy('attempt_number')->get() as $attempt) {
                $recordedDate = $definition['delivery'] === 'offline' && ! $attempt->completed_on ? $attempt->scoreChanges->first()?->changed_at : null;
                $displayDate = $attempt->completed_on ?? $recordedDate;
                $match = $attempt->source_key ? $records->search(fn ($record) => ($record['source_key'] ?? null) === $attempt->source_key) : false;
                if ($match !== false) {
                    $records[$match] = array_merge($records[$match], [
                        'mark_reference' => 'attempt:'.$attempt->id,
                        'history' => $attempt->scoreChanges, 'feedback' => $attempt->feedback,
                        'completed_on' => $displayDate, 'completed_on_is_fallback' => $recordedDate !== null,
                        'started_at' => $attempt->started_at ?? $records[$match]['started_at'],
                        'submitted_at' => $attempt->submitted_at ?? $records[$match]['submitted_at'],
                        'deadline_at' => $attempt->deadline_at,
                        'score' => $attempt->started_at ? $attempt->score : $records[$match]['score'],
                        'attempt_number' => $attempt->attempt_number,
                        'resit_grant_id' => $attempt->resit_grant_id,
                        'is_resit' => (bool) ($attempt->resit_grant_id || ($attempt->assessment_snapshot['resit'] ?? false) || ($attempt->assessment_snapshot['self_repeat'] ?? false)),
                        'max_score' => $attempt->assessment_snapshot['max_score'] ?? $definition['max_score'],
                        'question_labels' => collect($attempt->assessment_snapshot['questions'] ?? [])->pluck('title', 'id')->all(),
                        'question_details' => array_key_exists('questions', $attempt->assessment_snapshot) ? collect($attempt->assessment_snapshot['questions'])->keyBy('id')->all() : null,
                        'legacy' => ! $attempt->started_at,
                        'status' => $attempt->started_at ? str_replace('_', ' ', $attempt->status) : ($attempt->grade_revision > 0 ? 'Scored — revision '.$attempt->grade_revision : $records[$match]['status']),
                    ]);

                    continue;
                }
                $records->push([
                    'mark_reference' => in_array($attempt->status, ['marked', 'awaiting_marking'], true) ? 'attempt:'.$attempt->id : null,
                    'reference' => 'attempt:'.$attempt->id, 'status' => str_replace('_', ' ', $attempt->status),
                    'started_at' => $attempt->started_at, 'submitted_at' => $attempt->submitted_at,
                    'completed_on' => $displayDate, 'completed_on_is_fallback' => $recordedDate !== null, 'recorded_at' => $attempt->created_at,
                    'attempt_number' => $attempt->attempt_number,
                    'resit_grant_id' => $attempt->resit_grant_id,
                    'is_resit' => (bool) ($attempt->resit_grant_id || ($attempt->assessment_snapshot['resit'] ?? false) || ($attempt->assessment_snapshot['self_repeat'] ?? false)),
                    'question_labels' => collect($attempt->assessment_snapshot['questions'] ?? [])->pluck('title', 'id')->all(),
                    'question_details' => array_key_exists('questions', $attempt->assessment_snapshot) ? collect($attempt->assessment_snapshot['questions'])->keyBy('id')->all() : null,
                    'deadline_at' => $attempt->deadline_at, 'score' => $attempt->score, 'max_score' => $attempt->assessment_snapshot['max_score'] ?? $definition['max_score'], 'feedback' => $attempt->feedback,
                    'answers' => $attempt->answers ?? [], 'legacy' => (bool) ($attempt->assessment_snapshot['legacy_baseline'] ?? false), 'history' => $attempt->scoreChanges,
                ]);
            }
        }

        return $records;
    }

    private function legacyRecord(array $row, string $reference, bool $archived = false): array
    {
        return [
            'source_key' => $this->submissionKey($reference, $row),
            'reference' => $reference, 'status' => $archived ? 'Archived submission' : 'Earlier submission',
            'started_at' => null,
            // created_at is shown as a record date, never invented as a submission/start time.
            'submitted_at' => $row['submitted_on'] ?? null, 'recorded_at' => $row['created_at'] ?? null,
            'completed_on' => null, 'score' => $row['class_test_score'] ?? $row['certification_test_score'] ?? null,
            'answers' => $this->decode($row['certification_test_details'] ?? $row['class_test_details'] ?? null),
            'feedback' => trim(strip_tags(($row['grader_comment'] ?? '')."\n".($row['facilitator_comment'] ?? ''))),
            'legacy' => true, 'history' => collect(),
        ];
    }

    public function submissionKey(string $reference, array $row): string
    {
        if (Schema::hasColumn('assessment_attempts', 'legacy_result_id') && preg_match('/^(results|mocks):(\d+)$/', $reference, $match)) {
            $linked = \App\Models\AssessmentAttempt::where('legacy_result_table', $match[1])->where('legacy_result_id', $match[2])
                ->where('user_id', $row['user_id'])->whereIn('status', ['marked', 'awaiting_marking'])->orderByDesc('attempt_number')->first();
            $answers = $this->decode($row['certification_test_details'] ?? $row['class_test_details'] ?? null);
            if ($linked && ($linked->answers ?? []) == $answers && $linked->source_key) {
                return $linked->source_key;
            }
        }
        $generation = 0;
        if (str_starts_with($reference, 'results:')) {
            $generation = ResultThread::where('result_id', $row['id'])->where('program_id', $row['program_id'])
                ->where('user_id', $row['user_id'])->where('module_id', $row['module_id'])->max('id') ?? 0;
        }

        if (str_starts_with($reference, 'result_threads:') && ! empty($row['result_id'])) {
            $generation = ResultThread::where('result_id', $row['result_id'])->where('program_id', $row['program_id'])
                ->where('user_id', $row['user_id'])->where('module_id', $row['module_id'])->where('id', '<', $row['id'])->max('id') ?? 0;
            $reference = 'results:'.$row['result_id'];
        }

        return $reference.':'.hash('sha256', (string) ($row['certification_test_details'] ?? $row['class_test_details'] ?? '').':'.$generation);
    }

    public function questionLabels(?int $moduleId): Collection
    {
        return $moduleId ? Question::where('module_id', $moduleId)->pluck('title', 'id') : collect();
    }

    private function decode($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
