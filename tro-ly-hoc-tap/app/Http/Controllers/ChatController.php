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
    /** Màn hình chat: danh sách môn, hội thoại và tin nhắn của hội thoại đang mở. */
    public function index(Request $request, ?Conversation $conversation = null)
    {
        $user = $request->user();
        if ($conversation) {
            abort_unless($conversation->user_id === $user->id, 403);
            $conversation->load('messages.sources', 'messages.feedback', 'course');
        }

        return view('chat.index', [
            'courses' => $user->visibleCourses(),
            'conversations' => $user->conversations()->with('course')->latest('updated_at')->get(),
            'current' => $conversation,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['course_id' => 'required|exists:courses,id']);
        $course = Course::findOrFail($data['course_id']);
        abort_unless($request->user()->canAccessCourse($course), 403);

        $conversation = $request->user()->conversations()->create([
            'course_id' => $course->id,
            'title' => 'Hội thoại mới',
        ]);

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

    /** Giới hạn số lượt hỏi mỗi ngày để kiểm soát chi phí LLM (UC02 luồng 2a, NFR09). Trả về lỗi 429 khi đã hết lượt. */
    private function overDailyLimit(User $user): ?JsonResponse
    {
        $limit = (int) Setting::get('rag.daily_limit');

        return $limit > 0 && DailyUsage::today($user) >= $limit
            ? response()->json(['message' => "Bạn đã hỏi đủ {$limit} câu trong hôm nay. Vui lòng quay lại vào ngày mai."], 429)
            : null;
    }

    /**
     * Gửi câu hỏi: lưu tin nhắn, gọi AI Service và chuyển tiếp luồng SSE tới trình duyệt.
     * Khi luồng kết thúc thì lưu câu trả lời và các nguồn trích dẫn.
     */
    public function send(Request $request, Conversation $conversation, AiServiceClient $ai)
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);
        $data = $request->validate(['content' => 'required|string|max:2000']);

        if ($error = $this->overDailyLimit($request->user())) {
            return $error;
        }
        DailyUsage::record($request->user());

        $limit = (int) Setting::get('rag.history_messages');
        $history = $conversation->messages()->latest('id')->take($limit)->get()->reverse()
            ->map(fn (Message $m) => ['role' => $m->role, 'content' => $m->content])->values()->all();

        $conversation->messages()->create(['role' => 'user', 'content' => $data['content']]);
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

        return response()->stream(function () use ($ai, $payload, $conversation) {
            @set_time_limit(300);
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
            try {
                $body = $ai->chatStream($payload);
                $buffer = '';
                $event = 'message';
                while (! $body->eof()) {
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
                $send('error', ['message' => 'Không kết nối được AI Service. Kiểm tra uvicorn đang chạy ở cổng 8001.']);

                return;
            }
            if ($failed || $answer === '') {
                return; // AI Service đã gửi sự kiện error, không lưu câu trả lời rỗng
            }

            $message = $conversation->messages()->create([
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
            $send('done', ['message_id' => $message->id, 'answered' => $message->answered, 'title' => $conversation->title]);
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

    /** Câu hỏi ôn tập sinh từ các đoạn đã dùng cho câu trả lời (FR13); mỗi lần bấm tính một lượt hỏi. */
    public function suggestions(Request $request, Message $message, AiServiceClient $ai)
    {
        abort_unless($message->conversation->user_id === $request->user()->id && $message->role === 'assistant', 403);
        $sources = $message->sources->whereNotNull('chunk_id');
        $chunkIds = ($sources->whereNotNull('quote')->isEmpty() ? $sources : $sources->whereNotNull('quote'))->pluck('chunk_id');
        if (! $message->answered || $chunkIds->isEmpty()) {
            return response()->json(['message' => 'Câu trả lời này không có đoạn tài liệu để tạo câu hỏi ôn tập.'], 422);
        }
        if ($error = $this->overDailyLimit($request->user())) {
            return $error;
        }
        DailyUsage::record($request->user());

        try {
            $questions = $ai->suggest($message->conversation->course->name, (string) $message->rewritten_query, $chunkIds->take(5)->values()->all());
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Chưa tạo được câu hỏi ôn tập, bạn thử lại sau.'], 502);
        }

        return response()->json(['questions' => $questions]);
    }

    /** Nội dung đoạn nguồn khi bấm vào trích dẫn [n]. */
    public function chunk(Request $request, Chunk $chunk)
    {
        $course = Course::findOrFail($chunk->course_id);
        abort_unless($request->user()->canAccessCourse($course), 403);

        return response()->json([
            'file' => $chunk->document->original_name,
            'page' => $chunk->page,
            'section' => $chunk->section,
            'content' => $chunk->content,
        ]);
    }
}
