# Nhật ký thay đổi (Changelog)

Các đợt nâng cấp của dự án, mới nhất ở cuối.


Mọi mục dưới đây đều được kiểm chứng bằng `tests/e2e.php` (268 kiểm tra qua HTTP thật, MySQL 8) và bằng việc nâng cấp thử một CSDL cũ có dữ liệu.

## A. Bảo mật
| # | Chưa hợp lý ở bản cũ | Đã sửa |
|---|---|---|
| 1 | Phân quyền chỉ **ẩn menu**; các trang xe/khách/giao dịch/báo cáo chỉ kiểm tra "đã đăng nhập" nên ai cũng gõ thẳng URL được | Mọi trang kiểm quyền qua `config/permissions.php`; quyền đọc lại từ CSDL ở mỗi request (khóa/đổi vai trò có hiệu lực ngay) |
| 2 | Ai cũng tự đăng ký tài khoản (kết hợp lỗi 1 → xóa được xe, đặt cọc, bán) | Đóng đăng ký công khai; quản trị viên cấp tài khoản ở menu **Người dùng** |
| 3 | Xóa xe/khách bằng **link GET**; không có CSRF ở bất kỳ form nào | Xóa bằng POST; mọi form ghi có CSRF token |
| 4 | `auth/seed.php` công khai và in `admin/123456`; hash trong `schema.sql` thậm chí không khớp 123456 | Gỡ `seed.php`; `tools/install.php` tạo admin mật khẩu ngẫu nhiên; mật khẩu yếu cũ bị bắt đổi ngay |
| 5 | Không chống dò mật khẩu, không đổi mã phiên khi đăng nhập, phiên không hết hạn, thông báo lộ tài khoản có tồn tại | Khóa tạm 15' sau 5 lần sai, đổi mã phiên, hết phiên sau 30' không hoạt động, cookie HttpOnly/SameSite, thông báo lỗi chung, mật khẩu ≥ 10 ký tự |
| 6 | Tải ảnh chỉ kiểm đuôi tệp | Kiểm nội dung thật (finfo + getimagesize), tên ngẫu nhiên, `uploads/.htaccess` cấm chạy PHP |
| 7 | **XSS**: thông báo hiện bằng `innerHTML`, mà thông báo có thể chứa biển số/tên do người dùng nhập | Dùng `textContent`; dữ liệu trong script được mã hóa an toàn |
| 8 | `config/`, `database/`, `tools/` truy cập được từ web (Apache) | `.htaccess` chặn |
| 9 | Nhân viên bán hàng xem được **giá vốn** | Giá vốn chỉ hiện cho giám đốc, kế toán, admin |
| 10 | Không có nhật ký thao tác | Bảng `nhatky_hethong` chỉ-thêm (DB chặn sửa/xóa bằng trigger); xem ở menu **Nhật ký** |

## B. Logic nghiệp vụ
| # | Chưa hợp lý ở bản cũ | Đã sửa |
|---|---|---|
| 11 | Cả hai file schema đều hỏng: `schema.sql` thiếu cột `phieuban.ngayban` (bán xe lỗi **im lặng**); `database/schema.sql` nạp ra 0 bảng | Một nguồn duy nhất: migration + `schema.sql` sinh tự động (đã thử nhập) |
| 12 | `money()` **cắt phần dư**: 25.500.000 hiện "25 triệu" (cả trên hóa đơn in và báo cáo lợi nhuận) | Chỉ rút gọn khi tròn đúng, ngược lại in đầy đủ `25.500.000 đ` |
| 13 | Form xe cho **client tự gửi** `trangthai`, `giavon`, `tongchiphi_spa` | Bỏ hẳn; trạng thái đổi qua luồng nghiệp vụ, giá vốn do hệ thống tính |
| 14 | Giá vốn cộng cả phiếu spa **chưa làm xong** | Chỉ tính spa đã hoàn tất; lúc bán chụp lại giá vốn (lợi nhuận đã chốt không đổi về sau) |
| 15 | Bán xe ghi THU **toàn bộ giá bán** dù đã THU cọc trước đó ⇒ cọc bị tính hai lần trong sổ | THU phần còn lại = giá bán − cọc |
| 16 | Mỗi lần lưu phiếu spa **xóa rồi ghi lại** dòng CHI, và ghi cả khi mới dự kiến | Ghi sổ đúng một lần khi hoàn tất; phiếu hoàn tất/hủy bị khóa |
| 17 | Sửa phiếu spa cho phép **đổi xe** nhưng không tính lại giá vốn xe cũ | Không cho đổi xe của phiếu đã tạo |
| 18 | **Không có cách hủy cọc**: khách đổi ý thì xe kẹt "Đã cọc" mãi; `UNIQUE(maxe)` khiến mỗi xe chỉ có một phiếu suốt đời | Thêm **Hủy cọc** (hoàn cọc ⇒ ghi CHI / tịch thu ⇒ không phát sinh dòng tiền); một xe chỉ có một phiếu *đang hiệu lực* |
| 19 | Cọc có thể lớn hơn giá; giá bán chốt có thể thấp hơn tiền đã cọc; giá trống bị gán 0,01 | Kiểm tra đầy đủ, báo lỗi rõ |
| 20 | Giao dịch lỗi bị **nuốt im lặng**; tài khoản không có hồ sơ nhân viên làm mọi giao dịch hỏng | Báo lỗi cụ thể; migration tạo hồ sơ nhân viên còn thiếu; mọi tài khoản mới có hồ sơ |
| 21 | Hóa đơn tìm giao dịch bằng so khớp chuỗi tiếng Việt; ai đăng nhập cũng in được | Dùng cột `loai_nghiepvu`; in hóa đơn cần quyền |
| 22 | Xóa xe/khách đã phát sinh giao dịch → lỗi ràng buộc thô | Chặn kèm lý do rõ |
| 23 | Trạng thái xe đổi rải rác nhiều nơi, nhiều chỗ không ghi lịch sử | Một hàm duy nhất `car_set_status()` với bảng chuyển hợp lệ; luôn ghi lịch sử + nhật ký |
| 24 | Hai nhân viên cùng đặt cọc một xe | Khóa dòng + ràng buộc duy nhất ⇒ chỉ một người thắng (đã thử song song) |
| 25 | Thiếu kiểm tra dữ liệu (năm sản xuất, SĐT, CCCD, giá âm…) | Đã bổ sung; trùng biển số/số khung/CCCD báo lỗi thân thiện thay vì lỗi 500 |

