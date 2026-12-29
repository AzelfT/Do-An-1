"""Nạp tài liệu: trích xuất văn bản -> làm sạch -> chia đoạn."""
import re
import unicodedata
from pathlib import Path

from . import config


def extract(path: str) -> list[dict]:
    """Trả về danh sách {page, section, text} theo trang/slide/đoạn của file."""
    ext = Path(path).suffix.lower()
    if ext == ".pdf":
        return _pdf(path)
    if ext == ".docx":
        return _docx(path)
    if ext == ".pptx":
        return _pptx(path)
    if ext in (".txt", ".md"):
        text = Path(path).read_text(encoding="utf-8", errors="ignore")
        return [{"page": None, "section": None, "text": text}]
    raise ValueError(f"Định dạng không hỗ trợ: {ext}")


def _pdf(path: str) -> list[dict]:
    import pymupdf

    pages = []
    with pymupdf.open(path) as doc:
        for i, page in enumerate(doc, start=1):
            pages.append({"page": i, "section": None, "text": page.get_text("text")})
    drop_repeated_lines(pages)
    if not any(p["text"].strip() for p in pages):
        raise ValueError("PDF không có lớp chữ (có thể là ảnh scan); cần OCR trước khi nạp.")
    return pages


def drop_repeated_lines(pages: list[dict]) -> None:
    """Bỏ header/footer: dòng nằm ở 2 dòng đầu hoặc 2 dòng cuối và lặp lại ở hơn nửa số trang."""
    if len(pages) < 4:
        return

    def key(line: str) -> str:
        line = line.strip().lower()
        # "Trang 12" và "Trang 13" là một; câu dài khác nhau ở con số vẫn là nội dung riêng
        return re.sub(r"\d+", "#", line) if _words(line) <= 5 else line

    def edges(lines: list[str]) -> list[int]:
        idx = [i for i, line in enumerate(lines) if line.strip()]
        return sorted(set(idx[:2] + idx[-2:]))

    split_pages = [p["text"].split("\n") for p in pages]
    seen: dict[str, int] = {}
    for lines in split_pages:
        for k in {key(lines[i]) for i in edges(lines)}:
            seen[k] = seen.get(k, 0) + 1
    repeated = {k for k, n in seen.items() if n > len(pages) / 2}
    for p, lines in zip(pages, split_pages):
        drop = {i for i in edges(lines) if key(lines[i]) in repeated}
        p["text"] = "\n".join(line for i, line in enumerate(lines) if i not in drop)


def _table_text(table) -> str:
    """Bảng Word / PowerPoint thành các dòng "ô | ô | ô" để tìm kiếm và trích dẫn được."""
    rows = [" | ".join(cell.text.strip().replace("\n", " ") for cell in row.cells) for row in table.rows]
    return "\n".join(r for r in rows if r.replace("|", "").strip())


def _docx(path: str) -> list[dict]:
    import docx
    from docx.table import Table

    parts, section, buf = [], None, []
    for block in docx.Document(path).iter_inner_content():  # đoạn văn và bảng theo đúng thứ tự
        if isinstance(block, Table):
            buf.append(_table_text(block))
            continue
        if block.style.name.lower().startswith(("heading", "title")) and block.text.strip():
            if buf:
                parts.append({"page": None, "section": section, "text": "\n".join(buf)})
                buf = []
            section = block.text.strip()
        buf.append(block.text)
    if buf:
        parts.append({"page": None, "section": section, "text": "\n".join(buf)})
    return parts


def _pptx(path: str) -> list[dict]:
    from pptx import Presentation

    slides = []
    for i, slide in enumerate(Presentation(path).slides, start=1):
        texts = []
        for sh in slide.shapes:
            if sh.has_text_frame:
                texts.append(sh.text_frame.text)
            elif getattr(sh, "has_table", False) and sh.has_table:
                texts.append(_table_text(sh.table))
        title = slide.shapes.title.text if slide.shapes.title is not None else None
        slides.append({"page": i, "section": title, "text": "\n".join(texts)})
    return slides


def clean(text: str) -> str:
    text = unicodedata.normalize("NFC", text)
    text = text.replace(" ", " ")
    text = re.sub(r"[ \t]+", " ", text)
    text = re.sub(r"\n\s*\d+\s*\n", "\n", text)  # dòng chỉ có số trang
    text = re.sub(r"\n{3,}", "\n\n", text)
    return text.strip()


def _words(text: str) -> int:
    return len(text.split())


def _tail(text: str, overlap: int) -> str:
    """Khoảng `overlap` từ cuối, giữ nguyên xuống dòng và bắt đầu ở đầu câu nếu được."""
    words = list(re.finditer(r"\S+", text))
    if not overlap or not words:
        return ""
    tail = text[words[-min(overlap, len(words))].start():]
    sentence = re.search(r"(?:(?<=[.!?…])\s+|\n)(?=\S)", tail)
    if sentence and _words(tail[sentence.end():]) >= overlap // 3:
        tail = tail[sentence.end():]
    return tail


def split(text: str, size: int, overlap: int) -> list[str]:
    """Chia đệ quy: đoạn văn -> câu -> từ; size/overlap tính gần đúng theo số từ."""
    paragraphs = [p.strip() for p in re.split(r"\n\s*\n", text) if p.strip()]
    units = []
    for p in paragraphs:
        if _words(p) <= size:
            units.append(p)
            continue
        for s in re.split(r"(?<=[.!?…])\s+", p):
            if _words(s) <= size:
                units.append(s)
            else:
                w = s.split()
                units += [" ".join(w[i:i + size]) for i in range(0, len(w), size)]

    chunks, cur = [], []
    for u in units:
        if cur and _words(" ".join(cur + [u])) > size:
            chunks.append("\n".join(cur))
            # giữ lại phần đuôi làm chồng lấp
            tail = _tail("\n".join(cur), overlap)
            cur = [tail] if tail else []
        cur.append(u)
    if cur:
        chunks.append("\n".join(cur))
    return [c for c in chunks if _words(c) >= 5]


def build_chunks(path: str, file_name: str) -> list[dict]:
    chunks = []
    for part in extract(path):
        text = clean(part["text"])
        if not text:
            continue
        for piece in split(text, config.CHUNK_SIZE, config.CHUNK_OVERLAP):
            chunks.append({
                "chunk_index": len(chunks),
                "page": part["page"],
                "section": (part["section"] or "")[:255] or None,
                "content": piece,
                "token_count": _words(piece),
            })
    if not chunks:
        raise ValueError(f"Không trích xuất được nội dung từ {file_name}.")
    return chunks
