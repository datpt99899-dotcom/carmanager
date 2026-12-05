<?php
// 004: Giá vốn chỉ tính chi phí spa ĐÃ HOÀN TẤT; phiếu spa hoàn tất thì khóa.
return ['up' => function (PDO $pdo): array {
  $log = [];
  t_add_col($pdo, 'phieuspa', 'ngayhoantat', 'DATETIME NULL');
  // Lỗi cũ: giavon cộng cả phiếu spa mới tạo/đang làm (chi phí chưa phát sinh) => giá vốn và lợi nhuận sai.
  $rows = $pdo->query("SELECT x.maxe, x.giamua_vao, x.tongchiphi_spa, x.giavon,
      COALESCE((SELECT SUM(c.chiphi_thucte) FROM phieuspa p JOIN chitietspa c ON c.maphieuspa = p.maphieuspa
                WHERE p.maxe = x.maxe AND p.trangthai = 'DONE'), 0) AS spa_dung
    FROM xe x")->fetchAll();
  $sua = 0; $upd = $pdo->prepare('UPDATE xe SET tongchiphi_spa = ?, giavon = giamua_vao + ? WHERE maxe = ?');
  $nk = $pdo->prepare("INSERT INTO nhatky_hethong (hanhdong, doituong, madoituong, chitiet) VALUES ('DIEU_CHINH_GIA_VON','xe',?,?)");
  foreach ($rows as $r) {
    $moi = (float)$r['giamua_vao'] + (float)$r['spa_dung'];
    if (abs($moi - (float)$r['giavon']) > 0.004 || abs((float)$r['spa_dung'] - (float)$r['tongchiphi_spa']) > 0.004) {
      $upd->execute([$r['spa_dung'], $r['spa_dung'], $r['maxe']]);
      $nk->execute([$r['maxe'], json_encode(['giavon_cu' => (float)$r['giavon'], 'giavon_moi' => $moi, 'ly_do' => 'Chỉ tính spa đã hoàn tất (migration 004)'])]);
      $sua++;
    }
  }
  if ($sua) $log[] = "Đã tính lại giá vốn cho $sua xe theo quy tắc mới (chi tiết trong nhatky_hethong, hành động DIEU_CHINH_GIA_VON).";
  $n = $pdo->exec("UPDATE phieuspa SET ngayhoantat = NOW() WHERE trangthai = 'DONE' AND ngayhoantat IS NULL");
  if ($n) $log[] = "Đã đặt ngày hoàn tất = hôm nay cho $n phiếu spa DONE cũ (không có dữ liệu gốc).";
  return $log ?: ['Giá vốn đã đúng quy tắc mới.'];
}];