## C. Dữ liệu cũ cần người xem (migration chỉ đánh dấu, KHÔNG tự sửa số tiền)
- Các dòng THU bán xe cũ đã gồm tiền cọc ⇒ sổ giao dịch **thu thừa** (migration in tổng số). Đã gắn `loai_nghiepvu='THU_BAN_CU'`; phiếu thu in ra vẫn hiển thị đúng phần khách trả thêm. **Nhờ kế toán xác nhận cách đối soát.**
- Giá vốn của xe có phiếu spa chưa hoàn tất được tính lại theo quy tắc mới (từng xe ghi ở nhật ký `DIEU_CHINH_GIA_VON`).
- Ngày bán / ngày hoàn tất spa của dữ liệu cũ không có sẵn nên được điền bằng ngày tạo / ngày chạy migration.

## D. Cần bạn quyết (mình chưa tự ý đổi)
1. **Admin đang kiêm mọi nghiệp vụ** (như bản cũ). Nên tách quản trị hệ thống khỏi nghiệp vụ; muốn đổi chỉ cần sửa `config/permissions.php`.
2. **Vay ngân hàng**: cột `nganhang_hotro` không có form nhập, `trangthaivay` là chữ tự do, và hình thức "loan" vẫn coi như thu đủ phần còn lại ngay. Cần mô hình công nợ phải thu ngân hàng.
3. **Thu mua**: bảng `phieunhap` không có trang nào dùng, xe được nhập thẳng kèm giá mua. Chưa có đề xuất mua → kiểm định → duyệt → chi tiền.
4. **Tịch thu cọc** hiện do giám đốc/kế toán/admin tự quyết. Có cần người thứ hai duyệt không?
5. **Chi phí bán hàng** (hoa hồng, giao xe) chưa được ghi nhận nên lợi nhuận chưa trừ các khoản này.
6. Đăng xuất vẫn bằng link GET (rủi ro thấp, chưa đổi để không phá giao diện).


---

# Đợt 2 – Quy trình thu mua

## E. Đã làm
- **Thu mua trên chính bảng `phieunhap`** (trước đây không có trang nào dùng): đề xuất → kiểm định kỹ thuật → dự toán (phiên bản bất biến) → trình duyệt → duyệt/từ chối/yêu cầu bổ sung → chi cọc → hoàn tất mua → xe vào kho. Bảng mới: `phienban_dexuat`, `kiemdinh_xe`, `hangmuc_kiemdinh`, `chinhsach_hieuluc`. Phiếu nhập cũ tự chuyển thành "Hoàn tất".
- **Chính sách trong CSDL** (hạn mức duyệt, số ngày hiệu lực, tách nhiệm vụ) có phiên bản theo ngày, sửa ở **Quản trị → Chính sách**.
- **Vai trò Quản lý** (`quanly`) với hạn mức duyệt; Tổng Giám đốc duyệt không giới hạn.
- Công thức giá mua tối đa và ROI khớp đúng kịch bản trong tài liệu thiết kế (560 − 15 − 5 − 0 − 40 = 500 triệu; lợi nhuận gộp 45 triệu, ROI 45/515 = 8,74%, sau chi phí bán 40 triệu).

