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
    if not any(p["text"].strip() for p in pages):
        raise ValueError("PDF không có lớp chữ (có thể là ảnh scan); cần OCR trước khi nạp.")
    return pages


def _docx(path: str) -> list[dict]:
    import docx

    parts, section, buf = [], None, []
    for p in docx.Document(path).paragraphs:
        if p.style.name.lower().startswith(("heading", "title")) and p.text.strip():
            if buf:
                parts.append({"page": None, "section": section, "text": "\n".join(buf)})
                buf = []
            section = p.text.strip()
        buf.append(p.text)
    if buf:
        parts.append({"page": None, "section": section, "text": "\n".join(buf)})
    return parts


def _pptx(path: str) -> list[dict]:
    from pptx import Presentation

    slides = []
    for i, slide in enumerate(Presentation(path).slides, start=1):
        texts = [sh.text_frame.text for sh in slide.shapes if sh.has_text_frame]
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
            tail = " ".join(" ".join(cur).split()[-overlap:]) if overlap else ""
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
