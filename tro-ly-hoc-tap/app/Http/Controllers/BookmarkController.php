<?php

namespace App\Http\Controllers;

use App\Models\Bookmark;
use App\Models\Message;
use Illuminate\Http\Request;

/** Sổ tay ôn tập: sinh viên lưu lại các câu trả lời AI quan trọng kèm ghi chú cá nhân. */
class BookmarkController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $courseId = $request->integer('course_id') ?: null;
        $search = trim((string) $request->query('q', ''));

        $bookmarks = $user->bookmarks()
            ->with(['message.parent:id,content', 'message.conversation.course:id,code,name', 'message.sources'])
            ->when($courseId, fn ($q) => $q->whereHas('message.conversation', fn ($c) => $c->where('course_id', $courseId)))
            ->when($search !== '', fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('note', 'like', "%{$search}%")
                    ->orWhereHas('message', fn ($m) => $m->where('content', 'like', "%{$search}%"));
            }))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('bookmarks.index', [
            'bookmarks' => $bookmarks,
            'courses' => $user->visibleCourses(),
            'courseId' => $courseId,
            'search' => $search,
        ]);
    }

    public function store(Request $request, Message $message)
    {
        abort_unless($message->conversation->user_id === $request->user()->id && $message->role === 'assistant', 403);
        $data = $request->validate(['note' => 'nullable|string|max:1000']);

        $existing = Bookmark::where('user_id', $request->user()->id)->where('message_id', $message->id)->first();
        if ($existing) {
            if (array_key_exists('note', $data)) {
                $existing->update(['note' => $data['note']]);

                return response()->json(['bookmarked' => true, 'bookmark_id' => $existing->id, 'message' => 'Đã cập nhật ghi chú.']);
            }
            $existing->delete();

            return response()->json(['bookmarked' => false, 'message' => 'Đã bỏ khỏi sổ tay.']);
        }

        $bookmark = Bookmark::create([
            'user_id' => $request->user()->id,
            'message_id' => $message->id,
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['bookmarked' => true, 'bookmark_id' => $bookmark->id, 'message' => 'Đã lưu vào sổ tay ôn tập.']);
    }

    public function update(Request $request, Bookmark $bookmark)
    {
        abort_unless($bookmark->user_id === $request->user()->id, 403);
        $bookmark->update($request->validate(['note' => 'nullable|string|max:1000']));

        return back()->with('status', 'Đã lưu ghi chú.');
    }

    public function destroy(Request $request, Bookmark $bookmark)
    {
        abort_unless($bookmark->user_id === $request->user()->id, 403);
        $bookmark->delete();

        return back()->with('status', 'Đã xóa khỏi sổ tay.');
    }
}