## F. Những chỗ chưa hợp lý tìm thấy thêm và đã sửa
| # | Vấn đề | Đã sửa |
|---|---|---|
| 26 | Nhập xe trực tiếp kèm giá mua **không qua duyệt**: nhân viên thu mua tự nhập giá, vòng qua mọi kiểm soát | Thêm xe trực tiếp chỉ còn là "Nhập xe tồn" cho Giám đốc/Quản lý/Admin; thu mua phải đi qua đề xuất |
| 27 | Một xe chỉ có đúng một phiếu nhập suốt đời (`UNIQUE(maxe)`) | Chỉ một đề xuất *đang xử lý* trên mỗi xe; xe bị "Không mua" có thể mở lại |
| 28 | Xe chưa mua xong vẫn đặt cọc bán/mở spa/sửa giá mua được | Xe `Đề xuất mua`/`Chờ mua`/`Không mua` bị khóa khỏi bán hàng, spa và sửa giá mua |
| 29 | Thông báo lỗi "Vui lòng nhập lý do (`$min`–255 ký tự)" in ra rỗng: PHP đọc dấu gạch dài thành một phần tên biến | Sửa; đã quét toàn dự án không còn mẫu tương tự |
| 30 | Giao diện cũ **ẩn tiêu đề đầu trang** bằng CSS nên nút ("Tạo đề xuất mua", "Sửa", "Danh sách") đặt trong tiêu đề của trang mới cũng bị ẩn | Trang mới dùng lớp `page-head` riêng |
| 31 | Thêm mục menu làm thanh menu **tràn ngang** (nút Đăng xuất nằm ngoài thanh) | Gom "Chính sách/Người dùng/Nhật ký" vào menu thả xuống "Quản trị", thu gọn khoảng cách; đã đo vừa khít từ 992 đến 1920px |
| 32 | Bảng kiểm định tràn khỏi khung trên điện thoại, kéo cả trang rộng ra | Bọc vùng cuộn ngang; đã đo 14 trang ở 390px/768px không còn tràn |
| 33 | Xe chưa có giá hiển thị "0" màu đỏ; xe chưa mua hiện "Giá vốn: 0"; tệp ảnh mất thì hiện ảnh hỏng | Hiển thị "Chưa định giá", ẩn giá vốn của xe chưa mua, tự dùng ảnh mặc định |

## G. Đơn giản hóa so với thiết kế v3 (nói rõ để bạn quyết có cần thêm không)
1. Thông tin chủ xe lưu ngay trên đề xuất, chưa có bảng "người bán" dùng lại cho nhiều lần mua.
2. Giấy tờ xe chỉ ghi "hình thức giấy tờ", chưa có danh mục giấy tờ bắt buộc/đã nhận.
3. **Chưa có công nợ phải trả**: phần tiền còn lại được ghi chi ngay khi hoàn tất mua (không thể "mua chịu").
4. Duyệt một cấp, phân theo hạn mức; chưa có chuỗi nhiều cấp.
5. Kiểm định chưa đính kèm ảnh/tệp.

## H. Cần bạn quyết / chưa làm
- **Hạn mức duyệt 300 triệu là số tạm** (cảnh báo hiện ở trang Chính sách): hãy đặt số thật.
- **Chi phí bán hàng** (hoa hồng, giao xe) vẫn chưa được ghi nhận: để đợt sau cùng với vay ngân hàng (công nợ phải thu ngân hàng).
- Có muốn thêm công nợ phải trả người bán (mục G.3) không?


---

# Đợt 3 – Tài chính

## I. Đã làm
- **Công nợ phải thu (ngân hàng giải ngân)** cho xe bán trả góp: bảng `congno`, hạn giải ngân, ghi nhận từng đợt, quá hạn được gắn cờ.
- **Công nợ phải trả (mua chịu)**: hoàn tất mua cho phép trả ngay một phần; phần còn nợ chủ xe thành công nợ có hạn.
- **Chi phí bán hàng** (hoa hồng, quảng cáo, giao xe, khác): lập → kế toán xác nhận (khác người lập) → ghi sổ → trừ vào lãi/lỗ trong báo cáo.
- **Sổ giao dịch chỉ thêm** (DB chặn sửa/xóa) và **bút toán đảo** cho thu/trả công nợ và chi phí bán hàng; trang **Sổ giao dịch** để xem và lọc.
- Báo cáo trừ chi phí bán hàng; hiển thị công nợ hiện tại. Quyền mới: `congno.*`, `cpb.*`, `tc.*` (xem `config/permissions.php`).

