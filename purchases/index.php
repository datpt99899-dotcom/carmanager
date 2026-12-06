<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/purchase.php';
require_perm('mua.xem');
purchase_expire_due($pdo);

$status = (string)($_GET['status'] ?? '');
$kw = trim((string)($_GET['kw'] ?? ''));
$labels = purchase_status_labels();
$classes = purchase_status_classes();
$seeMoney = can('mua.tao') || can('mua.duyet') || can('mua.chi') || can('mua.hoantat');

$fromSql = "FROM phieunhap p JOIN xe x ON x.maxe = p.maxe JOIN nhanvien n ON n.manhanvien = p.manhanvien WHERE 1=1";
$params = [];
if (isset($labels[$status])) { $fromSql .= ' AND p.trangthai = ?'; $params[] = $status; }
if ($kw !== '') {
  $fromSql .= ' AND (x.bienso LIKE ? OR x.sokhung LIKE ? OR p.tenchuxe LIKE ? OR x.hangxe LIKE ? OR x.dongxe LIKE ?)';
  $like = '%' . $kw . '%';
  array_push($params, $like, $like, $like, $like, $like);
}
if (isset($_GET['maxe']) && (int)$_GET['maxe'] > 0) { $fromSql .= ' AND p.maxe = ?'; $params[] = (int)$_GET['maxe']; }

$cntSt = $pdo->prepare("SELECT COUNT(*) $fromSql");
$cntSt->execute($params);
$pg = paginate_info((int)$cntSt->fetchColumn(), 25);

$sql = "SELECT p.maphieunhap, p.trangthai, p.tenchuxe, p.giachao, p.tiencoc_mua, p.han_hieu_luc, p.ngaytao,
               x.maxe, x.bienso, x.hangxe, x.dongxe, x.namsanxuat, n.hoten AS nguoilap,
               (SELECT COUNT(*) FROM kiemdinh_xe k WHERE k.maphieunhap = p.maphieunhap) AS so_kd,
               (SELECT gia_dexuat_mua FROM phienban_dexuat v WHERE v.maphieunhap = p.maphieunhap ORDER BY v.sophienban DESC LIMIT 1) AS gia_dexuat,
               (SELECT (gia_ban_kyvong - gia_dexuat_mua - chiphi_sau_mua) FROM phienban_dexuat v WHERE v.maphieunhap = p.maphieunhap ORDER BY v.sophienban DESC LIMIT 1) AS lai_gop
        $fromSql ORDER BY p.maphieunhap DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset'];
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$counts = $pdo->query('SELECT trangthai, COUNT(*) c FROM phieunhap GROUP BY trangthai')->fetchAll(PDO::FETCH_KEY_PAIR);
$totalAll = array_sum($counts);
$title = 'Thu mua xe';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Thu mua xe</h1>
  <?php if (can('mua.tao')): ?><a class="btn btn-primary" href="<?= url('purchases/form.php') ?>"><i class="bi bi-plus-lg"></i>Tạo đề xuất mua</a><?php endif; ?>
</div>

<div class="toolbar-strip">
  <nav class="nav tdc-tabs">
    <a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="<?= url('purchases/index.php') ?>">Tất cả <span class="cnt"><?= (int)$totalAll ?></span></a>
    <?php foreach (['CHO_DUYET', 'DA_DUYET', 'NHAP', 'CAN_BO_SUNG', 'HOAN_TAT'] as $s): ?>
      <a class="nav-link <?= $status === $s ? 'active' : '' ?>" href="?status=<?= e($s) ?>"><?= e($labels[$s]) ?> <span class="cnt"><?= (int)($counts[$s] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="d-flex align-items-center gap-2">
    <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
    <div class="input-group input-group-sm" style="width:230px">
      <input class="form-control form-control-sm" name="kw" value="<?= e($kw) ?>" placeholder="Biển số, chủ xe, dòng xe...">
      <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
    </div>
    <?php if ($kw !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('purchases/index.php' . ($status !== '' ? '?status=' . urlencode($status) : '')) ?>"><i class="bi bi-x-lg"></i></a><?php endif; ?>
  </form>
</div>

<section class="panel p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Mã</th>
          <th>Xe thu mua</th>
          <th>Chủ xe</th>
          <?php if ($seeMoney): ?><th class="text-end">Giá chào</th><th class="text-end">Đề xuất mua</th><?php endif; ?>
          <th>Trạng thái</th>
          <th>Người lập</th>
          <th class="text-end">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): $qua = $r['trangthai'] === 'DA_DUYET' && $r['han_hieu_luc'] && $r['han_hieu_luc'] < date('Y-m-d'); ?>
        <tr>
          <td><span class="doc-code"><?= e(doc_code('PN', $r['maphieunhap'])) ?></span></td>
          <td><b><?= e($r['hangxe'] . ' ' . $r['dongxe']) ?></b> <span class="text-muted">(<?= e($r['namsanxuat']) ?>)</span><div class="small text-muted"><?= e($r['bienso']) ?></div></td>
          <td><?= e($r['tenchuxe']) ?></td>
          <?php if ($seeMoney): ?>
            <td class="text-end text-muted"><?= $r['giachao'] !== null ? e(money($r['giachao'])) : '—' ?></td>
            <td class="text-end fw-bold">
              <?= $r['gia_dexuat'] !== null ? e(money($r['gia_dexuat'])) : '—' ?>
              <?php if ($r['lai_gop'] !== null): ?><div class="small fw-normal <?= (float)$r['lai_gop'] >= 0 ? 'text-success' : 'text-danger' ?>">Lãi gộp: <?= e(money_compact($r['lai_gop'])) ?></div><?php endif; ?>
            </td>
          <?php endif; ?>
          <td>
            <span class="status-badge <?= e($classes[$r['trangthai']] ?? 'status-new') ?>"><?= e($labels[$r['trangthai']] ?? $r['trangthai']) ?></span>
            <?php if (in_array($r['trangthai'], ['NHAP', 'CAN_BO_SUNG'], true) && (int)$r['so_kd'] === 0): ?>
              <div class="small text-warning-emphasis mt-1"><i class="bi bi-wrench-adjustable"></i> Chờ kiểm định</div>
            <?php endif; ?>
            <?php if ($r['trangthai'] === 'DA_DUYET' && $r['han_hieu_luc']): ?><div class="small <?= $qua ? 'text-danger fw-bold' : 'text-muted' ?>"><?= $qua ? 'Quá hạn ' : 'Hạn ' ?><?= e(date('d/m/Y', strtotime($r['han_hieu_luc']))) ?></div><?php endif; ?>
          </td>
          <td class="small"><?= e($r['nguoilap']) ?><div class="text-muted"><?= e(date('d/m/Y', strtotime($r['ngaytao']))) ?></div></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('purchases/view.php?id=' . (int)$r['maphieunhap']) ?>">Mở hồ sơ</a></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="8"><div class="empty-state"><div class="empty-icon mx-auto"><i class="bi bi-clipboard-check"></i></div>Chưa có đề xuất thu mua nào.</div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?= render_pagination($pg) ?>
</section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
