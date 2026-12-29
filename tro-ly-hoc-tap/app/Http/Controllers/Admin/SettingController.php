<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AiServiceClient;
use Illuminate\Http\Request;
use Throwable;

class SettingController extends Controller
{
    public function edit(AiServiceClient $ai)
    {
        try {
            $health = $ai->health();
        } catch (Throwable) {
            $health = null;
        }

        return view('admin.settings', [
            'values' => collect(Setting::DEFAULTS)->map(fn ($v, $k) => Setting::get($k)),
            'health' => $health,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'rag_top_k' => 'required|integer|min:1|max:50',
            'rag_top_n' => 'required|integer|min:1|max:10',
            'rag_history_messages' => 'required|integer|min:0|max:20',
            'rag_temperature' => 'required|numeric|min:0|max:1',
            'rag_system_prompt' => 'nullable|string|max:4000',
            'rag_daily_limit' => 'required|integer|min:0|max:1000',
        ]);
        foreach ($data as $field => $value) {
            Setting::updateOrCreate(['key' => str_replace('rag_', 'rag.', $field)], ['value' => (string) ($value ?? '')]);
        }

        return back()->with('status', 'Đã lưu cấu hình.');
    }
}