## J. Những chỗ chưa hợp lý tìm thấy thêm và đã sửa
| # | Vấn đề | Đã sửa |
|---|---|---|
| 34 | Phiếu cọc ghi **tiền cọc khách đã nộp với hình thức "Trả góp"** (hình thức dự kiến cho phần còn lại bị dùng nhầm làm hình thức nhận tiền) | Tách "Cọc nhận bằng" (tiền mặt/chuyển khoản) khỏi "Dự kiến thanh toán phần còn lại"; hoàn cọc theo đúng hình thức đã nhận |
| 35 | Cho **xác nhận bán trả góp khi ngân hàng chưa duyệt, thậm chí đã từ chối** | Chỉ bán trả góp khi trạng thái vay = Đã duyệt; bắt buộc tên ngân hàng, số tiền vay (≤ phần còn lại sau cọc) và hạn giải ngân |
| 36 | Bán trả góp vẫn **ghi thu đủ số tiền còn lại** dù ngân hàng chưa giải ngân (sổ báo thu tiền chưa có) | Phần ngân hàng giải ngân là công nợ phải thu; chỉ ghi thu khi kế toán ghi nhận giải ngân thực tế |
| 37 | Sổ giao dịch **sửa/xóa được** (bản cũ từng xóa rồi ghi lại dòng chi phí spa) | DB chặn UPDATE/DELETE; sửa sai bằng bút toán đảo, mỗi dòng đảo đúng một lần (ràng buộc duy nhất) |
| 38 | Lợi nhuận **không trừ chi phí bán hàng** (không có chỗ ghi) | Có chi phí bán hàng được xác nhận và báo cáo đã trừ |
| 39 | Mua xe luôn phải trả **đủ ngay**, không thể mua chịu | Có công nợ phải trả người bán |
| 40 | Thêm menu "Tài chính" lại làm menu tràn ở màn hình hẹp (phát hiện nhờ đo) | Thu gọn theo từng mốc độ rộng; đã đo vừa khít từ 992 đến 1920px và không tràn trên điện thoại (20 trang) |

## K. Dữ liệu cũ cần người xem
- Migration báo số dòng thu tiền cọc cũ bị ghi hình thức "Trả góp": đã coi là tiền mặt cho phiếu, **không sửa dòng sổ cũ**.

## L. Đơn giản hóa / chưa làm (nói rõ để bạn quyết)
1. **Khách trả góp từng đợt cho showroom** (không qua ngân hàng) chưa có: hiện khách trả phần của mình ngay khi bán.
2. Chưa có lãi suất, phí ngân hàng, phí giải ngân; hạn giải ngân **nhập tay cho từng hồ sơ** (chưa đặt mặc định theo ngân hàng).
3. Hoa hồng nhập **theo số tiền**, chưa tự tính theo phần trăm giá bán.
4. Đảo bút toán chỉ áp dụng cho thu/trả công nợ và chi phí bán hàng; cọc, bán, mua dùng chức năng nghiệp vụ riêng (hủy cọc...). Chưa có "hủy đơn đã bán / khách trả xe".
5. Chưa có khóa kỳ kế toán.


## Đợt 3.5 — Làm mới toàn bộ giao diện (không đổi nghiệp vụ)

Giao diện "Showroom ERP" tối kiểu AutoERP, giữ thương hiệu Thủ Đô Car; có chế độ sáng (nút trăng/mặt trời trên thanh trên, hoặc trang Cài đặt).

- **Khung mới**: thanh bên trái (`partials/nav.php`), thanh trên có tìm xe/chuông thông báo/menu người dùng (`partials/topbar.php`), điều hướng dưới cho điện thoại (trong `partials/footer.php`). Menu vẫn lọc theo quyền như cũ.
- **Tổng quan** (`index.php`): thẻ KPI theo quyền (xe tồn, doanh số tháng + % so với tháng trước, xe bán, tiền cọc đang giữ, phải thu/phải trả, giá trị tồn kho, thu mua chờ duyệt), biểu đồ doanh số 6 tháng, cơ cấu kho xe, giao dịch gần đây, danh sách "Cần xử lý"; vẫn giữ mục "Tin bán xe theo khoảng giá".
- **Cài đặt** (`admin/caidat.php`): lối vào Chính sách, Người dùng, Nhật ký, Đổi mật khẩu + chọn giao diện sáng/tối.
- **Đăng nhập** làm mới; nút hiện/ẩn mật khẩu hoạt động.
- **CSS**: `assets/style.css` viết lại hoàn toàn (Bootstrap 5.3 `data-bs-theme`). CSS cũ được giữ nguyên ở `assets/invoice.css` và chỉ dùng cho 3 trang hóa đơn/phiếu in để bản in không đổi.
- Hàm mới trong `config/helpers.php`: `attention_counts()` (đếm việc cần xử lý, dùng cho chuông và Tổng quan) và `money_compact()` (rút gọn tiền cho ô KPI; `money()` vẫn hiển thị chính xác như cũ).
- Kiểm thử: `php tests/e2e.php` vẫn đạt 268/268.


