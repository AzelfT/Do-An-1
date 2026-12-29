"""Kho vector: ChromaDB (thư mục cục bộ) hoặc bảng chunk_vectors trong MySQL. Chọn bằng VECTOR_STORE."""
from collections import OrderedDict
from functools import lru_cache

import numpy as np

from . import config, db

MAX_CACHED_COURSES = 20


def model_key() -> str:
    """Vector của mỗi mô hình được tách riêng: đổi EMBED_MODEL thì vector cũ không bị trộn."""
    return "".join(ch if ch.isalnum() else "_" for ch in config.EMBED_MODEL.split("/")[-1].lower())[:53]


class ChromaStore:
    def __init__(self):
        import chromadb

        client = chromadb.PersistentClient(path=config.CHROMA_DIR)
        self.col = client.get_or_create_collection(name="chunks_" + model_key(), metadata={"hnsw:space": "cosine"})

    def add(self, document_id: int, course_id: int, ids: list[int], vectors: list[list[float]]) -> None:
        for i in range(0, len(ids), 500):
            self.col.add(
                ids=[str(x) for x in ids[i:i + 500]],
                embeddings=vectors[i:i + 500],
                metadatas=[{"course_id": course_id, "document_id": document_id} for _ in ids[i:i + 500]],
            )

    def delete_document(self, document_id: int) -> None:
        self.col.delete(where={"document_id": document_id})

    def delete_ids(self, ids: list[int]) -> None:
        if not ids:
            return
        for i in range(0, len(ids), 500):
            self.col.delete(ids=[str(x) for x in ids[i:i + 500]])

    def search_with_scores(self, course_id: int, vector: list[float], k: int) -> list[tuple[int, float]]:
        res = self.col.query(
            query_embeddings=[vector],
            n_results=k,
            where={"course_id": course_id},
            include=["distances"],
        )
        raw_ids = res["ids"][0] if res.get("ids") else []
        raw_dists = res["distances"][0] if res.get("distances") else [0.0] * len(raw_ids)
        # HNSW cosine space trả về khoảng cách = 1 - cosine_similarity
        return [(int(cid), float(1.0 - d)) for cid, d in zip(raw_ids, raw_dists)]

    def search(self, course_id: int, vector: list[float], k: int) -> list[int]:
        return [cid for cid, _ in self.search_with_scores(course_id, vector, k)]

    def count(self) -> int:
        return self.col.count()


class MySqlStore:
    """Lưu vector float32 trong MySQL, so cosine bằng numpy. Có LRU cache theo course_id."""

    def __init__(self):
        self.cache: OrderedDict[int, tuple] = OrderedDict()  # course_id -> (stamp, ids, ma trận)

    def invalidate(self, course_id: int | None = None) -> None:
        if course_id is None:
            self.cache.clear()
        else:
            self.cache.pop(course_id, None)

    def add(self, document_id: int, course_id: int, ids: list[int], vectors: list[list[float]]) -> None:
        rows = [(cid, document_id, course_id, model_key(), np.asarray(v, dtype="<f4").tobytes())
                for cid, v in zip(ids, vectors)]
        with db.connect() as conn, conn.cursor() as cur:
            for i in range(0, len(rows), 100):
                cur.executemany("INSERT INTO chunk_vectors (chunk_id, document_id, course_id, model, vector)"
                                " VALUES (%s, %s, %s, %s, _binary %s)", rows[i:i + 100])
        self.invalidate(course_id)

    def delete_document(self, document_id: int) -> None:
        with db.connect() as conn, conn.cursor() as cur:
            cur.execute("SELECT DISTINCT course_id FROM chunk_vectors WHERE document_id = %s", (document_id,))
            affected = [r["course_id"] for r in cur.fetchall()]
            cur.execute("DELETE FROM chunk_vectors WHERE document_id = %s", (document_id,))
        for cid in affected:
            self.invalidate(cid)

    def delete_ids(self, ids: list[int]) -> None:
        if not ids:
            return
        affected: set[int] = set()
        with db.connect() as conn, conn.cursor() as cur:
            for i in range(0, len(ids), 500):
                batch = ids[i:i + 500]
                placeholders = ",".join(["%s"] * len(batch))
                cur.execute(f"SELECT DISTINCT course_id FROM chunk_vectors WHERE chunk_id IN ({placeholders})", batch)
                affected.update(r["course_id"] for r in cur.fetchall())
                cur.execute(f"DELETE FROM chunk_vectors WHERE chunk_id IN ({placeholders})", batch)
        for cid in affected:
            self.invalidate(cid)

    def _load(self, course_id: int):
        with db.connect() as conn, conn.cursor() as cur:
            # Dùng bộ 4 giá trị để phát hiện cả xóa/thay thế khi COUNT và MAX không đổi
            cur.execute(
                "SELECT COUNT(*) AS n, COALESCE(MIN(chunk_id), 0) AS mn,"
                " COALESCE(MAX(chunk_id), 0) AS mx, COALESCE(SUM(chunk_id), 0) AS sm"
                " FROM chunk_vectors WHERE course_id = %s AND model = %s",
                (course_id, model_key()),
            )
            r = cur.fetchone()
            stamp = (r["n"], r["mn"], r["mx"], int(r["sm"]))
            if course_id in self.cache and self.cache[course_id][0] == stamp:
                self.cache.move_to_end(course_id)
                return self.cache[course_id]
            cur.execute("SELECT chunk_id, vector FROM chunk_vectors WHERE course_id = %s AND model = %s",
                        (course_id, model_key()))
            rows = cur.fetchall()
        ids = [r["chunk_id"] for r in rows]
        matrix = np.stack([np.frombuffer(r["vector"], dtype="<f4") for r in rows]) if rows else None
        self.cache[course_id] = (stamp, ids, matrix)
        self.cache.move_to_end(course_id)
        while len(self.cache) > MAX_CACHED_COURSES:
            self.cache.popitem(last=False)
        return self.cache[course_id]

    def search_with_scores(self, course_id: int, vector: list[float], k: int) -> list[tuple[int, float]]:
        _, ids, matrix = self._load(course_id)
        if matrix is None:
            return []
        scores = matrix @ np.asarray(vector, dtype="<f4")  # vector đã chuẩn hóa nên tích vô hướng = cosine
        top = np.argsort(-scores)[:k]
        return [(ids[i], float(scores[i])) for i in top]

    def search(self, course_id: int, vector: list[float], k: int) -> list[int]:
        return [cid for cid, _ in self.search_with_scores(course_id, vector, k)]

    def count(self) -> int:
        with db.connect() as conn, conn.cursor() as cur:
            cur.execute("SELECT COUNT(*) AS n FROM chunk_vectors WHERE model = %s", (model_key(),))
            return cur.fetchone()["n"]


@lru_cache(maxsize=1)
def store():
    if config.VECTOR_STORE == "mysql":
        return MySqlStore()
    if config.VECTOR_STORE == "chroma":
        return ChromaStore()
    raise RuntimeError(f"VECTOR_STORE không hợp lệ: {config.VECTOR_STORE} (kho vector chỉ nhận chroma hoặc mysql)")
