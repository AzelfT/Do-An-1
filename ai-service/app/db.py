"""Truy cập MySQL: ghi bảng chunks và tìm kiếm FULLTEXT."""
from contextlib import contextmanager

import pymysql

from . import config


@contextmanager
def connect():
    conn = pymysql.connect(**config.DB, charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor, autocommit=False)
    try:
        yield conn
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


def replace_chunks(document_id: int, course_id: int, chunks: list[dict]) -> list[int]:
    """Xóa đoạn cũ của tài liệu rồi ghi đoạn mới; trả về id theo thứ tự."""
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


def fulltext_search(course_id: int, query: str, limit: int) -> list[int]:
    """Tìm theo từ khóa bằng chỉ mục FULLTEXT; trả về id chunk theo thứ hạng."""
    sql = (
        "SELECT id, MATCH(content) AGAINST(%s IN NATURAL LANGUAGE MODE) AS score FROM chunks"
        " WHERE course_id = %s AND MATCH(content) AGAINST(%s IN NATURAL LANGUAGE MODE)"
        " ORDER BY score DESC LIMIT %s"
    )
    with connect() as conn, conn.cursor() as cur:
        cur.execute(sql, (query, course_id, query, limit))
        return [r["id"] for r in cur.fetchall()]


def get_chunks(ids: list[int]) -> dict[int, dict]:
    if not ids:
        return {}
    placeholders = ",".join(["%s"] * len(ids))
    with connect() as conn, conn.cursor() as cur:
        cur.execute(
            f"SELECT c.id, c.content, c.page, c.section, d.original_name AS file FROM chunks c"
            f" JOIN documents d ON d.id = c.document_id WHERE c.id IN ({placeholders})",
            ids,
        )
        return {r["id"]: r for r in cur.fetchall()}
