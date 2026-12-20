<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Plugins\EduPlugin\Services\EduPluginDatabase;

return new class extends Migration
{
    private function connectionName(): string
    {
        $name = config('eduplugin.database.connection');
        $default = config('database.default');

        if (!is_string($name) || $name === '' || !is_string($default) || $name === $default) {
            throw new RuntimeException('EduPlugin migration requires a dedicated non-default database.');
        }

        // This validates that the named target is not the Core database.
        app(EduPluginDatabase::class)->connection();

        return $name;
    }

    public function up(): void
    {
        $connectionName = $this->connectionName();
        $schema = Schema::connection($connectionName);

        $schema->create('edu_courses', function (Blueprint $table): void {
            $table->id();
            $table->string('core_domain_id', 191)->nullable()->index();
            $table->unsignedBigInteger('core_owner_user_id')->nullable()->index();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->timestamps();
        });

        $schema->create('edu_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('edu_courses')->cascadeOnDelete();
            $table->string('title', 255);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['course_id', 'sort_order']);
        });

        $schema->create('edu_knowledge_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('edu_units')->cascadeOnDelete();
            $table->string('title', 255);
            $table->text('content')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['unit_id', 'sort_order']);
        });

        $schema->create('edu_question_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('label', 128);
            $table->boolean('supports_auto_grading')->default(false);
            $table->timestamps();
        });

        DB::connection($connectionName)->table('edu_question_types')->insert([
            ['code' => 'single_choice', 'label' => 'Single choice', 'supports_auto_grading' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'multiple_choice', 'label' => 'Multiple choice', 'supports_auto_grading' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'true_false', 'label' => 'True or false', 'supports_auto_grading' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'short_answer', 'label' => 'Short answer', 'supports_auto_grading' => false, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'essay', 'label' => 'Essay', 'supports_auto_grading' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $schema->create('edu_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('edu_courses')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('edu_units')->nullOnDelete();
            $table->foreignId('knowledge_item_id')->nullable()->constrained('edu_knowledge_items')->nullOnDelete();
            $table->foreignId('question_type_id')->constrained('edu_question_types')->restrictOnDelete();
            $table->unsignedBigInteger('core_creator_user_id')->index();
            $table->text('prompt');
            $table->longText('answer_key')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->timestamps();
            $table->index(['course_id', 'status']);
        });

        $schema->create('edu_question_choices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained('edu_questions')->cascadeOnDelete();
            $table->text('choice_text');
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $schema->create('edu_exams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('edu_courses')->cascadeOnDelete();
            $table->string('title', 255);
            $table->text('instructions')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status', 24)->default('draft')->index();
            $table->timestamps();
        });

        $schema->create('edu_exam_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('edu_exams')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('edu_questions')->restrictOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->decimal('points', 9, 2)->default(1);
            $table->timestamps();
            $table->unique(['exam_id', 'question_id']);
        });

        $schema->create('edu_exam_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained('edu_exams')->cascadeOnDelete();
            // Opaque Core identity reference: intentionally no Core FK or join.
            $table->unsignedBigInteger('core_user_id')->index();
            $table->string('status', 24)->default('in_progress')->index();
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->unsignedBigInteger('core_grader_user_id')->nullable()->index();
            $table->decimal('score', 10, 2)->nullable();
            $table->text('grader_comments')->nullable();
            $table->timestamps();
            $table->index(['exam_id', 'core_user_id', 'status']);
        });

        $schema->create('edu_exam_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attempt_id')->constrained('edu_exam_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('edu_questions')->restrictOnDelete();
            $table->longText('answer_payload')->nullable();
            $table->decimal('points_awarded', 9, 2)->nullable();
            $table->text('grader_feedback')->nullable();
            $table->timestamps();
            $table->unique(['attempt_id', 'question_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException(
            'EduPlugin schema rollback is disabled to prevent accidental education-data loss. Use a reviewed backup/restore procedure.'
        );
    }
};
