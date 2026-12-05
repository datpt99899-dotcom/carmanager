<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/finance.php';
require_perm('tc.xem');

$month = (string)($_GET['month'] ?? date('Y-m')); if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$loai = (string)($_GET['loai'] ?? ''); $types = ledger_type_labels();
$sql = 'SELECT g.*, n.hoten, (SELECT COUNT(*) FROM giaodichtaichinh r WHERE r.dao_cua = g.magiaodich) AS da_dao FROM giaodichtaichinh g JOIN nhanvien n ON n.manhanvien = g.manhanvien WHERE g.ngaygiaodich >= ? AND g.ngaygiaodich < ?';
$params = [$month . '-01', date('Y-m-d', strtotime($month . '-01 +1 month'))];
if (isset($types[$loai])) { $sql .= ' AND g.loai_nghiepvu = ?'; $params[] = $loai; }
$st = $pdo->prepare($sql . ' ORDER BY g.magiaodich DESC LIMIT 500'); $st->execute($params); $rows = $st->fetchAll();
$thu = $chi = 0.0; foreach ($rows as $r) { if ($r['loaiphieu'] === 'THU') $thu += (float)$r['sotien']; else $chi += (float)$r['sotien']; }
$title = 'Sổ giao dịch';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title">Sổ giao dịch</h1>
  <p class="page-subtitle">Mọi dòng thu/chi. Sổ <b>chỉ thêm</b>: không sửa hay xóa được; nhầm lẫn được sửa bằng <b>bút toán đảo</b> (có lý do, ghi nhật ký).</p></div></div>
<form class="row g-3 filter-bar" method="get">
  <div class="col-lg-3"><label class="form-label">Tháng</label><input class="form-control" type="month" name="month" value="<?= e($month) ?>"></div>
  <div class="col-lg-4"><label class="form-label">Loại giao dịch</label><select class="form-select" name="loai"><option value="">Tất cả</option><?php foreach ($types as $k => $v): ?><option value="<?= e($k) ?>" <?= $loai === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
  <div class="col-lg-2 d-grid align-self-end"><button class="btn btn-outline-secondary">Lọc</button></div></form>
<div class="quick-grid mb-3"><div class="stat-tile"><small>Tổng thu</small><b class="text-success"><?= e(money($thu)) ?></b></div><div class="stat-tile"><small>Tổng chi</small><b class="text-danger"><?= e(money($chi)) ?></b></div><div class="stat-tile"><small>Chênh lệch thu − chi</small><b><?= e(money($thu - $chi)) ?></b></div></div>
<div class="table-responsive"><table class="table align-middle table-sm"><thead><tr><th>#</th><th>Thời điểm</th><th>Loại</th><th>Nội dung</th><th>Chứng từ</th><th>Hình thức</th><th class="text-end">Thu</th><th class="text-end">Chi</th><th>Người ghi</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $ok = in_array($r['loai_nghiepvu'], ledger_reversible_types(), true) && $r['dao_cua'] === null && (int)$r['da_dao'] === 0; ?>
<tr class="<?= (int)$r['da_dao'] ? 'text-muted' : '' ?>"><td>#<?= (int)$r['magiaodich'] ?></td><td class="text-nowrap small"><?= e(date('d/m/Y H:i', strtotime($r['ngaygiaodich']))) ?></td>
  <td><?= e($types[$r['loai_nghiepvu']] ?? $r['loai_nghiepvu']) ?><?= (int)$r['da_dao'] ? ' <span class="badge text-bg-secondary">đã đảo</span>' : '' ?></td>
  <td class="small" style="max-width:300px"><?= e($r['noidung']) ?></td>
  <td class="small text-nowrap"><?php
    if ($r['maphieuban'] && can('gd.xem')) echo '<a href="' . e(url('transactions/index.php?maphieuban=' . (int)$r['maphieuban'])) . '">Phiếu bán #' . (int)$r['maphieuban'] . '</a>';
    elseif ($r['maphieunhap'] && can('mua.xem')) echo '<a href="' . e(url('purchases/view.php?id=' . (int)$r['maphieunhap'])) . '">Đề xuất mua #' . (int)$r['maphieunhap'] . '</a>';
    elseif ($r['maphieuspa'] && can('spa.xem')) echo '<a href="' . e(url('spa/form.php?id=' . (int)$r['maphieuspa'])) . '">Phiếu spa #' . (int)$r['maphieuspa'] . '</a>';
    elseif ($r['maphieuban']) echo 'Phiếu bán #' . (int)$r['maphieuban']; elseif ($r['maphieunhap']) echo 'Đề xuất mua #' . (int)$r['maphieunhap']; elseif ($r['maphieuspa']) echo 'Phiếu spa #' . (int)$r['maphieuspa']; else echo '—'; ?></td><td class="small"><?= e(['cash' => 'Tiền mặt', 'bank' => 'Chuyển khoản', 'loan' => 'Trả góp'][$r['hinhthucthanhtoan']] ?? $r['hinhthucthanhtoan']) ?></td>
  <td class="text-end text-success"><?= $r['loaiphieu'] === 'THU' ? e(money($r['sotien'])) : '' ?></td><td class="text-end text-danger"><?= $r['loaiphieu'] === 'CHI' ? e(money($r['sotien'])) : '' ?></td>
  <td class="small"><?= e($r['hoten']) ?></td>
  <td><?php if ($ok && can('tc.dao')): ?>
    <form method="post" action="<?= url('finance/action.php') ?>" class="d-flex gap-1" onsubmit="return confirm('Đảo bút toán này?');"><?= csrf_field() ?><input type="hidden" name="back" value="ledger"><input type="hidden" name="action" value="reverse"><input type="hidden" name="magiaodich" value="<?= (int)$r['magiaodich'] ?>">
      <input class="form-control form-control-sm" style="width:150px" name="note" required minlength="10" maxlength="200" placeholder="Lý do đảo (≥10 ký tự)"><button class="btn btn-sm btn-outline-warning">Đảo</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4">Không có giao dịch trong kỳ.</td></tr><?php endif; ?>
</tbody></table></div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
