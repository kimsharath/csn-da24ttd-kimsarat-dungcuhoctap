<?php
require_once "taoadmind.php";

$khoangThangHopLe = [3, 6, 12];
$soThang = isset($_GET['thang']) ? (int)$_GET['thang'] : 6;
if (!in_array($soThang, $khoangThangHopLe, true)) {
    $soThang = 6;
}

$tuNgay = (new DateTimeImmutable('first day of this month'))
    ->modify('-' . ($soThang - 1) . ' months')
    ->format('Y-m-d');

$thongKe = [
    'doanhThu' => 0,
    'soDonHang' => 0,
    'soSanPham' => 0
];
$duLieuTheoThang = [];
$sanPhamBanChay = [];
$loi = '';

try {
    $stmtTongQuan = $conn->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN TrangThai = 'Đã giao' THEN TongTien ELSE 0 END), 0) AS DoanhThu,
            COALESCE(SUM(CASE WHEN TrangThai <> 'Đã hủy' THEN 1 ELSE 0 END), 0) AS SoDonHang
        FROM DonHang
        WHERE NgayDat >= :tuNgay
    ");
    $stmtTongQuan->execute([':tuNgay' => $tuNgay]);
    $ketQuaTongQuan = $stmtTongQuan->fetch(PDO::FETCH_ASSOC);
    if ($ketQuaTongQuan) {
        $thongKe['doanhThu'] = (float)$ketQuaTongQuan['DoanhThu'];
        $thongKe['soDonHang'] = (int)$ketQuaTongQuan['SoDonHang'];
    }

    $stmtSoSanPham = $conn->prepare("
        SELECT COALESCE(SUM(CT.SL), 0)
        FROM ChiTietDonHang CT
        INNER JOIN DonHang DH ON DH.MaDH = CT.MaDH
        WHERE DH.NgayDat >= :tuNgay
          AND DH.TrangThai <> 'Đã hủy'
    ");
    $stmtSoSanPham->execute([':tuNgay' => $tuNgay]);
    $thongKe['soSanPham'] = (int)$stmtSoSanPham->fetchColumn();

    $stmtTheoThang = $conn->prepare("
        SELECT
            DATE_FORMAT(NgayDat, '%Y-%m') AS Ky,
            COALESCE(SUM(CASE WHEN TrangThai = 'Đã giao' THEN TongTien ELSE 0 END), 0) AS DoanhThu,
            COALESCE(SUM(CASE WHEN TrangThai <> 'Đã hủy' THEN 1 ELSE 0 END), 0) AS SoDonHang
        FROM DonHang
        WHERE NgayDat >= :tuNgay
        GROUP BY YEAR(NgayDat), MONTH(NgayDat)
        ORDER BY YEAR(NgayDat), MONTH(NgayDat)
    ");
    $stmtTheoThang->execute([':tuNgay' => $tuNgay]);
    foreach ($stmtTheoThang->fetchAll(PDO::FETCH_ASSOC) as $dong) {
        $duLieuTheoThang[$dong['Ky']] = $dong;
    }

    $stmtSanPham = $conn->prepare("
        SELECT SP.TenSP, SUM(CT.SL) AS SoLuongBan
        FROM ChiTietDonHang CT
        INNER JOIN DonHang DH ON DH.MaDH = CT.MaDH
        INNER JOIN SanPham SP ON SP.MaSP = CT.MaSP
        WHERE DH.NgayDat >= :tuNgay
          AND DH.TrangThai <> 'Đã hủy'
        GROUP BY SP.MaSP, SP.TenSP
        ORDER BY SoLuongBan DESC, SP.TenSP ASC
        LIMIT 5
    ");
    $stmtSanPham->execute([':tuNgay' => $tuNgay]);
    $sanPhamBanChay = $stmtSanPham->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $loi = 'Không thể tải thống kê. Vui lòng thử lại sau.';
}

$cacThang = [];
$thangHienTai = new DateTimeImmutable('first day of this month');
for ($i = $soThang - 1; $i >= 0; $i--) {
    $thang = $thangHienTai->modify('-' . $i . ' months');
    $khoaThang = $thang->format('Y-m');
    $cacThang[] = $duLieuTheoThang[$khoaThang] ?? [
        'Ky' => $khoaThang,
        'DoanhThu' => 0,
        'SoDonHang' => 0
    ];
}

$doanhThuCaoNhat = 0;
foreach ($cacThang as $thang) {
    $doanhThuCaoNhat = max($doanhThuCaoNhat, (float)$thang['DoanhThu']);
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thống kê kinh doanh | StudyStore</title>
    <link rel="stylesheet" href="../css/tongquanadmin.css">
    <link rel="stylesheet" href="../css/thongkeadmin.css">
</head>
<body>
<div class="admin-container">
    <aside class="sidebar">
        <div class="logo">
            <div class="logo-icon">S</div>
            <div>
                <h2>StudyStore</h2>
                <p>QUẢN TRỊ</p>
            </div>
        </div>
        <div class="menu-label">QUẢN LÝ HỆ THỐNG</div>
        <nav class="menu">
            <a href="index.php"><span class="menu-icon">▦</span><span>Tổng quan</span></a>
            <a href="sanpham.php"><span class="menu-icon">▣</span><span>Quản lý sản phẩm</span></a>
            <a href="danhmuc.php"><span class="menu-icon">▤</span><span>Quản lý danh mục</span></a>
            <a href="donhang.php"><span class="menu-icon">🛒</span><span>Quản lý đơn hàng</span></a>
            <a href="khachhang.php"><span class="menu-icon">♙</span><span>Quản lý khách hàng</span></a>
            <a href="quanlythanhtoan.php"><span class="menu-icon">▣</span><span>Quản lý thanh toán</span></a>
            <a href="thongke.php" class="active"><span class="menu-icon">▥</span><span>Thống kê kinh doanh</span></a>
        </nav>
        <div class="sidebar-bottom">
            <a href="../trangchu.php"><span class="menu-icon">🌐</span><span>Xem website</span></a>
            <a href="../dangxuat.php" class="logout-link"><span class="menu-icon">⇥</span><span>Đăng xuất</span></a>
        </div>
        <div class="sidebar-footer">
            <p>StudyStore © 2026</p>
            <span>Hệ thống quản lý cửa hàng</span>
        </div>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <div class="page-heading">
                <div class="breadcrumb">Trang quản trị <span>/</span> Thống kê kinh doanh</div>
                <h1>Thống kê kinh doanh</h1>
                <p>Theo dõi doanh thu, đơn hàng và sản phẩm bán chạy.</p>
            </div>
            <a href="index.php" class="stats-back">← Trang tổng quan</a>
        </header>

        <?php if ($loi !== ''): ?>
            <div class="error-message"><?= e($loi) ?></div>
        <?php endif; ?>

        <form class="period-filter" method="GET" action="thongke.php">
            <label for="thang">Thời gian thống kê</label>
            <select id="thang" name="thang">
                <?php foreach ($khoangThangHopLe as $luaChon): ?>
                    <option value="<?= $luaChon ?>" <?= $soThang === $luaChon ? 'selected' : '' ?>>
                        <?= $luaChon ?> tháng gần nhất
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Áp dụng</button>
        </form>

        <section class="stats-cards" aria-label="Tổng quan trong kỳ">
            <article class="stats-card">
                <span>Doanh thu đã giao</span>
                <strong><?= number_format($thongKe['doanhThu'], 0, ',', '.') ?> đ</strong>
                <small>Chỉ tính các đơn hàng đã giao</small>
            </article>
            <article class="stats-card">
                <span>Đơn hàng hợp lệ</span>
                <strong><?= number_format($thongKe['soDonHang']) ?></strong>
                <small>Không bao gồm đơn đã hủy</small>
            </article>
            <article class="stats-card">
                <span>Sản phẩm đã bán</span>
                <strong><?= number_format($thongKe['soSanPham']) ?></strong>
                <small>Từ các đơn chưa bị hủy</small>
            </article>
        </section>

        <section class="stats-panel">
            <div class="stats-panel-heading">
                <div>
                    <h2>Doanh thu và đơn hàng theo tháng</h2>
                    <p>Doanh thu tính theo đơn đã giao; số đơn không tính đơn đã hủy.</p>
                </div>
            </div>
            <div class="monthly-list">
                <?php foreach ($cacThang as $thang):
                    $doanhThu = (float)$thang['DoanhThu'];
                    $chieuCao = $doanhThuCaoNhat > 0
                        ? max(4, (int)round($doanhThu / $doanhThuCaoNhat * 100))
                        : 4;
                ?>
                    <div class="monthly-row">
                        <strong class="month-label"><?= e(date('m/Y', strtotime($thang['Ky'] . '-01'))) ?></strong>
                        <div class="revenue-track" role="img" aria-label="Doanh thu <?= number_format($doanhThu, 0, ',', '.') ?> đồng">
                            <span class="revenue-bar" style="width: <?= $chieuCao ?>%"></span>
                        </div>
                        <span class="month-revenue"><?= number_format($doanhThu, 0, ',', '.') ?> đ</span>
                        <span class="month-orders"><?= (int)$thang['SoDonHang'] ?> đơn</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="stats-panel">
            <div class="stats-panel-heading">
                <div>
                    <h2>Top 5 sản phẩm bán chạy</h2>
                    <p>Xếp theo số lượng trong các đơn chưa bị hủy.</p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="top-products">
                    <thead>
                        <tr><th>Hạng</th><th>Sản phẩm</th><th>Số lượng bán</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($sanPhamBanChay): ?>
                            <?php foreach ($sanPhamBanChay as $i => $sanPham): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= e($sanPham['TenSP']) ?></td>
                                    <td><?= number_format((int)$sanPham['SoLuongBan']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="3" class="empty">Chưa có dữ liệu bán hàng trong khoảng thời gian này.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
