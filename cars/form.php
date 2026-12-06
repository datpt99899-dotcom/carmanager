<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/helpers.php";
require_once __DIR__ . "/../config/showroom_plus.php";
require_perm('xe.sua');
if ((int)($_GET['id'] ?? 0) <= 0) require_perm('xe.nhaptructiep'); // thêm xe trực tiếp: chỉ khi nhập xe tồn có sẵn (xe mới mua đi qua Thu mua)

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$car = [
  'maxe' => 0,'bienso' => '','sokhung' => '','somay' => '','hangxe' => '','dongxe' => '',
  'phien_ban' => '','hop_so' => '','nhien_lieu' => '','so_doi_chu' => '',
  'namsanxuat' => date('Y'),'odo' => 0,'mausac' => '','xuatxu' => '','tinhtrang_phaply' => '',
  'trangthai' => 'NEW','giamua_vao' => 0,'tongchiphi_spa' => 0,'giavon' => 0,'giaban_dukien' => 0,
  'mota' => '','hinhanh' => '','ngaynhap' => date('Y-m-d'),
];
if ($id) {
  $stmt = $pdo->prepare("SELECT * FROM xe WHERE maxe = ?"); $stmt->execute([$id]);
  $row = $stmt->fetch(); if ($row) $car = array_merge($car, $row); else { header('Location: ' . url('cars/index.php')); exit; }
}
$brands = catalog_brands($pdo);
$models = catalog_models($pdo);
$transOpts = car_transmission_options();
$fuelOpts = car_fuel_options();
$title = $id ? 'Cập nhật xe' : 'Thêm xe mới'; require_once __DIR__ . '/../partials/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><?= $id ? 'Cập nhật xe' : 'Thêm xe mới' ?></h1><p class="page-subtitle">Nhập đầy đủ thông tin kỹ thuật, tài chính và hình ảnh của đầu xe.</p></div>
  <a class="btn btn-outline-secondary" href="<?= url('cars/index.php') ?>"><i class="bi bi-arrow-left me-2"></i>Quay lại</a>
