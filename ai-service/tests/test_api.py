import json

import pytest
from fastapi.testclient import TestClient

from app import config, rag
from app.main import app

client = TestClient(app)
KEY = {"X-Internal-Key": "khoa-test"}
CHUNKS = [{"id": 11, "file": "ctdl.pdf", "page": 4, "section": "Chương 3", "score": 0.9,
           "content": "Quick Sort chọn một chốt.\n\nĐộ phức tạp trung bình của Quick Sort là O(n log n)."}]


def events(body: str) -> list[tuple[str, object]]:
    out = []
    for block in body.strip().split("\n\n"):
        name, data = block.split("\n", 1)
        out.append((name[7:], json.loads(data[6:])))
    return out


@pytest.mark.parametrize("headers", [{}, {"X-Internal-Key": "sai"}])
def test_every_endpoint_needs_the_internal_key(headers):
    calls = [client.get("/health", headers=headers), client.delete("/documents/1", headers=headers),
             client.post("/chat", json={"course_id": 1, "question": "x"}, headers=headers),
             client.post("/suggest", json={"chunk_ids": [1]}, headers=headers),
             client.post("/query", json={"question": "x"}, headers=headers),
             client.post("/quiz", json={"course_id": 1}, headers=headers),
             client.post("/summarize", json={"document_id": 1}, headers=headers),
             client.post("/ingest", data={"document_id": 1, "course_id": 1}, files={"file": ("a.txt", b"x")}, headers=headers)]
    assert [r.status_code for r in calls] == [401] * 8


def test_chat_streams_sources_tokens_quotes_done(monkeypatch):
    monkeypatch.setattr(rag, "retrieve", lambda *a: CHUNKS)
    monkeypatch.setattr(rag, "stream_answer", lambda *a: iter([("Trung bình là ", None), ("O(n log n) [1].", 50)]))
    ev = events(client.post("/chat", json={"course_id": 1, "question": "Độ phức tạp trung bình?"}, headers=KEY).text)
    assert [e for e, _ in ev] == ["sources", "token", "token", "quotes", "done"]
    assert ev[0][1][0]["section"] == "Chương 3"
    assert ev[3][1] == [{"rank": 1, "chunk_id": 11, "quote": "Độ phức tạp trung bình của Quick Sort là O(n log n)."}]
    assert ev[4][1]["answered"] is True and ev[4][1]["tokens_used"] == 50


def test_refusal_has_no_quote(monkeypatch):
    monkeypatch.setattr(rag, "retrieve", lambda *a: CHUNKS)
    monkeypatch.setattr(rag, "stream_answer", lambda *a: iter([(config.NOT_FOUND + " về cây AVL.", 9)]))
    ev = dict(events(client.post("/chat", json={"course_id": 1, "question": "AVL?"}, headers=KEY).text))
    assert ev["quotes"] == [] and ev["done"]["answered"] is False


def test_ingest_receives_the_uploaded_file(monkeypatch):
    got = {}
    monkeypatch.setattr(rag, "index_document", lambda d, c, chunks: got.update(d=d, c=c, text=chunks[0]["content"]) or len(chunks))
    r = client.post("/ingest", data={"document_id": 5, "course_id": 2}, headers=KEY,
                    files={"file": ("Bài 1.txt", "Nội dung bài học đủ dài để giữ lại.".encode())})
    assert r.json() == {"num_chunks": 1} and got == {"d": 5, "c": 2, "text": "Nội dung bài học đủ dài để giữ lại."}
    bad = client.post("/ingest", data={"document_id": 5, "course_id": 2}, headers=KEY, files={"file": ("a.exe", b"x")})
    assert bad.status_code == 422 and "không hỗ trợ" in bad.json()["detail"]


