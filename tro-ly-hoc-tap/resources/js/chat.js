// Giao diện chat: gửi câu hỏi, đọc luồng SSE, hiển thị Markdown và trích dẫn bấm được.
import { marked } from 'marked';
import DOMPurify from 'dompurify';

const cfg = window.CHAT;
const box = document.getElementById('messages');
const form = document.getElementById('ask-form');
const input = document.getElementById('question');
const sendBtn = document.getElementById('send-btn');
const stopBtn = document.getElementById('stop-btn');
const sourceBody = document.getElementById('source-body');
let controller = null;

// Markdown -> HTML an toàn, đổi [n] thành nút xem nguồn
function render(el, text, sources) {
    let html = DOMPurify.sanitize(marked.parse(text || ''));
    const ranks = new Set((sources || []).map((s) => String(s.rank)));
    html = html.replace(/\[(\d+)\]/g, (m, n) =>
        ranks.has(n) ? `<button type="button" class="cite" data-rank="${n}">[${n}]</button>` : m);
    el.innerHTML = html;
}

function sourceList(sources) {
    if (!sources || !sources.length) return '';
    const items = sources.map((s) =>
        `<button type="button" class="cite-chip" data-rank="${s.rank}">[${s.rank}] ${escapeHtml(s.file || '')}${s.page ? `, tr. ${s.page}` : ''}</button>`).join('');
    return `<div class="mt-2 flex flex-wrap gap-1 text-xs">${items}</div>`;
}

function feedbackBar(id, rating) {
    return `<div class="mt-1 flex gap-2 text-xs text-gray-500" data-feedback="${id}">
        <button type="button" data-rate="1" class="${rating == 1 ? 'text-green-600 font-semibold' : ''}">Hữu ích</button>
        <button type="button" data-rate="-1" class="${rating == -1 ? 'text-red-600 font-semibold' : ''}">Không hữu ích</button>
    </div>`;
}

function escapeHtml(s) {
    return s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function decorate(wrapper, sources, messageId, rating) {
    wrapper.dataset.sources = JSON.stringify(sources || []);
    wrapper.querySelector('.extras')?.remove();
    const extras = document.createElement('div');
    extras.className = 'extras';
    extras.innerHTML = sourceList(sources) + (messageId ? feedbackBar(messageId, rating) : '');
    wrapper.appendChild(extras);
}

// Hiển thị các tin nhắn có sẵn khi tải trang
document.querySelectorAll('.assistant-msg').forEach((w) => {
    const sources = JSON.parse(w.dataset.sources || '[]');
    const md = w.querySelector('.md');
    render(md, md.dataset.raw, sources);
    decorate(w, sources, w.dataset.messageId, w.dataset.rating);
});
if (box) box.scrollTop = box.scrollHeight;

// Bấm trích dẫn -> tải đoạn nguồn
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.cite, .cite-chip');
    if (btn) {
        const wrapper = btn.closest('.assistant-msg');
        const src = JSON.parse(wrapper.dataset.sources || '[]').find((s) => String(s.rank) === btn.dataset.rank);
        if (!src) return;
        sourceBody.innerHTML = 'Đang tải...';
        const res = await fetch(`${cfg.chunkUrl}/${src.chunk_id}`, { headers: { Accept: 'application/json' } });
        if (!res.ok) { sourceBody.textContent = 'Không tải được đoạn nguồn.'; return; }
        const c = await res.json();
        sourceBody.innerHTML = `<div class="font-medium text-gray-800">[${src.rank}] ${escapeHtml(c.file)}</div>
            <div class="text-xs text-gray-500 mb-2">${c.page ? 'Trang ' + c.page : ''}${c.section ? ' · ' + escapeHtml(c.section) : ''}</div>
            <div class="whitespace-pre-wrap text-gray-700 max-h-[70vh] overflow-y-auto">${escapeHtml(c.content)}</div>`;
        return;
    }
    const rate = e.target.closest('[data-rate]');
    if (rate) {
        const bar = rate.closest('[data-feedback]');
        await fetch(`${cfg.feedbackUrl}/${bar.dataset.feedback}/feedback`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' },
            body: JSON.stringify({ rating: Number(rate.dataset.rate) }),
        });
        bar.querySelectorAll('[data-rate]').forEach((b) => (b.className = ''));
        rate.className = rate.dataset.rate === '1' ? 'text-green-600 font-semibold' : 'text-red-600 font-semibold';
    }
});

