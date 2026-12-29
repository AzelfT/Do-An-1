"""Nạp tài liệu: trích xuất văn bản -> làm sạch -> chia đoạn."""
import re
import statistics
import unicodedata
from pathlib import Path

from . import config

_MD_TABLE_SEP = re.compile(r"^\s*\|[\s:|-]+\|\s*$")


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


def _pdf_heading(page, median_size: float) -> str | None:
    """Phát hiện tiêu đề ngắn dựa trên cỡ chữ lớn hơn cỡ chữ thân bài."""
    try:
        blocks = page.get_text("dict").get("blocks", [])
    except Exception:
        return None
    for b in blocks:
        if b.get("type") != 0:
            continue
        for line in b.get("lines", []):
            spans = line.get("spans", [])
            text = "".join(s.get("text", "") for s in spans).strip()
            if not text or _words(text) > 15 or len(text) < 3:
                continue
            max_sz = max((s.get("size", 0) for s in spans if s.get("text", "").strip()), default=0)
            if median_size > 0 and max_sz >= median_size * 1.22:
                return text[:255]
    return None


def _pdf(path: str) -> list[dict]:
    import pymupdf

    pages = []
    with pymupdf.open(path) as doc:
        # Tính cỡ chữ trung vị từ tối đa 15 trang đầu để phát hiện tiêu đề mục
        sizes: list[float] = []
        for i in range(min(len(doc), 15)):
            try:
                for b in doc[i].get_text("dict").get("blocks", []):
                    for ln in b.get("lines", []):
                        for sp in ln.get("spans", []):
                            if sp.get("text", "").strip():
                                sizes.append(round(float(sp.get("size", 0)), 1))
            except Exception:
                continue
        median_size = statistics.median(sizes) if sizes else 0.0
        current_section = None

        for i, page in enumerate(doc, start=1):
            detected = _pdf_heading(page, median_size)
            if detected:
                current_section = detected
            text = page.get_text("text")
            # Trích xuất thêm bảng biểu nếu trang có bảng (PyMuPDF >= 1.23)
            try:
                tabs = page.find_tables()
                if tabs and tabs.tables:
                    md_tables = []
                    for tbl in tabs.tables:
                        rows = [[str(c or "").strip().replace("\n", " ") for c in r] for r in (tbl.extract() or [])]
                        rows = [r for r in rows if any(r)]
                        if len(rows) >= 2:
                            hdr = "| " + " | ".join(rows[0]) + " |"
                            sep = "| " + " | ".join(["---"] * len(rows[0])) + " |"
                            body = ["| " + " | ".join(r) + " |" for r in rows[1:]]
                            md_tables.append("\n".join([hdr, sep] + body))
                    if md_tables:
                        text = text + "\n\n" + "\n\n".join(md_tables)
            except Exception:
                pass
            pages.append({"page": i, "section": current_section, "text": text})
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
    """Bảng Word / PowerPoint thành các dòng 'ô | ô | ô', khử lặp ô gộp (merged cells)."""
    out_rows = []
    for row in table.rows:
        seen_tc = set()
        cells = []
        for cell in row.cells:
            tc_id = id(cell._tc) if hasattr(cell, "_tc") else None
            if tc_id is not None:
                if tc_id in seen_tc:
                    continue
                seen_tc.add(tc_id)
            cells.append(cell.text.strip().replace("\n", " "))
        line = " | ".join(cells)
        if line.replace("|", "").strip():
            out_rows.append(line)
    return "\n".join(out_rows)


def _docx(path: str) -> list[dict]:
    import docx
    from docx.table import Table

    parts, section, buf = [], None, []
    for block in docx.Document(path).iter_inner_content():  # đoạn văn và bảng theo đúng thứ tự
        if isinstance(block, Table):
            t_txt = _table_text(block)
            if t_txt:
                buf.append(t_txt)
            continue
        style_name = (block.style.name if block.style and block.style.name else "").lower()
        if style_name.startswith(("heading", "title")) and block.text.strip():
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
                t_txt = _table_text(sh.table)
                if t_txt:
                    texts.append(t_txt)
        # Đọc thêm ghi chú của giảng viên (speaker notes) nếu có
        if getattr(slide, "has_notes_slide", False) and slide.has_notes_slide:
            notes_tf = getattr(slide.notes_slide, "notes_text_frame", None)
            if notes_tf and notes_tf.text.strip():
                texts.append("Ghi chú: " + notes_tf.text.strip())
        title = slide.shapes.title.text.strip() if slide.shapes.title is not None else None
        slides.append({"page": i, "section": title or None, "text": "\n".join(texts)})
    return slides


def clean(text: str) -> str:
    text = unicodedata.normalize("NFC", text)
    text = text.replace("\u00a0", " ")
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


def _split_long_table(paragraph: str, size: int) -> list[str]:
    """Khi bảng Markdown vượt quá size, tách theo dòng và lặp lại header + separator ở mỗi đoạn con."""
    lines = [ln for ln in paragraph.splitlines() if ln.strip()]
    if len(lines) < 3 or not lines[0].lstrip().startswith("|") or not _MD_TABLE_SEP.match(lines[1]):
        return []
    header = lines[0] + "\n" + lines[1]
    parts: list[str] = []
    cur: list[str] = []
    for row in lines[2:]:
        candidate = header + "\n" + "\n".join(cur + [row])
        if cur and _words(candidate) > size:
            parts.append(header + "\n" + "\n".join(cur))
            cur = [row]
        else:
            cur.append(row)
    if cur:
        parts.append(header + "\n" + "\n".join(cur))
    return parts


def split(text: str, size: int, overlap: int) -> list[str]:
    """Chia đệ quy: đoạn văn -> bảng/câu -> từ; giữ tiêu đề bảng Markdown khi phải tách bảng."""
    paragraphs = [p.strip() for p in re.split(r"\n\s*\n", text) if p.strip()]
    units = []
    for p in paragraphs:
        if _words(p) <= size:
            units.append(p)
            continue
        table_parts = _split_long_table(p, size)
        if table_parts:
            units.extend(table_parts)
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
            # Nếu đoạn tiếp theo đã bắt đầu bằng bảng Markdown có header thì không nối đuôi văn bản cũ vào
            if u.lstrip().startswith("|") and "\n" in u and _MD_TABLE_SEP.match(u.splitlines()[1]):
                cur = []
            else:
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
