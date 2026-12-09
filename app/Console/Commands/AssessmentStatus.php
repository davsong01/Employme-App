<?php

namespace App\Console\Commands;

use App\Services\Assessments\AssessmentOperationalStatus;
use Illuminate\Console\Command;

class AssessmentStatus extends Command
{
    protected $signature = 'assessments:status {--json : Print operational status as JSON}';

    protected $description = 'Read-only checks for deadline processing, notification backlogs and email configuration';

    public function handle(AssessmentOperationalStatus $status): int
    {
        $report = $status->run();
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('Assessment operations: '.$report['status']);
            foreach ($report['issues'] as $issue) {
                $this->warn($issue);
            }
            $this->line('Inspect scheduled commands: php artisan schedule:list');
            foreach ($report['limits'] as $limit) {
                $this->line($limit);
            }
        }

        return $report['status'] === 'healthy' ? self::SUCCESS : self::FAILURE;
    }
}
