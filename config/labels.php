<?php
// Nhãn hiển thị tiếng Việt cho các mã hậu trường (hành động nhật ký, đối tượng, trạng thái, chính sách).
// Giao diện KHÔNG hiển thị mã kỹ thuật (READY, TAO_XE, MAKER_CHECKER...) — mọi nơi đều đi qua các hàm ở đây.

function audit_action_labels(): array {
    return [
        'DANG_NHAP_THANH_CONG' => 'Đăng nhập', 'DANG_NHAP_THAT_BAI' => 'Đăng nhập thất bại', 'KHOA_TAM_TAI_KHOAN' => 'Khóa tạm tài khoản',
        'DOI_MAT_KHAU' => 'Đổi mật khẩu', 'KHOI_TAO_ADMIN' => 'Khởi tạo quản trị', 'TAO_TAI_KHOAN' => 'Tạo tài khoản', 'TU_CHOI_QUYEN' => 'Bị từ chối quyền',
        'TAO_XE' => 'Thêm xe', 'SUA_XE' => 'Sửa hồ sơ xe', 'DOI_TRANG_THAI_XE' => 'Đổi trạng thái xe', 'DOI_GIA_XE' => 'Đổi giá xe',
        'LUU_GIAY_TO_XE' => 'Lưu giấy tờ xe', 'XAC_MINH_GIAY_TO_XE' => 'Xác minh giấy tờ xe', 'XOA_GIAY_TO_XE' => 'Xóa giấy tờ xe', 'XUAT_TON_KHO' => 'Xuất dữ liệu tồn kho',
        'TAO_KHACH_HANG' => 'Thêm khách hàng', 'SUA_KHACH_HANG' => 'Sửa khách hàng', 'XOA_KHACH_HANG' => 'Xóa khách hàng',
        'TAO_DE_XUAT_MUA' => 'Tạo đề xuất mua', 'KIEM_DINH_XE' => 'Kiểm định xe', 'LAP_DU_TOAN_MUA' => 'Lập dự toán mua', 'DOI_TRANG_THAI_DE_XUAT_MUA' => 'Đổi trạng thái đề xuất mua',
        'CHI_COC_MUA' => 'Chi cọc mua xe', 'HOAN_COC_MUA' => 'Hoàn cọc mua xe', 'HOAN_TAT_MUA' => 'Hoàn tất thu mua', 'MO_LAI_DE_XUAT_MUA' => 'Mở lại đề xuất mua',
        'LUU_PHIEU_SPA' => 'Lưu phiếu spa', 'TRINH_DUYET_SPA' => 'Trình duyệt dự toán spa', 'DUYET_SPA' => 'Duyệt dự toán spa', 'TU_CHOI_SPA' => 'Từ chối dự toán spa', 'NGHIEM_THU_SPA' => 'Nghiệm thu phiếu spa',
        'DAT_COC' => 'Đặt cọc bán xe', 'HUY_COC' => 'Hủy đặt cọc', 'XAC_NHAN_BAN' => 'Xác nhận bán xe',
        'DE_XUAT_DAO_DON' => 'Đề xuất đảo đơn bán', 'DUYET_DAO_DON' => 'Duyệt đảo đơn bán', 'TU_CHOI_DAO_DON' => 'Từ chối đảo đơn bán',
        'TAO_CONG_NO' => 'Tạo công nợ', 'THU_CONG_NO' => 'Thu công nợ', 'TRA_CONG_NO' => 'Trả công nợ', 'DAO_BUT_TOAN' => 'Đảo bút toán',
        'TAO_CHI_PHI_BAN' => 'Lập chi phí bán hàng', 'XAC_NHAN_CHI_PHI_BAN' => 'Xác nhận chi phí bán hàng', 'TU_CHOI_CHI_PHI_BAN' => 'Từ chối chi phí bán hàng',
        'DAT_CHINH_SACH' => 'Đặt chính sách mới',
        'TAI_ANH_XE' => 'Tải ảnh vào album xe', 'DOI_ANH_CHINH_XE' => 'Đổi ảnh đại diện xe', 'XOA_ANH_XE' => 'Xóa ảnh trong album xe',
        'THEM_HANG_XE' => 'Thêm hãng xe', 'THEM_DONG_XE' => 'Thêm dòng xe',
        'TAO_LICH_HEN' => 'Tạo lịch hẹn khách', 'CAP_NHAT_LICH_HEN' => 'Cập nhật lịch hẹn khách',
        'CAP_NHAT_SANG_TEN' => 'Cập nhật tiến độ rút hồ sơ / sang tên',
    ];
}
function audit_action_label(string $code): string {
    return audit_action_labels()[$code] ?? ucfirst(mb_strtolower(str_replace('_', ' ', $code)));
}

