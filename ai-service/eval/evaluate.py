"""Đánh giá pipeline RAG trên bộ câu hỏi có đáp án (mục 5.2 của báo cáo).

Mỗi dòng CSV gồm: loai, cau_hoi, doan_dung (cụm từ có trong đoạn chứa đáp án), tu_khoa_dap_an (các từ khóa, cách nhau bởi |).
Câu loại "ngoai_pham_vi" để trống hai cột cuối: hệ thống phải từ chối trả lời.

Chạy (AI Service không cần bật, nhưng MySQL phải chạy):
    .venv\\Scripts\\python.exe -X utf8 eval\\evaluate.py --course 1
    .venv\\Scripts\\python.exe -X utf8 eval\\evaluate.py --course 1 --no-llm   (chỉ đo truy xuất)
Kết quả: in bảng Markdown và ghi eval\\ket_qua_<thời gian>.csv
"""
import argparse
import csv
import statistics
import sys
import time
from datetime import datetime
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
from app import config, db, rag  # noqa: E402

HERE = Path(__file__).resolve().parent


def vector_ids(course_id: int, query: str, k: int) -> list[int]:
    res = rag.collection().query(query_embeddings=[rag.embed_query(query)], n_results=k, where={"course_id": course_id})
    return [int(x) for x in (res["ids"][0] if res["ids"] else [])]


def ranked(course_id: int, query: str, mode: str, k: int) -> list[int]:
    if mode == "vector":
        return vector_ids(course_id, query, k)
    if mode == "fulltext":
        return db.fulltext_search(course_id, query, k)
    return rag.rrf([vector_ids(course_id, query, k), db.fulltext_search(course_id, query, k)])[:k]


def first_hit(ids: list[int], contents: dict[int, dict], phrase: str) -> int | None:
    """Thứ hạng (1-based) của đoạn đầu tiên chứa cụm từ đúng."""
    for pos, cid in enumerate(ids, start=1):
        if cid in contents and phrase.lower() in contents[cid]["content"].lower():
            return pos
    return None


def answer(course: str, question: str, course_id: int, top_k: int, top_n: int) -> tuple[str, bool, float]:
    t = time.time()
    chunks = rag.retrieve(course_id, question, top_k, top_n)
    if not chunks:
        return config.NOT_FOUND, False, time.time() - t
    system, user = rag.build_prompt(course, question, [], chunks, "")
    text = "".join(part for part, _ in rag.stream_answer(system, user, 0.2))
    return text, not text.strip().startswith(config.NOT_FOUND), time.time() - t


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--course", type=int, required=True, help="id môn học trong bảng courses")
    ap.add_argument("--course-name", default="môn học")
    ap.add_argument("--csv", default=str(HERE / "cau_hoi_mau.csv"))
    ap.add_argument("--k", type=int, default=5, help="k của Hit@k")
    ap.add_argument("--no-llm", action="store_true", help="bỏ qua bước sinh câu trả lời")
    args = ap.parse_args()

    rows = list(csv.DictReader(open(args.csv, encoding="utf-8-sig")))
    in_scope = [r for r in rows if r["loai"] != "ngoai_pham_vi"]
    out_scope = [r for r in rows if r["loai"] == "ngoai_pham_vi"]

    # ---- 1. Truy xuất: so sánh vector / FULLTEXT / lai ----
    print(f"\n## Truy xuất ({len(in_scope)} câu trong phạm vi, k = {args.k})\n")
    print("| Phương pháp | Hit@1 | Hit@k | MRR |\n|---|---|---|---|")
    retrieval = {}
    for mode in ("vector", "fulltext", "hybrid"):
        hits1 = hitsk = rr = 0.0
        for r in in_scope:
            ids = ranked(args.course, r["cau_hoi"], mode, 20)[: args.k]
            pos = first_hit(ids, db.get_chunks(ids), r["doan_dung"])
            hits1 += pos == 1
            hitsk += pos is not None
            rr += 1 / pos if pos else 0
        n = len(in_scope)
        retrieval[mode] = (hits1 / n, hitsk / n, rr / n)
        print(f"| {mode} | {hits1 / n:.2f} | {hitsk / n:.2f} | {rr / n:.2f} |")

    if args.no_llm:
        return

    # ---- 2. Sinh câu trả lời ----
    print(f"\n## Sinh câu trả lời (LLM: {config.GEMINI_MODEL}, embedding: {config.EMBED_MODEL})\n")
    out_path = HERE / f"ket_qua_{datetime.now():%Y%m%d_%H%M}.csv"
    correct = refused_ok = 0
    latencies = []
    with open(out_path, "w", encoding="utf-8-sig", newline="") as f:
        w = csv.writer(f)
        w.writerow(["loai", "cau_hoi", "tra_loi_duoc", "dung_tu_khoa", "thoi_gian_s", "cau_tra_loi"])
        for r in rows:
            try:
                text, answered, secs = answer(args.course_name, r["cau_hoi"], args.course, 20, 5)
            except Exception as e:  # lỗi từ LLM: ghi nhận và chấm sai, không dừng cả lượt đánh giá
                text, answered, secs = f"LỖI: {e}", None, 0.0
            latencies.append(secs)
            if answered is None:
                ok = False
            elif r["loai"] == "ngoai_pham_vi":
                ok = not answered
                refused_ok += ok
            else:
                keys = [k for k in r["tu_khoa_dap_an"].split("|") if k]
                ok = answered and all(k.lower() in text.lower() for k in keys)
                correct += ok
            w.writerow([r["loai"], r["cau_hoi"], answered, ok, f"{secs:.1f}", text.replace("\n", " ")])
            print(f"- [{'đạt' if ok else 'KHÔNG'}] ({secs:.1f}s) {r['cau_hoi']}")

    print("\n| Chỉ số | Kết quả |\n|---|---|")
    print(f"| Trả lời đúng từ khóa (câu trong phạm vi) | {correct}/{len(in_scope)} = {correct / len(in_scope):.0%} |")
    if out_scope:
        print(f"| Từ chối đúng (câu ngoài phạm vi) | {refused_ok}/{len(out_scope)} = {refused_ok / len(out_scope):.0%} |")
    print(f"| Thời gian trung bình mỗi câu | {sum(latencies) / len(latencies):.1f} s |")
    print(f"| Thời gian trung vị mỗi câu | {statistics.median(latencies):.1f} s |")
    print(f"\nĐã ghi chi tiết: {out_path}")


if __name__ == "__main__":
    main()
