<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('nhatky.xem');

$act = trim((string)($_GET['hanhdong'] ?? ''));
$who = trim((string)($_GET['nguoi'] ?? ''));
$sql = "SELECT k.*, t.tendangnhap FROM nhatky_hethong k LEFT JOIN taikhoan t ON t.mataikhoan = k.mataikhoan WHERE 1=1";
$params = [];
if ($act !== '') { $sql .= ' AND k.hanhdong = ?'; $params[] = $act; }
if ($who !== '') { $sql .= ' AND t.tendangnhap = ?'; $params[] = $who; }
$sql .= ' ORDER BY k.manhatky DESC LIMIT 300';
$st = $pdo->prepare($sql); $st->execute($params); $rows = $st->fetchAll();
$actions = $pdo->query('SELECT DISTINCT hanhdong FROM nhatky_hethong')->fetchAll(PDO::FETCH_COLUMN);
usort($actions, fn($a, $b) => strcmp(audit_action_label($a), audit_action_label($b)));
$users = $pdo->query('SELECT tendangnhap FROM taikhoan ORDER BY tendangnhap')->fetchAll(PDO::FETCH_COLUMN);
$title = 'Nhật ký hoạt động';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title">Nhật ký hoạt động</h1>
  <p class="page-subtitle">300 hoạt động gần nhất. Nhật ký chỉ được thêm, không sửa hay xóa được.</p></div></div>
<form class="row g-3 filter-bar" method="get">
  <div class="col-md-4"><label class="form-label">Hoạt động</label>
    <select name="hanhdong" class="form-select"><option value="">Tất cả</option>
      <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $a === $act ? 'selected' : '' ?>><?= e(audit_action_label($a)) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label">Người thực hiện</label>
    <select name="nguoi" class="form-select"><option value="">Tất cả</option>
      <?php foreach ($users as $u): ?><option value="<?= e($u) ?>" <?= $u === $who ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 d-grid align-self-end"><button class="btn btn-outline-secondary">Lọc</button></div>
</form>
<div class="table-responsive"><table class="table align-middle table-sm">
  <thead><tr><th>Thời điểm</th><th>Người thực hiện</th><th>Hoạt động</th><th>Đối tượng</th><th>Nội dung</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $lnk = object_link($r['doituong'] ?? null, $r['madoituong'] ?? 0); $ol = object_label($r['doituong'] ?? null, $r['madoituong'] ?? 0); ?>
    <tr><td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($r['thoigian']))) ?></td>
      <td><?= e($r['tendangnhap'] ?? 'Hệ thống') ?></td><td><b><?= e(audit_action_label($r['hanhdong'])) ?></b></td>
      <td><?php if ($ol !== ''): ?><?= $lnk ? '<a href="' . e($lnk) . '">' . e($ol) . '</a>' : e($ol) ?><?php endif; ?></td>
      <td class="small" style="max-width:460px;word-break:break-word"><?= e(audit_summary($r['hanhdong'], $r['chitiet'] ?? null)) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">Chưa có hoạt động nào.</td></tr><?php endif; ?>
  </tbody></table></div>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
