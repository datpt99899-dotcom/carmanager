<?php
// Quản lý album nhiều ảnh cho từng xe: tải lên nhiều ảnh, đặt ảnh đại diện, xóa ảnh.
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/showroom_plus.php';
require_perm('xe.sua');
require_post();

$maxe = (int)($_POST['maxe'] ?? 0);
$action = (string)($_POST['action'] ?? 'upload');
$back = $maxe > 0 ? 'cars/view.php?id=' . $maxe : 'cars/index.php';

try {
    if ($maxe <= 0) throw new RuntimeException('Thiếu mã xe.');
    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT maxe, hinhanh FROM xe WHERE maxe = ? FOR UPDATE');
    $st->execute([$maxe]);
    $car = $st->fetch(PDO::FETCH_ASSOC);
    if (!$car) throw new RuntimeException('Không tìm thấy xe.');

    if ($action === 'upload') {
        $group = (string)($_POST['nhom_anh'] ?? 'NGOAI_THAT');
        if (!isset(car_image_groups()[$group])) $group = 'NGOAI_THAT';
        $files = $_FILES['anh_files'] ?? null;
        if (!$files || empty($files['name'])) throw new RuntimeException('Vui lòng chọn ít nhất một ảnh.');

        // Chuẩn hóa mảng $_FILES khi upload nhiều file (anh_files[])
        $list = [];
        if (is_array($files['name'])) {
            $cnt = count($files['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if ((int)$files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                $list[] = [
                    'name'     => $files['name'][$i],
                    'type'     => $files['type'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ];
            }
        } elseif ((int)$files['error'] !== UPLOAD_ERR_NO_FILE) {
            $list[] = $files;
        }
        if (!$list) throw new RuntimeException('Vui lòng chọn ít nhất một ảnh.');
        if (count($list) > 12) throw new RuntimeException('Mỗi lần tải tối đa 12 ảnh.');

        $qMain = $pdo->prepare("SELECT COUNT(*) FROM hinhanh_xe WHERE maxe = ? AND la_anh_chinh = 1");
        $qMain->execute([$maxe]);
        $hasMain = (int)$qMain->fetchColumn() > 0;
        $qOrd = $pdo->prepare("SELECT COALESCE(MAX(thu_tu), 0) FROM hinhanh_xe WHERE maxe = ?");
        $qOrd->execute([$maxe]);
        $order = (int)$qOrd->fetchColumn();
        $ins = $pdo->prepare('INSERT INTO hinhanh_xe (maxe, duong_dan, nhom_anh, thu_tu, la_anh_chinh) VALUES (?,?,?,?,?)');
        $uploaded = 0;
        foreach ($list as $f) {
            $path = car_upload_image_file($f);
            $order++;
            $isMain = (!$hasMain && $uploaded === 0 && empty($car['hinhanh'])) ? 1 : 0;
            $ins->execute([$maxe, $path, $group, $order, $isMain]);
            if ($isMain) {
                $pdo->prepare('UPDATE xe SET hinhanh = ? WHERE maxe = ?')->execute([$path, $maxe]);
                $hasMain = true;
            }
            $uploaded++;
        }
        audit_log($pdo, 'TAI_ANH_XE', 'xe', $maxe, ['so_anh' => $uploaded, 'nhom' => $group]);
        $msg = "Đã tải lên $uploaded ảnh vào album xe.";
    } elseif ($action === 'set_main') {
        $imgId = (int)($_POST['img_id'] ?? 0);
        $q = $pdo->prepare('SELECT id, duong_dan FROM hinhanh_xe WHERE id = ? AND maxe = ?');
        $q->execute([$imgId, $maxe]);
        $img = $q->fetch(PDO::FETCH_ASSOC);
        if (!$img) throw new RuntimeException('Không tìm thấy ảnh cần chọn.');
        $pdo->prepare('UPDATE hinhanh_xe SET la_anh_chinh = 0 WHERE maxe = ?')->execute([$maxe]);
        $pdo->prepare('UPDATE hinhanh_xe SET la_anh_chinh = 1 WHERE id = ?')->execute([$imgId]);
        $pdo->prepare('UPDATE xe SET hinhanh = ? WHERE maxe = ?')->execute([$img['duong_dan'], $maxe]);
        audit_log($pdo, 'DOI_ANH_CHINH_XE', 'xe', $maxe, ['img_id' => $imgId]);
        $msg = 'Đã đặt làm ảnh đại diện cho xe.';
    } elseif ($action === 'delete') {
        $imgId = (int)($_POST['img_id'] ?? 0);
        $q = $pdo->prepare('SELECT id, duong_dan, la_anh_chinh FROM hinhanh_xe WHERE id = ? AND maxe = ?');
        $q->execute([$imgId, $maxe]);
        $img = $q->fetch(PDO::FETCH_ASSOC);
        if (!$img) throw new RuntimeException('Không tìm thấy ảnh cần xóa.');
        $pdo->prepare('DELETE FROM hinhanh_xe WHERE id = ?')->execute([$imgId]);
        // Xóa file cục bộ nếu nằm gọn trong uploads/cars/ (chống path traversal bằng realpath)
        if (strpos($img['duong_dan'], 'uploads/cars/') === 0) {
            $baseDir = realpath(dirname(__DIR__) . '/uploads/cars');
            $abs = realpath(dirname(__DIR__) . '/' . $img['duong_dan']);
            if ($baseDir && $abs && strpos($abs, $baseDir . DIRECTORY_SEPARATOR) === 0 && is_file($abs)) {
                @unlink($abs);
            }
        }
        // Nếu xóa ảnh đại diện thì chọn ảnh tiếp theo làm đại diện (nếu còn)
        if ((int)$img['la_anh_chinh'] === 1 || $car['hinhanh'] === $img['duong_dan']) {
            $next = $pdo->prepare('SELECT id, duong_dan FROM hinhanh_xe WHERE maxe = ? ORDER BY thu_tu ASC, id ASC LIMIT 1');
            $next->execute([$maxe]);
            $nx = $next->fetch(PDO::FETCH_ASSOC);
            if ($nx) {
                $pdo->prepare('UPDATE hinhanh_xe SET la_anh_chinh = 1 WHERE id = ?')->execute([$nx['id']]);
                $pdo->prepare('UPDATE xe SET hinhanh = ? WHERE maxe = ?')->execute([$nx['duong_dan'], $maxe]);
            } elseif ($car['hinhanh'] === $img['duong_dan']) {
                $pdo->prepare('UPDATE xe SET hinhanh = NULL WHERE maxe = ?')->execute([$maxe]);
            }
        }
        audit_log($pdo, 'XOA_ANH_XE', 'xe', $maxe, ['img_id' => $imgId]);
        $msg = 'Đã xóa ảnh khỏi album.';
    } else {
        throw new RuntimeException('Thao tác không hợp lệ.');
    }

    $pdo->commit();
    flash_set('success', $msg);
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash_set('error', $e->getMessage());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('cars/images: ' . $e->getMessage());
    flash_set('error', 'Không xử lý được ảnh. Vui lòng thử lại.');
}
redirect($back);
