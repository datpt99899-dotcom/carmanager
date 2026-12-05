<?php
// 005: Chụp giá vốn tại thời điểm bán (snapshot) để lợi nhuận đã chốt không đổi theo các thay đổi về sau.
return ['up' => function (PDO $pdo): array {
  $added = t_add_col($pdo, 'phieuban', 'giavon_chot', 'DECIMAL(15,2) NULL');
  $n = $pdo->exec("UPDATE phieuban p JOIN xe x ON x.maxe = p.maxe SET p.giavon_chot = x.giavon WHERE p.trangthai_giaodich = 'SOLD' AND p.giavon_chot IS NULL");
  return [($added ? 'Đã thêm' : 'Đã có') . " phieuban.giavon_chot; điền giá vốn hiện tại cho $n phiếu đã bán."];
}];
