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

// Markdown -> HTML an toàn, đổi [n] thành nút xem nguồn (bỏ qua mã nguồn: a[1] không phải trích dẫn)
function render(el, text, sources) {
    el.innerHTML = DOMPurify.sanitize(marked.parse(text || ''));
    const ranks = new Set((sources || []).map((s) => String(s.rank)));
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    const nodes = [];
    while (walker.nextNode()) {
        if (/\[\d+\]/.test(walker.currentNode.data) && !walker.currentNode.parentElement.closest('code, pre, a')) nodes.push(walker.currentNode);
    }
    nodes.forEach((node) => {
        const span = document.createElement('span');
        span.innerHTML = escapeHtml(node.data).replace(/\[(\d+)\]/g, (m, n) =>
            ranks.has(n) ? `<button type="button" class="cite" data-rank="${n}">[${n}]</button>` : m);
        node.replaceWith(...span.childNodes);
    });
}

const place = (s) => `${escapeHtml(s.file || 'Tài liệu')}${s.page ? `, tr. ${s.page}` : ''}${s.section ? ` · ${escapeHtml(s.section)}` : ''}`;

// Trích đoạn là bảng Markdown thì vẽ thành bảng, còn lại giữ nguyên văn trong ngoặc kép
const quoteHtml = (q) => /^\|.*\n\|[\s:|-]+\n/.test(q)
    ? `<div class="prose prose-sm max-w-none overflow-x-auto whitespace-normal prose-table:my-1">${DOMPurify.sanitize(marked.parse(q))}</div>` : `“${escapeHtml(q)}”`;

// Trích nguyên văn phần tài liệu đã dùng để trả lời; tin nhắn cũ chưa có trích đoạn thì chỉ hiện tên nguồn
function quoteList(sources) {
    const quoted = (sources || []).filter((s) => s.quote);
    if (!quoted.length) {
        const chips = (sources || []).map((s) => `<button type="button" class="cite-chip" data-rank="${s.rank}">[${s.rank}] ${place(s)}</button>`).join('');
        return chips && `<div class="mt-2 flex flex-wrap gap-1 text-xs">${chips}</div>`;
    }
    const items = quoted.map((s) => `
        <figure class="quote">
            <blockquote>${quoteHtml(s.quote)}</blockquote>
            <figcaption><span class="font-semibold text-brand-700">[${s.rank}]</span> ${place(s)}
                <button type="button" class="cite-open" data-rank="${s.rank}">Xem cả đoạn</button></figcaption>
        </figure>`).join('');
    return `<details open class="quotes"><summary>Trích từ tài liệu (${quoted.length})</summary>${items}</details>`;
}

const LEVELS = ['', 'Rất tệ', 'Chưa tốt', 'Tạm được', 'Tốt', 'Rất hữu ích'];

function paintStars(bar, rating) {
    bar.dataset.rating = rating || '';
    bar.querySelectorAll('[data-star]').forEach((b) => {
        b.classList.toggle('on', Number(b.dataset.star) <= Number(rating || 0));
        b.setAttribute('aria-pressed', String(Number(b.dataset.star) === Number(rating || 0)));
    });
    bar.querySelector('.star-label').textContent = rating ? `${rating}/5 · ${LEVELS[rating]}` : 'Đánh giá câu trả lời';
    bar.querySelector('.comment-form').classList.toggle('hidden', !rating);
}

function feedbackBar(id, comment, canSuggest) {
    const stars = [1, 2, 3, 4, 5].map((n) =>
        `<button type="button" class="star" data-star="${n}" aria-label="${n} sao" title="${n} sao · ${LEVELS[n]}">★</button>`).join('');
    return `<div class="mt-2 text-xs text-gray-500" data-feedback="${id}">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="stars" role="group" aria-label="Đánh giá từ 1 đến 5 sao">${stars}</span><span class="star-label"></span>
            ${canSuggest ? '<button type="button" class="suggest-btn" title="Tính một lượt hỏi">Gợi ý câu hỏi ôn tập</button>' : ''}
        </div>
        <form class="comment-form mt-2 hidden gap-2">
            <input name="comment" maxlength="1000" value="${escapeHtml(comment || '')}" placeholder="Góp ý thêm (không bắt buộc)" class="input w-full max-w-sm py-1.5 text-xs">
            <button class="btn-light py-1.5 text-xs">Gửi góp ý</button>
        </form>
        <div class="feedback-note mt-1" role="status"></div>
        <div class="suggestions mt-2 flex flex-col items-start gap-1.5"></div>
    </div>`;
}

function escapeHtml(s) {
    return s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function decorate(wrapper, sources, { messageId, rating, comment, answered }) {
    wrapper.dataset.sources = JSON.stringify(sources || []);
    wrapper.querySelector('.extras')?.remove();
    const extras = document.createElement('div');
    extras.className = 'extras';
    const useful = answered && sources?.length > 0; // câu "chưa có thông tin" thì không có gì để trích
    extras.innerHTML = (useful ? quoteList(sources) : '') + (messageId ? feedbackBar(messageId, comment, useful) : '');
    wrapper.appendChild(extras);
    if (messageId) paintStars(extras.querySelector('[data-feedback]'), rating);
}

async function post(url, body) {
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, Accept: 'application/json' },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || `Lỗi máy chủ (${res.status}).`);
    return data;
}

