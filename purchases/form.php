<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_perm('mua.tao');

$id = (int)($_GET['id'] ?? 0);
$d = ['maphieunhap' => 0, 'bienso' => '', 'sokhung' => '', 'somay' => '', 'hangxe' => '', 'dongxe' => '', 'namsanxuat' => date('Y'), 'odo' => 0, 'mausac' => '', 'xuatxu' => '',
      'tenchuxe' => '', 'sdt_chuxe' => '', 'giachao' => '', 'hinhthucgiayto' => '', 'ghichu' => '', 'trangthai' => 'NHAP'];
if ($id > 0) {
  $st = $pdo->prepare('SELECT p.*, x.bienso, x.sokhung, x.somay, x.hangxe, x.dongxe, x.namsanxuat, x.odo, x.mausac, x.xuatxu FROM phieunhap p JOIN xe x ON x.maxe = p.maxe WHERE p.maphieunhap = ?');
  $st->execute([$id]); $row = $st->fetch();
  if (!$row) { flash_set('error', 'Không tìm thấy đề xuất.'); redirect('purchases/index.php'); }
  if ($row['trangthai'] !== 'NHAP') { flash_set('error', 'Chỉ sửa được đề xuất ở trạng thái Nháp.'); redirect('purchases/view.php?id=' . $id); }
  $d = array_merge($d, $row);
}
$docs = ['cong_chung' => 'Công chứng mua bán', 'uy_quyen' => 'Ủy quyền', 'viet_tay' => 'Hợp đồng viết tay', 'khac' => 'Khác'];
$title = $id ? 'Sửa đề xuất mua' : 'Tạo đề xuất mua';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-head"><div><h1 class="page-title"><?= e($title) ?></h1>
  <p class="page-subtitle">Nhập thông tin xe và chủ xe. Sau đó ghi kiểm định, lập dự toán và trình duyệt ở trang chi tiết.</p></div></div>
<form method="post" action="<?= url('purchases/save.php') ?>" class="card form-card">
  <?= csrf_field() ?><input type="hidden" name="maphieunhap" value="<?= (int)$d['maphieunhap'] ?>">
  <h5 class="mb-3">Thông tin xe</h5>
  <div class="row g-3">
    <div class="col-md-3"><label class="form-label">Biển số *</label><input class="form-control" name="bienso" required maxlength="20" value="<?= e($d['bienso']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Số khung (VIN) *</label><input class="form-control" name="sokhung" required maxlength="50" value="<?= e($d['sokhung']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Số máy</label><input class="form-control" name="somay" maxlength="50" value="<?= e($d['somay']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Màu sắc</label><input class="form-control" name="mausac" maxlength="30" value="<?= e($d['mausac']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Hãng xe *</label><input class="form-control" name="hangxe" required maxlength="50" value="<?= e($d['hangxe']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Dòng xe *</label><input class="form-control" name="dongxe" required maxlength="50" value="<?= e($d['dongxe']) ?>"></div>
    <div class="col-md-2"><label class="form-label">Năm SX *</label><input class="form-control" type="number" name="namsanxuat" required min="1980" max="<?= (int)date('Y') + 1 ?>" value="<?= e($d['namsanxuat']) ?>"></div>
    <div class="col-md-2"><label class="form-label">ODO (km)</label><input class="form-control" type="number" name="odo" min="0" value="<?= e($d['odo']) ?>"></div>
    <div class="col-md-2"><label class="form-label">Xuất xứ</label><input class="form-control" name="xuatxu" maxlength="30" value="<?= e($d['xuatxu']) ?>"></div>
  </div>
  <h5 class="mt-4 mb-3">Chủ xe & giao dịch</h5>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Tên chủ xe *</label><input class="form-control" name="tenchuxe" required maxlength="100" value="<?= e($d['tenchuxe']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Số điện thoại chủ xe *</label><input class="form-control" name="sdt_chuxe" required maxlength="15" value="<?= e($d['sdt_chuxe']) ?>"></div>
    <div class="col-md-2"><label class="form-label">Giá chủ xe chào (đ)</label><input class="form-control" type="number" min="0" step="1" name="giachao" value="<?= e($d['giachao']) ?>"></div>
    <div class="col-md-3"><label class="form-label">Hình thức giấy tờ *</label><select class="form-select" name="hinhthucgiayto" required><option value="">Chọn…</option>
      <?php foreach ($docs as $k => $v): ?><option value="<?= e($k) ?>" <?= $d['hinhthucgiayto'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label">Ghi chú</label><textarea class="form-control" name="ghichu" rows="2" maxlength="2000"><?= e($d['ghichu']) ?></textarea></div>
  </div>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary">Lưu đề xuất</button><a class="btn btn-outline-secondary" href="<?= url('purchases/index.php') ?>">Quay lại</a></div>
</form>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
