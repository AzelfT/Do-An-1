<?php

namespace App\Http\Controllers;

use App\Models\Chunk;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\DailyUsage;
use App\Models\Feedback;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Setting;
use App\Models\User;
use App\Services\AiServiceClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class ChatController extends Controller
{
    /** Màn hình chat: danh sách môn, hội thoại (có tìm kiếm) và tin nhắn của hội thoại đang mở. */
    public function index(Request $request, ?Conversation $conversation = null)
    {
        $user = $request->user();
        if ($conversation) {
            abort_unless($conversation->user_id === $user->id, 403);
            $conversation->load('messages.sources', 'messages.feedback', 'messages.bookmarks', 'course');
        }

        // Tránh N+1: đếm sẵn tài liệu sẵn sàng & đang hiển thị cho từng môn
        $courses = $user->isAdmin()
            ? Course::withCount(['documents as ready_docs_count' => fn ($q) => $q->where('status', 'ready')->where('is_active', true)])
                ->orderBy('code')->get()
            : $user->courses()
                ->withCount(['documents as ready_docs_count' => fn ($q) => $q->where('status', 'ready')->where('is_active', true)])
                ->orderBy('code')->get();

        $search = trim((string) $request->query('q', ''));
        $conversations = $user->conversations()
            ->with('course')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->latest('updated_at')
            ->get();

        $bookmarkedIds = $conversation
            ? $user->bookmarks()->whereIn('message_id', $conversation->messages->pluck('id'))->pluck('message_id')->all()
            : [];

        return view('chat.index', [
            'courses' => $courses,
            'conversations' => $conversations,
            'current' => $conversation,
            'search' => $search,
            'bookmarkedIds' => $bookmarkedIds,
            'canAsk' => ! $conversation || $user->canAccessCourse($conversation->course),
            'hasDocuments' => ! $conversation || self::hasDocuments($conversation->course),
            'remainingToday' => DailyUsage::remaining($user),
            'dailyLimit' => (int) Setting::get('rag.daily_limit'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['course_id' => 'required|exists:courses,id']);
        $course = Course::findOrFail($data['course_id']);
        abort_unless($request->user()->canAccessCourse($course), 403);

        // Hội thoại đã mở mà chưa hỏi gì thì dùng lại, để lịch sử không đầy các mục trống
        $conversation = $request->user()->conversations()->where('course_id', $course->id)->doesntHave('messages')->latest('id')->first()
            ?? $request->user()->conversations()->create(['course_id' => $course->id, 'title' => 'Hội thoại mới']);

        return redirect()->route('chat.show', $conversation);
    }

    public function rename(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);
        $conversation->update($request->validate(['title' => 'required|string|min:1|max:255']));

        return back();
    }

    public function destroy(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);
        $conversation->delete();

        return redirect()->route('chat.index');
    }

    /** Xuất toàn bộ hội thoại ra file Markdown để sinh viên lưu trữ / ôn thi. */
    public function export(Request $request, Conversation $conversation)
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);
        $conversation->load('course', 'messages.sources');

        $lines = [
            "# {$conversation->title}",
            '',
            "- **Môn học:** {$conversation->course->code} – {$conversation->course->name}",
            '- **Ngày xuất:** '.now()->format('d/m/Y H:i'),
            '',
            '---',
            '',
        ];
        foreach ($conversation->messages as $m) {
            if ($m->role === 'user') {
                $lines[] = '### Sinh viên';
                $lines[] = $m->content;
            } else {
                $lines[] = '### Trợ lý học tập ảo';
                $lines[] = $m->content;
                $quoted = $m->sources->filter(fn ($s) => $s->quote || $s->file_name);
                if ($quoted->isNotEmpty()) {
                    $lines[] = '';
                    $lines[] = '**Nguồn tham khảo:**';
                    foreach ($quoted as $s) {
                        $loc = trim(($s->file_name ?: 'Tài liệu').($s->page ? ", tr. {$s->page}" : '').($s->section ? " · {$s->section}" : ''));
                        $lines[] = "- [{$s->rank}] {$loc}".($s->quote ? ": “{$s->quote}”" : '');
                    }
                }
            }
            $lines[] = '';
            $lines[] = '---';
            $lines[] = '';
        }

        $filename = Str::slug($conversation->course->code.'-'.$conversation->title, '-').'.md';

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** Giới hạn số lượt hỏi mỗi ngày để kiểm soát chi phí LLM (UC02 luồng 2a, NFR09). */
    private function dailyLimitError(int $limit): JsonResponse
    {
        return response()->json(['message' => "Bạn đã hỏi đủ {$limit} câu trong hôm nay. Vui lòng quay lại vào ngày mai."], 429);
    }

    /** Có tài liệu dùng được chưa; tài liệu đang xử lý lại vẫn dùng được các đoạn cũ. */
    private static function hasDocuments(Course $course): bool
    {
        return $course->documents()->where('is_active', true)
            ->where(fn ($q) => $q->where('status', 'ready')->orWhere('num_chunks', '>', 0))->exists();
    }

    /** Rời lớp thì vẫn xem lại hội thoại cũ nhưng không dùng tài liệu của lớp để hỏi tiếp. */
    private function notInCourse(Course $course): JsonResponse
    {
        return response()->json(['message' => "Bạn không còn trong lớp {$course->code} nên không hỏi tiếp được."], 403);
    }

    /**
     * Gửi câu hỏi: giữ lượt nguyên tử, gọi AI Service và chuyển tiếp luồng SSE tới trình duyệt.
     * Nếu AI lỗi hoặc không trả kết quả thì hoàn lại lượt hỏi ngay lập tức.
     */
    public function send(Request $request, Conversation $conversation, AiServiceClient $ai)
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);
        $data = $request->validate([
            'content' => 'required|string|max:2000',
            'retry' => 'nullable|boolean',
        ]);

        $user = $request->user();
        if (! $user->canAccessCourse($conversation->course)) {
            return $this->notInCourse($conversation->course);
        }
        if (! self::hasDocuments($conversation->course)) {
            return response()->json(['message' => "Lớp {$conversation->course->code} chưa có tài liệu nào nên trợ lý chưa trả lời được. Bạn không bị trừ lượt hỏi."], 422);
        }
        $dailyLimit = (int) Setting::get('rag.daily_limit');
        if (! DailyUsage::tryConsume($user, $dailyLimit)) {
            return $this->dailyLimitError($dailyLimit);
        }

        $limit = (int) Setting::get('rag.history_messages');
        $history = $conversation->messages()->latest('id')->take($limit)->get()->reverse()
            ->map(fn (Message $m) => ['role' => $m->role, 'content' => $m->content])->values()->all();

        $userMessage = null;
        if (! empty($data['retry'])) {
            $lastUser = $conversation->messages()->where('role', 'user')->latest('id')->first();
            if ($lastUser && trim($lastUser->content) === trim($data['content'])) {
                $userMessage = $lastUser;
                // Xóa câu trả lời lỗi cũ nếu ngay trước đó chưa có, hoặc giữ lịch sử không chứa câu đang hỏi lại
                $history = $conversation->messages()->where('id', '<', $lastUser->id)->latest('id')->take($limit)->get()->reverse()
                    ->map(fn (Message $m) => ['role' => $m->role, 'content' => $m->content])->values()->all();
            }
        }
        if (! $userMessage) {
            $userMessage = $conversation->messages()->create(['role' => 'user', 'content' => $data['content']]);
        }

        if ($conversation->title === 'Hội thoại mới') {
            $conversation->update(['title' => Str::limit($data['content'], 60)]);
        } else {
            $conversation->touch();
        }

        $payload = [
            'course_id' => $conversation->course_id,
            'course_name' => $conversation->course->name,
            'question' => $data['content'],
            'history' => $history,
        ] + Setting::ragOptions();

        return response()->stream(function () use ($ai, $payload, $conversation, $user, $userMessage) {
            if (function_exists('set_time_limit')) { // hosting miễn phí có thể tắt hàm này
                @set_time_limit(300);
            }
            $send = function (string $event, array $data) {
                echo "event: {$event}\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            };

            $answer = '';
            $sources = [];
            $quotes = [];
            $done = [];
            $failed = false;
            $aborted = false;
            try {
                $body = $ai->chatStream($payload);
                $buffer = '';
                $event = 'message';
                while (! $body->eof()) {
                    if (connection_aborted()) {
                        $aborted = true;
                        break;
                    }
                    $buffer .= $body->read(1024);
                    while (($pos = strpos($buffer, "\n")) !== false) {
                        $line = rtrim(substr($buffer, 0, $pos), "\r");
                        $buffer = substr($buffer, $pos + 1);
                        if (str_starts_with($line, 'event:')) {
                            $event = trim(substr($line, 6));
                        } elseif (str_starts_with($line, 'data:')) {
                            $json = json_decode(trim(substr($line, 5)), true) ?? [];
                            match ($event) {
                                'token' => $answer .= $json['text'] ?? '',
                                'sources' => $sources = $json,
                                'quotes' => $quotes = $json,
                                'done' => $done = $json,
                                'error' => $failed = true,
                                default => null,
                            };
                            if ($event !== 'done') {
                                $send($event, $json);
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                report($e);
                DailyUsage::refund($user);
                $send('error', ['message' => 'Không kết nối được AI Service. Đã hoàn lại lượt hỏi, bạn vui lòng thử lại sau.']);

                return;
            }

            if ($aborted && $answer === '') {
                DailyUsage::refund($user);

                return;
            }
            if ($failed || $answer === '') {
                DailyUsage::refund($user); // AI lỗi -> không trừ lượt của sinh viên

                return;
            }

            $message = $conversation->messages()->create([
                'parent_id' => $userMessage->id,
                'role' => 'assistant',
                'content' => $answer,
                'rewritten_query' => $done['rewritten_query'] ?? null,
                'answered' => $done['answered'] ?? true,
                'latency_ms' => $done['latency_ms'] ?? null,
                'tokens_used' => $done['tokens_used'] ?? null,
            ]);
            // Lưu bản chụp tên file, trang và trích đoạn: nguồn vẫn xem được khi tài liệu bị xử lý lại hoặc xóa
            $quoteByRank = array_column($quotes, 'quote', 'rank');
            $existing = Chunk::whereKey(array_column($sources, 'chunk_id'))->pluck('id')->all();
            foreach ($sources as $s) {
                MessageSource::create([
                    'message_id' => $message->id,
                    'chunk_id' => in_array($s['chunk_id'], $existing) ? $s['chunk_id'] : null,
                    'rank' => $s['rank'],
                    'score' => $s['score'] ?? 0,
                    'file_name' => $s['file'] ?? null,
                    'page' => $s['page'] ?? null,
                    'section' => $s['section'] ?? null,
                    'quote' => $quoteByRank[$s['rank']] ?? null,
                ]);
            }
            $send('done', [
                'message_id' => $message->id,
                'answered' => $message->answered,
                'title' => $conversation->title,
                'remaining' => DailyUsage::remaining($user),
            ]);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function feedback(Request $request, Message $message)
    {
        abort_unless($message->conversation->user_id === $request->user()->id && $message->role === 'assistant', 403);
        $data = $request->validate([
            'rating' => 'required|integer|between:1,5',
            'comment' => 'nullable|string|max:1000',
        ], ['rating.between' => 'Đánh giá phải từ 1 đến 5 sao.']);

        Feedback::updateOrCreate(['message_id' => $message->id], $data + ['user_id' => $request->user()->id]);

        return response()->json(['ok' => true]);
    }

    /** Câu hỏi ôn tập sinh từ các đoạn đã dùng cho câu trả lời (FR13); chỉ trừ lượt khi tạo thành công. */
    public function suggestions(Request $request, Message $message, AiServiceClient $ai)
    {
        abort_unless($message->conversation->user_id === $request->user()->id && $message->role === 'assistant', 403);
        if (! $request->user()->canAccessCourse($message->conversation->course)) {
            return $this->notInCourse($message->conversation->course);
        }
        // Bỏ các đoạn thuộc tài liệu giảng viên đã ẩn
        $visible = Chunk::whereKey($message->sources->pluck('chunk_id')->filter())
            ->whereHas('document', fn ($q) => $q->where('is_active', true))->pluck('id');
        $sources = $message->sources->whereIn('chunk_id', $visible);
        $chunkIds = ($sources->whereNotNull('quote')->isEmpty() ? $sources : $sources->whereNotNull('quote'))->pluck('chunk_id');
        if (! $message->answered || $chunkIds->isEmpty()) {
            return response()->json(['message' => 'Câu trả lời này không có đoạn tài liệu để tạo câu hỏi ôn tập.'], 422);
        }

        $user = $request->user();
        $dailyLimit = (int) Setting::get('rag.daily_limit');
        if (! DailyUsage::tryConsume($user, $dailyLimit)) {
            return $this->dailyLimitError($dailyLimit);
        }

        try {
            $questions = $ai->suggest($message->conversation->course->name, (string) $message->rewritten_query, $chunkIds->take(5)->values()->all());
        } catch (Throwable $e) {
            DailyUsage::refund($user);
            report($e);

            return response()->json(['message' => 'Chưa tạo được câu hỏi ôn tập, đã hoàn lại lượt hỏi. Bạn thử lại sau.'], 502);
        }

        return response()->json(['questions' => $questions, 'remaining' => DailyUsage::remaining($user)]);
    }

    /** Nội dung đoạn nguồn khi bấm vào trích dẫn [n]. */
    public function chunk(Request $request, Chunk $chunk)
    {
        $course = Course::findOrFail($chunk->course_id);
        abort_unless($request->user()->canAccessCourse($course), 403);
        // Tài liệu đang ẩn: sinh viên chỉ còn thấy phần trích đã lưu cùng câu trả lời
        abort_unless($chunk->document->is_active || $request->user()->teaches($course), 404);

        return response()->json([
            'file' => $chunk->document->original_name,
            'page' => $chunk->page,
            'section' => $chunk->section,
            'content' => $chunk->content,
        ]);
    }
}