function object_type_labels(): array {
    return ['xe' => 'Xe', 'phieuban' => 'Phiếu bán', 'phieunhap' => 'Đề xuất mua', 'phieuspa' => 'Phiếu spa', 'taikhoan' => 'Tài khoản', 'khachhang' => 'Khách hàng',
            'congno' => 'Công nợ', 'giaodichtaichinh' => 'Giao dịch tài chính', 'chiphi_ban' => 'Chi phí bán hàng', 'dao_don_ban' => 'Đảo đơn bán', 'chinhsach' => 'Chính sách'];
}
/** Liên kết tới trang xem của đối tượng (null nếu không có trang). */
function object_link(?string $type, $id): ?string {
    $id = (int)$id; if (!$type || $id <= 0) return null;
    return match ($type) {
        'xe' => url('cars/view.php?id=' . $id), 'phieunhap' => url('purchases/view.php?id=' . $id), 'phieuspa' => url('spa/form.php?id=' . $id),
        'khachhang' => url('customers/view.php?id=' . $id), 'phieuban' => url('transactions/index.php?maphieuban=' . $id),
        'congno' => url('finance/debts.php'), 'dao_don_ban' => url('transactions/reversals.php'), 'chiphi_ban' => url('finance/expenses.php'),
        default => null,
    };
}
function object_label(?string $type, $id): string {
    if (!$type) return '';
    $n = object_type_labels()[$type] ?? ucfirst(str_replace('_', ' ', $type));
    $num = (int)$id;
    if ($num <= 0) return $n;
    $prefix = ['phieuban' => 'PB', 'phieunhap' => 'PN', 'phieuspa' => 'SPA', 'khachhang' => 'KH', 'xe' => 'XE'][$type] ?? '';
    return $prefix !== '' ? ($n . ' ' . $prefix . '-' . str_pad((string)$num, 3, '0', STR_PAD_LEFT)) : ($n . ' #' . $num);
}

/** Từ điển gộp: mọi mã nội bộ (trạng thái, loại giao dịch, loại giấy tờ, loại chi phí...) → tiếng Việt. */
function code_dictionary(): array {
    static $m = null;
    if ($m !== null) return $m;
    foreach (['finance.php', 'purchase.php', 'reversal.php'] as $f) require_once __DIR__ . '/' . $f;   // nạp các bảng nhãn nghiệp vụ khi cần
    $parts = [
        function_exists('car_status_labels') ? car_status_labels() : [], function_exists('purchase_status_labels') ? purchase_status_labels() : [],
        function_exists('debt_status_labels') ? debt_status_labels() : [], function_exists('expense_status_labels') ? expense_status_labels() : [],
        function_exists('expense_types') ? expense_types() : [], function_exists('ledger_type_labels') ? ledger_type_labels() : [],
        function_exists('giayto_loai') ? giayto_loai() : [], function_exists('giayto_xacminh_labels') ? giayto_xacminh_labels() : [],
        function_exists('spa_approval_labels') ? spa_approval_labels() : [], function_exists('price_type_labels') ? price_type_labels() : [],
        function_exists('reversal_status_labels') ? reversal_status_labels() : [],
        ['OPEN' => 'Mới mở', 'IN_PROGRESS' => 'Đang thực hiện', 'DONE' => 'Hoàn tất', 'CANCEL' => 'Đã hủy', 'PAID' => 'Đã thanh toán', 'DAO' => 'Đã đảo',
         'MO' => 'Đang mở', 'PHAI_THU' => 'Phải thu', 'PHAI_TRA' => 'Phải trả', 'THU' => 'Thu', 'CHI' => 'Chi', 'NHAP' => 'Nháp', 'HET_HAN' => 'Hết hạn',
         'CAN_BO_SUNG' => 'Cần bổ sung', 'HOAN_TAT' => 'Hoàn tất', 'DA_HUY' => 'Đã hủy', 'DA_DUYET' => 'Đã duyệt', 'CHO_DUYET' => 'Chờ duyệt', 'TU_CHOI' => 'Từ chối',
         'khong_ton_tai' => 'tài khoản không tồn tại', 'sai_mat_khau' => 'sai mật khẩu', 'bi_khoa' => 'tài khoản đang bị khóa'],
    ];
    $m = [];
    foreach ($parts as $p) foreach ($p as $k => $v) if (!isset($m[$k])) $m[$k] = $v;
    return $m;
}
/** Dịch một mã; mã lạ không có trong từ điển thì viết thường, bỏ gạch dưới (không lộ mã viết hoa). */
function code_text(string $code): string {
    $m = code_dictionary();
    if (isset($m[$code])) return $m[$code];
    return mb_strtolower(str_replace('_', ' ', $code));
}
function status_text(string $code): string { return code_text($code); }
/** Thay mọi mã viết HOA_GẠCH_DƯỚI nằm trong câu (ghi chú tự sinh) bằng tiếng Việt. */
function humanize_codes(string $text): string {
    return preg_replace_callback('/\b[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+\b|\b(?:NHAP|OPEN|DONE|PAID|CANCEL)\b/u', fn($m) => code_text($m[0]), $text);
}

