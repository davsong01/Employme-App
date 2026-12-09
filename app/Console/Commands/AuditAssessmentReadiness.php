<?php

namespace App\Console\Commands;

use App\Services\Assessments\AssessmentReadinessAudit;
use Illuminate\Console\Command;

class AuditAssessmentReadiness extends Command
{
    protected $signature = 'assessments:audit {--json : Print aggregate findings as JSON}';

    protected $description = 'Read-only assessment migration and legacy-data readiness checks';

    public function handle(AssessmentReadinessAudit $audit): int
    {
        $report = $audit->run();
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('Read-only assessment audit: '.$report['status']);
            foreach ($report['required_reviews'] as $finding) {
                $this->warn($finding);
            }
            if (array_sum($report['duplicate_groups']) > 0) {
                $this->line('Compare duplicate groups without changing data: php artisan assessments:review-duplicates --json');
            }
            if (! $report['required_reviews']) {
                $this->info('No blocking findings in the checks performed.');
            }
        }

        return $report['status'] === 'ready' ? self::SUCCESS : self::FAILURE;
    }
}
