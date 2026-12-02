<?php

namespace Database\Seeders;

use App\Models\Answer;
use App\Models\Attempt;
use App\Models\Category;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DashboardDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $teachers = User::where('role', 'teacher')
                ->orderBy('id')
                ->get();

            $students = User::where('role', 'student')
                ->orderBy('id')
                ->get();

            $categories = Category::orderBy('id')->get();

            if ($teachers->isEmpty()) {
                throw new RuntimeException(
                    'No teachers found. Please create at least one teacher first.'
                );
            }

            if ($students->isEmpty()) {
                throw new RuntimeException(
                    'No students found. Please create at least one student first.'
                );
            }

            if ($categories->isEmpty()) {
                throw new RuntimeException(
                    'No categories found. Please create categories first.'
                );
            }

            $quizTitles = [
                'Web Development Fundamentals',
                'Python Programming Basics',
                'Database Management',
                'Computer Networks',
                'JavaScript Essentials',
                'Computer Science Fundamentals',
            ];

            $questionsData = [
                [
                    'question' => 'Which language is used to structure web pages?',
                    'options' => ['HTML', 'Python', 'PHP', 'SQL'],
                    'correct' => 0,
                ],
                [
                    'question' => 'Which language is commonly used for backend development?',
                    'options' => ['CSS', 'Python', 'HTML', 'XML'],
                    'correct' => 1,
                ],
                [
                    'question' => 'What does SQL stand for?',
                    'options' => [
                        'Structured Query Language',
                        'Simple Question Language',
                        'System Query Logic',
                        'Standard Quick Language',
                    ],
                    'correct' => 0,
                ],
                [
                    'question' => 'Which protocol is used to transfer web pages?',
                    'options' => ['FTP', 'SMTP', 'HTTP', 'SSH'],
                    'correct' => 2,
                ],
                [
                    'question' => 'Which data structure follows FIFO?',
                    'options' => ['Stack', 'Queue', 'Tree', 'Graph'],
                    'correct' => 1,
                ],
            ];

            foreach ($quizTitles as $quizIndex => $title) {
                $teacher = $teachers[$quizIndex % $teachers->count()];
                $category = $categories[$quizIndex % $categories->count()];

                $createdAt = now()
                    ->subDays(45 - ($quizIndex * 5))
                    ->setTime(8, 0, 0);

                $quiz = Quiz::firstOrCreate(
                    [
                        'title' => '[Dashboard Demo] ' . $title,
                        'created_by' => $teacher->id,
                    ],
                    [
                        'category_id' => $category->id,
                        'description' => 'Demo quiz created for dashboard testing.',
                        'duration' => 20,
                        'status' => 'published',
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ]
                );

                $quizQuestions = [];

                foreach ($questionsData as $questionIndex => $data) {
                    $question = Question::firstOrCreate(
                        [
                            'quiz_id' => $quiz->id,
                            'question_text' => $data['question'],
                        ],
                        [
                            'type' => 'multiple_choice',
                            'points' => 20,
                            'difficulty' => ['easy', 'medium', 'hard', 'medium', 'easy'][$questionIndex],
                        ]
                    );

                    $options = [];

                    foreach ($data['options'] as $optionIndex => $optionText) {
                        $options[] = Option::firstOrCreate(
                            [
                                'question_id' => $question->id,
                                'option_text' => $optionText,
                            ],
                            [
                                'is_correct' => $optionIndex === $data['correct'],
                            ]
                        );
                    }

                    $quizQuestions[] = [
                        'question' => $question,
                        'options' => $options,
                        'correct' => $data['correct'],
                    ];
                }

                // Create attempts for existing students.
                $attemptDays = [2, 7, 12];

                foreach ($students as $studentIndex => $student) {
                    foreach ($attemptDays as $round => $daysAfterCreation) {
                        $startedAt = $quiz->created_at
                            ->copy()
                            ->addDays($daysAfterCreation)
                            ->setTime(9 + $round, 0, 0);

                        $correctCount = (
                            $studentIndex + $quizIndex + $round
                        ) % 5 + 1;

                        $completedAt = $startedAt->copy()->addMinutes(20);

                        $attempt = Attempt::firstOrCreate(
                            [
                                'user_id' => $student->id,
                                'quiz_id' => $quiz->id,
                                'started_at' => $startedAt,
                            ],
                            [
                                'score' => $correctCount * 20,
                                'status' => 'completed',
                                'completed_at' => $completedAt,
                                'created_at' => $startedAt,
                                'updated_at' => $completedAt,
                            ]
                        );

                        foreach ($quizQuestions as $questionIndex => $item) {
                            $isCorrect = $questionIndex < $correctCount;

                            $selectedOption = $isCorrect
                                ? $item['options'][$item['correct']]
                                : $item['options'][($item['correct'] + 1) % 4];

                            Answer::firstOrCreate(
                                [
                                    'attempt_id' => $attempt->id,
                                    'question_id' => $item['question']->id,
                                ],
                                [
                                    'option_id' => $selectedOption->id,
                                    'answer_text' => null,
                                    'awarded_points' => $isCorrect ? 20 : 0,
                                    'created_at' => $completedAt,
                                    'updated_at' => $completedAt,
                                ]
                            );
                        }
                    }
                }
            }
        });

        $this->command->info(
            'Dashboard demo data created successfully without duplicating existing records.'
        );
    }
}