/** Tóm tắt nội dung nhật ký bằng câu tiếng Việt (không lộ JSON, ID nội bộ, địa chỉ IP). */
function audit_summary(string $action, ?string $json): string {
    $d = $json ? json_decode($json, true) : null;
    if (!is_array($d)) return '';
    $money = fn($v) => function_exists('money') ? money($v) : (string)$v;
    $out = [];
    if ($action === 'DANG_NHAP_THAT_BAI') {
        $why = isset($d['ly_do']) ? code_text((string)$d['ly_do']) : '';
        return trim('Tài khoản "' . ($d['username'] ?? '') . '"' . ($why ? ': ' . $why : ''));
    }
    if ($action === 'TU_CHOI_QUYEN') return 'Không đủ quyền thực hiện thao tác này';
    if ($action === 'DAT_CHINH_SACH' && isset($d['ma'])) { $pm = policy_meta()[$d['ma']] ?? [$d['ma'], 'text']; return $pm[0] . ': ' . policy_display_value($pm[1], (string)($d['gia_tri'] ?? '')) . (!empty($d['tu']) ? ' (từ ' . date('d/m/Y', strtotime($d['tu'])) . ')' : ''); }
    if (isset($d['bienso'])) $out[] = 'Biển số ' . $d['bienso'];
    foreach (['loai', 'ket_qua', 'trangthai'] as $kk) if (isset($d[$kk]) && is_string($d[$kk])) $out[] = code_text($d[$kk]);
    if (isset($d['tu']) && isset($d['den'])) $out[] = status_text((string)$d['tu']) . ' → ' . status_text((string)$d['den']);
    if (isset($d['cu']) || isset($d['moi'])) $out[] = (isset($d['cu']) ? $money($d['cu']) : '—') . ' → ' . (isset($d['moi']) ? $money($d['moi']) : '—');
    foreach (['giamua_vao' => 'Giá mua', 'tong_chi_phi' => 'Chi phí', 'so_tien' => 'Số tiền', 'hoan_tien' => 'Hoàn tiền', 'giaban_chot' => 'Giá bán'] as $k => $lb) if (isset($d[$k]) && is_numeric($d[$k])) $out[] = $lb . ' ' . $money($d[$k]);
    if (!empty($d['quyen_loai'])) $out[] = (string)$d['quyen_loai'];
    foreach (['lydo' => 'Lý do', 'ghichu' => 'Ghi chú'] as $k => $lb) if (!empty($d[$k]) && is_string($d[$k])) $out[] = $lb . ': ' . $d[$k];
    return humanize_codes(implode(' · ', $out));
}

// ---------- Chính sách ----------
function policy_meta(): array {
    return ['HAN_MUC_DUYET_MUA' => ['Hạn mức Quản lý tự duyệt mua xe', 'money'], 'HAN_HIEU_LUC_DE_XUAT_MUA' => ['Số ngày hiệu lực của đề xuất đã duyệt', 'days'],
            'MAKER_CHECKER' => ['Người duyệt phải khác người lập', 'bool'], 'NGUONG_TON_LAU' => ['Ngưỡng xe tồn lâu', 'days'], 'GIAY_TO_BAT_BUOC' => ['Giấy tờ bắt buộc trước khi lên bán', 'doclist'],
            'HAN_MUC_SPA_TU_DUYET' => ['Hạn mức spa tự duyệt', 'money'], 'NGUONG_VUOT_DU_TOAN_SPA' => ['Ngưỡng vượt dự toán spa', 'pct']];
}
function policy_display_value(string $type, string $val): string {
    return match ($type) {
        'money' => money($val), 'bool' => $val === '1' ? 'Bật' : 'Tắt', 'int', 'days' => $val . ' ngày', 'pct' => $val . '%',
        'doclist' => $val === '' ? 'Không bắt buộc' : implode(', ', array_map(fn($c) => giayto_loai()[trim($c)] ?? trim($c), explode(',', $val))),
        default => $val,
    };
}
/** Bỏ các ghi chú nội bộ (số tạm, mã thiết kế) khỏi nội dung hiển thị. */
function policy_clean_note(?string $note): string {
    $n = trim((string)$note);
    if ($n === '') return '';
    $n = preg_replace('/\s*\((?:thiết kế[^)]*)\)/ui', '', $n);
    $n = preg_replace('/^SỐ TẠM:\s*/u', '', $n);
    return trim($n);
}
