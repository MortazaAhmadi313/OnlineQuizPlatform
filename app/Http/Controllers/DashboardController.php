<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Category;
use App\Models\Quiz;
use App\Models\Attempt;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return match ($user->role) {
            'admin' => $this->adminDashboard(),
            'teacher' => $this->teacherDashboard($user),
            'student' => $this->studentDashboard($user),
            default => response()->json([
                'message' => 'Unauthorized role.',
            ], 403),
        };
    }

    private function adminDashboard()
    {
        $recentAttempts = Attempt::with([
            'user:id,name',
            'quiz:id,title',
        ])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn($attempt) => [
                'id' => $attempt->id,
                'student' => $attempt->user?->name,
                'quiz' => $attempt->quiz?->title,
                'score' => $attempt->score,
                'status' => $attempt->status,
                'completed_at' => $attempt->completed_at,
            ]);

        return response()->json([
            'role' => 'admin',

            'stats' => [
                'total_users' => User::count(),
                'total_students' => User::where('role', 'student')->count(),
                'total_teachers' => User::where('role', 'teacher')->count(),
                'total_quizzes' => Quiz::count(),
                'published_quizzes' => Quiz::where('status', 'published')->count(),
                'total_categories' => Category::count(),
                'total_attempts' => Attempt::count(),
            ],

            'recent_activity' => $recentAttempts,

            'charts' => [
                'user_distribution' => $this->userDistribution(),
                'activity_trend' => $this->activityTrend(),
                'quiz_performance' => $this->quizPerformance(),
            ],
        ]);
    }

    private function teacherDashboard(User $user)
    {
        $quizIds = Quiz::where('created_by', $user->id)
            ->select('id');

        $recentAttempts = Attempt::with([
            'user:id,name',
            'quiz:id,title',
        ])
            ->whereHas('quiz', function ($query) use ($user) {
                $query->where('created_by', $user->id);
            })
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn($attempt) => [
                'id' => $attempt->id,
                'student' => $attempt->user?->name,
                'quiz' => $attempt->quiz?->title,
                'score' => $attempt->score,
                'status' => $attempt->status,
                'completed_at' => $attempt->completed_at,
            ]);

        return response()->json([
            'role' => 'teacher',

            'stats' => [
                'total_quizzes' => Quiz::where('created_by', $user->id)->count(),

                'published_quizzes' => Quiz::where('created_by', $user->id)
                    ->where('status', 'published')
                    ->count(),

                'total_attempts' => Attempt::whereIn('quiz_id', $quizIds)->count(),

                'total_students' => Attempt::whereIn('quiz_id', $quizIds)
                    ->distinct('user_id')
                    ->count('user_id'),
            ],

            'recent_activity' => $recentAttempts,

            'charts' => [
                'quiz_performance' => $this->quizPerformance($user->id),
                'student_performance' => $this->studentPerformance($user->id),
            ],
        ]);
    }

    private function studentDashboard(User $user)
    {
        $recentAttempts = Attempt::with([
            'quiz.questions',
            'answers',
        ])
            ->where('user_id', $user->id)
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($attempt) {
                $essayQuestions = $attempt->quiz?->questions
                    ->where('type', 'essay') ?? collect();

                $finalScoreReady = $attempt->status !== 'in_progress'
                    && $essayQuestions->every(function ($question) use ($attempt) {
                        return $attempt->answers->contains(function ($answer) use ($question) {
                            return $answer->question_id === $question->id
                                && $answer->awarded_points !== null;
                        });
                    });

                return [
                    'id' => $attempt->id,
                    'quiz' => $attempt->quiz?->title,
                    'score' => $finalScoreReady ? $attempt->score : null,
                    'final_score_ready' => $finalScoreReady,
                    'status' => $attempt->status,
                    'started_at' => $attempt->started_at,
                    'completed_at' => $attempt->completed_at,
                ];
            });

        $completedAttempts = Attempt::with([
            'quiz.questions',
            'answers',
        ])
            ->where('user_id', $user->id)
            ->whereIn('status', ['completed', 'expired'])
            ->get();

        $bestScore = $completedAttempts
            ->filter(function ($attempt) {
                $essayQuestions = $attempt->quiz?->questions
                    ->where('type', 'essay') ?? collect();

                return $essayQuestions->every(function ($question) use ($attempt) {
                    return $attempt->answers->contains(function ($answer) use ($question) {
                        return $answer->question_id === $question->id
                            && $answer->awarded_points !== null;
                    });
                });
            })
            ->map(function ($attempt) {
                $totalPoints = $attempt->quiz?->questions->sum('points') ?? 0;

                return $totalPoints > 0
                    ? ((float) $attempt->score / $totalPoints) * 100
                    : 0;
            })
            ->max() ?? 0;

        $bestScore = number_format((float) $bestScore, 2, '.', '');

        $scoreTrend = $completedAttempts
            ->filter(function ($attempt) {
                $essayQuestions = $attempt->quiz?->questions
                    ->where('type', 'essay') ?? collect();

                return $essayQuestions->every(function ($question) use ($attempt) {
                    return $attempt->answers->contains(function ($answer) use ($question) {
                        return $answer->question_id === $question->id
                            && $answer->awarded_points !== null;
                    });
                });
            })
            ->sortBy('completed_at')
            ->take(-10)
            ->values()
            ->map(function ($attempt) {
                $totalPoints = $attempt->quiz?->questions->sum('points') ?? 0;

                return [
                    'quiz' => $attempt->quiz?->title,
                    'score' => $totalPoints > 0
                        ? round(((float) $attempt->score / $totalPoints) * 100, 2)
                        : null,
                    'completed_at' => $attempt->completed_at,
                ];
            });

        return response()->json([
            'role' => 'student',

            'stats' => [
                'available_quizzes' => Quiz::where('status', 'published')->count(),
                'total_attempts' => Attempt::where('user_id', $user->id)->count(),
                'completed_attempts' => Attempt::where('user_id', $user->id)
                    ->whereIn('status', ['completed', 'expired'])
                    ->count(),
                'in_progress_attempts' => Attempt::where('user_id', $user->id)
                    ->where('status', 'in_progress')
                    ->count(),
                'best_score' => $bestScore,
            ],

            'recent_activity' => $recentAttempts,

            'charts' => [
                'score_trend' => $scoreTrend,
            ],
        ]);
    }

    private function userDistribution()
    {
        return [
            [
                'role' => 'Students',
                'value' => User::where('role', 'student')->count(),
            ],
            [
                'role' => 'Teachers',
                'value' => User::where('role', 'teacher')->count(),
            ],
            [
                'role' => 'Admins',
                'value' => User::where('role', 'admin')->count(),
            ],
        ];
    }

    private function activityTrend()
    {
        $startDate = now()->startOfMonth()->subMonths(5);
        $endDate = now()->endOfMonth();

        $quizActivity = Quiz::selectRaw(
            "DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as total"
        )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('month')
            ->pluck('total', 'month');

        $attemptActivity = Attempt::selectRaw(
            "DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as total"
        )
            ->whereBetween('created_at', [$startDate, $endDate])
            ->groupBy('month')
            ->pluck('total', 'month');

        $result = [];

        for ($i = 0; $i < 6; $i++) {
            $date = $startDate->copy()->addMonths($i);
            $month = $date->format('Y-m');

            $result[] = [
                'month' => $date->format('M'),
                'quizzes' => (int) ($quizActivity[$month] ?? 0),
                'attempts' => (int) ($attemptActivity[$month] ?? 0),
            ];
        }

        return $result;
    }

    private function quizPerformance(?int $teacherId = null)
    {
        $query = Attempt::query()
            ->join('quizzes', 'attempts.quiz_id', '=', 'quizzes.id')
            ->joinSub(
                DB::table('questions')
                    ->select('quiz_id')
                    ->selectRaw('SUM(points) as total_points')
                    ->groupBy('quiz_id'),
                'question_totals',
                fn($join) => $join->on(
                    'question_totals.quiz_id',
                    '=',
                    'quizzes.id'
                )
            )
            ->whereIn('attempts.status', ['completed', 'expired'])
            ->where('question_totals.total_points', '>', 0);

        if ($teacherId !== null) {
            $query->where('quizzes.created_by', $teacherId);
        }

        return $query
            ->selectRaw('
            quizzes.id,
            quizzes.title as quiz,
            ROUND(
                AVG((attempts.score / question_totals.total_points) * 100),
                2
            ) as average_score,
            COUNT(attempts.id) as total_attempts
        ')
            ->groupBy('quizzes.id', 'quizzes.title')
            ->orderByDesc('average_score')
            ->limit(8)
            ->get();
    }

    private function studentPerformance(int $teacherId)
    {
        return Attempt::query()
            ->join('quizzes', 'attempts.quiz_id', '=', 'quizzes.id')
            ->join('users', 'attempts.user_id', '=', 'users.id')
            ->joinSub(
                DB::table('questions')
                    ->select('quiz_id')
                    ->selectRaw('SUM(points) as total_points')
                    ->groupBy('quiz_id'),
                'question_totals',
                fn($join) => $join->on(
                    'question_totals.quiz_id',
                    '=',
                    'quizzes.id'
                )
            )
            ->where('quizzes.created_by', $teacherId)
            ->whereIn('attempts.status', ['completed', 'expired'])
            ->where('question_totals.total_points', '>', 0)
            ->selectRaw('
            users.id,
            users.name as student,
            ROUND(
                AVG((attempts.score / question_totals.total_points) * 100),
                2
            ) as average_score,
            COUNT(attempts.id) as total_attempts
        ')
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('average_score')
            ->limit(8)
            ->get();
    }
}
