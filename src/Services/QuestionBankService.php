<?php
/**
 * SPDX-FileCopyrightText: 2026 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace Plugins\EduPlugin\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Owner-only question bank operations over EduPlugin-owned tables.
 *
 * Instructor delegation and student access are intentionally not inferred
 * from Core identity fields. They require an explicit Core authorization
 * contract before this service is expanded beyond course ownership.
 */
final class QuestionBankService
{
    public function __construct(
        private readonly EduPluginDatabase $database,
        private readonly CourseService $courses,
    ) {
    }

    /**
     * @param array<int, array{text: string, is_correct?: bool}> $choices
     * @return array<string, mixed>
     */
    public function create(
        int $courseId,
        string $userBearerToken,
        string $prompt,
        int $questionTypeId,
        ?string $answerKey = null,
        ?int $unitId = null,
        ?int $knowledgeItemId = null,
        array $choices = []
    ): array {
        $course = $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);
        $prompt = $this->validatePrompt($prompt);
        $choices = $this->validateChoices($choices);

        if ($questionTypeId < 1) {
            throw new InvalidArgumentException('Invalid question type.');
        }

        $connection = $this->database->connection();
        $this->assertCourseReferences($connection, $courseId, $unitId, $knowledgeItemId);

        $questionType = $connection->table('edu_question_types')
            ->where('id', $questionTypeId)
            ->first();
        if ($questionType === null) {
            throw new InvalidArgumentException('Question type does not exist.');
        }

        return $connection->transaction(function (Connection $connection) use (
            $course,
            $courseId,
            $prompt,
            $questionTypeId,
            $answerKey,
            $unitId,
            $knowledgeItemId,
            $choices
        ): array {
            $id = $connection->table('edu_questions')->insertGetId([
                'course_id' => $courseId,
                'unit_id' => $unitId,
                'knowledge_item_id' => $knowledgeItemId,
                'question_type_id' => $questionTypeId,
                'core_creator_user_id' => (int) $course['core_owner_user_id'],
                'prompt' => $prompt,
                'answer_key' => $answerKey,
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->replaceChoices($connection, $id, $choices);

            return $this->loadQuestion($connection, $courseId, $id);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForOwnedCourse(int $courseId, string $userBearerToken): array
    {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);
        $connection = $this->database->connection();

        return $connection->table('edu_questions')
            ->where('course_id', $courseId)
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(static fn (object $question): array => (array) $question)
            ->all();
    }

    /**
     * @param array<int, array{text: string, is_correct?: bool}> $choices
     * @return array<string, mixed>
     */
    public function update(
        int $courseId,
        int $questionId,
        string $userBearerToken,
        string $prompt,
        ?string $answerKey = null,
        array $choices = []
    ): array {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);
        $prompt = $this->validatePrompt($prompt);
        $choices = $this->validateChoices($choices);

        if ($questionId < 1) {
            throw new InvalidArgumentException('Invalid question identifier.');
        }

        $connection = $this->database->connection();

        return $connection->transaction(function (Connection $connection) use (
            $courseId,
            $questionId,
            $prompt,
            $answerKey,
            $choices
        ): array {
            $question = $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->lockForUpdate()
                ->first();

            if ($question === null) {
                throw new AuthorizationException('Question not found or access denied.');
            }

            $lockedByPublishedExam = $connection->table('edu_exam_questions as eq')
                ->join('edu_exams as e', 'e.id', '=', 'eq.exam_id')
                ->where('eq.question_id', $questionId)
                ->where('e.status', 'published')
                ->exists();

            if ($lockedByPublishedExam) {
                throw new RuntimeException('Questions in published exams are immutable.');
            }

            $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->update([
                    'prompt' => $prompt,
                    'answer_key' => $answerKey,
                    'updated_at' => now(),
                ]);

            $this->replaceChoices($connection, $questionId, $choices);

            return $this->loadQuestion($connection, $courseId, $questionId);
        });
    }

    public function publish(int $courseId, int $questionId, string $userBearerToken): array
    {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);
        $connection = $this->database->connection();

        return $connection->transaction(function (Connection $connection) use ($courseId, $questionId): array {
            $question = $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->lockForUpdate()
                ->first();

            if ($question === null) {
                throw new AuthorizationException('Question not found or access denied.');
            }

            $questionType = $connection->table('edu_question_types')
                ->where('id', $question->question_type_id)
                ->first(['code']);

            if ($questionType === null) {
                throw new RuntimeException('Question type is unavailable.');
            }

            $choiceCount = $connection->table('edu_question_choices')
                ->where('question_id', $questionId)
                ->count();
            $correctCount = $connection->table('edu_question_choices')
                ->where('question_id', $questionId)
                ->where('is_correct', true)
                ->count();

            if (in_array($questionType->code, ['single_choice', 'multiple_choice', 'true_false'], true)
                && ($choiceCount < 2 || $correctCount < 1)) {
                throw new InvalidArgumentException('Choice questions require at least two choices and one correct answer.');
            }

            if ($questionType->code === 'true_false' && $choiceCount !== 2) {
                throw new InvalidArgumentException('True/false questions must contain exactly two choices.');
            }

            if (in_array($questionType->code, ['single_choice', 'true_false'], true) && $correctCount !== 1) {
                throw new InvalidArgumentException('This question type requires exactly one correct answer.');
            }

            if (in_array($questionType->code, ['short_answer', 'essay'], true) && $choiceCount > 0) {
                throw new InvalidArgumentException('Text questions cannot contain choice options.');
            }

            $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->update(['status' => 'published', 'updated_at' => now()]);

            return $this->loadQuestion($connection, $courseId, $questionId);
        });
    }

    public function delete(int $courseId, int $questionId, string $userBearerToken): void
    {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);
        $connection = $this->database->connection();

        $connection->transaction(function (Connection $connection) use ($courseId, $questionId): void {
            $question = $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->lockForUpdate()
                ->first();

            if ($question === null) {
                throw new AuthorizationException('Question not found or access denied.');
            }

            // The FK from exam-question mappings is RESTRICT: questions already
            // used in exams cannot be deleted by cascading away exam history.
            $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->delete();
        });
    }

