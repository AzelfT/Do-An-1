"""Kho vector: ChromaDB (thư mục cục bộ) hoặc bảng chunk_vectors trong MySQL. Chọn bằng VECTOR_STORE."""
from functools import lru_cache

import numpy as np

from . import config, db


def _model_key() -> str:
    """Vector của mỗi mô hình được tách riêng: đổi EMBED_MODEL thì vector cũ không bị trộn."""
    return "".join(ch if ch.isalnum() else "_" for ch in config.EMBED_MODEL.split("/")[-1].lower())[:53]


class ChromaStore:
    def __init__(self):
        import chromadb

        client = chromadb.PersistentClient(path=config.CHROMA_DIR)
        self.col = client.get_or_create_collection(name="chunks_" + _model_key(), metadata={"hnsw:space": "cosine"})

    def add(self, document_id: int, course_id: int, ids: list[int], vectors: list[list[float]]) -> None:
        for i in range(0, len(ids), 500):
            self.col.add(
                ids=[str(x) for x in ids[i:i + 500]],
                embeddings=vectors[i:i + 500],
                metadatas=[{"course_id": course_id, "document_id": document_id} for _ in ids[i:i + 500]],
            )

    def delete_document(self, document_id: int) -> None:
        self.col.delete(where={"document_id": document_id})

    def search(self, course_id: int, vector: list[float], k: int) -> list[int]:
        res = self.col.query(query_embeddings=[vector], n_results=k, where={"course_id": course_id})
        return [int(x) for x in (res["ids"][0] if res["ids"] else [])]

    def count(self) -> int:
        return self.col.count()


class MySqlStore:
    """Lưu vector float32 trong MySQL, so cosine bằng numpy. Hợp với quy mô vài nghìn đoạn mỗi môn."""

    def __init__(self):
        self.cache: dict[int, tuple] = {}  # course_id -> (dấu phiên bản, ids, ma trận)

    def add(self, document_id: int, course_id: int, ids: list[int], vectors: list[list[float]]) -> None:
        rows = [(cid, document_id, course_id, _model_key(), np.asarray(v, dtype="<f4").tobytes())
                for cid, v in zip(ids, vectors)]
        with db.connect() as conn, conn.cursor() as cur:
            for i in range(0, len(rows), 100):
                cur.executemany("INSERT INTO chunk_vectors (chunk_id, document_id, course_id, model, vector)"
                                " VALUES (%s, %s, %s, %s, _binary %s)", rows[i:i + 100])

    def delete_document(self, document_id: int) -> None:
        with db.connect() as conn, conn.cursor() as cur:
            cur.execute("DELETE FROM chunk_vectors WHERE document_id = %s", (document_id,))

    def _load(self, course_id: int):
        with db.connect() as conn, conn.cursor() as cur:
            cur.execute("SELECT COUNT(*) AS n, COALESCE(MAX(chunk_id), 0) AS m FROM chunk_vectors"
                        " WHERE course_id = %s AND model = %s", (course_id, _model_key()))
            r = cur.fetchone()
            stamp = (r["n"], r["m"])
            if course_id in self.cache and self.cache[course_id][0] == stamp:
                return self.cache[course_id]
            cur.execute("SELECT chunk_id, vector FROM chunk_vectors WHERE course_id = %s AND model = %s",
                        (course_id, _model_key()))
            rows = cur.fetchall()
        ids = [r["chunk_id"] for r in rows]
        matrix = np.stack([np.frombuffer(r["vector"], dtype="<f4") for r in rows]) if rows else None
        self.cache[course_id] = (stamp, ids, matrix)
        return self.cache[course_id]

    def search(self, course_id: int, vector: list[float], k: int) -> list[int]:
        _, ids, matrix = self._load(course_id)
        if matrix is None:
            return []
        scores = matrix @ np.asarray(vector, dtype="<f4")  # vector đã chuẩn hóa nên tích vô hướng = cosine
        return [ids[i] for i in np.argsort(-scores)[:k]]

    def count(self) -> int:
        with db.connect() as conn, conn.cursor() as cur:
            cur.execute("SELECT COUNT(*) AS n FROM chunk_vectors WHERE model = %s", (_model_key(),))
            return cur.fetchone()["n"]


@lru_cache(maxsize=1)
def store():
    if config.VECTOR_STORE == "mysql":
        return MySqlStore()
    if config.VECTOR_STORE == "chroma":
        return ChromaStore()
    raise RuntimeError(f"VECTOR_STORE không hợp lệ: {config.VECTOR_STORE} (chỉ nhận chroma hoặc mysql)")
