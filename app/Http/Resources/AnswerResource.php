<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AnswerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();

        $attempt = $this->attempt;
        $question = $this->question;

        $isStaff = $user && in_array(
            $user->role,
            ['admin', 'teacher'],
            true
        );

        $isOwner = $user
            && $attempt
            && $attempt->user_id === $user->id;

        $isFinalized = $attempt
            && $attempt->status !== 'in_progress';

        $canViewResults = $isStaff || ($isOwner && $isFinalized);

        $correctOption = $question?->options
            ?->firstWhere('is_correct', true);

        return [
            'id' => $this->id,

            'attempt_id' => $this->attempt_id,

            'question_id' => $this->question_id,

            'quiz_id' => $question?->quiz_id,

            'question_type' => $question?->type,

            'question_text' => $question?->question_text,

            'max_points' => $question?->points,

            'quiz_title' => $question?->quiz?->title,

            'student_name' => $attempt?->user?->name,

            'attempt_status' => $attempt?->status,

            'option_id' => $this->option_id,

            'answer_text' => $this->answer_text,

            'awarded_points' => $canViewResults
                ? $this->awarded_points
                : null,

            'correct_option_id' => $canViewResults
                ? $correctOption?->id
                : null,
        ];
    }
}