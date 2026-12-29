import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

/** Markdown an toàn để chèn vào trang; thư viện chỉ tải khi cần. */
window.renderMarkdown = async (text) => {
    const [{ marked }, { default: DOMPurify }] = await Promise.all([import('marked'), import('dompurify')]);
    return DOMPurify.sanitize(marked.parse(text));
};

/*
 * Thuộc tính dùng chung cho mọi biểu mẫu:
 *   data-confirm="Xóa ...?"  hỏi lại bằng hộp thoại; data-confirm-ok đổi chữ trên nút đồng ý
 *   data-busy="Đang tạo..."  khóa nút gửi và đổi chữ trong lúc chờ
 */
const dialog = document.getElementById('confirm-dialog');
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form.dataset.confirm && !form.dataset.confirmed) {
        e.preventDefault();
        dialog.querySelector('[data-text]').textContent = form.dataset.confirm;
        const ok = dialog.querySelector('[data-ok]');
        ok.textContent = form.dataset.confirmOk || 'Xóa';
        ok.onclick = () => {
            form.dataset.confirmed = '1';
            dialog.close();
            form.requestSubmit();
        };
        dialog.showModal();
        return;
    }
    const button = form.dataset.busy && !e.defaultPrevented && (e.submitter || form.querySelector('button:not([type=button])'));
    if (button) {
        button.dataset.label = button.textContent;
        button.textContent = form.dataset.busy;
        button.disabled = true;
    }
});
// Quay lại trang bằng nút Back thì mở khóa các nút đã bấm
window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    document.querySelectorAll('button[data-label]').forEach((b) => { b.textContent = b.dataset.label; b.disabled = false; });
    document.querySelectorAll('form[data-confirmed]').forEach((f) => delete f.dataset.confirmed);
});

document.addEventListener('click', async (e) => {
    const copy = e.target.closest('[data-copy]');
    if (!copy) return;
    const label = copy.textContent;
    try {
        await navigator.clipboard.writeText(copy.dataset.copy);
        copy.textContent = 'Đã chép';
    } catch (_) {
        copy.textContent = 'Không chép được';
    }
    setTimeout(() => { copy.textContent = label; }, 1500);
});

// Danh sách chọn dùng để chuyển trang (chọn môn)
document.addEventListener('change', (e) => {
    if (e.target.matches('[data-go]')) window.location.href = e.target.value;
});

Alpine.start();
