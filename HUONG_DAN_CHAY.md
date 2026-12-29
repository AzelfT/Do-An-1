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
| `deploy-infinityfree.ps1`, `infinityfree/` | Đưa lên mạng: website ở InfinityFree, AI Service ở Vercel (xem cuối tài liệu) |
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
| sv22004002@tlht.test – sv22004008@tlht.test | 22004002–22004008 | 7 sinh viên mẫu phân bổ vào CTDL, CSDL, MMT |

Mã tham gia lớp của ba môn mẫu: `CTDL2026`, `CSDL2026`, `MMT2026`. CSDL có từ trước bản này thì mỗi môn được cấp mã ngẫu nhiên, xem ở mục **Sinh viên** của giảng viên.

## Ai tạo tài khoản, ai vào lớp

| Vai trò | Có tài khoản bằng cách | Vào lớp bằng cách |
|---|---|---|
| Sinh viên | Tự đăng ký, **bắt buộc có mã tham gia lớp và MSSV**; hoặc quản trị viên cấp | Vào lớp ngay khi đăng ký; vào thêm lớp khác bằng mã ở trang **Tổng quan**; hoặc giảng viên thêm theo MSSV/email |
| Giảng viên | Chỉ quản trị viên cấp | Quản trị viên phân công |
| Quản trị viên | Chỉ quản trị viên khác cấp | Xem được mọi môn |

- Giảng viên **không tạo tài khoản**. Họ gửi mã lớp cho sinh viên, đổi mã, đóng lớp, thêm hoặc gỡ sinh viên đã có tài khoản.
- Tài khoản do quản trị viên cấp dùng mật khẩu tạm, hiện ra một lần, và phải đổi ở lần đăng nhập đầu.
- Rời lớp thì sinh viên vẫn xem được hội thoại cũ nhưng không hỏi tiếp được.

Bổ sung vào CSDL đã có: `php artisan db:seed --class=DemoAccountsSeeder`.

## Luồng thử nghiệm

1. Giảng viên > **Sinh viên** > chép mã tham gia hoặc link mời, hoặc dán danh sách MSSV để thêm sinh viên đã có tài khoản.
2. Giảng viên > **Tài liệu** > kéo file PDF/DOCX/PPTX vào, ghi chương, chờ trạng thái **Dùng được**.
3. Mở cửa sổ ẩn danh > **Đăng ký tài khoản mới** > nhập mã lớp `CTDL2026`, MSSV, họ tên, email. Đăng ký xong thấy ngay quyển vở của lớp.
4. Sinh viên > **Hỏi đáp** > chọn môn > đặt câu hỏi. Dưới câu trả lời, khung **Trích từ tài liệu** hiện nguyên văn phần đã dùng; bấm `[1]` hoặc **Xem cả đoạn** để mở đoạn gốc, phần trích được tô dạ quang.
5. Chấm 1–5 sao, ghi góp ý, bấm **Lưu vào sổ tay** hoặc **Gợi ý câu ôn tập** (chỉ trừ lượt khi tạo thành công).
6. Sinh viên > **Học liệu** > **Tóm tắt bằng AI**; **Trắc nghiệm** > tạo đề 3–15 câu, nộp bài, xem giải thích kèm nguồn, **Làm lại đề này** (không tính lượt AI); **Sổ tay** > ghi chú câu trả lời đã lưu.
7. Giảng viên > **Thống kê** > số lượt ở từng mức sao, câu tài liệu chưa có, điểm trắc nghiệm, tải CSV. Chỉ tính lượt của sinh viên.
8. Quản trị viên > **Tổng quan** > danh sách việc cần xử lý; **Tài khoản** > cấp một người hoặc cả lớp từ CSV (`mssv,ho_ten,email`), cấp lại mật khẩu; **Môn học** > tạo môn, phân công giảng viên.

## Quên mật khẩu / email

Mặc định email (xác minh tài khoản, đặt lại mật khẩu) chỉ ghi vào `tro-ly-hoc-tap\storage\logs\laravel.log`. Muốn **gửi thật qua Gmail SMTP**, sửa trong `tro-ly-hoc-tap\.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME`/`MAIL_FROM_ADDRESS` = Gmail gửi, `MAIL_PASSWORD` = App Password 16 ký tự (myaccount.google.com/apppasswords). Sửa `.env` xong chạy `php artisan config:clear`.

Kiểm tra gửi mail (trong thư mục `tro-ly-hoc-tap`):

```
php artisan mail:test ten@vlute.edu.vn
```