    /**
     * @param array<int, array{text: string, is_correct?: bool}> $choices
     */
    private function replaceChoices(Connection $connection, int $questionId, array $choices): void
    {
        $connection->table('edu_question_choices')->where('question_id', $questionId)->delete();

        foreach ($choices as $index => $choice) {
            $connection->table('edu_question_choices')->insert([
                'question_id' => $questionId,
                'choice_text' => $choice['text'],
                'is_correct' => $choice['is_correct'] ?? false,
                'sort_order' => $index,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadQuestion(Connection $connection, int $courseId, int $questionId): array
    {
        $question = $connection->table('edu_questions')
            ->where('course_id', $courseId)
            ->where('id', $questionId)
            ->first();

        if ($question === null) {
            throw new RuntimeException('Question could not be reloaded.');
        }

        $result = (array) $question;
        $result['choices'] = $connection->table('edu_question_choices')
            ->where('question_id', $questionId)
            ->orderBy('sort_order')
            ->get()
            ->map(static fn (object $choice): array => (array) $choice)
            ->all();

        return $result;
    }

    private function assertCourseReferences(
        Connection $connection,
        int $courseId,
        ?int $unitId,
        ?int $knowledgeItemId
    ): void {
        if ($unitId !== null && !$connection->table('edu_units')
            ->where('id', $unitId)->where('course_id', $courseId)->exists()) {
            throw new InvalidArgumentException('Unit does not belong to the selected course.');
        }

        if ($knowledgeItemId !== null) {
            $knowledge = $connection->table('edu_knowledge_items')
                ->where('id', $knowledgeItemId)
                ->first(['id', 'unit_id']);

            if ($knowledge === null || ($unitId !== null && (int) $knowledge->unit_id !== $unitId)) {
                throw new InvalidArgumentException('Knowledge item does not belong to the selected course unit.');
            }

            $belongsToCourse = $connection->table('edu_units')
                ->where('id', $knowledge->unit_id)
                ->where('course_id', $courseId)
                ->exists();

            if (!$belongsToCourse) {
                throw new InvalidArgumentException('Knowledge item does not belong to the selected course.');
            }
        }
    }

    private function validatePrompt(string $prompt): string
    {
        $prompt = trim($prompt);
        if ($prompt === '' || mb_strlen($prompt) > 20000) {
            throw new InvalidArgumentException('Question prompt must contain 1 to 20,000 characters.');
        }

        return $prompt;
    }

    /**
     * @param array<int, array{text: string, is_correct?: bool}> $choices
     * @return array<int, array{text: string, is_correct?: bool}>
     */
    private function validateChoices(array $choices): array
    {
        if (!array_is_list($choices)) {
            throw new InvalidArgumentException('Choices must be provided as a list.');
        }

        if (count($choices) > 100) {
            throw new InvalidArgumentException('A question cannot contain more than 100 choices.');
        }

        $normalized = [];
        foreach ($choices as $choice) {
            if (!is_array($choice) || !is_string($choice['text'] ?? null)) {
                throw new InvalidArgumentException('Each choice must contain text.');
            }

            $text = trim($choice['text']);
            if ($text === '' || mb_strlen($text) > 10000) {
                throw new InvalidArgumentException('Choice text must contain 1 to 10,000 characters.');
            }

            if (isset($choice['is_correct']) && !is_bool($choice['is_correct'])) {
                throw new InvalidArgumentException('Choice correctness must be a boolean.');
            }

            $normalized[] = [
                'text' => $text,
                'is_correct' => $choice['is_correct'] ?? false,
            ];
        }

        return $normalized;
    }
}