function addUserBubble(text) {
    document.getElementById('empty-hint')?.remove();
    const d = document.createElement('div');
    d.className = 'flex justify-end gap-3';
    d.innerHTML = `<div class="max-w-[80%] whitespace-pre-wrap rounded-2xl rounded-tr-sm bg-brand-600 px-4 py-2.5 text-white">${escapeHtml(text)}</div>
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-100 text-sm font-semibold text-brand-700">${escapeHtml(cfg.initial || '')}</span>`;
    box.appendChild(d);
}

function addAssistantBubble() {
    const row = document.createElement('div');
    row.className = 'flex gap-3';
    row.innerHTML = cfg.botAvatar;
    const w = document.createElement('div');
    w.className = 'assistant-msg min-w-0 max-w-[90%]';
    w.innerHTML = `<div class="md prose prose-sm max-w-none rounded-2xl rounded-tl-sm bg-slate-50 px-4 py-3 ring-1 ring-gray-100">
        <span class="inline-flex items-center gap-2 text-gray-400"><span class="typing"><i></i><i></i><i></i></span>Đang tìm trong tài liệu...</span></div>`;
    row.appendChild(w);
    box.appendChild(row);
    return w;
}

// Gợi ý câu hỏi ở hội thoại trống
document.querySelectorAll('[data-suggest]').forEach((b) => b.addEventListener('click', () => {
    input.value = b.dataset.suggest;
    input.focus();
}));

function setBusy(busy) {
    sendBtn.classList.toggle('hidden', busy);
    stopBtn.classList.toggle('hidden', !busy);
    input.disabled = busy;
}

async function ask(question) {
    addUserBubble(question);
    const wrapper = addAssistantBubble();
    const md = wrapper.querySelector('.md');
    box.scrollTop = box.scrollHeight;
    setBusy(true);
    controller = new AbortController();

    let text = '';
    let sources = [];
    try {
        const res = await fetch(form.dataset.url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, Accept: 'text/event-stream' },
            body: JSON.stringify({ content: question }),
            signal: controller.signal,
        });
        if (!res.ok) {
            const body = await res.json().catch(() => ({}));
            throw new Error(body.message || (res.status === 422 ? 'Câu hỏi không hợp lệ.' : `Lỗi máy chủ (${res.status}).`));
        }

        const reader = res.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        let event = 'message';
        for (;;) {
            const { value, done } = await reader.read();
            if (done) break;
            buffer += decoder.decode(value, { stream: true });
            let idx;
            while ((idx = buffer.indexOf('\n')) >= 0) {
                const line = buffer.slice(0, idx).replace(/\r$/, '');
                buffer = buffer.slice(idx + 1);
                if (line.startsWith('event:')) event = line.slice(6).trim();
                else if (line.startsWith('data:')) {
                    const data = JSON.parse(line.slice(5));
                    if (event === 'token') { text += data.text; render(md, text, sources); }
                    else if (event === 'sources') { sources = data; render(md, text, sources); }
                    else if (event === 'error') { md.innerHTML = `<span class="text-red-600">${escapeHtml(data.message)}</span>`; }
                    else if (event === 'done') { decorate(wrapper, sources, data.message_id, null); }
                    box.scrollTop = box.scrollHeight;
                }
            }
        }
    } catch (err) {
        if (err.name !== 'AbortError') md.innerHTML = `<span class="text-red-600">${escapeHtml(err.message)}</span>`;
    } finally {
        setBusy(false);
        input.focus();
    }
}

if (form) {
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const q = input.value.trim();
        if (!q || input.disabled) return;
        input.value = '';
        ask(q);
    });
    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); }
    });
    stopBtn.addEventListener('click', () => controller?.abort());
}