</div>
<form method="post" action="<?= url('cars/save.php') ?>" class="card form-card" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="maxe" value="<?= (int)$car['maxe']; ?>">
  <div class="row g-4">
    <div class="col-xl-4">
      <div class="form-section h-100">
        <div class="form-section-title"><span class="dot"></span>Hình ảnh & trạng thái</div>
        <div id="imagePreview" class="preview-box mb-3"></div>
        <div class="mb-3"><label class="form-label">Tải ảnh xe</label><input class="form-control" type="file" name="hinhanh_file" accept="image/*"><div class="form-text">Chọn ảnh từ máy tính để tải lên hệ thống.</div></div>
        <div class="mb-3"><label class="form-label">Hình ảnh (URL hoặc tên file)</label><input class="form-control" name="hinhanh" value="<?= e($car['hinhanh']); ?>"><div class="form-text">Có thể để trống nếu đã tải ảnh ở trên.</div></div>
        <div class="row g-3"><div class="col-12"><label class="form-label">Trạng thái</label><input class="form-control" value="<?= e(car_status_labels()[$car['trangthai']] ?? $car['trangthai']) ?>" readonly><div class="form-text">Trạng thái do hệ thống cập nhật theo phiếu spa / đặt cọc / bán xe, hoặc dùng nút "Đưa lên bán" ở trang chi tiết xe.</div></div><div class="col-12"><label class="form-label">Ngày nhập</label><input class="form-control" name="ngaynhap" type="date" value="<?= e($car['ngaynhap']); ?>"></div></div>
      </div>
    </div>
    <div class="col-xl-4">
      <div class="form-section h-100">
        <div class="form-section-title"><span class="dot"></span>Thông tin nhận diện</div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Biển số *</label><input class="form-control" name="bienso" required maxlength="20" <?= ($car['trangthai'] ?? '') === 'SOLD' ? 'readonly' : '' ?> value="<?= e($car['bienso']); ?>"></div>
          <div class="col-md-6"><label class="form-label">Số khung (VIN) *</label><input class="form-control" name="sokhung" required maxlength="50" <?= ($car['trangthai'] ?? '') === 'SOLD' ? 'readonly' : '' ?> value="<?= e($car['sokhung']); ?>"></div>
          <div class="col-md-6"><label class="form-label">Số máy</label><input class="form-control" name="somay" value="<?= e($car['somay']); ?>"></div>
          <div class="col-md-6"><label class="form-label">Hãng xe *</label><input class="form-control" name="hangxe" id="inpHangXe" list="dlHangXe" required value="<?= e($car['hangxe']); ?>"><datalist id="dlHangXe"><?php foreach ($brands as $b): ?><option value="<?= e($b['ten']) ?>"><?php endforeach; ?></datalist></div>
          <div class="col-md-6"><label class="form-label">Dòng xe *</label><input class="form-control" name="dongxe" id="inpDongXe" list="dlDongXe" required value="<?= e($car['dongxe']); ?>"><datalist id="dlDongXe"><?php foreach ($models as $m): ?><option value="<?= e($m['ten']) ?>" data-hang="<?= e($m['ten_hang']) ?>"><?php endforeach; ?></datalist></div>
          <div class="col-md-6"><label class="form-label">Phiên bản</label><input class="form-control" name="phien_ban" maxlength="80" placeholder="VD: 2.5Q, Luxury, Titanium..." value="<?= e($car['phien_ban']); ?>"></div>
          <div class="col-md-3"><label class="form-label">Năm SX *</label><input class="form-control" name="namsanxuat" type="number" min="1980" max="<?= (int)date('Y') + 1 ?>" required value="<?= e($car['namsanxuat']); ?>"></div>
          <div class="col-md-3"><label class="form-label">ODO</label><input class="form-control" name="odo" type="number" value="<?= e($car['odo']); ?>"></div>
          <div class="col-md-6"><label class="form-label">Hộp số</label><select class="form-select" name="hop_so"><option value="">-- Chọn --</option><?php foreach ($transOpts as $k => $lb): ?><option value="<?= e($k) ?>" <?= ($car['hop_so'] ?? '') === $k ? 'selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-6"><label class="form-label">Nhiên liệu</label><select class="form-select" name="nhien_lieu"><option value="">-- Chọn --</option><?php foreach ($fuelOpts as $k => $lb): ?><option value="<?= e($k) ?>" <?= ($car['nhien_lieu'] ?? '') === $k ? 'selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Màu sắc</label><input class="form-control" name="mausac" value="<?= e($car['mausac']); ?>"></div>
          <div class="col-md-4"><label class="form-label">Xuất xứ</label><input class="form-control" name="xuatxu" placeholder="Lắp ráp / Nhập khẩu" value="<?= e($car['xuatxu']); ?>"></div>
          <div class="col-md-4"><label class="form-label">Số đời chủ</label><input class="form-control" name="so_doi_chu" type="number" min="1" max="20" placeholder="VD: 1" value="<?= e($car['so_doi_chu']); ?>"></div>
          <div class="col-12"><label class="form-label">Tình trạng pháp lý</label><input class="form-control" name="tinhtrang_phaply" value="<?= e($car['tinhtrang_phaply']); ?>"></div>
        </div>
      </div>
    </div>
    <div class="col-xl-4">
      <div class="form-section h-100">
        <div class="form-section-title"><span class="dot"></span>Tài chính & mô tả</div>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Giá mua vào</label><input class="form-control" name="giamua_vao" type="number" step="0.01" min="0" <?= ($car['trangthai'] ?? '') === 'SOLD' ? 'readonly' : '' ?> value="<?= e($car['giamua_vao']); ?>"></div>
          <div class="col-md-6"><label class="form-label">Tổng chi phí spa</label><input class="form-control" name="tongchiphi_spa" type="number" step="0.01" value="<?= e($car['tongchiphi_spa']); ?>" readonly></div>
          <div class="col-md-6"><label class="form-label">Giá vốn</label><input class="form-control" name="giavon" type="number" step="0.01" value="<?= e($car['giavon']); ?>" readonly><div class="form-text">Tự động tính = Giá mua + chi phí spa</div></div>
          <div class="col-md-6"><label class="form-label">Giá bán dự kiến</label><input class="form-control" name="giaban_dukien" type="number" step="0.01" min="0" value="<?= e($car['giaban_dukien']); ?>"></div>
          <div class="col-12"><label class="form-label">Mô tả</label><textarea class="form-control" name="mota" rows="7"><?= e($car['mota']); ?></textarea></div>
        </div>
      </div>
    </div>
  </div>
  <div class="mt-4 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-floppy me-2"></i>Lưu dữ liệu</button><a class="btn btn-outline-secondary" href="<?= url('cars/index.php') ?>">Hủy</a></div>
</form>
<?php require_once __DIR__ . '/../partials/footer.php'; ?>