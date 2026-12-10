<?php
require_once "taoadmind.php";

$thangHienTai = (int)(new DateTimeImmutable())->format('n');
$namHienTai = (int)(new DateTimeImmutable())->format('Y');
$thang = isset($_GET['thang']) ? (int)$_GET['thang'] : $thangHienTai;
$nam = isset($_GET['nam']) ? (int)$_GET['nam'] : $namHienTai;

if ($thang < 1 || $thang > 12) {
    $thang = $thangHienTai;
}
if ($nam < 2000 || $nam > $namHienTai) {
    $nam = $namHienTai;
}

$thongKe = [
    'doanhThu' => 0,
    'soDonHang' => 0,
    'soSanPham' => 0
];
$duLieuTheoNgay = [];
$sanPhamBanChay = [];
$cacNam = range($namHienTai, max(2000, $namHienTai - 5));
$loi = '';

try {
    $stmtNamDau = $conn->query("
        SELECT MIN(YEAR(NgayDat))
        FROM DonHang
        WHERE NgayDat IS NOT NULL
    ");
    $namDauDuLieu = (int)$stmtNamDau->fetchColumn();
    if ($namDauDuLieu >= 2000 && $namDauDuLieu < $namHienTai) {
        $cacNam = range($namHienTai, $namDauDuLieu);
    }
    if (!in_array($nam, $cacNam, true)) {
        $nam = $namHienTai;
    }

    $ngayDauThang = new DateTimeImmutable(sprintf('%04d-%02d-01', $nam, $thang));
    $ngayDauThangKe = $ngayDauThang->modify('+1 month');
    $tuNgay = $ngayDauThang->format('Y-m-d');
    $denNgay = $ngayDauThangKe->format('Y-m-d');

    $stmtTongQuan = $conn->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN TrangThai = 'Đã giao' THEN TongTien ELSE 0 END), 0) AS DoanhThu,
            COALESCE(SUM(CASE WHEN TrangThai <> 'Đã hủy' THEN 1 ELSE 0 END), 0) AS SoDonHang
        FROM DonHang
        WHERE NgayDat >= :tuNgay AND NgayDat < :denNgay
    ");
    $stmtTongQuan->execute([':tuNgay' => $tuNgay, ':denNgay' => $denNgay]);
    $ketQuaTongQuan = $stmtTongQuan->fetch(PDO::FETCH_ASSOC);
    if ($ketQuaTongQuan) {
        $thongKe['doanhThu'] = (float)$ketQuaTongQuan['DoanhThu'];
        $thongKe['soDonHang'] = (int)$ketQuaTongQuan['SoDonHang'];
    }

    $stmtSoSanPham = $conn->prepare("
        SELECT COALESCE(SUM(CT.SL), 0)
        FROM ChiTietDonHang CT
        INNER JOIN DonHang DH ON DH.MaDH = CT.MaDH
        WHERE DH.NgayDat >= :tuNgay AND DH.NgayDat < :denNgay
          AND DH.TrangThai <> 'Đã hủy'
    ");
    $stmtSoSanPham->execute([':tuNgay' => $tuNgay, ':denNgay' => $denNgay]);
    $thongKe['soSanPham'] = (int)$stmtSoSanPham->fetchColumn();

    $stmtTheoNgay = $conn->prepare("
        SELECT
            DATE(NgayDat) AS Ngay,
            COALESCE(SUM(CASE WHEN TrangThai = 'Đã giao' THEN TongTien ELSE 0 END), 0) AS DoanhThu,
            COALESCE(SUM(CASE WHEN TrangThai <> 'Đã hủy' THEN 1 ELSE 0 END), 0) AS SoDonHang
        FROM DonHang
        WHERE NgayDat >= :tuNgay AND NgayDat < :denNgay
        GROUP BY DATE(NgayDat)
        ORDER BY DATE(NgayDat)
    ");
    $stmtTheoNgay->execute([':tuNgay' => $tuNgay, ':denNgay' => $denNgay]);
    foreach ($stmtTheoNgay->fetchAll(PDO::FETCH_ASSOC) as $dong) {
        $duLieuTheoNgay[$dong['Ngay']] = $dong;
    }

    $stmtSanPham = $conn->prepare("
        SELECT SP.TenSP, SUM(CT.SL) AS SoLuongBan
        FROM ChiTietDonHang CT
        INNER JOIN DonHang DH ON DH.MaDH = CT.MaDH
        INNER JOIN SanPham SP ON SP.MaSP = CT.MaSP
        WHERE DH.NgayDat >= :tuNgay AND DH.NgayDat < :denNgay
          AND DH.TrangThai <> 'Đã hủy'
        GROUP BY SP.MaSP, SP.TenSP
        ORDER BY SoLuongBan DESC, SP.TenSP ASC
        LIMIT 5
    ");
    $stmtSanPham->execute([':tuNgay' => $tuNgay, ':denNgay' => $denNgay]);
    $sanPhamBanChay = $stmtSanPham->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log($e->getMessage());
    $loi = 'Không thể tải thống kê. Vui lòng thử lại sau.';
}

$ngayDauThang = new DateTimeImmutable(sprintf('%04d-%02d-01', $nam, $thang));
$cacNgay = [];
for ($i = 0, $soNgayTrongThang = (int)$ngayDauThang->format('t'); $i < $soNgayTrongThang; $i++) {
    $ngay = $ngayDauThang->modify('+' . $i . ' days');
    $khoaNgay = $ngay->format('Y-m-d');
    $cacNgay[] = $duLieuTheoNgay[$khoaNgay] ?? [
        'Ngay' => $khoaNgay,
        'DoanhThu' => 0,
        'SoDonHang' => 0
    ];
}

$doanhThuCaoNhat = 0;
foreach ($cacNgay as $ngay) {
    $doanhThuCaoNhat = max($doanhThuCaoNhat, (float)$ngay['DoanhThu']);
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
            <div class="period-control">
                <label for="thang">Tháng thống kê</label>
                <select id="thang" name="thang">
                    <?php for ($luaChon = 1; $luaChon <= 12; $luaChon++): ?>
                        <option value="<?= $luaChon ?>" <?= $thang === $luaChon ? 'selected' : '' ?>>
                            Tháng <?= $luaChon ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="period-control">
                <label for="nam">Năm thống kê</label>
                <select id="nam" name="nam">
                    <?php foreach ($cacNam as $luaChon): ?>
                        <option value="<?= $luaChon ?>" <?= $nam === $luaChon ? 'selected' : '' ?>>
                            <?= $luaChon ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit">Áp dụng</button>
        </form>

        <section class="stats-cards" aria-label="Tổng quan tháng <?= $thang ?>/<?= $nam ?>">
            <article class="stats-card">
                <span>Doanh thu đã giao</span>
                <strong><?= number_format($thongKe['doanhThu'], 0, ',', '.') ?> đ</strong>
                <small>Tháng <?= $thang ?>/<?= $nam ?></small>
            </article>
            <article class="stats-card">
                <span>Đơn hàng hợp lệ</span>
                <strong><?= number_format($thongKe['soDonHang']) ?></strong>
                <small>Không bao gồm đơn đã hủy trong tháng</small>
            </article>
            <article class="stats-card">
                <span>Sản phẩm đã bán</span>
                <strong><?= number_format($thongKe['soSanPham']) ?></strong>
                <small>Từ các đơn chưa bị hủy trong tháng</small>
            </article>
        </section>

        <section class="stats-panel">
            <div class="stats-panel-heading">
                <div>
                    <h2>Doanh thu và đơn hàng theo ngày</h2>
                    <p>Tháng <?= $thang ?>/<?= $nam ?> · Doanh thu theo đơn đã giao; số đơn nằm dưới mỗi cột.</p>
                </div>
            </div>
            <div class="daily-list" style="grid-template-columns: repeat(<?= count($cacNgay) ?>, minmax(22px, 1fr));">
                <?php foreach ($cacNgay as $ngay):
                    $doanhThu = (float)$ngay['DoanhThu'];
                    $chieuCao = $doanhThuCaoNhat > 0
                        ? max(4, (int)round($doanhThu / $doanhThuCaoNhat * 100))
                        : 4;
                ?>
                    <div class="daily-row">
                        <strong class="day-label"><?= e(date('d', strtotime($ngay['Ngay']))) ?></strong>
                        <div class="revenue-track"
                             role="img"
                             aria-label="Ngày <?= e(date('d/m/Y', strtotime($ngay['Ngay']))) ?>: doanh thu <?= number_format($doanhThu, 0, ',', '.') ?> đồng, <?= (int)$ngay['SoDonHang'] ?> đơn"
                             title="Doanh thu: <?= number_format($doanhThu, 0, ',', '.') ?> đ; <?= (int)$ngay['SoDonHang'] ?> đơn">
                            <span class="revenue-bar" style="height: <?= $chieuCao ?>%"></span>
                        </div>
                        <span class="day-orders"><?= (int)$ngay['SoDonHang'] ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="stats-panel">
            <div class="stats-panel-heading">
                <div>
                    <h2>Top 5 sản phẩm bán chạy</h2>
                    <p>Tháng <?= $thang ?>/<?= $nam ?> · Xếp theo số lượng trong các đơn chưa bị hủy.</p>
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
                            <tr><td colspan="3" class="empty">Chưa có dữ liệu bán hàng trong tháng <?= $thang ?>/<?= $nam ?>.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