// Hiển thị các tin nhắn có sẵn khi tải trang
document.querySelectorAll('.assistant-msg').forEach((w) => {
    const sources = JSON.parse(w.dataset.sources || '[]');
    const md = w.querySelector('.md');
    render(md, md.dataset.raw, sources);
    decorate(w, sources, {
        messageId: w.dataset.messageId, rating: Number(w.dataset.rating), comment: w.dataset.comment, answered: w.dataset.answered === '1',
    });
});
if (box) box.scrollTop = box.scrollHeight;

// Khung bên phải: đoạn gốc, phần được trích tô sáng
async function openSource(src) {
    const head = `<div class="font-medium text-gray-800">[${src.rank}] ${escapeHtml(src.file || 'Tài liệu')}</div>
        <div class="mb-2 text-xs text-gray-500">${src.page ? `Trang ${src.page}` : ''}${src.section ? ` · ${escapeHtml(src.section)}` : ''}</div>`;
    sourceBody.innerHTML = 'Đang tải...';
    const res = src.chunk_id ? await fetch(`${cfg.chunkUrl}/${src.chunk_id}`, { headers: { Accept: 'application/json' } }) : null;
    if (!res?.ok) {
        sourceBody.innerHTML = head + (src.quote ? `<p class="whitespace-pre-wrap text-gray-700">“${escapeHtml(src.quote)}”</p>` : '')
            + '<p class="mt-2 text-xs text-amber-700">Tài liệu đã được cập nhật hoặc xóa sau câu trả lời này nên không còn đoạn gốc đầy đủ.</p>';
        return;
    }
    const { content } = await res.json();
    const at = src.quote ? content.indexOf(src.quote) : -1;
    const body = at < 0 ? escapeHtml(content)
        : `${escapeHtml(content.slice(0, at))}<mark>${escapeHtml(src.quote)}</mark>${escapeHtml(content.slice(at + src.quote.length))}`;
    sourceBody.innerHTML = `${head}<div class="max-h-[70vh] overflow-y-auto whitespace-pre-wrap text-gray-700">${body}</div>`;
    sourceBody.querySelector('mark')?.scrollIntoView({ block: 'nearest' });
}

async function saveFeedback(bar, body) {
    const note = bar.querySelector('.feedback-note');
    const before = Number(bar.dataset.rating);
    paintStars(bar, body.rating);
    try {
        await post(`${cfg.messageUrl}/${bar.dataset.feedback}/feedback`, body);
        note.textContent = 'comment' in body ? 'Đã gửi góp ý, cảm ơn bạn.' : 'Đã lưu đánh giá.';
    } catch (err) {
        paintStars(bar, before);
        note.textContent = err.message;
    }
}

async function loadSuggestions(btn) {
    const list = btn.closest('[data-feedback]').querySelector('.suggestions');
    btn.disabled = true;
    list.textContent = 'Đang soạn câu hỏi...';
    try {
        const { questions } = await post(`${cfg.messageUrl}/${btn.closest('[data-feedback]').dataset.feedback}/suggestions`, {});
        list.innerHTML = questions.map((q) => `<button type="button" class="ask-chip">${escapeHtml(q)}</button>`).join('') || 'Chưa có gợi ý phù hợp.';
    } catch (err) {
        list.textContent = err.message;
        btn.disabled = false;
    }
}

document.addEventListener('click', (e) => {
    const cite = e.target.closest('.cite, .cite-chip, .cite-open');
    if (cite) {
        const src = JSON.parse(cite.closest('.assistant-msg').dataset.sources || '[]').find((s) => String(s.rank) === cite.dataset.rank);
        if (src) openSource(src);
        return;
    }
    const star = e.target.closest('[data-star]');
    if (star) { saveFeedback(star.closest('[data-feedback]'), { rating: Number(star.dataset.star) }); return; }
    const suggest = e.target.closest('.suggest-btn');
    if (suggest) { loadSuggestions(suggest); return; }
    const chip = e.target.closest('.ask-chip');
    if (chip && !input.disabled) ask(chip.textContent);
});
document.addEventListener('submit', (e) => {
    if (!e.target.matches('.comment-form')) return;
    e.preventDefault();
    const bar = e.target.closest('[data-feedback]');
    saveFeedback(bar, { rating: Number(bar.dataset.rating), comment: e.target.comment.value.trim() });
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

// Tên hội thoại được đặt theo câu hỏi đầu tiên
function setTitle(title) {
    document.getElementById('conversation-title').value = title;
    document.getElementById('conversation-active').textContent = title;
}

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
                    else if (event === 'quotes') { data.forEach((q) => { const src = sources.find((x) => x.rank === q.rank); if (src) src.quote = q.quote; }); }
                    else if (event === 'error') { md.innerHTML = `<span class="text-red-600">${escapeHtml(data.message)}</span>`; }
                    else if (event === 'done') {
                        decorate(wrapper, sources, { messageId: data.message_id, answered: data.answered });
                        if (data.title) setTitle(data.title);
                    }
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
