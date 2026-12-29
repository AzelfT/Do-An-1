# Hướng dẫn chạy Trợ lý học tập ảo

| Bạn muốn | Làm theo |
|---|---|
| Chạy trên máy bất kỳ (nên dùng) | [Cách 1: bấm đúp `mo-app.bat`](#cách-1-mở-nhanh-không-cần-laragon) |
| Chạy như trong báo cáo (Laragon, Redis, ChromaDB) | [Cách 2: Laragon](#cách-2-laragon) |

## Cấu trúc thư mục

| Thư mục | Nội dung |
|---|---|
| `tro-ly-hoc-tap/` | Website Laravel 12 (giao diện, đăng nhập, quản lý môn học, tài liệu, hội thoại) |
| `ai-service/` | AI Service Python FastAPI (nạp tài liệu, tìm kiếm lai, gọi Gemini) |
| `mo-app.bat`, `mo-app.ps1` | Mở app trên máy không có Laragon |
| `tai-lieu-mau/` | Tài liệu mẫu để tải lên khi chạy thử |
| `deploy-vercel.ps1` | Triển khai lên Vercel (không bắt buộc, xem cuối tài liệu) |
| `Bao_cao_do_an.docx`, `Thuyet_trinh_do_an.pptx` | Báo cáo và slide thuyết trình |
| `TroLyHocTapAo.mdj` | Sơ đồ StarUML của bản tháng 11/2026 (chưa có 3 bảng mới) |

## Cách 1: mở nhanh, không cần Laragon

Cần có: Windows 10/11 64-bit và Internet. Không cần Laragon, Node.js, PHP hay MySQL.

1. Lấy mã nguồn: `git clone https://github.com/AzelfT/Do-An-1.git`, hoặc trên GitHub chọn **Code** > **Download ZIP** rồi **giải nén** ra một thư mục có đường dẫn **không dấu tiếng Việt**, ví dụ `C:\Do-An-1` (không chạy ngay trong file ZIP).
2. Bấm đúp `mo-app.bat`. Nếu Windows hiện "Windows protected your PC", bấm **More info** > **Run anyway**.
3. App dùng Python 3.12 đến 3.15 bản 64-bit có sẵn trên máy. Nếu máy chưa có, script hỏi rồi tải Python 3.13 (29 MB) từ python.org, cài song song với bản đang có.
4. Lần đầu, dán Gemini API key khi được hỏi (lấy miễn phí tại https://aistudio.google.com/apikey). Bỏ trống thì app vẫn mở nhưng chưa hỏi đáp được.
5. Chờ vài phút: lần đầu script tải PHP và MySQL (khoảng 280 MB) vào thư mục `.cong-cu`, không cài gì vào Windows. Những lần sau mở trong chưa đến nửa phút.
6. Trình duyệt tự mở http://127.0.0.1:8000. Đăng nhập bằng tài khoản mẫu bên dưới.
7. Dùng xong, quay lại cửa sổ đen và nhấn **Enter** để tắt.

Cách này lưu vector trong MySQL và tạo embedding bằng API Gemini nên không phải tải mô hình nặng. Dữ liệu nằm ở `.cong-cu\mysql-data`; xóa thư mục này là mất hết dữ liệu đã nhập.

**Mỗi máy có dữ liệu riêng.** Git chỉ chứa mã nguồn; tài khoản mẫu và môn CTDL được tạo sẵn, còn tài liệu, câu hỏi, số sao và Gemini API key phải nhập lại trên máy mới. Trước buổi báo cáo nên mở thử một lần trên đúng máy đó, tải lên một tài liệu trong `tai-lieu-mau` và hỏi thử.

Lần đầu bị ngắt giữa chừng hoặc báo lỗi thì chỉ cần chạy lại `mo-app.bat`, script làm tiếp phần còn thiếu.

Nếu báo cổng bận: `powershell -ExecutionPolicy Bypass -File .\mo-app.ps1 -CongWeb 8010 -CongAI 8011 -CongDb 3317`

## Cách 2: Laragon

Cần có: Laragon (PHP 8.3, MySQL 8, Redis), Composer (có sẵn trong Laragon), Python 3.12–3.14 bản 64-bit (ChromaDB chưa chạy trên 3.15). Trên máy mới, làm một lần:

1. Tạo liên kết để Laragon nhận website tại http://tro-ly-hoc-tap.test (mở Command Prompt trong thư mục dự án; Laragon ở ổ khác thì sửa đường dẫn):

   ```
   mklink /J C:\laragon\www\tro-ly-hoc-tap "%cd%\tro-ly-hoc-tap"
   ```

2. Mở Laragon, bấm **Start All**, tạo CSDL `tro_ly_hoc_tap` (utf8mb4_unicode_ci).
3. Trong `tro-ly-hoc-tap`: chép `.env.example` thành `.env`, rồi chạy `composer install`, `php artisan key:generate`, `php artisan migrate --seed`.
4. Trong `ai-service`: chép `.env.example` thành `.env`, rồi chạy `py -3.13 -m venv .venv` và `.venv\Scripts\pip install -r requirements-local.txt` (gồm ChromaDB và mô hình embedding cục bộ, tải khá nặng).
5. Đặt **cùng một chuỗi bất kỳ** cho `AI_INTERNAL_KEY` trong `tro-ly-hoc-tap\.env` và `INTERNAL_KEY` trong `ai-service\.env`.
6. Dán Gemini API key vào dòng `GEMINI_API_KEY=` trong `ai-service\.env` (lấy key tại https://aistudio.google.com/apikey).

### Cập nhật từ bản tháng 11/2026

Sao lưu CSDL, rồi chạy một lần:

1. Trong `tro-ly-hoc-tap`: `composer install`, `php artisan migrate`.
2. Trong `ai-service`: `.venv\Scripts\pip install -r requirements-local.txt`.
3. Tắt và mở lại `start-ai-service.bat`, `start-queue-worker.bat`.

Lệnh `migrate` giữ dữ liệu cũ: đánh giá "hữu ích" thành 5 sao, "không hữu ích" thành 1 sao.

### Mỗi lần chạy

1. Mở Laragon, bấm **Start All** (Apache + MySQL).
2. Chạy `start-ai-service.bat` (cửa sổ AI Service, cổng 8001).
3. Chạy `start-queue-worker.bat` (tự bật Redis nếu chưa chạy, rồi xử lý job nạp tài liệu).
4. Mở http://tro-ly-hoc-tap.test

## Tài khoản mẫu (mật khẩu chung: `password`)

| Email | MSSV | Vai trò |
|---|---|---|
| admin@tlht.test | — | Quản trị viên |
| giangvien@tlht.test | — | Giảng viên môn CTDL |
| gv.csdl@tlht.test | — | Giảng viên môn CSDL (TS. Nguyễn Minh Tuấn) |
| gv.mmt@tlht.test | — | Giảng viên môn MMT (ThS. Trần Thị Lan Anh) |
| gv.oop@tlht.test | — | Giảng viên môn CTDL (ThS. Lê Hoàng Nam) |
| sinhvien@tlht.test | 22004001 | Sinh viên mẫu |
| sv22004002@tlht.test – sv22004009@tlht.test | 22004002–22004009 | 8 sinh viên mẫu phân bổ vào CTDL, CSDL, MMT |

Bổ sung vào CSDL đã có: `php artisan db:seed --class=DemoAccountsSeeder`.

## Luồng thử nghiệm

1. Đăng nhập giảng viên > **Tài liệu** > tải file PDF/DOCX/PPTX của môn CTDL > chờ trạng thái **Sẵn sàng** (có thể gắn nhãn chương, tải về, tạm ẩn/hiện).
2. Giảng viên > **Sinh viên** > thêm sinh viên có sẵn theo MSSV/email, tạo nhanh tài khoản SV hoặc import CSV (`mssv,ho_ten,email`).
3. Giảng viên > **Thông báo** > đăng/ghim thông báo nhắc ôn tập cho lớp.
4. Đăng nhập sinh viên > **Hỏi đáp** > chọn môn CTDL > **Hội thoại mới** > đặt câu hỏi (có nút Lưu sổ tay, Sao chép, Thử lại khi lỗi, tìm hội thoại, xuất Markdown).
5. Sinh viên > **Học liệu** > tải file gốc hoặc bấm **Tóm tắt bằng AI**; **Trắc nghiệm** > tạo bộ 3–15 câu trắc nghiệm từ tài liệu, làm bài trực tiếp, xem giải thích kèm nguồn và xuất Markdown; **Sổ tay** > xem và ghi chú lại các câu trả lời đã lưu.
6. Dưới câu trả lời, khung **Trích từ tài liệu** hiện nguyên văn phần đã dùng. Bấm `[1]`, `[2]` hoặc **Xem cả đoạn** để xem đoạn nguồn ở khung bên phải, phần trích được tô vàng.
7. Chấm 1–5 sao, ghi góp ý; bấm **Gợi ý ôn tập** để nhận 3 câu hỏi tiếp theo (chỉ trừ lượt khi tạo thành công).
8. Giảng viên và quản trị viên mở **Thống kê** để xem số lượt ở từng mức sao, tổng token Gemini, điểm trắc nghiệm TB và xuất báo cáo CSV (đánh giá, câu chưa trả lời được, hoạt động & điểm SV).

## Quên mật khẩu / email

Mặc định email (xác minh tài khoản, đặt lại mật khẩu) chỉ ghi vào `tro-ly-hoc-tap\storage\logs\laravel.log`. Muốn **gửi thật qua Gmail SMTP**, sửa trong `tro-ly-hoc-tap\.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`/`MAIL_FROM_ADDRESS` = Gmail gửi, `MAIL_PASSWORD` = App Password 16 ký tự (myaccount.google.com/apppasswords). Sửa `.env` xong chạy `php artisan config:clear`.

Kiểm tra gửi mail (trong thư mục `tro-ly-hoc-tap`):

```
php artisan mail:test ten@vlute.edu.vn
```

Muốn quay lại hộp thư thử nghiệm **Mailpit** (không cần Internet, xem thư tại http://127.0.0.1:8025): đặt `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025` rồi `config:clear`.

Tài khoản tự đăng ký phải bấm liên kết xác minh trong email mới dùng được; nhớ xem thư mục Spam.

## Chạy test

- Website, trong `tro-ly-hoc-tap`: `php vendor\bin\phpunit` (45 test, dùng SQLite trong bộ nhớ nên không đụng tới CSDL thật).
- AI Service, trong `ai-service`: `.venv\Scripts\pip install pytest`, rồi `.venv\Scripts\python -X utf8 -m pytest` (21 test, không gọi Gemini).

## Đánh giá tự động (Chương 5)

Soạn câu hỏi vào `ai-service\eval\cau_hoi_mau.csv` (hoặc file CSV khác cùng cột), rồi chạy trong thư mục `ai-service`:

```
.venv\Scripts\python.exe -X utf8 eval\evaluate.py --course 1 --course-name "Cấu trúc dữ liệu và giải thuật"
```

Thêm `--no-llm` để chỉ đo truy xuất, `--csv duong_dan.csv` để dùng bộ câu hỏi khác. Kết quả chi tiết ghi vào `eval\ket_qua_*.csv`.

## Model Gemini

Mặc định `GEMINI_MODEL=gemini-3.1-flash-lite` (nhanh, khoảng 1–3 giây), tự chuyển sang `GEMINI_FALLBACK_MODELS=gemini-3.6-flash` khi model chính lỗi. Đo tốc độ các model: `.venv\Scripts\python.exe -X utf8 scripts\bench_llm.py gemini-3.1-flash-lite gemini-3.6-flash`.

## Đổi sang mô hình đúng báo cáo

Trong `ai-service\.env`: `EMBED_MODEL=BAAI/bge-m3`, `RERANK_ENABLED=true`, khởi động lại AI Service, rồi bấm **Xử lý lại** cho từng tài liệu (vector của mô hình mới được lưu vào collection riêng).

## Lỗi thường gặp

| Hiện tượng | Cách xử lý |
|---|---|
| `No matching distribution found for onnxruntime` (hoặc `numpy`) | Bản mã nguồn cũ chưa hỗ trợ Python 3.15. Tải ZIP mới nhất, giải nén **đè lên thư mục cũ** (khỏi tải lại PHP, MySQL) rồi chạy lại `mo-app.bat` |
| `mo-app.bat` báo chưa có Python phù hợp | Vào https://www.python.org/downloads/windows, cài Python 3.13 bản **Windows installer (64-bit)** rồi chạy lại |
| Tài liệu đứng ở "Chờ xử lý" | Chưa chạy `start-queue-worker.bat` hoặc Redis chưa bật |
| "Không kết nối được AI Service" | Chưa chạy `start-ai-service.bat` |
| "Chưa khai báo GEMINI_API_KEY" | Dán key vào `ai-service\.env` rồi chạy lại AI Service (hoặc mở lại `mo-app.bat`) |
| Lỗi 401 từ AI Service | `AI_INTERNAL_KEY` (Laravel) và `INTERNAL_KEY` (ai-service) phải giống nhau |
| Sửa giao diện không thấy thay đổi | Cần Node.js: chạy `npm install`, `npm run build` trong `tro-ly-hoc-tap`, rồi commit cả `public/build` để máy khác không phải cài Node.js |
| Không vào được `tro-ly-hoc-tap.test` | Laragon chưa ghi được file hosts: chạy Laragon bằng *Run as administrator* rồi Reload Apache, hoặc tự thêm dòng `127.0.0.1 tro-ly-hoc-tap.test` vào `C:\Windows\System32\drivers\etc\hosts` (mở Notepad bằng quyền admin) |
| Gemini báo 404 / 503 | Model không còn hoặc đang quá tải: đổi `GEMINI_MODEL` trong `ai-service\.env` (đã chạy tốt: `gemini-3.6-flash`, `gemini-3.5-flash`, `gemini-flash-lite-latest`) rồi chạy lại AI Service |

## Đưa lên Vercel (không bắt buộc)

Cần có: Node.js, tài khoản Vercel, tài khoản Aiven (MySQL miễn phí, vì Vercel không có MySQL) và Gemini API key.

**Bước 1. Tạo CSDL trên Aiven**

1. Đăng ký tại https://aiven.io, chọn **Create service** > **MySQL** > gói **Free**, chọn vùng gần Singapore nếu có.
2. Chờ trạng thái **Running**, mở **Overview** > **Connection information**, chép **Service URI** (bắt đầu bằng `mysql://`).

**Bước 2. Chạy script** trong thư mục dự án:

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy-vercel.ps1
```

Script mở trình duyệt để bạn đăng nhập Vercel, rồi hỏi: Service URI, Gemini API key, email và mật khẩu quản trị viên, mật khẩu cho tài khoản mẫu (Enter để bỏ qua), Gmail gửi thư (Enter để bỏ qua). Cuối cùng script in ra địa chỉ website.

**Bước 3. Thử trên mạng:** đăng nhập quản trị viên, tạo môn, gán người dùng, tải một file dưới 4 MB, hỏi thử một câu và chấm sao.

Sửa mã xong muốn đưa lên lại, giữ nguyên cấu hình: thêm `-ChiCapNhat` vào cuối lệnh trên.

Khác với bản trên máy: file tối đa 4 MB, câu trả lời hiện một lần khi xong, tài liệu được xử lý ngay lúc tải lên. Nếu bỏ qua Gmail thì người dùng không tự đăng ký được (không nhận được thư xác minh); quản trị viên tạo tài khoản cho họ ở mục **Người dùng**.

Bản Vercel báo lỗi CSDL sau một thời gian không dùng: vào Aiven xem dịch vụ MySQL còn **Running** không; nếu đã tắt thì bấm **Power on**.
