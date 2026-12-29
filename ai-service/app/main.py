"""AI Service: API nội bộ cho Laravel (chỉ lắng nghe 127.0.0.1:8001).

Chạy:  uvicorn app.main:app --host 127.0.0.1 --port 8001
"""
import base64
import hmac
import json
import logging
import tempfile
import time
from pathlib import Path
from typing import Literal

import numpy as np
from fastapi import Depends, FastAPI, File, Form, Header, HTTPException, UploadFile
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import StreamingResponse
from pydantic import BaseModel, Field

from . import config, db, ingest, quotes, rag, vectorstore

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(name)s: %(message)s")
logger = logging.getLogger(__name__)

app = FastAPI(title="Trợ lý học tập ảo - AI Service")


def require_key(x_internal_key: str = Header(default="")):
    if not config.INTERNAL_KEY or not hmac.compare_digest(x_internal_key.encode(), config.INTERNAL_KEY.encode()):
        raise HTTPException(status_code=401, detail="Sai hoặc thiếu X-Internal-Key")


class HistoryItem(BaseModel):
    role: str
    content: str


class ChunkItem(BaseModel):
    """Đoạn tài liệu do website tự tìm và gửi kèm (VECTOR_STORE=none)."""
    id: int
    document_id: int | None = None
    file: str = ""
    page: int | None = None
    section: str | None = None
    score: float = 0.0
    content: str


class QueryRequest(BaseModel):
    question: str = Field(min_length=1, max_length=2000)
    history: list[HistoryItem] = []


class ChatRequest(BaseModel):
    course_id: int
    course_name: str = ""
    question: str = Field(min_length=1, max_length=2000)
    history: list[HistoryItem] = []
    top_k: int = 20
    top_n: int = 5
    temperature: float = 0.2
    system_prompt: str = ""
    # Website tự tìm đoạn thì gửi kèm câu đã viết lại (từ /query), các đoạn và thời gian đã dùng
    query: str = ""
    chunks: list[ChunkItem] | None = None
    elapsed_ms: int = Field(default=0, ge=0)


class SuggestRequest(BaseModel):
    course_name: str = ""
    question: str = ""
    chunk_ids: list[int] = Field(min_length=1, max_length=10)
    chunks: list[ChunkItem] | None = None


class QuizRequest(BaseModel):
    course_id: int
    course_name: str = ""
    document_ids: list[int] | None = None
    num_questions: int = Field(default=5, ge=3, le=15)
    difficulty: Literal["easy", "medium", "hard"] = "medium"
    topic: str = Field(default="", max_length=200)
    chunks: list[ChunkItem] | None = None


class SummarizeRequest(BaseModel):
    course_name: str = ""
    document_id: int
    document_name: str = Field(default="tài liệu", max_length=255)
    chunks: list[ChunkItem] | None = None


def _rows(chunks: list[ChunkItem] | None) -> list[dict] | None:
    return None if chunks is None else [c.model_dump() for c in chunks]


def _pack(vector: list[float]) -> str:
    """Vector float32 dạng base64, gọn hơn nhiều so với mảng số JSON."""
    return base64.b64encode(np.asarray(vector, dtype="<f4").tobytes()).decode()


@app.get("/health", dependencies=[Depends(require_key)])
def health():
    has_db = config.VECTOR_STORE != "none"
    try:
        vectors, error = (vectorstore.store().count() if has_db else None), None
    except Exception as e:  # noqa: BLE001 - chưa có bảng / chưa nối được CSDL thì vẫn báo rõ thay vì lỗi 500
        vectors, error = None, type(e).__name__
    try:
        stats = db.index_stats() if has_db else {"db_chunks": None, "db_ready_docs": None}
    except Exception:  # noqa: BLE001
        stats = {"db_chunks": None, "db_ready_docs": None}
    in_sync = (vectors == stats["db_chunks"]) if (vectors is not None and stats["db_chunks"] is not None) else None
    return {
        "status": "ok",
        "llm_model": config.GEMINI_MODEL,
        "llm_key": bool(config.GEMINI_API_KEY),
        "embed_model": config.EMBED_MODEL,
        "embed_key": vectorstore.model_key(),
        "rerank": config.RERANK_ENABLED,
        "vector_min_score": config.VECTOR_MIN_SCORE,
        "vector_store": config.VECTOR_STORE,
        "vectors": vectors,
        "db_chunks": stats["db_chunks"],
        "db_ready_docs": stats["db_ready_docs"],
        "in_sync": in_sync,
        "vector_error": error,
    }


@app.post("/ingest", dependencies=[Depends(require_key)])
def ingest_document(document_id: int = Form(), course_id: int = Form(), store: bool = Form(default=True), file: UploadFile = File()):
    """Nhận file từ Laravel (multipart) nên hai ứng dụng không cần chung ổ đĩa.

    store=false: không ghi CSDL mà trả các đoạn kèm vector để website tự lưu, mỗi dòng một JSON.
    """
    name = file.filename or "tai-lieu"
    max_bytes = config.MAX_UPLOAD_MB * 1024 * 1024
    written = 0
    tmp = tempfile.NamedTemporaryFile(suffix=Path(name).suffix.lower(), delete=False)
    try:
        with tmp:
            while block := file.file.read(1024 * 1024):
                written += len(block)
                if written > max_bytes:
                    raise HTTPException(status_code=413, detail=f"File vượt quá giới hạn {config.MAX_UPLOAD_MB} MB.")
                tmp.write(block)
        chunks = ingest.build_chunks(tmp.name, name)
        if store:
            count = rag.index_document(document_id, course_id, chunks)
        else:
            vectors = rag.embed_passages([c["content"] for c in chunks])
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
    finally:
        Path(tmp.name).unlink(missing_ok=True)
    if store:
        return {"num_chunks": count}

    def lines():  # trả theo luồng vì Vercel giới hạn 4,5 MB cho phản hồi thường
        yield json.dumps({"num_chunks": len(chunks), "model": vectorstore.model_key()}) + "\n"
        for c, v in zip(chunks, vectors):
            yield json.dumps({k: c[k] for k in ("chunk_index", "page", "section", "content", "token_count")}
                             | {"vector": _pack(v)}, ensure_ascii=False) + "\n"

    return StreamingResponse(lines(), media_type="application/x-ndjson")


