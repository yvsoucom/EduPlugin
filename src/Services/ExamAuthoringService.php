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
 * Owner-only exam authoring. Student attempt/submission and instructor grading
 * remain unavailable until Core exposes the required course-role contract.
 */
final class ExamAuthoringService
{
    public function __construct(
        private readonly EduPluginDatabase $database,
        private readonly CourseService $courses,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function create(
        int $courseId,
        string $userBearerToken,
        string $title,
        ?string $instructions = null,
        ?int $durationSeconds = null
    ): array {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);

        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 255) {
            throw new InvalidArgumentException('Exam title must contain 1 to 255 characters.');
        }

        if ($instructions !== null && mb_strlen($instructions) > 20000) {
            throw new InvalidArgumentException('Exam instructions are too long.');
        }

        if ($durationSeconds !== null && ($durationSeconds < 60 || $durationSeconds > 86400)) {
            throw new InvalidArgumentException('Exam duration must be between 60 and 86,400 seconds.');
        }

        $connection = $this->database->connection();
        $id = $connection->table('edu_exams')->insertGetId([
            'course_id' => $courseId,
            'title' => $title,
            'instructions' => $instructions,
            'duration_seconds' => $durationSeconds,
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->loadExam($connection, $courseId, $id);
    }

    public function attachPublishedQuestion(
        int $courseId,
        int $examId,
        int $questionId,
        string $userBearerToken,
        float $points = 1.0
    ): array {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);

        if ($examId < 1 || $questionId < 1 || !is_finite($points) || $points < 0.01 || $points > 1000000) {
            throw new InvalidArgumentException('Invalid exam, question, or points value.');
        }

        $connection = $this->database->connection();

        return $connection->transaction(function (Connection $connection) use (
            $courseId,
            $examId,
            $questionId,
            $points
        ): array {
            $exam = $connection->table('edu_exams')
                ->where('id', $examId)
                ->where('course_id', $courseId)
                ->lockForUpdate()
                ->first();

            if ($exam === null) {
                throw new AuthorizationException('Exam not found or access denied.');
            }

            if ($exam->status !== 'draft') {
                throw new RuntimeException('Published exams cannot be modified.');
            }

            $question = $connection->table('edu_questions')
                ->where('id', $questionId)
                ->where('course_id', $courseId)
                ->where('status', 'published')
                ->first(['id']);

            if ($question === null) {
                throw new InvalidArgumentException('Question must be published and belong to the same course.');
            }

            $existing = $connection->table('edu_exam_questions')
                ->where('exam_id', $examId)
                ->where('question_id', $questionId)
                ->exists();

            if ($existing) {
                throw new InvalidArgumentException('Question is already attached to this exam.');
            }

            $connection->table('edu_exam_questions')->insert([
                'exam_id' => $examId,
                'question_id' => $questionId,
                'sort_order' => (int) $connection->table('edu_exam_questions')
                    ->where('exam_id', $examId)->count(),
                'points' => number_format($points, 2, '.', ''),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $this->loadExam($connection, $courseId, $examId);
        });
    }

    /**
     * Publish only after at least one published question is attached.
     *
     * @return array<string, mixed>
     */
    public function publish(int $courseId, int $examId, string $userBearerToken): array
    {
        $this->courses->findOwnedByCurrentUser($courseId, $userBearerToken);
        $connection = $this->database->connection();

        return $connection->transaction(function (Connection $connection) use ($courseId, $examId): array {
            $exam = $connection->table('edu_exams')
                ->where('id', $examId)
                ->where('course_id', $courseId)
                ->lockForUpdate()
                ->first();

            if ($exam === null) {
                throw new AuthorizationException('Exam not found or access denied.');
            }

            if ($exam->status !== 'draft') {
                throw new RuntimeException('Only draft exams can be published.');
            }

            $questionCount = $connection->table('edu_exam_questions as eq')
                ->join('edu_questions as q', 'q.id', '=', 'eq.question_id')
                ->where('eq.exam_id', $examId)
                ->where('q.course_id', $courseId)
                ->where('q.status', 'published')
                ->count();

            if ($questionCount < 1) {
                throw new InvalidArgumentException('An exam needs at least one published question.');
            }

            $connection->table('edu_exams')
                ->where('id', $examId)
                ->where('course_id', $courseId)
                ->update(['status' => 'published', 'updated_at' => now()]);

            return $this->loadExam($connection, $courseId, $examId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function loadExam(Connection $connection, int $courseId, int $examId): array
    {
        $exam = $connection->table('edu_exams')
            ->where('id', $examId)
            ->where('course_id', $courseId)
            ->first();

        if ($exam === null) {
            throw new RuntimeException('Exam could not be reloaded.');
        }

        $result = (array) $exam;
        $result['questions'] = $connection->table('edu_exam_questions as eq')
            ->join('edu_questions as q', 'q.id', '=', 'eq.question_id')
            ->where('eq.exam_id', $examId)
            ->orderBy('eq.sort_order')
            ->get([
                'eq.question_id',
                'eq.sort_order',
                'eq.points',
                'q.prompt',
                'q.question_type_id',
            ])
            ->map(static fn (object $question): array => (array) $question)
            ->all();

        return $result;
    }
}