def test_website_keeps_the_data_when_the_service_has_no_database(monkeypatch):
    """VECTOR_STORE=none: website lưu và tự tìm, service không được đụng tới CSDL."""
    import base64

    import numpy as np

    from app import db

    def no_db(*_):
        raise AssertionError("không được nối CSDL")

    monkeypatch.setattr(config, "VECTOR_STORE", "none")
    monkeypatch.setattr(db, "_get_connection", no_db)
    monkeypatch.setattr(rag, "embed_passages", lambda texts: [[0.5, -0.25] for _ in texts])
    monkeypatch.setattr(rag, "embed_query", lambda text: [1.0, 0.0])
    monkeypatch.setattr(rag, "rewrite_question", lambda q, h: q + " (viết lại)")
    unpack = lambda s: np.frombuffer(base64.b64decode(s), dtype="<f4").tolist()

    r = client.post("/ingest", data={"document_id": 5, "course_id": 2, "store": "false"}, headers=KEY,
                    files={"file": ("a.txt", "Nội dung bài học đủ dài để giữ lại.".encode())})
    head, chunk = [json.loads(x) for x in r.text.splitlines()]
    assert head["num_chunks"] == 1 and head["model"]
    assert chunk["content"] == "Nội dung bài học đủ dài để giữ lại." and unpack(chunk["vector"]) == [0.5, -0.25]

    q = client.post("/query", json={"question": "Quick Sort?"}, headers=KEY).json()
    assert q["query"] == "Quick Sort? (viết lại)" and unpack(q["vector"]) == [1.0, 0.0] and q["model"] == head["model"]

    monkeypatch.setattr(rag, "stream_answer", lambda *a: iter([("O(n log n) [1].", 5)]))
    body = {"course_id": 1, "question": "Quick Sort?", "query": q["query"], "chunks": CHUNKS, "elapsed_ms": 700}
    ev = dict(events(client.post("/chat", json=body, headers=KEY).text))
    assert ev["sources"][0]["chunk_id"] == 11 and ev["quotes"][0]["rank"] == 1
    assert ev["done"]["rewritten_query"] == q["query"] and ev["done"]["latency_ms"] >= 700
    empty = dict(events(client.post("/chat", json=body | {"chunks": []}, headers=KEY).text))
    assert empty["done"]["answered"] is False and empty["sources"] == []

    prompts = []
    monkeypatch.setattr(rag, "_generate_text", lambda p, **_: prompts.append(p) or '["A?"]')
    assert client.post("/suggest", json={"chunk_ids": [11], "chunks": CHUNKS}, headers=KEY).json() == {"questions": ["A?"]}
    assert client.post("/quiz", json={"course_id": 1, "chunks": CHUNKS}, headers=KEY).status_code == 422
    assert client.post("/summarize", json={"document_id": 1, "chunks": CHUNKS}, headers=KEY).status_code == 200
    assert all("Quick Sort chọn một chốt" in p for p in prompts) and len(prompts) == 3
    h = client.get("/health", headers=KEY).json()
    assert h["vector_store"] == "none" and h["vector_error"] is None


def test_rrf_prefers_items_found_by_both_searches():
    assert rag.rrf([[1, 2, 3], [3, 4]])[0] == 3


def test_parse_questions_accepts_only_a_list_of_strings():
    assert rag.parse_questions('```json\n["A?", "B?", 3, "C?", "D?"]\n```') == ["A?", "B?", "C?"]
    assert rag.parse_questions("không có gì") == []


def test_fallback_model_is_used_when_the_main_model_fails(monkeypatch):
    class Models:
        def generate_content_stream(self, model, **_):
            if model == config.GEMINI_MODEL:
                raise RuntimeError("503")
            return iter([type("P", (), {"text": "ok", "usage_metadata": None})()])

    monkeypatch.setattr(rag, "llm", lambda: type("C", (), {"models": Models()})())
    assert [t for t, _ in rag.stream_answer("s", "u", 0.2)] == ["ok"]