@app.post("/query", dependencies=[Depends(require_key)])
def prepare_query(req: QueryRequest):
    """Viết lại câu hỏi theo lịch sử và tạo vector để website tự tìm trong CSDL của mình."""
    try:
        query = rag.rewrite_question(req.question, [h.model_dump() for h in req.history])
        return {"query": query, "model": vectorstore.model_key(), "vector": _pack(rag.embed_query(query)),
                "min_score": config.VECTOR_MIN_SCORE}
    except Exception as e:
        logger.exception("Lỗi khi xử lý /query")
        raise HTTPException(status_code=502, detail=f"Không tạo được vector cho câu hỏi: {e}")


@app.delete("/documents/{document_id}", dependencies=[Depends(require_key)])
async def delete_document(document_id: int):
    await run_in_threadpool(rag.delete_document, document_id)
    return {"ok": True}


def _sse(event: str, data) -> str:
    return f"event: {event}\ndata: {json.dumps(data, ensure_ascii=False)}\n\n"


@app.post("/chat", dependencies=[Depends(require_key)])
def chat(req: ChatRequest):
    history = [h.model_dump() for h in req.history]

    def events():
        started = time.time() - req.elapsed_ms / 1000
        try:
            if req.chunks is None:
                query = rag.rewrite_question(req.question, history)
                chunks = rag.retrieve(req.course_id, query, req.top_k, req.top_n)
            else:
                query, chunks = req.query or req.question, _rows(req.chunks)
            if not chunks:
                text = f"{config.NOT_FOUND} này. Bạn có thể hỏi lại cách khác hoặc liên hệ giảng viên."
                yield _sse("token", {"text": text})
                yield _sse("sources", [])
                yield _sse("done", {"answered": False, "rewritten_query": query,
                                    "latency_ms": int((time.time() - started) * 1000), "tokens_used": 0})
                return

            yield _sse("sources", [{"rank": i, "chunk_id": c["id"], "file": c["file"], "page": c["page"],
                                    "section": c["section"], "score": round(c["score"], 4)}
                                   for i, c in enumerate(chunks, start=1)])
            system, user = rag.build_prompt(req.course_name, query, history, chunks, req.system_prompt)
            answer, tokens = "", None
            for text, usage in rag.stream_answer(system, user, req.temperature):
                if text:
                    answer += text
                    yield _sse("token", {"text": text})
                tokens = usage or tokens
            answered = not answer.strip().startswith(config.NOT_FOUND)
            # Trích nguyên văn phần tài liệu ứng với từng [n], hiện ngay dưới câu trả lời
            yield _sse("quotes", quotes.extract(query, answer, chunks) if answered else [])
            yield _sse("done", {
                "answered": answered,
                "rewritten_query": query,
                "latency_ms": int((time.time() - started) * 1000),
                "tokens_used": tokens,
            })
        except Exception as e:  # báo lỗi cho Laravel thay vì cắt luồng
            logger.exception("Lỗi khi xử lý /chat")
            yield _sse("error", {"message": f"AI Service lỗi: {e}"})

    return StreamingResponse(events(), media_type="text/event-stream", headers={"Cache-Control": "no-cache"})


@app.post("/suggest", dependencies=[Depends(require_key)])
def suggest(req: SuggestRequest):
    try:
        return {"questions": rag.suggest_questions(req.course_name, req.chunk_ids, req.question, _rows(req.chunks))}
    except Exception as e:
        logger.exception("Lỗi khi xử lý /suggest")
        raise HTTPException(status_code=502, detail=f"Không tạo được câu hỏi ôn tập: {e}")


@app.post("/quiz", dependencies=[Depends(require_key)])
def quiz(req: QuizRequest):
    try:
        questions = rag.generate_quiz(
            course=req.course_name,
            course_id=req.course_id,
            num_questions=req.num_questions,
            difficulty=req.difficulty,
            document_ids=req.document_ids,
            topic=req.topic,
            chunks=_rows(req.chunks),
        )
        if not questions:
            raise HTTPException(status_code=422, detail="Chưa đủ nội dung tài liệu để tạo câu hỏi trắc nghiệm.")
        return {"questions": questions}
    except HTTPException:
        raise
    except Exception as e:
        logger.exception("Lỗi khi xử lý /quiz")
        raise HTTPException(status_code=502, detail=f"Không tạo được câu hỏi trắc nghiệm: {e}")


@app.post("/summarize", dependencies=[Depends(require_key)])
def summarize(req: SummarizeRequest):
    try:
        return {"summary": rag.summarize_document(req.course_name, req.document_id, req.document_name, _rows(req.chunks))}
    except ValueError as e:
        raise HTTPException(status_code=422, detail=str(e))
    except Exception as e:
        logger.exception("Lỗi khi xử lý /summarize")
        raise HTTPException(status_code=502, detail=f"Không tóm tắt được tài liệu: {e}")
