<?php

namespace App\Http\Controllers;

use App\Models\Chunk;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Feedback;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Setting;
use App\Services\AiServiceClient;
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
            $conversation->load('messages.sources.chunk.document', 'messages.feedback', 'course');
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

    /**
     * Gửi câu hỏi: lưu tin nhắn, gọi AI Service và chuyển tiếp luồng SSE tới trình duyệt.
     * Khi luồng kết thúc thì lưu câu trả lời và các nguồn trích dẫn.
     */
    public function send(Request $request, Conversation $conversation, AiServiceClient $ai)
    {
        abort_unless($conversation->user_id === $request->user()->id, 403);
        $data = $request->validate(['content' => 'required|string|max:2000']);

        // Giới hạn số câu hỏi mỗi ngày để kiểm soát chi phí LLM (UC02 luồng 2a, NFR09)
        $dailyLimit = (int) Setting::get('rag.daily_limit');
        if ($dailyLimit > 0) {
            $asked = Message::where('role', 'user')->where('created_at', '>=', today())
                ->whereHas('conversation', fn ($q) => $q->where('user_id', $request->user()->id))->count();
            if ($asked >= $dailyLimit) {
                return response()->json(['message' => "Bạn đã hỏi đủ {$dailyLimit} câu trong hôm nay. Vui lòng quay lại vào ngày mai."], 429);
            }
        }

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
            while (ob_get_level() > 0) {
                ob_end_flush();
            }
            $send = function (string $event, array $data) {
                echo "event: {$event}\ndata: ".json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
                flush();
            };

            $answer = '';
            $sources = [];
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
            foreach ($sources as $s) {
                if (Chunk::whereKey($s['chunk_id'])->exists()) {
                    MessageSource::create(['message_id' => $message->id, 'chunk_id' => $s['chunk_id'], 'rank' => $s['rank'], 'score' => $s['score'] ?? 0]);
                }
            }
            $send('done', ['message_id' => $message->id, 'answered' => $message->answered]);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function feedback(Request $request, Message $message)
    {
        abort_unless($message->conversation->user_id === $request->user()->id && $message->role === 'assistant', 403);
        $data = $request->validate(['rating' => 'required|in:1,-1', 'comment' => 'nullable|string|max:1000']);

        Feedback::updateOrCreate(['message_id' => $message->id], $data + ['user_id' => $request->user()->id]);

        return response()->json(['ok' => true]);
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