## Đợt 4 — Tồn kho, giá, giấy tờ, spa có duyệt, đảo đơn bán

**Nâng cấp CSDL:** chạy `php tools/migrate.php` (migration 008). Không mất dữ liệu: chỉ thêm cột/bảng; xe đang "Sẵn sàng bán" từ trước không bị chặn bởi quy tắc giấy tờ.

| Hạng mục | Thiết kế (v3) | Đã làm |
|---|---|---|
| Tồn kho & tuổi tồn | FR-13, TC-17 | `inventory/index.php`: tuổi tồn theo ngày nhập, nhóm 0–30/31–60/61–90/>90, cảnh báo tồn lâu theo chính sách, tổng giá vốn khớp `SUM(giavon)`, lọc, xuất CSV (quyền `bc.xuat`, có nhật ký, chống CSV injection) |
| Giá niêm yết / giá sàn / lịch sử giá | FR-14 | Cột `xe.giasan`, bảng `lichsu_gia_xe`; `cars/price.php` (quyền `gia.sua`, bắt buộc lý do); giá sàn ≤ giá niêm yết; cọc/bán dưới giá sàn chỉ người có `gd.duoigiasan`; sửa giá ở form xe cũng ghi lịch sử |
| Giấy tờ xe | FR-26, TC-04 | Bảng `giayto_xe`, `cars/documents.php`: số giấy tờ được CHE BỚT (chỉ giữ 4 ký tự cuối), xác minh bởi người khác người nhập, sửa nội dung thì phải xác minh lại. Thiếu/chưa xác minh/hết hạn giấy tờ bắt buộc ⇒ không lên bán; spa xong mà thiếu giấy tờ ⇒ xe về "Mới nhập" |
| Spa duyệt & nghiệm thu | FR-10/11, R-SoD-01, TC-06/07/22 | Dự toán vượt hạn mức phải trình → duyệt (khác người lập/người trình) trước khi "Đang thực hiện"; vượt số đã duyệt quá ngưỡng % phải duyệt bổ sung; **Nghiệm thu** là bước riêng (`spa/accept.php`) do người khác người lập và người cập nhật tiến độ làm; chi phí ghi sổ đúng một lần |
| Đảo đơn bán | UC-07, TC-12 | Bảng `dao_don_ban`, `transactions/reversals.php`: Quản lý đề xuất (lý do), Giám đốc duyệt (khác người đề xuất). Duyệt ⇒ đơn → `DAO`, hủy phải thu còn mở, CHI `HOAN_TIEN_BAN` bằng số đã thu ròng, xe SOLD → NEW, giấy tờ phải xác minh lại, **giá vốn chốt giữ nguyên** |

**Chính sách mới** (menu Chính sách): `NGUONG_TON_LAU` (60 ngày), `GIAY_TO_BAT_BUOC` (mặc định **tắt**; nhập vd `CA_VET,DANG_KIEM` để bật, `NONE` để tắt), `HAN_MUC_SPA_TU_DUYET` (5 triệu), `NGUONG_VUOT_DU_TOAN_SPA` (10%). Các số có đánh dấu TẠM cần chủ showroom xác nhận.

**Quyền mới:** `giayto.xem/sua/xacminh`, `gia.sua`, `gd.duoigiasan`, `spa.duyet`, `spa.nghiemthu`, `dao.xem/dexuat/duyet`, `bc.xuat`.

**Thay đổi hành vi cần biết:** (1) hoàn tất spa không còn làm qua form lưu mà bằng nút *Nghiệm thu*; (2) trạng thái công nợ có thêm `DA_HUY`; (3) `SOLD → NEW` chỉ xảy ra qua đảo đơn đã duyệt.

**Kiểm thử:** `php tests/e2e.php` — 350 kiểm tra đạt (268 cũ + 82 mới, mục 17). Đã thử phá 3 quy tắc (chặn giấy tờ, giá sàn, tách nhiệm vụ nghiệm thu) để xác nhận test bắt được lỗi.


## Đợt 4.1 — Sửa lỗi dữ liệu / công cụ kiểm tra

