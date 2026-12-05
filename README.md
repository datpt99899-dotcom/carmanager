# Thủ Đô Car Manager

**Hệ thống quản lý showroom ô tô cũ** — một ERP mini viết bằng PHP + MariaDB, quản lý trọn vòng đời một chiếc xe: *đề xuất mua → kiểm định → duyệt → spa → định giá → đặt cọc → bán (trả góp) → thu công nợ → báo cáo lãi/lỗ*, kèm kiểm soát nội bộ (tách nhiệm vụ, hạn mức duyệt, sổ chỉ thêm, nhật ký).

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB%2FMySQL-InnoDB-003545?logo=mariadb&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952b3?logo=bootstrap&logoColor=white)
![Tests](https://img.shields.io/badge/e2e%20checks-388-brightgreen)
![License](https://img.shields.io/badge/license-MIT-blue)

> **English summary** — A used-car dealership ERP in plain PHP/MariaDB (no framework): purchasing with immutable cost estimates and approval limits, inventory with aging, vehicle documents, reconditioning (approval + acceptance by a third person), pricing with floor price and history, financed sales, receivables/payables, an **append-only ledger** (DB triggers), sale reversals with correct refund routing, role-based access (7 roles, 48 permissions) and audit log. Verified by **388 HTTP end-to-end checks** plus a **105-step vehicle lifecycle scenario**. Vietnamese UI, dark/light theme, one-command launcher for Windows.

<p align="center">
  <img src="docs/screenshots/02-tong-quan.png" alt="Tổng quan" width="92%">
</p>

> Toàn bộ dữ liệu trong ảnh (tên, số điện thoại, giấy tờ, ảnh xe) là **dữ liệu giả lập**.

## Mục lục
- [Tính năng chính](#tính-năng-chính)
- [Quy trình nghiệp vụ](#quy-trình-nghiệp-vụ)
- [Ảnh chụp giao diện](#ảnh-chụp-giao-diện)
- [Công nghệ và kiến trúc](#công-nghệ-và-kiến-trúc)
- [Cài đặt và chạy](#cài-đặt-và-chạy)
- [Tài khoản và phân quyền](#tài-khoản-và-phân-quyền)
- [Kiểm thử](#kiểm-thử)
- [Thiết kế dữ liệu](#thiết-kế-dữ-liệu)
- [Bảo mật](#bảo-mật)
- [Hạn chế và hướng phát triển](#hạn-chế-và-hướng-phát-triển)
- [Về quá trình phát triển](#về-quá-trình-phát-triển)
- [Giấy phép](#giấy-phép)

## Tính năng chính

| Phân hệ | Nổi bật |
|---|---|
| **Tổng quan** | KPI theo quyền (xe tồn, doanh số tháng, tiền cọc, phải thu/phải trả, xe tồn lâu), biểu đồ doanh số 6 tháng, danh sách việc cần xử lý |
| **Kho xe & Tồn kho** | Máy trạng thái tập trung; tuổi tồn theo ngày, nhóm 0–30 / 31–60 / 61–90 / >90 ngày, cảnh báo tồn lâu, xuất CSV (có nhật ký) |
| **Thu mua** | Kiểm định, dự toán **bất biến** (giá mua tối đa, ROI), duyệt theo hạn mức, chi cọc, mua chịu |
| **Giấy tờ & Định giá** | Số giấy tờ lưu đã che bớt, xác minh bởi người khác, chặn lên bán khi thiếu; giá niêm yết / giá sàn / lịch sử giá |
| **Spa & sửa chữa** | Duyệt dự toán vượt hạn mức, nghiệm thu bởi người thứ ba, trả ngay hoặc **ghi nợ gara** |
| **Bán hàng** | Đặt cọc / hủy cọc, bán tiền mặt hoặc **trả góp ngân hàng**, hóa đơn, bàn giao, chốt giá vốn, chặn bán dưới giá sàn |
| **Đảo đơn bán** | Đề xuất ≠ duyệt; **hoàn đúng bên** (khách / ngân hàng); xe về kho; giá vốn gốc giữ nguyên |
| **Tài chính** | Công nợ phải thu/phải trả nhiều đợt, chi phí bán hàng (lập ≠ xác nhận), **sổ giao dịch chỉ thêm**, bút toán đảo |
| **Khách hàng** | Hồ sơ, lịch sử giao dịch, xe đã mua, công nợ |
| **Báo cáo** | Doanh thu, giá vốn, chi phí, lãi/lỗ theo tháng; đối chiếu từng phiếu bán |
| **Quản trị** | Người dùng & vai trò, chính sách có hiệu lực theo ngày, nhật ký hoạt động, giao diện sáng/tối |

Các phân hệ **liên kết hai chiều**: từ xe bấm sang nguồn thu mua, phiếu spa, giao dịch; từ công nợ/sổ giao dịch bấm về chứng từ gốc; từ khách hàng sang lịch sử bán…

## Quy trình nghiệp vụ

<p align="center"><img src="docs/diagrams/quy-trinh.png" alt="Quy trình nghiệp vụ" width="46%"> &nbsp; <img src="docs/diagrams/vong-doi-xe.png" alt="Vòng đời xe" width="50%"></p>

Mỗi bước nhạy cảm (duyệt mua, duyệt dự toán spa, nghiệm thu, xác minh giấy tờ, xác nhận chi phí, duyệt đảo đơn) yêu cầu người thực hiện **khác** người lập. Quy tắc này có thể tắt bằng chính sách khi chỉ có một người dùng.

## Ảnh chụp giao diện

<table>
<tr>
<td width="50%"><img src="docs/screenshots/04-chi-tiet-xe-lien-ket.png" alt="Chi tiết xe"><br><sub>Chi tiết xe: định giá, nguồn thu mua, spa, giao dịch</sub></td>
<td width="50%"><img src="docs/screenshots/05-thu-mua-du-toan.png" alt="Thu mua"><br><sub>Đề xuất mua: dự toán bất biến, ROI, kiểm định</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/07-spa-duyet-nghiem-thu.png" alt="Spa"><br><sub>Spa: duyệt dự toán, nghiệm thu, ghi nợ gara</sub></td>
<td><img src="docs/screenshots/08-ton-kho-tuoi-ton.png" alt="Tồn kho"><br><sub>Tồn kho và tuổi tồn</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/10-cong-no.png" alt="Công nợ"><br><sub>Công nợ phải thu / phải trả</sub></td>
<td><img src="docs/screenshots/13-dao-don-ban.png" alt="Đảo đơn"><br><sub>Đảo đơn bán (đề xuất ≠ duyệt)</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/12-bao-cao.png" alt="Báo cáo"><br><sub>Báo cáo lãi/lỗ theo tháng</sub></td>
<td><img src="docs/screenshots/15-chinh-sach.png" alt="Chính sách"><br><sub>Chính sách có hiệu lực theo ngày</sub></td>
</tr>
<tr>
<td><img src="docs/screenshots/18-giao-dien-sang.png" alt="Giao diện sáng"><br><sub>Chế độ sáng</sub></td>
<td align="center"><img src="docs/screenshots/17-di-dong.png" alt="Di động" width="45%"><br><sub>Giao diện điện thoại</sub></td>
</tr>
</table>

## Công nghệ và kiến trúc

- **PHP 8.0+** (PDO, không dùng framework), **MariaDB/MySQL** (InnoDB: giao dịch, khóa dòng, khóa ngoại, cột sinh tự động, trigger)
- **Bootstrap 5.3**, Bootstrap Icons, Chart.js 4; giao diện tiếng Việt, tối/sáng, responsive
- Windows: `chay.bat` + PowerShell (tự tìm XAMPP, hoặc tải PHP/MariaDB portable)

<p align="center"><img src="docs/diagrams/kien-truc.png" alt="Kiến trúc" width="80%"></p>

```
cars/ purchases/ spa/ transactions/ finance/ customers/ reports/ inventory/ admin/   # trang + bộ xử lý theo phân hệ
config/      # lõi nghiệp vụ: auth, permissions (RBAC), finance, purchase, dot4, reversal, labels
partials/    # khung giao diện dùng chung
database/    # migration 001–010 (chạy lặp lại an toàn) + schema
tools/       # migrate, install, kiemtra_du_lieu, script Windows
tests/       # e2e.php (388 kiểm tra) + vong_doi_xe.py (kịch bản vòng đời 105 bước)
docs/        # tài liệu Word, sơ đồ, ảnh chụp
```

## Cài đặt và chạy

### Windows — một lệnh
1. Tải/giải nén dự án.
2. Bấm đúp **`chay.bat`** (hoặc gõ `chay.bat` trong CMD). Script tự:
   - tìm **XAMPP** ở bất kỳ ổ đĩa nào để dùng PHP và MySQL sẵn có (giữ nguyên dữ liệu); nếu không có thì tự tải PHP và MariaDB portable;
   - tạo/cập nhật cơ sở dữ liệu, tạo tài khoản `admin` (**mật khẩu tạm in một lần**, bắt buộc đổi khi đăng nhập);
   - mở `http://127.0.0.1:8000/`.
3. Lệnh phụ: `chay.bat 8080` (đổi cổng) · `dung.bat` (tắt CSDL) · `kiemtra.bat` / `kiemtra.bat --fix` (kiểm tra/tự sửa dữ liệu).

Chi tiết và xử lý lỗi: [docs/HUONG_DAN_CHAY_WINDOWS.md](docs/HUONG_DAN_CHAY_WINDOWS.md).

### Linux / macOS
```bash
# Yêu cầu: PHP >= 8.0 (pdo_mysql, mbstring, fileinfo) và MariaDB/MySQL đang chạy
export DB_HOST=127.0.0.1 DB_PORT=3306 DB_USER=root DB_PASS=
php tools/migrate.php        # tạo CSDL car_showroom và áp dụng migration
php tools/install.php        # tạo tài khoản admin (mật khẩu tạm in một lần)
php -S 127.0.0.1:8000        # mở http://127.0.0.1:8000
```

### Cấu hình kết nối
Thứ tự ưu tiên: biến môi trường `DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS` → `config/local.php` (không đưa lên git) → mặc định (`127.0.0.1:3307`, `root`, không mật khẩu).
```php
<?php // config/local.php
return ['host' => '127.0.0.1', 'port' => 3306, 'db' => 'car_showroom', 'user' => 'root', 'pass' => '...'];
```
Thông tin showroom (địa chỉ, hotline, email) hiển thị trên hóa đơn và chân trang lấy từ `config/showroom.php` (giá trị mẫu); đặt thông tin thật vào `config/showroom.local.php` (đã nằm trong `.gitignore`):
```php
<?php // config/showroom.local.php
return ['address' => '...', 'phone' => '...', 'email' => '...'];
```
> Cách chạy trên dùng máy chủ tích hợp của PHP, chỉ nghe ở `127.0.0.1` — phù hợp thử nghiệm/nội bộ. Triển khai thật nên dùng Apache/Nginx + PHP-FPM + HTTPS và đặt mật khẩu cho tài khoản CSDL.

## Tài khoản và phân quyền
Sau `install.php` chỉ có tài khoản `admin`; hãy tạo các tài khoản khác ở **Quản trị → Người dùng**. Toàn bộ quyền nằm trong **một bảng** `config/permissions.php` (48 mã quyền × 7 vai trò) — menu, nút bấm và từng trang xử lý đều tra bảng này.

| Vai trò | Nhiệm vụ chính |
|---|---|
| Tổng Giám đốc | Toàn quyền; duyệt mua vượt hạn mức, duyệt đảo đơn, đặt chính sách |
| Quản lý showroom | Duyệt mua trong hạn mức, đổi giá, đề xuất đảo đơn, nghiệm thu spa |
| Nhân viên bán hàng | Khách hàng, đặt cọc, xác nhận bán, chi phí bán hàng |
| Nhân viên thu mua | Đề xuất mua, dự toán, hoàn tất mua, giấy tờ |
| Kỹ thuật viên | Kiểm định, phiếu spa, giấy tờ |
| Kế toán | Chi cọc, thu/trả công nợ, xác nhận chi phí, báo cáo |
| Quản trị hệ thống | Tài khoản, phân quyền, nhật ký, chính sách |

## Kiểm thử

```bash
php tests/e2e.php                                   # 388 kiểm tra (cần MariaDB/MySQL; tự tạo và xóa CSDL thử nghiệm)
python3 tests/vong_doi_xe.py http://127.0.0.1:8099  # kịch bản vòng đời một xe (105 bước) — xem hướng dẫn đầu file
```
- `tests/e2e.php` khởi động máy chủ PHP, đăng nhập từng vai trò và thao tác như người dùng thật: bảo mật (CSRF, XSS, khóa tài khoản), phân quyền, từng nghiệp vụ, tài chính, tính đồng thời, liên kết giữa phân hệ.
- `tests/vong_doi_xe.py` đi một chiếc xe qua toàn bộ quy trình (kể cả đảo đơn khi ngân hàng chưa giải ngân, spa ghi nợ gara) và đối soát sổ – báo cáo – tồn kho. Kịch bản này từng phát hiện các lỗi liên phân hệ mà test từng chức năng bỏ sót (xem [CHANGELOG](CHANGELOG.md), mục 4.4–4.5).
- Workflow CI mẫu: [.github/workflows/ci.yml](.github/workflows/ci.yml) (kiểm tra cú pháp + chạy e2e với MariaDB).

## Thiết kế dữ liệu
22 bảng, 47 khóa ngoại, 4 trigger. Nguyên tắc chính: **sổ chỉ thêm** (trigger chặn sửa/xóa `giaodichtaichinh`, `nhatky_hethong`; sửa sai bằng bút toán đảo), **chụp số liệu lúc giao dịch** (giá vốn chốt khi bán, dự toán mua bất biến), **chống trùng bằng ràng buộc** (mỗi xe một phiếu cọc/bán hiệu lực), **chính sách có phiên bản theo ngày**, mọi thao tác ghi trong **giao dịch + khóa dòng**.

<p align="center"><img src="docs/diagrams/erd-xe.png" alt="ERD xe" width="48%"> &nbsp; <img src="docs/diagrams/erd-tai-chinh.png" alt="ERD tài chính" width="48%"></p>

## Bảo mật
Khóa tài khoản sau 5 lần sai · cookie `HttpOnly` + `SameSite` · mã CSRF cho mọi thao tác ghi · câu lệnh chuẩn bị (chống SQL injection) · escape đầu ra (chống XSS) · kiểm tra MIME thật khi tải ảnh · kiểm tra quyền ở từng trang xử lý · số giấy tờ xe chỉ lưu 4 ký tự cuối · xuất CSV chống chèn công thức. Chi tiết: mục 7 trong [tài liệu dự án](docs/Thu-Do-Car-Tai-lieu-du-an.docx).

## Hạn chế và hướng phát triển
- Chưa có CRM đầy đủ; hãng/dòng xe là chữ tự do (chưa có bảng danh mục).
- Đổi giá do Quản lý/Giám đốc thực hiện trực tiếp (có lý do + lịch sử), chưa có luồng đề xuất–duyệt riêng.
- Hoàn tiền khi đảo đơn ghi nhận ngay lúc duyệt, chưa có bước kế toán xác nhận chuyển tiền; chưa phân bổ một khoản thanh toán cho nhiều công nợ.
- Một showroom/một cơ sở dữ liệu; chưa đóng gói Docker; chưa có thông báo email/SMS.
- Các script Windows được kiểm tra thủ công (bộ test tự động chạy trên Linux).

**Hướng phát triển:** danh mục xe, CRM, đối soát ngân hàng, xuất Excel/PDF, Docker, thông báo, dự báo thời gian bán/giá hợp lý từ dữ liệu lịch sử.

## Về quá trình phát triển
Một phần mã nguồn và tài liệu được tạo với sự hỗ trợ của công cụ AI (Claude, Anthropic); toàn bộ được rà soát và kiểm thử bằng bộ test tự động đi kèm.

## Giấy phép
Mã nguồn phát hành theo [MIT License](LICENSE). Logo/nhận diện "Thủ Đô Car" (`assets/img/logo-thudocar.png`) là tài sản thương hiệu của chủ sở hữu và **không** thuộc giấy phép MIT; hãy thay bằng logo của bạn nếu dùng lại.
