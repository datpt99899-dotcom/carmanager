# Hướng dẫn Sao lưu & Khôi phục dữ liệu — Thủ Đô Car Manager

Hệ thống hỗ trợ sao lưu trọn gói **Cơ sở dữ liệu (`car_showroom`, gồm cả bảng, dữ liệu và trigger)** cùng **toàn bộ ảnh xe (`uploads/cars/`)** vào thư mục `backups/` (có mã kiểm tra toàn vẹn `SHA-256` và tự động xoay vòng giữ 14 bản gần nhất).

---

## 1. Sao lưu thủ công (1 chạm)

Nhấp đúp vào tệp **`saoluu.bat`** ở thư mục gốc dự án (hoặc chạy trên dòng lệnh):

```cmd
saoluu.bat
```

Mỗi lần chạy sẽ tạo một thư mục dạng `backups\YYYYMMDD_HHMMSS\` gồm:
- `database.sql` — bản sao lưu đầy đủ toàn bộ bảng, dữ liệu và trigger.
- `uploads_cars.zip` (hoặc thư mục `uploads_cars\`) — toàn bộ ảnh xe đã tải lên.
- `manifest.json` — thống kê số dòng từng bảng và mã băm `SHA-256` để kiểm tra tính toàn vẹn.

> **Khuyến nghị an toàn:** Định kỳ mỗi tuần sao chép thư mục `backups\` sang ổ đĩa khác, USB hoặc Google Drive để phòng trường hợp hỏng ổ cứng máy chủ.

---

## 2. Đặt lịch sao lưu tự động hằng ngày (Windows Task Scheduler)

Mở **Command Prompt (Run as Administrator)** và chạy đúng 1 lệnh sau để máy tự sao lưu mỗi ngày lúc **22:00**:

```cmd
schtasks /Create /SC DAILY /TN "ThuDoCar_AutoBackup" /TR "\"d:\thudocar-manager\saoluu.bat\" --silent" /ST 22:00 /F
```

- Kiểm tra lịch đã tạo: `schtasks /Query /TN "ThuDoCar_AutoBackup"`
- Chạy thử ngay lập tức: `schtasks /Run /TN "ThuDoCar_AutoBackup"`
- Hủy lịch nếu không cần nữa: `schtasks /Delete /TN "ThuDoCar_AutoBackup" /F`

---

## 3. Khôi phục dữ liệu khi gặp sự cố

1. Đảm bảo MySQL/MariaDB đang chạy (mở `chay.bat` hoặc XAMPP Control Panel).
2. Nhấp đúp vào **`khoiphuc.bat`**.
3. Màn hình sẽ liệt kê danh sách các bản sao lưu kèm ngày giờ, số bảng và số ảnh.
4. Nhập tên thư mục bản sao lưu muốn khôi phục (ví dụ `20261206_220000`) rồi nhấn **Enter**.
5. Công cụ sẽ tự động:
   - Kiểm tra mã `SHA-256` của tệp `database.sql` (dừng ngay nếu tệp bị hỏng).
   - Tạo **1 bản sao lưu an toàn hiện trạng (`_pre_restore`)** trước khi ghi đè.
   - Khôi phục toàn bộ CSDL và ảnh xe.
   - Chạy `tools/kiemtra_du_lieu.php` để xác nhận dữ liệu toàn vẹn 100%.

---

## 4. Lưu ý bảo mật tài khoản CSDL & mật khẩu

- Ứng dụng kết nối CSDL bằng tài khoản riêng **`car_app`** (chỉ có quyền thao tác trên CSDL `car_showroom`, không dùng `root`), thông tin lưu tại `config/local.php` (không đưa lên Git).
- Nếu cần xoay mật khẩu tài khoản CSDL `car_app` hoặc bắt buộc toàn bộ nhân viên đổi mật khẩu mạnh ở lần đăng nhập kế tiếp, chạy:
  ```cmd
  d:\php\php\php.exe tools\setup_db_user.php --force-pw-reset
  ```