- **Công cụ kiểm tra dữ liệu:** `kiemtra.bat` (hoặc `php tools/kiemtra_du_lieu.php`) báo cáo: đang nối vào CSDL/cổng nào, các giá trị trạng thái và vai trò *không đúng mã* (vd chữ "Sẵn sàng bán" thay vì `READY`, "ready ", "Giám đốc"), tài khoản thiếu hồ sơ nhân viên, xe lệch trạng thái so với phiếu cọc/bán/spa, giá vốn lệch. `kiemtra.bat --fix` tự sửa những giá trị nhận ra chắc chắn (không đoán bừa giá trị lạ) và tạo hồ sơ nhân viên còn thiếu.
- **Migration 009** (`php tools/migrate.php`, `chay.bat` tự chạy) làm việc chuẩn hóa trên một cách tự động.
- Giấy tờ bắt buộc **mặc định TẮT** (trước đó bật sẵn làm xe không lên bán được khi chỉ có một người thao tác vì người xác minh phải khác người nhập).
- Danh sách xe trống / ô chọn xe của phiếu spa trống giờ có gợi ý nguyên nhân (thống kê trạng thái hiện có, cảnh báo trạng thái không chuẩn).
- Kiểm thử: 358 kiểm tra đạt (thêm mục 18).

## Đợt 4.2 — Danh sách xe giải thích rõ trạng thái "chưa vào kho"
- Trang Kho xe thêm ô thống kê **"Chưa vào kho (đề xuất/chờ mua)"** và **"Mới nhập / Đang spa"**; khi có xe đang ở "Đề xuất mua/Chờ mua" mà chưa có xe "Sẵn sàng bán" thì hiện khung giải thích cách đưa xe vào kho. Trang tạo phiếu Spa cũng giải thích vì sao chưa có xe để chọn.
- Nhắc lại luồng: xe chỉ vào kho (Mới nhập) sau **hoàn tất thu mua**, hoặc nhập thẳng bằng **Nhập xe tồn**; sau đó bấm **Đưa lên bán** ở chi tiết xe (cần có giá bán dự kiến).

## Đợt 4.3 — Gỡ nội dung hậu trường khỏi giao diện, nối liên kết giữa các phân hệ
**Giao diện không còn lộ mã kỹ thuật** (`config/labels.php`): mã trạng thái (READY/NEW/DAO...), mã hành động nhật ký, mã chính sách, JSON chi tiết, địa chỉ IP, ghi chú nội bộ ("SỐ TẠM", mã thiết kế), tên công cụ dòng lệnh. Nhật ký hoạt động hiển thị câu tiếng Việt kèm liên kết tới đối tượng; Chính sách hiển thị tên dễ hiểu, giá trị "Bật/Tắt/ngày/%/tiền", và chọn giấy tờ bắt buộc bằng ô tick.

**Liên kết mới giữa các phân hệ**
- **Khách hàng:** trang hồ sơ khách (`customers/view.php`): lịch sử giao dịch, xe đã mua, tiền cọc, công nợ phải thu; danh sách khách dẫn vào hồ sơ.
- **Xe:** chi tiết xe có khối *Nguồn thu mua*, *Phiếu spa & chi phí*, *Giao dịch của xe*, *Lịch sử trạng thái*.
- **Bán hàng:** danh sách giao dịch lọc theo phiếu/xe/khách; tên xe → hồ sơ xe, tên khách → hồ sơ khách.
- **Tài chính:** công nợ → phiếu bán/đề xuất mua gốc; sổ giao dịch có cột *Chứng từ* (phiếu bán / đề xuất mua / phiếu spa); chi phí bán hàng → phiếu bán.
- **Spa:** danh sách spa → hồ sơ xe; ô chọn xe chỉ gồm xe còn trong kho (khớp quy tắc lưu phiếu).
- **Thu mua:** phiếu thu mua → hồ sơ xe, giấy tờ xe, tạo phiếu spa.
- **Báo cáo:** bảng phiếu bán → hóa đơn/xe/khách; ô thống kê và tỷ lệ trạng thái → danh sách tương ứng.
- **Tổng quan:** giao dịch gần đây → phiếu giao dịch. **Nhật ký:** đối tượng → trang xem tương ứng.

Kiểm thử: 373 kiểm tra đạt; duyệt 997 lượt tải trang bằng 7 vai trò, 0 lỗi.

