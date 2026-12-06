<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('nhatky.xem');

$act = trim((string)($_GET['hanhdong'] ?? ''));
$who = trim((string)($_GET['nguoi'] ?? ''));
$fromSql = "FROM nhatky_hethong k LEFT JOIN taikhoan t ON t.mataikhoan = k.mataikhoan LEFT JOIN nhanvien n ON n.mataikhoan = t.mataikhoan WHERE 1=1";
$params = [];
if ($act !== '') { $fromSql .= ' AND k.hanhdong = ?'; $params[] = $act; }
if ($who !== '') { $fromSql .= ' AND t.tendangnhap = ?'; $params[] = $who; }

$cntSt = $pdo->prepare("SELECT COUNT(*) $fromSql");
$cntSt->execute($params);
$pg = paginate_info((int)$cntSt->fetchColumn(), 40);

$st = $pdo->prepare("SELECT k.*, t.tendangnhap, COALESCE(NULLIF(n.hoten, ''), t.tendangnhap) AS ten_hienthi $fromSql ORDER BY k.manhatky DESC LIMIT " . (int)$pg['per'] . " OFFSET " . (int)$pg['offset']);
$st->execute($params); $rows = $st->fetchAll();
$actions = $pdo->query('SELECT DISTINCT hanhdong FROM nhatky_hethong')->fetchAll(PDO::FETCH_COLUMN);
usort($actions, fn($a, $b) => strcmp(audit_action_label($a), audit_action_label($b)));
$users = $pdo->query("SELECT t.tendangnhap, COALESCE(NULLIF(n.hoten, ''), t.tendangnhap) AS ten_hienthi FROM taikhoan t LEFT JOIN nhanvien n ON n.mataikhoan = t.mataikhoan ORDER BY ten_hienthi")->fetchAll(PDO::FETCH_ASSOC);
$title = 'Nhật ký hoạt động';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head">
  <h1 class="page-title">Nhật ký hoạt động</h1>
  <form class="d-flex align-items-center gap-2 flex-wrap" method="get">
    <select name="hanhdong" class="form-select form-select-sm" style="width:210px" onchange="this.form.submit()"><option value="">Mọi hoạt động</option>
      <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $a === $act ? 'selected' : '' ?>><?= e(audit_action_label($a)) ?></option><?php endforeach; ?></select>
    <select name="nguoi" class="form-select form-select-sm" style="width:180px" onchange="this.form.submit()"><option value="">Mọi người thực hiện</option>
      <?php foreach ($users as $u): ?><option value="<?= e($u['tendangnhap']) ?>" <?= $u['tendangnhap'] === $who ? 'selected' : '' ?>><?= e($u['ten_hienthi']) ?></option><?php endforeach; ?></select>
    <?php if ($act !== '' || $who !== ''): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('admin/audit.php') ?>"><i class="bi bi-x-lg"></i></a><?php endif; ?>
  </form>
</div>
<section class="panel p-0 overflow-hidden"><div class="table-responsive"><table class="table align-middle table-sm mb-0">
  <thead><tr><th>Thời điểm</th><th>Người thực hiện</th><th>Hoạt động</th><th>Đối tượng</th><th>Nội dung</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $lnk = object_link($r['doituong'] ?? null, $r['madoituong'] ?? 0); $ol = object_label($r['doituong'] ?? null, $r['madoituong'] ?? 0); ?>
    <tr><td class="text-nowrap"><?= e(date('d/m/Y H:i', strtotime($r['thoigian']))) ?></td>
      <td><?= e($r['ten_hienthi'] ?? 'Hệ thống') ?></td><td><b><?= e(audit_action_label($r['hanhdong'])) ?></b></td>
      <td><?php if ($ol !== ''): ?><?= $lnk ? '<a href="' . e($lnk) . '">' . e($ol) . '</a>' : e($ol) ?><?php endif; ?></td>
      <td class="small" style="max-width:460px;word-break:break-word"><?= e(audit_summary($r['hanhdong'], $r['chitiet'] ?? null)) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">Chưa có hoạt động nào.</td></tr><?php endif; ?>
  </tbody></table></div><?= render_pagination($pg) ?></section>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