Muốn quay lại hộp thư thử nghiệm **Mailpit** (không cần Internet, xem thư tại http://127.0.0.1:8025): đặt `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025` rồi `config:clear`.

Khi đã bật gửi thư thật, tài khoản tự đăng ký phải bấm liên kết xác minh trong email mới dùng được (mở ở máy nào cũng được, hạn 60 phút); nhớ xem thư mục Spam. Khi để mặc định (`MAIL_MAILER=log`), hệ thống bỏ qua bước xác minh vì không có thư nào được gửi đi. Sinh viên quên mật khẩu lúc này thì nhờ quản trị viên bấm **Cấp lại mật khẩu**.

## Chạy test

- Website, trong `tro-ly-hoc-tap`: `php vendor\bin\phpunit` (82 test, dùng SQLite trong bộ nhớ nên không đụng tới CSDL thật).
- AI Service, trong `ai-service`: `.venv\Scripts\pip install pytest`, rồi `.venv\Scripts\python -X utf8 -m pytest` (29 test, không gọi Gemini).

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

## Đưa lên mạng (InfinityFree + Vercel, miễn phí)

| Phần | Đặt ở đâu | Vì sao |
|---|---|---|
| Website Laravel, MySQL, file tài liệu | InfinityFree | Hosting PHP và MySQL miễn phí |
| AI Service (Python) | Vercel | InfinityFree không chạy được Python |

MySQL của InfinityFree chỉ mở cho website, máy ngoài không nối vào được. Vì vậy trên mạng website tự lưu và tự tìm đoạn tài liệu (`CHUNK_STORE=website`), còn AI Service chỉ đọc file, tạo vector và gọi Gemini (`VECTOR_STORE=none`). Cách tìm vẫn là tìm lai theo nghĩa và từ khóa như bản trên máy.

Cần có: đã mở `mo-app.bat` ít nhất một lần trên máy này (để có PHP), Node.js, tài khoản Vercel, tài khoản InfinityFree và Gemini API key.

**Bước 1. Chuẩn bị trên InfinityFree** (https://dash.infinityfree.com)

1. Đăng ký, bấm **Create Account**, chọn một tên miền con miễn phí. Ghi lại **Username** (dạng `if0_12345678`) và **Password** của hosting account.
2. Tên miền con miễn phí có sẵn https, không cần tạo chứng chỉ (có thể phải đợi vài phút đến vài giờ sau khi tạo).
3. Mở **MySQL Databases**, tạo một cơ sở dữ liệu. Ghi lại **MySQL Hostname** và tên đầy đủ (dạng `if0_12345678_tlht`).

**Bước 2. Chạy script** trong thư mục dự án rồi trả lời các câu hỏi (mật khẩu và key không hiện khi dán):

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy-infinityfree.ps1
```

Script deploy AI Service lên Vercel, đóng gói website, tải lên InfinityFree rồi mở trang cài đặt trong trình duyệt. Đợi tới khi trang hiện **Đã cài xong**.

**Bước 3. Thử trên mạng:** đăng nhập quản trị viên, tạo môn, tải một file dưới 4 MB, hỏi thử một câu và chấm sao.

Sửa mã xong muốn đưa lên lại, giữ nguyên dữ liệu và cấu hình: thêm `-ChiCapNhat` vào cuối lệnh trên. Khi thêm trang mới, tránh chữ `chat` và `includes` trong địa chỉ và tên tệp, vì InfinityFree chặn (403).

Đổi Gmail gửi thư xác minh: thêm `-DoiGmail ten@gmail.com` vào cuối lệnh trên, rồi nhập App Password của Gmail đó (tạo tại https://myaccount.google.com/apppasswords). Script thử đăng nhập Gmail trước, sau đó website gửi một thư thử tới chính Gmail đó.

Thêm 3 giảng viên (`gv.csdl`, `gv.mmt`, `gv.oop`) và 7 sinh viên mẫu (`sv22004002` đến `sv22004008`, đuôi `@tlht.test`): thêm `-ThemMau` vào cuối lệnh trên rồi đặt một mật khẩu chung. Ba môn CTDL, CSDL, MMT được tạo kèm với mã lớp ngẫu nhiên. Có thể dùng `-DoiGmail` và `-ThemMau` trong cùng một lệnh.

Khác với bản trên máy: file tối đa 4 MB (giới hạn của Vercel), câu trả lời hiện một lần khi xong, tài liệu được xử lý ngay lúc tải lên. Nếu bỏ qua Gmail thì tài khoản đăng ký bằng mã lớp dùng được ngay, không qua bước xác minh email; quên mật khẩu thì nhờ quản trị viên cấp lại ở mục **Tài khoản**.