## Đợt 4.4 — Chạy thử vòng đời đầy đủ của một xe, sửa 2 lỗi phát hiện được
Kịch bản `tests/vong_doi_xe.py` (98 kiểm tra) đi qua giao diện web bằng 7 vai trò: đề xuất mua → kiểm định → dự toán → duyệt (vượt hạn mức) → chi cọc → hoàn tất mua → giấy tờ (nhập/xác minh khác người) → spa (trình/duyệt/nghiệm thu) → giá sàn/lịch sử giá → khách → cọc → bán trả góp → thu công nợ 2 đợt → chi phí bán hàng → đối soát sổ/báo cáo/tồn kho → đảo đơn → bán lại → đảo đơn khi ngân hàng chưa giải ngân.
- **Sửa:** hoàn tất thu mua lấy giá niêm yết từ dự toán nhưng không ghi vào *lịch sử giá* → nay ghi; và lịch sử trạng thái xe thiếu dòng đầu tiên (tạo từ đề xuất mua) → nay có.
- **Sửa:** đảo đơn làm khoản phải thu ngân hàng **đã thu đủ** bị đổi thành "Đã hủy" → nay chỉ hủy khoản còn mở; khoản đã thu đủ giữ nguyên.
- Kiểm thử chính: 376 kiểm tra đạt (thêm 3 kiểm thử hồi quy).

## Đợt 4.5 — Xử lý 3 điểm còn lại sau khi chạy vòng đời
**Cần chạy `php tools/migrate.php` (migration 010; `chay.bat` tự chạy).**
1. **Hoàn tiền đúng bên khi đảo đơn.** Phần khách đã trả (cọc + thanh toán) hoàn cho *khách* (`Hoàn tiền do đảo đơn bán`); phần *ngân hàng* đã giải ngân hoàn lại *ngân hàng* (dòng riêng `Hoàn tiền ngân hàng do đảo đơn bán`). Thông báo duyệt ghi rõ khách bao nhiêu, ngân hàng bao nhiêu. Tổng thu − tổng chi của đơn đã đảo vẫn bằng 0.
2. **Spa ghi nợ gara.** Khi nghiệm thu có thể chọn *Trả ngay (chuyển khoản/tiền mặt)* hoặc *Ghi nợ gara (trả sau)* kèm hạn trả. Ghi nợ: chi phí vào giá vốn xe ngay, tiền chỉ ra khi kế toán trả ở trang Công nợ (mục *Phải trả – chủ xe và gara còn nợ*, có liên kết về phiếu spa); sổ ghi loại `Trả công nợ gara (spa)`; trả vượt bị từ chối; nghiệm thu lần hai không tạo thêm công nợ.
3. **Tuổi tồn sau đảo đơn** tính lại từ ngày xe được trả về kho (cột `xe.ngay_nhap_lai`, Tồn kho ghi chú "nhập lại sau đảo đơn"); ngày mua gốc vẫn giữ nguyên ở đề xuất mua.
- Sửa kèm: lỗi 500 khi nghiệm thu ghi nợ do thiếu nạp file tài chính (bộ test bắt được ngay).
- Kiểm thử: `php tests/e2e.php` 388/388; `tests/vong_doi_xe.py` 105/105; 997 lượt tải trang bằng 7 vai trò không lỗi.

## Đợt 4.6 — Sửa chay.bat chọn nhầm cổng CSDL
- Trước đây nếu cổng 3307 (XAMPP) chưa bật, `chay.bat` thấy một MySQL khác ở cổng 3306 và dùng luôn dù không đăng nhập được (lỗi `Access denied for user 'root'`).
- Nay: ưu tiên đúng cổng ứng dụng muốn dùng (3307 hoặc `config\local.php`), tự bật XAMPP ở `C:\xampp`/`D:\xampp`..., và **chỉ dùng máy chủ khác khi đăng nhập được** (kiểm tra bằng `tools\dbcheck.php`). Nếu máy chủ từ chối tài khoản thì dừng và in hướng dẫn tạo `config\local.php`.
- Bổ sung: tự tìm **XAMPP ở bất kỳ ổ đĩa/thư mục nào** (từ tiến trình MySQL/Apache đang chạy, hoặc quét các ổ cố định) bằng `tools\windows_find_xampp.ps1`; dùng PHP và MySQL của XAMPP đó, không tải thêm gì và giữ nguyên dữ liệu cũ.

## Đợt 4.8 — Chuẩn bị đưa lên GitHub
- Thông tin liên hệ showroom (địa chỉ, hotline, email) tách ra `config/showroom.php` (giá trị mẫu) và `config/showroom.local.php` (cục bộ, không đưa lên git); hóa đơn, thanh bên, chân trang đều đọc từ đây.
- Bổ sung `README.md`, `LICENSE` (MIT), workflow CI mẫu, tài liệu Word và sơ đồ trong `docs/`.
- Bỏ các ảnh minh họa không dùng khỏi `assets/img/`; ảnh xe tải lên (`uploads/cars/`) không đưa lên git.

---

## Đợt 5 — Nâng cấp Showroom thực chiến, UX theo vai trò, Bảo mật & Sao lưu triển khai
**Migration mới: `011_nang_cap_showroom.php` (`chay.bat` / `chay_showroom.bat` tự chạy).**

