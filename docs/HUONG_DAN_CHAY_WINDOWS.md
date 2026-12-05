# Chạy Thủ Đô Car Manager bằng CMD (không cần mở XAMPP)

## Chạy nhanh nhất
1. Giải nén dự án vào một thư mục bất kỳ (ví dụ `D:\thudocar`).
2. **Bấm đúp `chay.bat`** (hoặc mở CMD trong thư mục đó và gõ `chay.bat`).
3. Trình duyệt tự mở `http://127.0.0.1:8000/`. Lần đầu sẽ in **mật khẩu tạm của tài khoản `admin`** trong cửa sổ CMD (chỉ hiện một lần, hệ thống bắt đổi ngay khi đăng nhập).

Đổi cổng web: `chay.bat 8080`. Dừng web: đóng cửa sổ hoặc nhấn `Ctrl+C`. Tắt luôn cơ sở dữ liệu: chạy `dung.bat`.

## `chay.bat` tự làm gì
| Bước | Việc |
|---|---|
| 1 | Tìm PHP (`runtime\php`, PHP trong PATH, hoặc `C:\xampp\php`). Không có hoặc thiếu `pdo_mysql`/`mbstring` thì tự tải **PHP portable** vào `runtime\php` |
| 2 | Tìm MySQL/MariaDB: đang chạy ở cổng 3307/3306 thì dùng luôn; có **XAMPP** thì tự bật `mysqld` của XAMPP (giữ nguyên dữ liệu cũ, không cần mở XAMPP Control Panel); không có gì thì tự tải **MariaDB portable** (khoảng 100 MB, chỉ lần đầu) và chạy ở cổng 3307 |
| 3 | `php tools\migrate.php` (tự tạo CSDL `car_showroom` và cập nhật bảng, gồm migration đợt 4) rồi `php tools\install.php` (tạo `admin` nếu chưa có) |
| 4 | Mở trình duyệt và chạy `php -S 127.0.0.1:8000` |

Mọi thứ tải về nằm trong thư mục `runtime\` (xóa thư mục này là gỡ sạch). Máy cần Windows 10/11 và Internet **ở lần chạy đầu** nếu chưa có PHP/MariaDB.

## Nếu gặp lỗi
- **Tải tự động không được** (mạng chặn, link đổi): tải thủ công rồi đặt đúng tên và chạy lại `chay.bat`:
  - PHP 8.x **NTS x64** từ windows.php.net → `runtime\php.zip`
  - MariaDB 10.11 **winx64 zip** từ mariadb.org → `runtime\mariadb.zip`
  
  Link tải nằm đầu file `tools\windows_setup.ps1`, sửa ở đó nếu link đổi.
- **Thiếu `VCRUNTIME140.dll`**: cài *Microsoft Visual C++ Redistributable 2015–2022 (x64)*.
- **Cổng 8000 đã bị dùng**: `chay.bat 8081`.
- **Dùng tài khoản MySQL khác** (có mật khẩu): tạo `config\local.php` như hướng dẫn trong `config\db.php`; khi có file này `chay.bat` không ép cổng CSDL.
- **MariaDB portable không lên**: xóa thư mục `runtime\mariadb-data` rồi chạy lại.

## Lưu ý bảo mật
Cách chạy này chỉ nghe ở `127.0.0.1` (chỉ máy bạn truy cập được) và dùng máy chủ tích hợp của PHP, **phù hợp dùng thử/nội bộ trên một máy**. Triển khai thật cho nhiều người nên dùng Apache/Nginx + PHP-FPM (các file `.htaccess` chỉ có tác dụng với Apache).

## Kiểm tra / sửa dữ liệu
- `kiemtra.bat` — báo cáo: đang nối CSDL nào, số dòng từng bảng, trạng thái/vai trò sai mã, xe lệch trạng thái, tài khoản thiếu hồ sơ nhân viên.
- `kiemtra.bat --fix` — tự sửa những giá trị nhận ra chắc chắn (vd "Sẵn sàng bán" → `READY`), tạo hồ sơ nhân viên còn thiếu, tính lại giá vốn.
- Nếu **số dòng ở mục 1 khác dữ liệu bạn nhớ đã nhập** thì ứng dụng đang nối nhầm CSDL/cổng (xem `runtime\dbport.txt` và `config\local.php`).

## Lỗi "Access denied for user 'root'" / chạy nhầm cổng
`chay.bat` chọn cơ sở dữ liệu theo thứ tự: (1) cổng ứng dụng muốn dùng (mặc định **3307**, hoặc cổng trong `config\local.php`) → (2) **XAMPP** (tự tìm ở bất kỳ ổ đĩa nào, dùng luôn PHP + MySQL của XAMPP và tự bật `mysqld` nếu chưa chạy) → (3) máy chủ khác đang chạy ở cổng 3307/3306, **chỉ dùng nếu đăng nhập được** → (4) tự tải MariaDB portable.
- Nếu có MySQL ở cổng bạn muốn nhưng **từ chối tài khoản**, `chay.bat` dừng và in hướng dẫn: tạo `config\local.php`:
  ```php
  <?php return ['host'=>'127.0.0.1','port'=>3307,'db'=>'car_showroom','user'=>'root','pass'=>'MAT_KHAU_CUA_BAN'];
  ```
- Dữ liệu cũ của bạn nằm trong MySQL của XAMPP: mở **XAMPP Control Panel → Start MySQL** (cổng 3307) rồi chạy `chay.bat`, hoặc để `chay.bat` tự bật.
