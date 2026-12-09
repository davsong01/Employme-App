<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class AssessmentDatabaseTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        Schema::create('programs', function (Blueprint $t) {
            $t->id();
            $t->string('p_name');
            $t->boolean('hasmock')->default(true);
            $t->boolean('hasresult')->default(true);
            $t->boolean('program_lock')->default(false);
            $t->softDeletes();
        });
        Schema::create('modules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('program_id');
            $t->string('title');
            $t->integer('type');
            $t->boolean('computation_status')->default(true);
        });
        Schema::create('score_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('program_id');
            $t->integer('passmark')->default(75);
            foreach (['certification', 'class_test', 'email', 'role_play', 'crm_test'] as $field) {
                $t->integer($field)->default(0);
            }
        });
        Schema::create('questions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('module_id');
            $t->string('title');
        });
        Schema::create('program_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('program_id');
            $t->unsignedBigInteger('user_id');
            $t->json('training_result')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('facilitator_trainings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('program_id');
            $t->json('training_permissions')->nullable();
        });
        foreach (['results', 'mocks', 'result_threads'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->unsignedBigInteger('program_id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('module_id');
                $t->text('class_test_details')->nullable();
                $t->text('certification_test_details')->nullable();
                $t->integer('class_test_score')->nullable();
                $t->integer('certification_test_score')->nullable();
                $t->unsignedBigInteger('result_id')->nullable();
                $t->integer('email_test_score')->nullable();
                $t->integer('role_play_score')->nullable();
                $t->integer('crm_test_score')->nullable();
                $t->dateTime('submitted_on')->nullable();
                if ($table !== 'mocks') {
                    $t->integer('redo_test')->default(0);
                    $t->text('grader_comment')->nullable();
                    $t->text('facilitator_comment')->nullable();
                }
                $t->string('grader')->nullable();
                $t->string('marked_by')->nullable();
                $t->timestamps();
            });
        }
        (require database_path('migrations/2026_12_04_000001_create_assessment_records.php'))->up();
        (require database_path('migrations/2026_12_04_000002_add_legacy_key_to_assessments.php'))->up();
        DB::table('programs')->insert(['id' => 12, 'p_name' => 'Program']);
        DB::table('modules')->insert([
            ['id' => 6, 'program_id' => 12, 'title' => 'Class module', 'type' => 0],
            ['id' => 7, 'program_id' => 12, 'title' => 'Certification module', 'type' => 1],
        ]);
        DB::table('score_settings')->insert(['program_id' => 12, 'email' => 15, 'role_play' => 25, 'certification' => 30]);
        DB::table('program_user')->insert(['program_id' => 12, 'user_id' => 34, 'training_result' => json_encode(['email_test_score' => 0, 'roleplay_test_score' => 22])]);
        DB::table('users')->insert(['id' => 34, 'name' => 'Participant']);
    }
}
