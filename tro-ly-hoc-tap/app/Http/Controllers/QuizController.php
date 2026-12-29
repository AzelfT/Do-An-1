<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\DailyUsage;
use App\Models\Document;
use App\Models\QuizAttempt;
use App\Models\Setting;
use App\Services\AiServiceClient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** Trắc nghiệm ôn tập AI: sinh câu hỏi bám sát tài liệu, làm bài trực tiếp, chấm điểm và xuất đề. */
class QuizController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $courses = $user->visibleCourses();
        // Chưa chọn môn thì lấy môn đầu tiên đã có tài liệu, vì môn trống không ra đề được
        $selectedCourseId = $request->integer('course_id')
            ?: ($courses->loadCount(['documents as ready_docs_count' => fn ($q) => $q->where('status', 'ready')->where('is_active', true)])
                ->sortByDesc(fn ($c) => $c->ready_docs_count > 0)->first()?->id);
        $selectedCourse = $selectedCourseId ? $courses->firstWhere('id', $selectedCourseId) : null;

        $documents = $selectedCourse
            ? $selectedCourse->documents()->where('status', 'ready')->where('is_active', true)->orderBy('original_name')->get()
            : collect();

        $showingAll = ! $user->isStudent() && $request->boolean('all');
        $attempts = $showingAll
            ? QuizAttempt::with(['course:id,code,name', 'user:id,name,student_code', 'document:id,original_name'])
                ->whereIn('course_id', $courses->modelKeys())
                ->whereHas('user', fn ($q) => $q->where('role', 'student'))
                ->latest()->paginate(15)->withQueryString()
            : $user->quizAttempts()
                ->with(['course:id,code,name', 'document:id,original_name'])
                ->latest()->paginate(12)->withQueryString();

        return view('quizzes.index', [
            'courses' => $courses,
            'selectedCourse' => $selectedCourse,
            'documents' => $documents,
            'attempts' => $attempts,
            'showingAll' => $showingAll,
        ]);
    }

    public function generate(Request $request, AiServiceClient $ai)
    {
        $data = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'document_id' => 'nullable|exists:documents,id',
            'num_questions' => 'required|integer|between:3,15',
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
            'topic' => 'nullable|string|max:200',
        ]);

        $user = $request->user();
        $course = Course::findOrFail($data['course_id']);
        abort_unless($user->canAccessCourse($course), 403);

        $doc = null;
        if (! empty($data['document_id'])) {
            $doc = Document::where('course_id', $course->id)
                ->where('status', 'ready')->where('is_active', true)
                ->findOrFail($data['document_id']);
        }

        $dailyLimit = (int) Setting::get('rag.daily_limit');
        if (! DailyUsage::tryConsume($user, $dailyLimit)) {
            return back()->withErrors(['quiz' => "Bạn đã hết {$dailyLimit} lượt dùng AI trong hôm nay."]);
        }

        try {
            $questions = $ai->quiz(
                courseId: $course->id,
                courseName: $course->name,
                numQuestions: (int) $data['num_questions'],
                difficulty: $data['difficulty'],
                documentIds: $doc ? [$doc->id] : null,
                topic: trim((string) ($data['topic'] ?? '')),
            );
        } catch (Throwable $e) {
            DailyUsage::refund($user);
            report($e);

            return back()->withErrors(['quiz' => 'Chưa tạo được bộ câu hỏi: '.AiServiceClient::reason($e)]);
        }

        if (empty($questions)) {
            DailyUsage::refund($user);

            return back()->withErrors(['quiz' => 'Môn học chưa có đủ nội dung tài liệu để sinh câu hỏi trắc nghiệm.']);
        }

        $title = ! empty($data['topic'])
            ? 'Chủ đề: '.Str::limit(trim($data['topic']), 80)
            : ($doc ? 'Ôn tập: '.Str::limit($doc->original_name, 80) : "Ôn tập tổng hợp {$course->code}");

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'document_id' => $doc?->id,
            'title' => $title,
            'difficulty' => $data['difficulty'],
            'total_questions' => count($questions),
            'questions_json' => $questions,
        ]);

        return redirect()->route('quizzes.show', $attempt)->with('status', 'Đã tạo bộ câu hỏi trắc nghiệm từ tài liệu môn học.');
    }

    /** Làm lại đúng bộ câu hỏi cũ: tạo lượt làm mới, không tốn lượt AI, điểm lần trước vẫn giữ. */
    public function retake(Request $request, QuizAttempt $quiz)
    {
        abort_unless($quiz->user_id === $request->user()->id && $request->user()->canAccessCourse($quiz->course), 403);
        if (! $quiz->isCompleted()) {
            return redirect()->route('quizzes.show', $quiz);
        }
        $again = $quiz->replicate(['score', 'answers_json', 'completed_at']);
        $again->save();

        return redirect()->route('quizzes.show', $again);
    }

    public function show(Request $request, QuizAttempt $quiz)
    {
        $user = $request->user();
        abort_unless($quiz->user_id === $user->id || $user->teaches($quiz->course), 403);
        $quiz->load(['course', 'document', 'user:id,name,student_code']);

        return view('quizzes.show', ['quiz' => $quiz]);
    }

    public function submit(Request $request, QuizAttempt $quiz)
    {
        abort_unless($quiz->user_id === $request->user()->id, 403);
        if ($quiz->isCompleted()) {
            return redirect()->route('quizzes.show', $quiz);
        }

        abort_unless($request->user()->canAccessCourse($quiz->course), 403, 'Bạn không còn trong lớp này nên không nộp bài được.');

        $questions = $quiz->questions_json ?? [];
        $submitted = $request->validate([
            'answers' => 'nullable|array',
            'answers.*' => 'nullable|integer|between:0,3',
        ])['answers'] ?? [];
        $answers = [];
        $score = 0;

        foreach ($questions as $i => $q) {
            $chosen = isset($submitted[$i]) ? (int) $submitted[$i] : null;
            $answers[$i] = $chosen;
            if ($chosen !== null && $chosen === (int) ($q['correct_index'] ?? -1)) {
                $score++;
            }
        }

        $quiz->update([
            'answers_json' => $answers,
            'score' => $score,
            'completed_at' => now(),
        ]);

        return redirect()->route('quizzes.show', $quiz)->with('status', "Bạn đạt {$score}/{$quiz->total_questions} câu đúng!");
    }

    /** Xuất đề trắc nghiệm ra file Markdown (kèm đáp án khi đã nộp bài hoặc là giảng viên/admin). */
    public function export(Request $request, QuizAttempt $quiz)
    {
        $user = $request->user();
        abort_unless($quiz->user_id === $user->id || $user->teaches($quiz->course), 403);
        $withKey = $user->teaches($quiz->course) || $quiz->isCompleted();
        $letters = ['A', 'B', 'C', 'D'];

        $lines = [
            "# {$quiz->title}",
            '',
            "- **Môn học:** {$quiz->course->code} – {$quiz->course->name}",
            '- **Số câu:** '.$quiz->total_questions,
            '- **Độ khó:** '.(['easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó'][$quiz->difficulty] ?? $quiz->difficulty),
            '',
            '---',
            '',
        ];
        foreach ($quiz->questions_json ?? [] as $i => $q) {
            $lines[] = '**Câu '.($i + 1).':** '.$q['question'];
            foreach ($q['options'] ?? [] as $idx => $opt) {
                $lines[] = '- '.$letters[$idx].'. '.$opt;
            }
            if ($withKey) {
                $ans = $letters[(int) ($q['correct_index'] ?? 0)] ?? 'A';
                $lines[] = '';
                $lines[] = "> **Đáp án đúng:** {$ans}".(! empty($q['explanation']) ? ' — '.$q['explanation'] : '');
                if (! empty($q['source_file'])) {
                    $lines[] = '> *Nguồn:* '.$q['source_file'].(! empty($q['source_page']) ? ', tr. '.$q['source_page'] : '');
                }
            }
            $lines[] = '';
        }

        $filename = Str::slug($quiz->course->code.'-trac-nghiem-'.$quiz->id, '-').'.md';

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function destroy(Request $request, QuizAttempt $quiz)
    {
        // Bài làm là của sinh viên: giảng viên chỉ xem, không xóa hộ
        abort_unless($quiz->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $quiz->delete();

        return redirect()->route('quizzes.index')->with('status', 'Đã xóa bộ câu hỏi trắc nghiệm.');
    }
}
