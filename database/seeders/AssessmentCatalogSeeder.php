<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Services\Assessments\LegacyAssessmentCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class AssessmentCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('assessments') || ! Schema::hasColumn('assessments', 'legacy_key')) {
            throw new RuntimeException('Run the assessment migrations before seeding the assessment catalog.');
        }

        $created = 0;
        $programs = 0;
        $catalog = app(LegacyAssessmentCatalog::class);

        Program::query()->whereHas('scoresettings')->chunkById(50, function ($batch) use ($catalog, &$created, &$programs): void {
            foreach ($batch as $program) {
                $created += $catalog->backfill($program);
                $programs++;
            }
        });

        $this->command?->info("Assessment catalog seeded for {$programs} programs; {$created} definitions created.");
        $this->command?->info('Legacy results, attempts and scores were not modified.');
    }
}
