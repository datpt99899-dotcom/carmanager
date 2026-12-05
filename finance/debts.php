<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('congno.xem');

$all = isset($_GET['all']);
$rows = $pdo->query("SELECT c.*, (c.sotien_goc - c.da_thanh_toan) AS con_lai, x.bienso, x.hangxe, x.dongxe
                     FROM congno c
                     LEFT JOIN phieuban p ON p.maphieuban = c.maphieuban LEFT JOIN phieunhap n ON n.maphieunhap = c.maphieunhap LEFT JOIN phieuspa sp ON sp.maphieuspa = c.maphieuspa
                     LEFT JOIN xe x ON x.maxe = COALESCE(p.maxe, n.maxe, sp.maxe)
                     ORDER BY (c.trangthai IN ('DA_THANH_TOAN','DA_HUY')), c.han_thanhtoan, c.macongno")->fetchAll();
$today = date('Y-m-d');
$sum = ['PHAI_THU' => 0.0, 'PHAI_TRA' => 0.0]; $over = ['PHAI_THU' => 0, 'PHAI_TRA' => 0];
foreach ($rows as $r) { if (!in_array($r['trangthai'], ['DA_THANH_TOAN','DA_HUY'], true)) { $sum[$r['loai']] += (float)$r['con_lai']; if ($r['han_thanhtoan'] < $today) $over[$r['loai']]++; } }
$labels = debt_status_labels(); $classes = debt_status_classes();
$title = 'Công nợ';
require_once __DIR__ . '/../partials/header.php';

function debt_table(array $rows, string $loai, bool $all, string $today, bool $canAct): void {
  global $labels, $classes;
  $thu = $loai === 'PHAI_THU';
  echo '<div class="table-responsive"><table class="table align-middle"><thead><tr><th>' . ($thu ? 'Ngân hàng' : 'Chủ xe / gara') . '</th><th>Chứng từ</th><th class="text-end">Số tiền gốc</th><th class="text-end">Đã ' . ($thu ? 'thu' : 'trả') . '</th><th class="text-end">Còn lại</th><th>Hạn</th><th>Trạng thái</th><th>' . ($canAct ? ($thu ? 'Ghi nhận thu' : 'Ghi nhận trả') : '') . '</th></tr></thead><tbody>';
  $n = 0;
  foreach ($rows as $r) {
    if ($r['loai'] !== $loai || (!$all && in_array($r['trangthai'], ['DA_THANH_TOAN','DA_HUY'], true))) continue;
    $n++; $qua = !in_array($r['trangthai'], ['DA_THANH_TOAN','DA_HUY'], true) && $r['han_thanhtoan'] < $today;
    echo '<tr><td><b>' . e($r['ten_doituong']) . '</b></td>';
    if ($r['maphieuban']) $ct = can('gd.xem') ? '<a href="' . e(url('transactions/index.php?maphieuban=' . (int)$r['maphieuban'])) . '">Phiếu bán #' . (int)$r['maphieuban'] . '</a>' : 'Phiếu bán #' . (int)$r['maphieuban'];
    elseif ($r['maphieuspa']) $ct = can('spa.xem') ? '<a href="' . e(url('spa/form.php?id=' . (int)$r['maphieuspa'])) . '">Phiếu spa #' . (int)$r['maphieuspa'] . '</a>' : 'Phiếu spa #' . (int)$r['maphieuspa'];
    else $ct = can('mua.xem') ? '<a href="' . e(url('purchases/view.php?id=' . (int)$r['maphieunhap'])) . '">Đề xuất mua #' . (int)$r['maphieunhap'] . '</a>' : 'Đề xuất mua #' . (int)$r['maphieunhap'];
    echo '<td class="small">' . $ct . '<div class="text-muted">' . e(trim(($r['hangxe'] ?? '') . ' ' . ($r['dongxe'] ?? '') . ' ' . ($r['bienso'] ?? ''))) . '</div></td>';
    echo '<td class="text-end">' . e(money($r['sotien_goc'])) . '</td><td class="text-end">' . e(money($r['da_thanh_toan'])) . '</td><td class="text-end"><b>' . e(money($r['con_lai'])) . '</b></td>';
    echo '<td class="' . ($qua ? 'text-danger fw-bold' : '') . '">' . e(date('d/m/Y', strtotime($r['han_thanhtoan']))) . ($qua ? '<div class="small">QUÁ HẠN</div>' : '') . '</td>';
    echo '<td><span class="status-badge ' . e($classes[$r['trangthai']]) . '">' . e($labels[$r['trangthai']]) . '</span></td><td>';
    if ($canAct && !in_array($r['trangthai'], ['DA_THANH_TOAN','DA_HUY'], true)) {
      echo '<form method="post" action="' . e(url('finance/action.php')) . '" class="d-flex gap-1">' . csrf_field() . '<input type="hidden" name="back" value="debts"><input type="hidden" name="action" value="' . ($thu ? 'collect' : 'pay') . '"><input type="hidden" name="macongno" value="' . (int)$r['macongno'] . '">'
         . '<input class="form-control form-control-sm" style="width:158px" type="number" min="1" step="1" name="sotien" required placeholder="Số tiền (đ)" value="' . e((int)$r['con_lai'] == $r['con_lai'] ? (int)$r['con_lai'] : '') . '">'
         . '<select class="form-select form-select-sm" style="width:110px" name="hinhthuc"><option value="bank">CK</option><option value="cash">Tiền mặt</option></select>'
         . '<button class="btn btn-sm btn-outline-primary">' . ($thu ? 'Thu' : 'Trả') . '</button></form>';
    }
    echo '</td></tr>';
  }
  if (!$n) echo '<tr><td colspan="8" class="text-center text-muted py-4">Không có khoản nào' . ($all ? '' : ' còn nợ') . '.</td></tr>';
  echo '</tbody></table></div>';
}
?>
<div class="page-head"><div><h1 class="page-title">Công nợ</h1>
  <p class="page-subtitle">Phải thu: ngân hàng chưa giải ngân cho các xe bán trả góp. Phải trả: tiền mua xe còn nợ chủ xe và chi phí spa còn nợ gara. Tiền chỉ được tính vào sổ khi kế toán ghi nhận thu/trả thực tế.</p></div>
  <a class="btn btn-outline-secondary" href="?<?= $all ? '' : 'all=1' ?>"><?= $all ? 'Chỉ khoản còn nợ' : 'Hiện cả khoản đã tất toán' ?></a></div>
<div class="quick-grid mb-3">
  <div class="stat-tile"><small>Phải thu còn lại</small><b><?= e(money($sum['PHAI_THU'])) ?></b></div>
  <div class="stat-tile"><small>Phải trả còn lại</small><b><?= e(money($sum['PHAI_TRA'])) ?></b></div>
  <div class="stat-tile"><small>Phải thu quá hạn</small><b class="<?= $over['PHAI_THU'] ? 'text-danger' : '' ?>"><?= (int)$over['PHAI_THU'] ?></b></div>
  <div class="stat-tile"><small>Phải trả quá hạn</small><b class="<?= $over['PHAI_TRA'] ? 'text-danger' : '' ?>"><?= (int)$over['PHAI_TRA'] ?></b></div>
</div>
<div class="card form-card mb-4"><h5 class="mb-3">Phải thu – ngân hàng giải ngân</h5><?php debt_table($rows, 'PHAI_THU', $all, $today, can('congno.thu')); ?></div>
<div class="card form-card"><h5 class="mb-3">Phải trả – chủ xe và gara còn nợ</h5><?php debt_table($rows, 'PHAI_TRA', $all, $today, can('congno.tra')); ?></div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
