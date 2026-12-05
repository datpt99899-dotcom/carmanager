<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_perm('mua.xem');
purchase_expire_due($pdo); // tự hết hạn các đề xuất đã duyệt quá hạn hiệu lực

$status = (string)($_GET['status'] ?? '');
$kw = trim((string)($_GET['kw'] ?? ''));
$labels = purchase_status_labels(); $classes = purchase_status_classes();
$seeMoney = can('mua.tao') || can('mua.duyet') || can('mua.chi') || can('mua.hoantat');

$sql = "SELECT p.maphieunhap, p.trangthai, p.tenchuxe, p.giachao, p.tiencoc_mua, p.han_hieu_luc, p.ngaytao,
               x.maxe, x.bienso, x.hangxe, x.dongxe, x.namsanxuat, n.hoten AS nguoilap,
               (SELECT gia_dexuat_mua FROM phienban_dexuat v WHERE v.maphieunhap = p.maphieunhap ORDER BY v.sophienban DESC LIMIT 1) AS gia_dexuat
        FROM phieunhap p JOIN xe x ON x.maxe = p.maxe JOIN nhanvien n ON n.manhanvien = p.manhanvien WHERE 1=1";
$params = [];
if (isset($labels[$status])) { $sql .= ' AND p.trangthai = ?'; $params[] = $status; }
if ($kw !== '') { $sql .= ' AND (x.bienso LIKE ? OR x.sokhung LIKE ? OR p.tenchuxe LIKE ? OR x.hangxe LIKE ? OR x.dongxe LIKE ?)'; $like = '%' . $kw . '%'; array_push($params, $like, $like, $like, $like, $like); }
if (isset($_GET['maxe']) && (int)$_GET['maxe'] > 0) { $sql .= ' AND p.maxe = ?'; $params[] = (int)$_GET['maxe']; }
$sql .= ' ORDER BY p.maphieunhap DESC LIMIT 300';
$st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
$counts = $pdo->query('SELECT trangthai, COUNT(*) c FROM phieunhap GROUP BY trangthai')->fetchAll(PDO::FETCH_KEY_PAIR);
$title = 'Thu mua xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <div><h1 class="page-title">Thu mua xe</h1>
    <p class="page-subtitle">Đề xuất mua → kiểm định → dự toán → duyệt → chi cọc → hoàn tất mua. Xe chỉ vào kho sau khi mua hoàn tất.</p></div>
  <?php if (can('mua.tao')): ?><a class="btn btn-primary" href="<?= url('purchases/form.php') ?>"><i class="bi bi-plus-lg"></i> Tạo đề xuất mua</a><?php endif; ?>
</div>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach (['CHO_DUYET', 'DA_DUYET', 'NHAP', 'CAN_BO_SUNG'] as $s): ?>
    <a class="status-badge <?= e($classes[$s]) ?>" style="text-decoration:none" href="?status=<?= e($s) ?>"><?= e($labels[$s]) ?>: <?= (int)($counts[$s] ?? 0) ?></a>
  <?php endforeach; ?>
</div>
<form class="row g-3 filter-bar" method="get">
  <div class="col-lg-5"><label class="form-label">Tìm kiếm</label><input class="form-control" name="kw" value="<?= e($kw) ?>" placeholder="Biển số, số khung, chủ xe, hãng/dòng xe"></div>
  <div class="col-lg-3"><label class="form-label">Trạng thái</label><select class="form-select" name="status"><option value="">Tất cả</option>
    <?php foreach ($labels as $k => $v): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
  <div class="col-lg-2 d-grid align-self-end"><button class="btn btn-outline-secondary">Lọc</button></div>
</form>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>#</th><th>Xe</th><th>Chủ xe</th><?php if ($seeMoney): ?><th class="text-end">Giá chào</th><th class="text-end">Giá đề xuất</th><?php endif; ?><th>Trạng thái</th><th>Người lập</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $qua = $r['trangthai'] === 'DA_DUYET' && $r['han_hieu_luc'] && $r['han_hieu_luc'] < date('Y-m-d'); ?>
    <tr>
      <td>#<?= (int)$r['maphieunhap'] ?></td>
      <td><b><?= e($r['hangxe'] . ' ' . $r['dongxe']) ?></b> <span class="text-muted">(<?= e($r['namsanxuat']) ?>)</span><div class="small text-muted"><?= e($r['bienso']) ?></div></td>
      <td><?= e($r['tenchuxe']) ?></td>
      <?php if ($seeMoney): ?><td class="text-end"><?= $r['giachao'] !== null ? e(money($r['giachao'])) : '—' ?></td><td class="text-end"><?= $r['gia_dexuat'] !== null ? e(money($r['gia_dexuat'])) : '—' ?></td><?php endif; ?>
      <td><span class="status-badge <?= e($classes[$r['trangthai']] ?? 'status-new') ?>"><?= e($labels[$r['trangthai']] ?? $r['trangthai']) ?></span>
        <?php if ($r['trangthai'] === 'DA_DUYET' && $r['han_hieu_luc']): ?><div class="small <?= $qua ? 'text-danger fw-bold' : 'text-muted' ?>"><?= $qua ? 'QUÁ HẠN ' : 'Hạn ' ?><?= e(date('d/m/Y', strtotime($r['han_hieu_luc']))) ?></div><?php endif; ?></td>
      <td class="small"><?= e($r['nguoilap']) ?><div class="text-muted"><?= e(date('d/m/Y', strtotime($r['ngaytao']))) ?></div></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= url('purchases/view.php?id=' . (int)$r['maphieunhap']) ?>">Chi tiết</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">Chưa có đề xuất mua nào.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
