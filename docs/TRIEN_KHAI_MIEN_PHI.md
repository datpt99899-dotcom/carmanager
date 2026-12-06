# Hướng dẫn triển khai dùng thật **MIỄN PHÍ 100%** — Thủ Đô Car Manager

Bạn không cần mua hosting hay tên miền ngay. Máy tính tại showroom (`d:\thudocar-manager`) có thể làm máy chủ chạy thật cho toàn bộ nhân viên theo 2 cách hoàn toàn miễn phí dưới đây.

---

## Cách 1: Dùng chung trong mạng Wi-Fi showroom (Khuyên dùng hằng ngày)

Phù hợp cho mọi máy tính, laptop, điện thoại đang bắt chung Wi-Fi showroom — **tốc độ cực nhanh, miễn phí 100%, dữ liệu nằm ngay tại showroom**.

### Bước 1 — Mở cổng Firewall đúng 1 lần duy nhất
Mở **Command Prompt (Run as Administrator)** và chạy:
```cmd
netsh advfirewall firewall add rule name="ThuDoCar 8000" dir=in action=allow protocol=TCP localport=8000
```

### Bước 2 — Khởi chạy hệ thống
Nhấp đúp vào tệp **`chay_showroom.bat`** ở thư mục gốc `d:\thudocar-manager`.

Màn hình sẽ tự động hiện địa chỉ Wi-Fi của máy chủ (ví dụ hiện tại trên máy bạn là **`http://192.168.1.137:8000/`**):
- Trên máy chủ: mở `http://127.0.0.1:8000/`
- Trên điện thoại / laptop của Sales, Kỹ thuật, Kế toán, Giám đốc: mở trình duyệt nhập `http://192.168.1.137:8000/`

> **Mẹo để địa chỉ IP không bị đổi mỗi ngày:** Vào trang quản trị Router Wi-Fi showroom (thường là `192.168.1.1`) → mục **DHCP Reservation / Static IP** → gắn cố định IP `192.168.1.137` cho máy tính showroom.

---

## Cách 2: Truy cập từ ngoài đường qua 4G / ở nhà bằng **HTTPS miễn phí** (Cloudflare Tunnel)

Khi Giám đốc hoặc Sales đi gặp khách bên ngoài cần xem kho xe, tạo phiếu cọc từ xa:

1. Đảm bảo **`chay_showroom.bat`** đang chạy.
2. Nhấp đúp vào **`mo_online_mienphi.bat`**.
3. Lần đầu chạy, script sẽ tự tải `cloudflared.exe` chính thức của Cloudflare vào `runtime\cloudflared.exe` (~35MB).
4. Sau 3–5 giây, màn hình hiện đường dẫn HTTPS dạng:
   ```text
   https://ten-ngau-nhien.trycloudflare.com
   ```
5. Gửi đường dẫn đó cho nhân viên/Giám đốc mở trực tiếp trên điện thoại 4G (có sẵn ổ khóa HTTPS, **không cần mở port modem**). Khi tắt cửa sổ `mo_online_mienphi.bat`, đường dẫn tự đóng để bảo mật.

---

## Cách 3: Dùng Apache có sẵn trong `d:\php\apache` (khi nhiều nhân viên bấm cùng lúc)

Nếu showroom có từ 5–10 người thao tác đồng thời liên tục, bạn nên chạy bằng **Apache** có sẵn trong `d:\php` thay cho `php -S`:

1. Mở tệp `d:\php\apache\conf\extra\httpd-vhosts.conf` và thêm vào cuối tệp:
   ```apache
   Listen 8000
   <VirtualHost *:8000>
       DocumentRoot "d:/thudocar-manager"
       <Directory "d:/thudocar-manager">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
2. Mở **XAMPP Control Panel** (`d:\php\xampp-control.exe`) → bấm **Start** cho cả **Apache** và **MySQL** (có thể tích ô **Svc** để tự chạy ngầm mỗi khi bật máy tính).
3. Mọi người truy cập `http://192.168.1.137:8000/` (và vẫn dùng được `mo_online_mienphi.bat` bình thường!).

---

## Checklist 3 phút trước khi bàn giao cho nhân viên dùng thật

1. **Đổi mật khẩu mạnh cho 7 tài khoản:** Hệ thống đã bật sẵn bắt buộc đổi mật khẩu ở lần đăng nhập kế tiếp (nhập mật khẩu tạm `111111` rồi tự đặt mật khẩu mới ≥ 10 ký tự cho từng nhân viên).
2. **Bật tự động sao lưu hằng ngày lúc 22:00:** Mở **Command Prompt (Run as Administrator)** chạy đúng 1 lệnh:
   ```cmd
   schtasks /Create /SC DAILY /TN "ThuDoCar_AutoBackup" /TR "\"d:\thudocar-manager\saoluu.bat\" --silent" /ST 22:00 /F
   ```
3. **Đồng bộ thư mục `backups\` lên Google Drive (miễn phí 15GB):** Cài Google Drive for Desktop và chọn sao lưu thư mục `d:\thudocar-manager\backups` để dù hỏng máy tính vẫn khôi phục nguyên vẹn 100% dữ liệu bằng `khoiphuc.bat`.