### 1. Tính năng showroom mở rộng (`config/showroom_plus.php`)
- **Album nhiều ảnh xe & mẫu tin đăng Zalo/Facebook:** tải nhiều ảnh theo nhóm (Ngoại thất, Nội thất, Khoang máy, Giấy tờ), chọn ảnh đại diện, copy bài đăng chuẩn showroom 1 chạm; tự hiện ảnh placeholder SVG khi thiếu tệp ảnh.
- **Danh mục Hãng / Dòng xe (`admin/catalog.php`) & thông số xe cũ mở rộng:** thêm phiên bản, hộp số, nhiên liệu, xuất xứ, số đời chủ.
- **CRM khách hàng:** phân công Sales phụ trách, theo dõi lịch hẹn xem xe/lái thử (hiển thị ngay đầu trang Khách hàng kèm nút `Đã gặp` / `Nhận cọc`), gợi ý xe đang bán khớp ngân sách & hãng quan tâm, tạo nhanh khách vãng lai ngay trong cửa sổ Nhận đặt cọc.
- **Cảnh báo giấy tờ & Hậu mãi sang tên (`transactions/transfer.php`):** cảnh báo đăng kiểm/bảo hiểm sắp hết hạn hoặc quá hạn trong 30 ngày; theo dõi tiến độ rút hồ sơ gốc → nộp thuế → bấm biển → bàn giao giấy tờ.

### 2. Giao diện & Trải nghiệm theo từng vai trò
- **Giao diện gọn cho màn hình laptop (`style.css?v=9`):** thanh bên tối tương phản rõ, nội dung sáng phẳng, bỏ vệt loang màu và các dữ liệu lặp 2 lần; định dạng tiền đồng bộ toàn hệ thống theo `tỷ / triệu / nghìn` cả PHP và JS (`assets/ui.js`).
- **Tối ưu cho từng nhân sự (7 vai trò):** chuông thông báo, nút thao tác nhanh trên Tổng quan và ô tìm kiếm trên thanh trên cùng tự thích ứng theo quyền (Kế toán tìm Khách hàng và xem bảng Dòng tiền tháng thay vì bị chặn ở Kho xe); checklist kiểm định điền sẵn 4 nhóm chuẩn; tính nhẩm trực tiếp trần mua & ROI trên form dự toán; nút `Đưa lên bán ngay` khi đủ giấy tờ; nút `Chốt bán` / `Đổi giá` ngay trên Kho xe và Tồn kho.
- **Phân trang & tìm kiếm nhanh:** bổ sung phân trang chuẩn (`paginate_info`, `render_pagination`) cho 7 danh sách chính (Kho xe, Khách hàng, Giao dịch bán, Thu mua, Chi phí bán, Sổ thu chi, Nhật ký); thêm tìm kiếm nhanh ở Giao dịch bán & Sổ thu chi; xuất CSV Sổ thu chi; đồng bộ ô tiền `data-money` ở phiếu Spa.

### 3. Bảo mật, Kiến trúc, Kiểm thử & Triển khai miễn phí
- **Bảo mật:** tài khoản CSDL riêng ít đặc quyền `car_app` (`tools/setup_db_user.php` → `config/local.php`), bắt buộc đổi mật khẩu mạnh lần đăng nhập tới, chặn dò mật khẩu theo IP (20 lần sai/15 phút), tắt hiển thị lỗi PHP trên trình duyệt (`runtime/php_error.log`), thêm `CSP`/`HSTS`/`Permissions-Policy`, tạo `router.php` chặn truy cập trực tiếp thư mục nhạy cảm khi chạy bằng `php -S`.
- **Sao lưu & Khôi phục:** `tools/backup.php` + `saoluu.bat` (sao lưu trọn gói CSDL + trigger + ảnh xe kèm mã kiểm tra `SHA-256`, tự giữ 14 bản) và `tools/restore.php` + `khoiphuc.bat` (kiểm tra `SHA-256` và tạo snapshot an toàn trước khi ghi đè). Hướng dẫn tại `docs/SAO_LUU_KHOI_PHUC.md`.
- **Triển khai miễn phí 1 chạm:** `chay_showroom.bat` (mở toàn mạng Wi-Fi showroom), `mo_online_mienphi.bat` (Cloudflare Tunnel HTTPS miễn phí) và hướng dẫn `docs/TRIEN_KHAI_MIEN_PHI.md`; khắc phục `tools/windows_db.ps1` chờ MySQL XAMPP sẵn sàng hẳn trước khi báo lỗi.
- **Bảo trì & Kiểm thử:** tách lớp truy vấn/tính toán khỏi các trang lớn vào `config/dashboard.php` và `config/views_data.php`; thêm bộ 39 unit test tài chính (`tests/unit_finance.php`) chạy tự động trong GitHub Actions CI.
