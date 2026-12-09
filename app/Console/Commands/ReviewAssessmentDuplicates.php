<?php

namespace App\Console\Commands;

use App\Services\Assessments\AssessmentDuplicateReview;
use Illuminate\Console\Command;

class ReviewAssessmentDuplicates extends Command
{
    protected $signature = 'assessments:review-duplicates
        {--program= : Limit to one program ID}
        {--table= : Limit to program_user, results, or mocks}
        {--limit=100 : Maximum groups to report, between 1 and 1000}
        {--json : Print review evidence as JSON}';

    protected $description = 'Read-only duplicate comparison with record IDs, score evidence and proposed review steps';

    public function handle(AssessmentDuplicateReview $review): int
    {
        $program = $this->option('program');
        $table = $this->option('table');
        $limit = $this->option('limit');
        if (($program !== null && (! ctype_digit((string) $program) || (int) $program < 1 || (string) (int) $program !== (string) $program))
            || ($table !== null && ! in_array($table, ['program_user', 'results', 'mocks'], true))
            || ! ctype_digit((string) $limit) || (int) $limit < 1 || (int) $limit > 1000) {
            $this->error('Use a positive program ID, a supported table, and a limit between 1 and 1000.');

            return self::INVALID;
        }
        $report = $review->run($program === null ? null : (int) $program, $table, (int) $limit);
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('Read-only duplicate review: '.$report['status']);
            $this->table(['Table', 'Program', 'Participant ID', 'Module', 'Row IDs', 'Comparison'], collect($report['groups'])->map(fn ($group) => [
                $group['table'], $group['scope']['program_id'], $group['scope']['user_id'], $group['scope']['module_id'] ?? '—',
                implode(', ', $group['row_ids']), $group['classification'],
            ])->all());
            $this->line($report['review_policy']);
            if ($report['truncated']) {
                $this->warn('Report truncated. Filter by program/table or increase --limit to review the remaining groups.');
            }
            foreach ($report['missing_legacy_tables'] as $name) {
                $this->warn('Missing legacy table: '.$name);
            }
        }

        return $report['status'] === 'clear' ? self::SUCCESS : self::FAILURE;
    }
}