def test_main_model_gets_a_short_timeout_so_the_fallback_starts_early(monkeypatch):
    waits = {}

    class Models:
        def generate_content(self, model, config, **_):
            waits[model] = config.http_options.timeout if config.http_options else None
            if len(waits) == 1:
                raise RuntimeError("504")
            return type("R", (), {"text": "ok"})()

    monkeypatch.setattr(config, "GEMINI_FALLBACK_MODELS", ["du-phong"])
    monkeypatch.setattr(rag, "llm", lambda: type("C", (), {"models": Models()})())
    assert rag._generate_text("p") == "ok"
    assert waits == {config.GEMINI_MODEL: config.GEMINI_FALLBACK_AFTER_MS, "du-phong": None}


def test_rrf_scores_returns_actual_fused_scores():
    scores = dict(rag.rrf_scores([[1, 2, 3], [3, 4]], k=60))
    assert scores[3] == pytest.approx(1 / 63 + 1 / 61)
    assert scores[3] > scores[1]


def test_index_document_rolls_back_new_chunks_if_vector_add_fails(monkeypatch):
    from app import db, vectorstore

    deleted_db, deleted_vec = [], []

    class FakeStore:
        def add(self, *a):
            raise RuntimeError("vector store down")

        def delete_ids(self, ids):
            deleted_vec.extend(ids)

    monkeypatch.setattr(rag, "embed_passages", lambda texts: [[0.1, 0.2] for _ in texts])
    monkeypatch.setattr(db, "get_chunk_ids", lambda doc_id: [10, 11])
    monkeypatch.setattr(db, "insert_chunks", lambda *a: [20, 21])
    monkeypatch.setattr(db, "delete_chunks_by_ids", lambda ids: deleted_db.extend(ids))
    monkeypatch.setattr(vectorstore, "store", lambda: FakeStore())

    with pytest.raises(RuntimeError, match="vector store down"):
        rag.index_document(1, 1, [{"content": "a"}, {"content": "b"}])
    # Chỉ dọn id mới (20, 21); id cũ (10, 11) còn nguyên
    assert deleted_db == [20, 21]
    assert deleted_vec == [20, 21]


def test_parse_quiz_and_endpoints(monkeypatch):
    raw = json.dumps([
        {"question": "Quick Sort trung bình?", "options": ["O(n)", "O(n log n)", "O(n^2)", "O(1)"],
         "correct_index": 1, "explanation": "Chia đôi mảng.", "source_rank": 1},
        {"question": "Sai số đáp án", "options": ["A", "B"], "correct_index": 0},
        {"question": "Sai index", "options": ["A", "B", "C", "D"], "correct_index": 5},
    ])
    parsed = rag.parse_quiz(f"```json\n{raw}\n```", CHUNKS)
    assert len(parsed) == 1
    assert parsed[0]["correct_index"] == 1 and parsed[0]["source_file"] == "ctdl.pdf"

    monkeypatch.setattr(rag, "generate_quiz", lambda **kw: parsed)
    r = client.post("/quiz", json={"course_id": 1, "course_name": "CTDL", "num_questions": 5}, headers=KEY)
    assert r.status_code == 200 and len(r.json()["questions"]) == 1

    monkeypatch.setattr(rag, "summarize_document", lambda *a: "### 1. Ý chính\nQuick Sort")
    r2 = client.post("/summarize", json={"document_id": 1, "document_name": "ctdl.pdf"}, headers=KEY)
    assert r2.status_code == 200 and "Ý chính" in r2.json()["summary"]


def test_quiz_on_a_chosen_document_never_uses_other_documents(monkeypatch):
    from app import db

    asked = []
    monkeypatch.setattr(rag, "retrieve", lambda *a, **kw: [{**CHUNKS[0], "document_id": 1}])
    monkeypatch.setattr(db, "get_course_chunks", lambda course_id, document_ids=None, limit=18: asked.append(document_ids) or [])
    # chủ đề chỉ khớp tài liệu 1 trong khi người dùng chọn tài liệu 2
    assert rag.generate_quiz("CTDL", 1, document_ids=[2], topic="Quick Sort") == []
    assert asked == [[2]]
