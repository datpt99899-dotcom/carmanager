<?php
// BẢNG PHÂN QUYỀN DUY NHẤT của hệ thống: mã quyền => các vai trò được phép.
// Menu, nút bấm và từng trang xử lý đều tra bảng này (hàm can()/require_perm()), nên muốn đổi quyền chỉ sửa ở đây.
// Vai trò: giamdoc, sales, thumua, kithuat, ketoan, admin, staff (staff = chưa được gán quyền gì).
return [
    // Xe
    'xe.xem'       => ['giamdoc', 'quanly', 'sales', 'thumua', 'kithuat', 'admin'],
    'xe.sua'       => ['giamdoc', 'quanly', 'thumua', 'admin'],               // thêm/sửa thông tin xe
    'xe.trangthai' => ['giamdoc', 'quanly', 'thumua', 'kithuat', 'admin'],    // đánh dấu sẵn sàng bán / rút khỏi bán
    'xe.xoa'       => ['giamdoc', 'admin'],
    'xe.giavon'    => ['giamdoc', 'quanly', 'ketoan', 'admin'],               // xem giá mua vào, chi phí, giá vốn
    // Khách hàng
    'kh.xem'       => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    'kh.sua'       => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    'kh.xoa'       => ['giamdoc', 'admin'],
    // Giao dịch
    'gd.xem'       => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    'gd.coc'       => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    'gd.ban'       => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    'gd.huy'       => ['giamdoc', 'quanly', 'ketoan', 'admin'],               // hủy cọc, hoàn/tịch thu: nhạy cảm hơn tạo cọc
    'hoadon.in'    => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    // Spa
    'spa.xem'      => ['giamdoc', 'quanly', 'kithuat', 'ketoan', 'admin'],
    'spa.sua'      => ['giamdoc', 'quanly', 'kithuat', 'ketoan', 'admin'],
    // Thu mua (đợt 2). Admin cố ý KHÔNG có quyền duyệt/chi: quản trị hệ thống không kiêm quyết định mua.
    'mua.xem'        => ['giamdoc', 'quanly', 'thumua', 'kithuat', 'ketoan', 'admin'],
    'mua.tao'        => ['giamdoc', 'quanly', 'thumua'],            // lập đề xuất, dự toán, trình duyệt
    'kiemdinh.tao'   => ['giamdoc', 'quanly', 'kithuat'],           // ghi nhận kết quả kiểm định
    'mua.duyet'      => ['giamdoc', 'quanly'],                      // Quản lý bị giới hạn bởi hạn mức (chính sách HAN_MUC_DUYET_MUA)
    'mua.hoantat'    => ['giamdoc', 'quanly', 'thumua', 'ketoan'],
    'mua.chi'        => ['giamdoc', 'ketoan'],                      // chi cọc / hoàn cọc mua
    'mua.huy'        => ['giamdoc', 'quanly', 'thumua'],
    'xe.nhaptructiep'=> ['giamdoc', 'quanly', 'admin'],             // nhập xe tồn có sẵn, không qua quy trình thu mua
    'xe.molai'       => ['giamdoc', 'quanly'],                      // mở lại đề xuất cho xe đã "Không mua"
    // Tài chính (đợt 3). Sales được lập chi phí bán hàng nhưng không được xác nhận; xác nhận/thu/trả thuộc kế toán, quản lý, giám đốc.
    'tc.xem'         => ['giamdoc', 'quanly', 'ketoan', 'admin'],   // sổ giao dịch
    'congno.xem'     => ['giamdoc', 'quanly', 'ketoan', 'admin'],
    'congno.thu'     => ['giamdoc', 'ketoan'],                      // ghi nhận ngân hàng giải ngân
    'congno.tra'     => ['giamdoc', 'ketoan'],                      // trả nợ người bán
    'cpb.xem'        => ['giamdoc', 'quanly', 'sales', 'ketoan', 'admin'],
    'cpb.tao'        => ['giamdoc', 'quanly', 'sales', 'ketoan'],
    'cpb.xacnhan'    => ['giamdoc', 'quanly', 'ketoan'],            // người xác nhận phải khác người lập (chính sách)
    'tc.dao'         => ['giamdoc', 'ketoan'],                      // đảo bút toán
    // Đợt 4: giấy tờ, giá, spa duyệt/nghiệm thu, đảo đơn, xuất dữ liệu
    'giayto.xem'     => ['giamdoc', 'quanly', 'sales', 'thumua', 'kithuat', 'ketoan', 'admin'],
    'giayto.sua'     => ['giamdoc', 'quanly', 'thumua', 'kithuat'],        // nhập/sửa giấy tờ
    'giayto.xacminh' => ['giamdoc', 'quanly', 'kithuat'],                  // xác minh giấy tờ (đạt / không hợp lệ)
    'gia.sua'        => ['giamdoc', 'quanly'],                             // đổi giá niêm yết / giá sàn (có lý do, có lịch sử)
    'gd.duoigiasan'  => ['giamdoc', 'quanly'],                             // được bán/cọc dưới giá sàn
    'spa.duyet'      => ['giamdoc', 'quanly'],                             // duyệt dự toán spa vượt hạn mức
    'spa.nghiemthu'  => ['giamdoc', 'quanly', 'ketoan'],                   // nghiệm thu phiếu spa (khác người lập và người cập nhật)
    'dao.xem'        => ['giamdoc', 'quanly', 'ketoan', 'admin'],
    'dao.dexuat'     => ['giamdoc', 'quanly'],                             // đề xuất đảo đơn bán
    'dao.duyet'      => ['giamdoc'],                                       // chủ showroom duyệt (khác người đề xuất)
    'bc.xuat'        => ['giamdoc', 'quanly', 'ketoan'],                   // xuất dữ liệu ra CSV
    // Chính sách & danh mục
    'chinhsach.xem'  => ['giamdoc', 'quanly', 'ketoan', 'admin'],
    'chinhsach.sua'  => ['giamdoc', 'admin'],
    'danhmuc.sua'    => ['giamdoc', 'quanly', 'admin'],
    // Báo cáo & quản trị
    'bc.xem'       => ['giamdoc', 'quanly', 'ketoan', 'admin'],
    'user.quanly'  => ['admin'],
    'nhatky.xem'   => ['giamdoc', 'admin'],
];
