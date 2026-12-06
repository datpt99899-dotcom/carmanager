<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_once __DIR__ . "/../config/showroom_plus.php";
require_perm('kh.sua');
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$c = [
  'makhachhang'=>0,'hoten'=>'','socccd'=>'','sodienthoai'=>'','email'=>'','diachi'=>'',
  'nguonkhach'=>'','nhucau'=>'','ghichu'=>'','nhanvien_phutrach'=>get_current_employee_id($pdo),
  'hang_quantam'=>'','ngansach_tu'=>'','ngansach_den'=>''
];
if ($id) {
  $stmt = $pdo->prepare("SELECT * FROM khachhang WHERE makhachhang = ?"); $stmt->execute([$id]);
  $row = $stmt->fetch(); if ($row) $c = array_merge($c, $row); else { header('Location: ' . url('customers/index.php')); exit; }
}
$staff = $pdo->query("SELECT n.manhanvien, n.hoten, t.phanquyen FROM nhanvien n LEFT JOIN taikhoan t ON t.mataikhoan = n.mataikhoan ORDER BY n.hoten")->fetchAll(PDO::FETCH_ASSOC);
$brands = catalog_brands($pdo);
$title = $id ? 'Cập nhật khách hàng' : 'Thêm khách hàng';
require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><?= $id ? 'Cập nhật khách hàng' : 'Thêm khách hàng' ?></h1><p class="page-subtitle">Lưu thông tin khách, sales phụ trách và nhu cầu mua xe để tự động gợi ý xe phù hợp.</p></div>
  <a class="btn btn-outline-secondary" href="<?= url('customers/index.php') ?>"><i class="bi bi-arrow-left me-2"></i>Quay lại</a>
</div>
<form method="post" action="<?= url('customers/save.php') ?>" class="card form-card">
  <?= csrf_field() ?>
  <input type="hidden" name="makhachhang" value="<?= (int)$c['makhachhang']; ?>">
  <div class="row g-4">
    <div class="col-lg-6">
      <div class="form-section h-100">
        <div class="form-section-title"><span class="dot"></span>Thông tin cơ bản</div>
        <div class="row g-3">
          <div class="col-md-12"><label class="form-label">Họ tên *</label><input class="form-control" name="hoten" required value="<?= e($c['hoten']); ?>"></div>
          <div class="col-md-6"><label class="form-label">Số điện thoại *</label><input class="form-control" name="sodienthoai" required value="<?= e($c['sodienthoai']); ?>"></div>
          <div class="col-md-6"><label class="form-label">CCCD</label><input class="form-control" name="socccd" value="<?= e($c['socccd']); ?>"></div>
          <div class="col-12"><label class="form-label">Email</label><input class="form-control" name="email" value="<?= e($c['email']); ?>"></div>
          <div class="col-12"><label class="form-label">Địa chỉ</label><input class="form-control" name="diachi" value="<?= e($c['diachi']); ?>"></div>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="form-section h-100">
        <div class="form-section-title"><span class="dot"></span>Chăm sóc &amp; nhu cầu mua xe</div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Nhân viên phụ trách</label>
            <select class="form-select" name="nhanvien_phutrach">
              <option value="">-- Chưa phân công --</option>
              <?php foreach ($staff as $s): ?><option value="<?= (int)$s['manhanvien'] ?>" <?= (int)$c['nhanvien_phutrach'] === (int)$s['manhanvien'] ? 'selected' : '' ?>><?= e($s['hoten']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6"><label class="form-label">Nguồn khách</label><input class="form-control" name="nguonkhach" placeholder="Facebook, Zalo, Showroom..." value="<?= e($c['nguonkhach']); ?>"></div>
          <div class="col-md-4"><label class="form-label">Hãng quan tâm</label><input class="form-control" name="hang_quantam" list="dlKhHang" placeholder="VD: Toyota" value="<?= e($c['hang_quantam']); ?>"><datalist id="dlKhHang"><?php foreach ($brands as $b): ?><option value="<?= e($b['ten']) ?>"><?php endforeach; ?></datalist></div>
          <div class="col-md-4"><label class="form-label">Ngân sách từ (đ)</label><input class="form-control" name="ngansach_tu" inputmode="numeric" placeholder="VD: 500000000" value="<?= $c['ngansach_tu'] !== null && $c['ngansach_tu'] !== '' ? (int)$c['ngansach_tu'] : '' ?>"></div>
          <div class="col-md-4"><label class="form-label">Ngân sách đến (đ)</label><input class="form-control" name="ngansach_den" inputmode="numeric" placeholder="VD: 900000000" value="<?= $c['ngansach_den'] !== null && $c['ngansach_den'] !== '' ? (int)$c['ngansach_den'] : '' ?>"></div>
          <div class="col-12"><label class="form-label">Nhu cầu chi tiết</label><input class="form-control" name="nhucau" placeholder="VD: SUV 7 chỗ màu trắng, đi ít..." value="<?= e($c['nhucau']); ?>"></div>
          <div class="col-12"><label class="form-label">Ghi chú</label><textarea class="form-control" name="ghichu" rows="3"><?= e($c['ghichu']); ?></textarea></div>
        </div>
      </div>
    </div>
  </div>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-floppy me-2"></i>Lưu dữ liệu</button><a class="btn btn-outline-secondary" href="<?= url('customers/index.php') ?>">Hủy</a></div>
</form>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>
