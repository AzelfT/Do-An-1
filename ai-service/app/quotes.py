"""Trích đoạn nguồn: với mỗi trích dẫn [n] trong câu trả lời, chọn 1-2 câu NGUYÊN VĂN khớp nhất của đoạn tài liệu.

Không dùng LLM: phần trích luôn là chuỗi con của tài liệu gốc nên không thể bị bịa.
"""
import math
import re

MAX_CHARS = 420
_CITE = re.compile(r"\[(\d+)\]")
_CITE_GROUP = re.compile(r"\[\d+\](?:\s*,?\s*\[\d+\])*")
_FORMULA = re.compile(r"\b[A-Za-zΘΩ]\([^()\n]{1,20}\)")
_WORD = re.compile(r"\w+", re.UNICODE)
_STOP = set("là và của có các cho được trong với một những này đó khi thì để từ ở về theo như hay hoặc bạn tài liệu "
            "môn học dưới đây trên sau trước nên cần vì do bởi rất cũng đã sẽ đang bao nhiêu gì nào thế".split())


def _tokens(text: str) -> set[str]:
    """Từ đơn, cặp từ liền nhau ("quick sort", "ổn định") và công thức như O(n log n) tính là một."""
    text = text.lower().replace("*", "")
    formulas = {re.sub(r"\s+", "", f) for f in _FORMULA.findall(text)}
    words = _WORD.findall(_FORMULA.sub(" ", text))
    pairs = {f"{x} {y}" for x, y in zip(words, words[1:]) if x not in _STOP and y not in _STOP}
    return {w for w in words if w not in _STOP} | pairs | formulas


def units(text: str) -> list[tuple[int, int]]:
    """Vị trí (đầu, cuối) của từng câu / dòng; mảnh quá ngắn như "3.1." được gộp với câu kế tiếp."""
    spans: list[tuple[int, int]] = []
    for line in re.finditer(r"[^\n]+", text):
        start, pieces = line.start(), []
        for m in re.finditer(r"(?<=[.!?…])\s+", line.group()):
            pieces.append((start, line.start() + m.start()))
            start = line.start() + m.end()
        pieces.append((start, line.end()))
        merged: list[tuple[int, int]] = []
        for a, b in pieces:
            if merged and len(text[merged[-1][0]:merged[-1][1]].split()) < 4:
                merged[-1] = (merged[-1][0], b)
            else:
                merged.append((a, b))
        spans += [(a, b) for a, b in merged if text[a:b].strip()]
    return spans


def claims(answer: str) -> dict[int, str]:
    """Phần câu trả lời đứng ngay trước mỗi trích dẫn [n], gộp theo số nguồn."""
    out: dict[int, str] = {}
    for line in answer.splitlines():
        prev = 0
        for group in _CITE_GROUP.finditer(line):
            segment = line[prev:group.start()]
            if len(_WORD.findall(segment)) < 4:
                segment = line[:group.start()]
            prev = group.end()
            for n in _CITE.findall(group.group()):
                out[int(n)] = out.get(int(n), "") + " " + segment
    return out


def _names(text: str) -> set[str]:
    """Tên gọi viết hoa từ hai chữ trở lên, ví dụ "Quick Sort"; dùng để không trích nhầm câu nói về đối tượng khác."""
    names, run = set(), []
    for m in re.finditer(r"\w+|[^\w\s]", text):
        word = m.group()
        if word[0].isupper():
            run.append(word.lower())
            continue
        if len(run) > 1:
            names.add(" ".join(run))
        run = []
    return names | ({" ".join(run)} if len(run) > 1 else set())


def _weight(token: str) -> float:
    return 2.0 if "(" in token else 1.5 if " " in token else 1.0


def best_quote(content: str, claim: str, question: str) -> str:
    spans = [(a, b) for a, b in units(content) if not content[a:b].lstrip().startswith("#") and _tokens(content[a:b])]
    if not spans:
        return content.strip()[:MAX_CHARS]
    toks = [_tokens(content[a:b]) for a, b in spans]
    df: dict[str, int] = {}
    for t in toks:
        for w in t:
            df[w] = df.get(w, 0) + 1
    claim_t, question_t = _tokens(claim), _tokens(question)

    def score(t: set[str]) -> float:
        idf = lambda ws: sum(_weight(w) * math.log(1 + len(spans) / df[w]) for w in ws)  # noqa: E731
        return (idf(t & claim_t) + 0.5 * idf(t & question_t)) / math.sqrt(len(t) + 8)

    scores = [score(t) for t in toks]
    subject = _names(claim) | _names(question)
    for i, (a, b) in enumerate(spans):
        names = _names(content[a:b])
        if subject and names:
            scores[i] *= 1.4 if names & subject else 0.4
        if re.match(r"\s*\n\|[\s:|-]+(\n|$)", content[b:]):  # dòng tiêu đề bảng không tự nó là câu trả lời
            scores[i] = 0
    best = max(range(len(spans)), key=scores.__getitem__)
    lo = hi = best
    if content[spans[best][0]] == "|":  # dòng trong bảng: lấy từ dòng tiêu đề để đọc được các cột
        while lo > 0 and content[spans[lo - 1][0]] == "|":
            lo -= 1
        if spans[hi][1] - spans[lo][0] > MAX_CHARS:
            lo = best
        return content[spans[lo][0]:spans[hi][1]].strip()[:MAX_CHARS]
    # lấy thêm một câu liền kề nếu câu đó cũng liên quan rõ
    near = [i for i in (best - 1, best + 1) if 0 <= i < len(spans) and scores[i] >= 0.6 * scores[best] > 0]
    if near:
        i = max(near, key=scores.__getitem__)
        a, b = spans[min(best, i)][0], spans[max(best, i)][1]
        if b - a <= MAX_CHARS and "\n\n" not in content[a:b]:
            lo, hi = min(best, i), max(best, i)
    quote = content[spans[lo][0]:spans[hi][1]].strip()
    return quote if len(quote) <= MAX_CHARS else quote[:MAX_CHARS].rsplit(" ", 1)[0]


def extract(question: str, answer: str, chunks: list[dict]) -> list[dict]:
    """Trả về [{rank, chunk_id, quote}] cho các nguồn được trích dẫn; LLM quên ghi [n] thì lấy nguồn đứng đầu."""
    cited = {n: c for n, c in claims(answer).items() if 1 <= n <= len(chunks)}
    if not cited and chunks:
        cited = {1: answer}
    return [{"rank": n, "chunk_id": chunks[n - 1]["id"], "quote": best_quote(chunks[n - 1]["content"], cited[n], question)}
            for n in sorted(cited)]
