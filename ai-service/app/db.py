"""Truy cập MySQL: connection pool theo thread, ghi/đọc chunks và tìm kiếm FULLTEXT."""
import logging
import re
import threading
from contextlib import contextmanager

import pymysql

from . import config

logger = logging.getLogger(__name__)
_local = threading.local()


def _new_connection():
    return pymysql.connect(
        **config.DB,
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
        autocommit=False,
        connect_timeout=10,
        read_timeout=30,
        write_timeout=30,
    )


def _get_connection():
    conn = getattr(_local, "conn", None)
    if conn is None or not conn.open:
        conn = _new_connection()
        _local.conn = conn
        return conn
    try:
        conn.ping(reconnect=True)
    except Exception:
        try:
            conn.close()
        except Exception:
            pass
        conn = _new_connection()
        _local.conn = conn
    return conn


@contextmanager
def connect():
    """Tái sử dụng kết nối MySQL theo từng thread để tránh tốn thời gian bắt tay TCP/TLS."""
    conn = _get_connection()
    try:
        yield conn
        conn.commit()
    except (pymysql.err.OperationalError, pymysql.err.InterfaceError):
        try:
            conn.rollback()
        except Exception:
            pass
        try:
            conn.close()
        except Exception:
            pass
        _local.conn = None
        raise
    except Exception:
        try:
            conn.rollback()
        except Exception:
            pass
        raise


def get_chunk_ids(document_id: int) -> list[int]:
    with connect() as conn, conn.cursor() as cur:
        cur.execute("SELECT id FROM chunks WHERE document_id = %s", (document_id,))
        return [r["id"] for r in cur.fetchall()]


def insert_chunks(document_id: int, course_id: int, chunks: list[dict]) -> list[int]:
    """Chèn các đoạn mới cho tài liệu (không xóa đoạn cũ) và trả về id theo thứ tự."""
    ids = []
    with connect() as conn, conn.cursor() as cur:
        for c in chunks:
            cur.execute(
                "INSERT INTO chunks (document_id, course_id, chunk_index, page, section, content, token_count, created_at)"
                " VALUES (%s, %s, %s, %s, %s, %s, %s, NOW())",
                (document_id, course_id, c["chunk_index"], c["page"], c["section"], c["content"], min(c["token_count"], 65535)),
            )
            ids.append(cur.lastrowid)
    return ids


def delete_chunks_by_ids(ids: list[int]) -> None:
    if not ids:
        return
    with connect() as conn, conn.cursor() as cur:
        for i in range(0, len(ids), 500):
            batch = ids[i:i + 500]
            placeholders = ",".join(["%s"] * len(batch))
            cur.execute(f"DELETE FROM chunks WHERE id IN ({placeholders})", batch)


def replace_chunks(document_id: int, course_id: int, chunks: list[dict]) -> list[int]:
    """Xóa đoạn cũ của tài liệu rồi ghi đoạn mới trong cùng một transaction."""
    ids = []
    with connect() as conn, conn.cursor() as cur:
        cur.execute("DELETE FROM chunks WHERE document_id = %s", (document_id,))
        for c in chunks:
            cur.execute(
                "INSERT INTO chunks (document_id, course_id, chunk_index, page, section, content, token_count, created_at)"
                " VALUES (%s, %s, %s, %s, %s, %s, %s, NOW())",
                (document_id, course_id, c["chunk_index"], c["page"], c["section"], c["content"], min(c["token_count"], 65535)),
            )
            ids.append(cur.lastrowid)
    return ids


def _clean_ft_query(query: str) -> str:
    """Loại ký tự đặc biệt có thể gây lỗi cú pháp MySQL FULLTEXT."""
    tokens = re.findall(r"[\w]+", query, flags=re.UNICODE)
    return " ".join(tokens).strip()


def fulltext_search(course_id: int, query: str, limit: int) -> list[int]:
    """Tìm theo từ khóa bằng chỉ mục FULLTEXT (chỉ lấy tài liệu đang hiển thị)."""
    cleaned = _clean_ft_query(query)
    if not cleaned:
        return []
    sql = (
        "SELECT c.id, MATCH(c.content) AGAINST(%s IN NATURAL LANGUAGE MODE) AS score"
        " FROM chunks c JOIN documents d ON d.id = c.document_id"
        " WHERE c.course_id = %s AND d.is_active = 1"
        " AND MATCH(c.content) AGAINST(%s IN NATURAL LANGUAGE MODE)"
        " ORDER BY score DESC LIMIT %s"
    )
    try:
        with connect() as conn, conn.cursor() as cur:
            cur.execute(sql, (cleaned, course_id, cleaned, limit))
            return [r["id"] for r in cur.fetchall()]
    except pymysql.err.MySQLError as e:
        logger.warning("FULLTEXT search failed: %s", e)
        return []


def get_chunks(ids: list[int], only_active: bool = False) -> dict[int, dict]:
    if not ids:
        return {}
    placeholders = ",".join(["%s"] * len(ids))
    active_sql = " AND d.is_active = 1" if only_active else ""
    with connect() as conn, conn.cursor() as cur:
        cur.execute(
            f"SELECT c.id, c.document_id, c.content, c.page, c.section, d.original_name AS file"
            f" FROM chunks c JOIN documents d ON d.id = c.document_id"
            f" WHERE c.id IN ({placeholders}){active_sql}",
            ids,
        )
        return {r["id"]: r for r in cur.fetchall()}


def get_document_chunks(document_id: int, limit: int = 30) -> list[dict]:
    with connect() as conn, conn.cursor() as cur:
        cur.execute(
            "SELECT c.id, c.document_id, c.content, c.page, c.section, d.original_name AS file"
            " FROM chunks c JOIN documents d ON d.id = c.document_id"
            " WHERE c.document_id = %s ORDER BY c.chunk_index ASC LIMIT %s",
            (document_id, limit),
        )
        return list(cur.fetchall())


def get_course_chunks(course_id: int, document_ids: list[int] | None = None, limit: int = 24) -> list[dict]:
    """Lấy các đoạn rải đều từ tài liệu đang hoạt động trong môn (dùng sinh câu hỏi trắc nghiệm)."""
    params: list = [course_id]
    doc_filter = ""
    if document_ids:
        placeholders = ",".join(["%s"] * len(document_ids))
        doc_filter = f" AND c.document_id IN ({placeholders})"
        params.extend(document_ids)
    with connect() as conn, conn.cursor() as cur:
        cur.execute(
            f"SELECT c.id, c.document_id, c.content, c.page, c.section, d.original_name AS file"
            f" FROM chunks c JOIN documents d ON d.id = c.document_id"
            f" WHERE c.course_id = %s AND d.is_active = 1{doc_filter}"
            f" ORDER BY c.document_id, c.chunk_index",
            params,
        )
        rows = list(cur.fetchall())
    if len(rows) <= limit:
        return rows
    # Lấy rải đều từ đầu đến cuối tài liệu để bộ câu hỏi bao quát nhiều phần
    step = len(rows) / limit
    return [rows[int(i * step)] for i in range(limit)]


def index_stats() -> dict:
    with connect() as conn, conn.cursor() as cur:
        cur.execute("SELECT COUNT(*) AS n FROM chunks")
        chunks = int(cur.fetchone()["n"])
        cur.execute("SELECT COUNT(*) AS n FROM documents WHERE status = 'ready'")
        ready_docs = int(cur.fetchone()["n"])
        return {"db_chunks": chunks, "db_ready_docs": ready_docs}
