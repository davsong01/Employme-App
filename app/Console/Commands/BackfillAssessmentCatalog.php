<?php

namespace App\Console\Commands;

use App\Models\Program;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class BackfillAssessmentCatalog extends Command
{
    protected $signature = 'assessments:backfill-catalog {program : Program ID} {--apply : Create missing assessment definitions; default is preview only}';

    protected $description = 'Preview or add assessment definitions for one program without modifying legacy results';

    public function handle(LegacyAssessmentCatalog $catalog): int
    {
        $program = Program::find($this->argument('program'));
        if (! $program) {
            $this->error('Program not found.');

            return self::FAILURE;
        }
        if (! Schema::hasTable('assessments') || ! Schema::hasColumn('assessments', 'legacy_key')) {
            $this->error('Apply the assessment migrations before mapping the catalog.');

            return self::FAILURE;
        }
        $definitions = $catalog->definitions($program);
        $this->table(['Key', 'Assessment', 'Phase', 'Delivery', 'Mapping'], $definitions->map(fn ($item) => [
            $item['key'], $item['title'], $item['phase'], $item['delivery'],
            isset($item['assessment_id']) ? 'Already mapped' : (! empty($item['reference_only']) ? 'Legacy reference only' : 'Missing'),
        ])->values()->all());
        if (! $this->option('apply')) {
            $this->info('Preview only. No data was changed. Use --apply to create missing definitions.');

            return self::SUCCESS;
        }
        $count = $catalog->backfill($program);
        $this->info("Created {$count} definitions. Existing results, archives and scores were not modified.");

        return self::SUCCESS;
    }
}
