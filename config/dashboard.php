<?php
// Tổng hợp dữ liệu trang Tổng quan (dashboard) theo quyền của người dùng hiện tại.
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/showroom_plus.php';

function dashboard_delta(float $now, float $before): ?array {
    if ($before <= 0) return null;
    $p = ($now - $before) / $before * 100;
    return [round($p), $p >= 0];
}

function dashboard_load_data(PDO $pdo): array {
    $statusLabels = car_status_labels();
    $prevStart = date('Y-m-01', strtotime('-1 month'));
    $nextStart = date('Y-m-01', strtotime('+1 month'));
    $canRev = can('bc.xem');
    $canSales = can('gd.xem');

    $stock = array_fill_keys(array_keys($statusLabels), 0);
    if (can('xe.xem')) {
        foreach ($pdo->query('SELECT trangthai, COUNT(*) c FROM xe GROUP BY trangthai')->fetchAll() as $r) {
            $stock[$r['trangthai']] = (int)$r['c'];
        }
    }
    $inStock = ($stock['NEW'] ?? 0) + ($stock['SPA'] ?? 0) + ($stock['READY'] ?? 0) + ($stock['DEPOSITED'] ?? 0);
    $stockValue = can('xe.giavon')
        ? (float)$pdo->query("SELECT COALESCE(SUM(giavon),0) FROM xe WHERE trangthai IN ('NEW','SPA','READY','DEPOSITED')")->fetchColumn()
        : 0.0;

    $cur = ['c' => 0, 's' => 0.0];
    $prev = ['c' => 0, 's' => 0.0];
    $series = [];
    for ($i = 5; $i >= 0; $i--) {
        $series[date('Y-m', strtotime(date('Y-m-01') . " -$i month"))] = ['c' => 0, 's' => 0.0];
    }
    if ($canRev || $canSales) {
        $from = date('Y-m-01', strtotime('-5 month'));
        $st = $pdo->prepare("SELECT DATE_FORMAT(ngayban,'%Y-%m') ym, COUNT(*) c, COALESCE(SUM(giaban_chot),0) s FROM phieuban WHERE trangthai_giaodich='SOLD' AND ngayban >= ? AND ngayban < ? GROUP BY ym");
        $st->execute([$from, $nextStart]);
        foreach ($st->fetchAll() as $r) {
            if (isset($series[$r['ym']])) $series[$r['ym']] = ['c' => (int)$r['c'], 's' => (float)$r['s']];
        }
        $cur = $series[date('Y-m')];
        $prev = $series[date('Y-m', strtotime($prevStart))];
    }

    $dep = ['c' => 0, 's' => 0.0];
    if ($canSales) {
        $r = $pdo->query("SELECT COUNT(*) c, COALESCE(SUM(tiencoc_ban),0) s FROM phieuban WHERE trangthai_giaodich='DEPOSITED'")->fetch();
        $dep = ['c' => (int)$r['c'], 's' => (float)$r['s']];
    }

    $debt = ['PHAI_THU' => 0.0, 'PHAI_TRA' => 0.0];
    if (can('congno.xem')) {
        foreach ($pdo->query("SELECT loai, COALESCE(SUM(sotien_goc - da_thanh_toan),0) s FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY') GROUP BY loai")->fetchAll() as $r) {
            $debt[$r['loai']] = (float)$r['s'];
        }
    }

    $att = attention_counts($pdo);

    $recent = [];
    if ($canSales) {
        $recent = $pdo->query("SELECT p.maphieuban, p.giaban_chot, p.tiencoc_ban, p.trangthai_giaodich, p.ngaytao, p.ngayban, x.hangxe, x.dongxe, x.bienso, k.hoten
                               FROM phieuban p JOIN xe x ON x.maxe = p.maxe JOIN khachhang k ON k.makhachhang = p.makhachhang
                               ORDER BY p.maphieuban DESC LIMIT 6")->fetchAll();
    }

    $groups = [
        'duoi1ty' => ['title' => 'XE DƯỚI 1 TỶ', 'where' => 'COALESCE(giaban_dukien,0) < 1000000000'],
        '1den2ty' => ['title' => 'XE TỪ 1 ĐẾN 2 TỶ', 'where' => 'COALESCE(giaban_dukien,0) >= 1000000000 AND COALESCE(giaban_dukien,0) <= 2000000000'],
        'tren2ty' => ['title' => 'XE TRÊN 2 TỶ', 'where' => 'COALESCE(giaban_dukien,0) > 2000000000'],
    ];
    $groupCars = [];
    foreach ($groups as $key => $group) {
        $sql = "SELECT maxe, hangxe, dongxe, namsanxuat, giaban_dukien, mota, hinhanh, bienso, trangthai FROM xe WHERE trangthai IN ('READY','DEPOSITED') AND {$group['where']} ORDER BY COALESCE(giaban_dukien,0) ASC, maxe DESC LIMIT 4";
        $groupCars[$key] = $pdo->query($sql)->fetchAll();
    }

    // Tối đa 4 thẻ KPI tổng hợp nằm gọn trên 1 hàng ngang (tránh rớt thành 2 hàng rối mắt)
    $kpis = [];
    if (can('xe.xem')) {
        $subStock = ($stock['READY'] ?? 0) . ' sẵn sàng'
            . ($att['ton_lau'] ? ' · ' . $att['ton_lau'] . ' tồn lâu' : '')
            . (can('xe.giavon') && $stockValue > 0 ? ' · Vốn ' . money_compact($stockValue) : '');
        $kpis[] = ['k-blue', 'bi-car-front-fill', 'Kho xe đang tồn', (string)$inStock, 'xe', $subStock, $att['ton_lau'] ? 'down' : null, url('cars/index.php')];
    }
    if ($canRev) {
        $d = dashboard_delta($cur['s'], $prev['s']);
        $subRev = $cur['c'] . ' xe bán' . ($d ? (' · ' . ($d[1] ? '▲ ' : '▼ ') . abs($d[0]) . '%') : (' · Tháng trước: ' . money_compact($prev['s'])));
        $kpis[] = ['k-green', 'bi-graph-up-arrow', 'Doanh số tháng này', money_compact($cur['s']), '', $subRev, $d ? ($d[1] ? 'up' : 'down') : null, url('reports/index.php')];
    } elseif ($canSales) {
        $d = dashboard_delta($cur['c'], $prev['c']);
        $kpis[] = ['k-cyan', 'bi-patch-check-fill', 'Xe bán trong tháng', (string)$cur['c'], 'xe', $d ? (($d[1] ? '▲ ' : '▼ ') . abs($d[0]) . '% so với tháng trước') : 'Tháng trước: ' . $prev['c'] . ' xe', $d ? ($d[1] ? 'up' : 'down') : null, url('transactions/index.php?tab=ban')];
    }
    if ($canSales) {
        $kpis[] = ['k-amber', 'bi-bookmark-check-fill', 'Tiền cọc đang giữ', money_compact($dep['s']), '', $dep['c'] . ' xe đang giữ cọc', null, url('transactions/index.php?tab=coc')];
    }
    if (can('congno.xem')) {
        $kpis[] = ['k-violet', 'bi-cash-stack', 'Công nợ phải thu', money_compact($debt['PHAI_THU']), '', 'Phải trả: ' . money_compact($debt['PHAI_TRA']) . ($att['no_qua_han'] ? ' · ' . $att['no_qua_han'] . ' quá hạn' : ''), $att['no_qua_han'] ? 'down' : null, url('finance/debts.php')];
    } elseif (can('mua.duyet')) {
        $kpis[] = ['k-orange', 'bi-clipboard-check-fill', 'Thu mua chờ duyệt', (string)$att['mua_cho_duyet'], 'đề xuất', $att['mua_cho_duyet'] ? 'Cần thẩm quyền duyệt' : 'Không có đề xuất chờ', null, url('purchases/index.php?status=CHO_DUYET')];
    } elseif (can('mua.tao')) {
        $kpis[] = ['k-orange', 'bi-clipboard-check-fill', 'Đề xuất mua cần xử lý', (string)$att['mua_can_xuly'], 'hồ sơ', 'Đã duyệt chờ nhập / cần bổ sung', null, url('purchases/index.php')];
    } elseif (can('kiemdinh.tao')) {
        $kpis[] = ['k-orange', 'bi-wrench-adjustable', 'Xe chờ kiểm định', (string)$att['mua_cho_kiemdinh'], 'xe', 'Đề xuất thu mua mới cần khám xe', null, url('purchases/index.php?status=NHAP')];
    }
    if (count($kpis) < 4 && can('spa.xem')) {
        $kpis[] = ['k-cyan', 'bi-brush-fill', 'Phiếu Spa đang mở', (string)$att['spa_dang_lam'], 'phiếu', $att['spa_cho_duyet'] ? ($att['spa_cho_duyet'] . ' dự toán chờ duyệt') : 'Theo dõi tiến độ & nghiệm thu', null, url('spa/index.php')];
    }

    $cashMonth = ['thu' => 0.0, 'chi' => 0.0];
    if (can('tc.xem')) {
        $mStart = date('Y-m-01');
        $stCash = $pdo->prepare("SELECT loaiphieu, COALESCE(SUM(sotien),0) s FROM giaodichtaichinh WHERE ngaygiaodich >= ? AND ngaygiaodich < ? GROUP BY loaiphieu");
        $stCash->execute([$mStart, $nextStart]);
        foreach ($stCash->fetchAll() as $cr) {
            if ($cr['loaiphieu'] === 'THU') $cashMonth['thu'] = (float)$cr['s'];
            else $cashMonth['chi'] = (float)$cr['s'];
        }
    }

    $chartLabels = array_map(fn($ym) => 'T' . (int)substr($ym, 5, 2), array_keys($series));
    $chartRevenue = array_map(fn($v) => $canRev ? $v['s'] : $v['c'], array_values($series));
    $donutKeys = ['READY' => '#22c55e', 'DEPOSITED' => '#f59e0b', 'SOLD' => '#2f7bff', 'SPA' => '#8b5cf6', 'NEW' => '#22d3ee'];
    $donutLabels = []; $donutData = []; $donutColors = [];
    foreach ($donutKeys as $k => $col) {
        if (($stock[$k] ?? 0) > 0) {
            $donutLabels[] = $statusLabels[$k];
            $donutData[] = $stock[$k];
            $donutColors[] = $col;
        }
    }

    $todos = [];
    if ($att['mua_cho_duyet'])    $todos[] = ['k-red', 'bi-clipboard-check', 'Đề xuất thu mua chờ duyệt', 'Xem biên bản kiểm định & quyết định mua', $att['mua_cho_duyet'], url('purchases/index.php?status=CHO_DUYET')];
    if ($att['mua_cho_kiemdinh']) $todos[] = ['k-amber', 'bi-wrench-adjustable', 'Xe thu mua chờ kiểm định', 'Khám kỹ thuật & ước tính chi phí dọn xe', $att['mua_cho_kiemdinh'], url('purchases/index.php?status=NHAP')];
    if ($att['mua_can_xuly'])     $todos[] = ['k-blue', 'bi-box-arrow-in-down', 'Thu mua đã duyệt / cần bổ sung', 'Chi cọc, hoàn tất nhập kho hoặc sửa dự toán', $att['mua_can_xuly'], url('purchases/index.php')];
    if ($att['no_qua_han'])       $todos[] = ['k-amber', 'bi-exclamation-triangle', 'Công nợ quá hạn', 'Nhắc giải ngân ngân hàng hoặc thanh toán đối tác', $att['no_qua_han'], url('finance/debts.php')];
    if ($att['dao_cho_duyet'])    $todos[] = ['k-red', 'bi-arrow-counterclockwise', 'Đề xuất đảo đơn chờ duyệt', 'Hoàn tiền, đưa xe về kho', $att['dao_cho_duyet'], url('transactions/reversals.php')];
    if ($att['spa_cho_duyet'])    $todos[] = ['k-violet', 'bi-shield-check', 'Dự toán spa chờ duyệt', 'Vượt hạn mức tự duyệt', $att['spa_cho_duyet'], url('spa/index.php')];
    if ($att['cpb_cho_xn'])       $todos[] = ['k-violet', 'bi-receipt', 'Chi phí bán hàng chờ xác nhận', 'Đối soát & ghi sổ chi phí bán hàng', $att['cpb_cho_xn'], url('finance/expenses.php?status=CHO_XAC_NHAN')];
    if ($att['giayto_cho_xm'])    $todos[] = ['k-amber', 'bi-folder-check', 'Giấy tờ xe chờ xác minh', 'Kiểm tra hồ sơ pháp lý để mở bán xe', $att['giayto_cho_xm'], url('cars/index.php?status=STOCK_PREP')];
    if (can('kh.xem')) {
        $upAppt = count(crm_upcoming_appointments($pdo, 3, 50));
        if ($upAppt > 0) $todos[] = ['k-blue', 'bi-calendar-event', 'Lịch hẹn xem xe / lái thử sắp tới', 'Trong 3 ngày tới cần sales chăm sóc', $upAppt, url('customers/index.php?filter=hen')];
    }
    if ($att['sangten_chua_xong']) $todos[] = ['k-cyan', 'bi-file-earmark-check', 'Hồ sơ rút gốc / sang tên chưa xong', 'Theo dõi bàn giao giấy tờ xe đã bán', $att['sangten_chua_xong'], url('transactions/transfer.php?chuaxong=1')];
    if ($att['ton_lau'])          $todos[] = ['k-amber', 'bi-hourglass-split', 'Xe tồn lâu', 'Cân nhắc điều chỉnh giá hoặc đẩy bán', $att['ton_lau'], url('inventory/index.php?tonlau=1')];
    if (can('giayto.xem') && can('xe.xem')) {
        $expDocs = count(docs_expiring_rows($pdo, 30));
        if ($expDocs > 0) $todos[] = ['k-amber', 'bi-shield-exclamation', 'Giấy tờ sắp hết hạn / quá hạn', 'Đăng kiểm, bảo hiểm xe tồn trong 30 ngày', $expDocs, url('inventory/index.php')];
    }
    if ($att['spa_dang_lam'])     $todos[] = ['k-cyan', 'bi-brush', 'Phiếu spa đang mở', can('spa.nghiemthu') ? 'Theo dõi tiến độ & nghiệm thu chi phí' : 'Cập nhật hạng mục dọn xe', $att['spa_dang_lam'], url('spa/index.php')];

    return [
        'statusLabels' => $statusLabels,
        'canRev' => $canRev,
        'canSales' => $canSales,
        'kpis' => array_slice($kpis, 0, 4),
        'recent' => $recent,
        'groups' => $groups,
        'groupCars' => $groupCars,
        'chartLabels' => $chartLabels,
        'chartRevenue' => $chartRevenue,
        'donutLabels' => $donutLabels,
        'donutData' => $donutData,
        'donutColors' => $donutColors,
        'todos' => $todos,
        'debt' => $debt,
        'cashMonth' => $cashMonth,
        'txLabels' => ['DEPOSITED' => 'Đã cọc', 'PAID' => 'Đã thanh toán', 'SOLD' => 'Đã bán', 'CANCEL' => 'Đã hủy', 'DAO' => 'Đã đảo'],
        'txClasses' => ['DEPOSITED' => 'status-deposited', 'PAID' => 'status-ready', 'SOLD' => 'status-sold', 'CANCEL' => 'status-cancel', 'DAO' => 'status-cancel'],
    ];
}
