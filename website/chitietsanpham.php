
<?php
session_start();
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
require_once "config/database.php";

function duongDanAnhChiTiet($duongDan) {
    $duongDan = trim((string)$duongDan);
    if ($duongDan === '' || preg_match('/^https?:\/\//i', $duongDan)) {
        return $duongDan;
    }

    $duongDan = str_replace('\\', '/', $duongDan);
    $duongDan = preg_replace('#^(\.\./)+#', '', $duongDan);
    $duongDan = preg_replace('#^website/#', '', $duongDan);
    $duongDan = ltrim($duongDan, '/');
    if (preg_match('#(?:^|/)images/(.+)$#i', $duongDan, $matches)) {
        return '../images/' . $matches[1];
    }

    return strpos($duongDan, '/') === false
        ? '../images/' . $duongDan
        : $duongDan;
}

// 1. Lấy mã sản phẩm từ URL
$maSP = isset($_GET['masp']) ? (int)$_GET['masp'] : 0;

// 2. Kiểm tra mã sản phẩm
if ($maSP <= 0) {
    die("Mã sản phẩm không hợp lệ!");
}

// 3. Lấy thông tin chi tiết sản phẩm
$sql = "
    SELECT
        SP.MaSP,
        SP.TenSP,
        SP.DonGia,
        SP.SoLuongTon,
        SP.HinhAnh,
        SP.MoTa,
        DM.TenDM
    FROM SanPham SP
    INNER JOIN DanhMuc DM
        ON SP.MaDM = DM.MaDM
    WHERE SP.MaSP = :masp
";

$stmt = $conn->prepare($sql);
$stmt->execute([':masp' => $maSP]);

$sp = $stmt->fetch(PDO::FETCH_ASSOC);

// 4. Kiểm tra sản phẩm có tồn tại không
if (!$sp) {
    die("Không tìm thấy sản phẩm!");
}

$tenNguoiDung = 'Khách hàng';
if (!empty($_SESSION['MaKH'])) {
    $stmtHoTen = $conn->prepare("
        SELECT HoTen
        FROM KhachHang
        WHERE MaKH = :makh
    ");
    $stmtHoTen->execute([':makh' => (int)$_SESSION['MaKH']]);
    $hoTen = $stmtHoTen->fetchColumn();

    if (is_string($hoTen) && trim($hoTen) !== '') {
        $tenNguoiDung = trim($hoTen);
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Chi tiết sản phẩm - StudyStore</title>

    <link rel="stylesheet" href="css/chitietsanpham.css">
  
</head>

<body>

<!-- HEADER -->
<header class="header">
    <div class="container">
        <h1>StudyStore</h1>
        <p>Cửa hàng dụng cụ học tập</p>
    </div>
</header>

<!-- MENU -->
<nav class="menu">
    <div class="container">
        <a href="trangchu.php">Trang chủ</a>
        <a href="sanpham.php">Sản phẩm</a>
        <a href="giohang.php">Giỏ hàng</a>
        <?php if (!empty($_SESSION['MaTK'])): ?>
            <a href="dangxuat.php">Xin chào, <?= htmlspecialchars($tenNguoiDung) ?> - Đăng xuất</a>
        <?php else: ?>
            <a href="dangnhap.php">Đăng nhập</a>
        <?php endif; ?>
    </div>
</nav>

<!-- CHI TIẾT SẢN PHẨM -->
<main class="detail-container">

    <h2>CHI TIẾT SẢN PHẨM</h2>

    <div class="detail-box">

        <!-- HÌNH ẢNH -->
        <div class="detail-image">

            <?php if (!empty($sp['HinhAnh'])): ?>

                <img
                    src="<?php echo htmlspecialchars(duongDanAnhChiTiet($sp['HinhAnh'])); ?>"
                    alt="<?php echo htmlspecialchars($sp['TenSP']); ?>"
                >

            <?php else: ?>

                <p>Chưa có hình ảnh sản phẩm</p>

            <?php endif; ?>

        </div>

        <!-- THÔNG TIN -->
        <div class="detail-info">

            <p class="detail-category">
                Danh mục:
                <?php echo htmlspecialchars($sp['TenDM']); ?>
            </p>

            <h2>
                <?php echo htmlspecialchars($sp['TenSP']); ?>
            </h2>

            <p class="detail-price">
                <?php
                echo number_format(
                    (float)$sp['DonGia'],
                    0,
                    ',',
                    '.'
                );
                ?> VNĐ
            </p>

            <p>
                Số lượng còn:
                <?php echo (int)$sp['SoLuongTon']; ?>
            </p>

            <div class="detail-description">
                <h3>Mô tả sản phẩm</h3>

                <p>
                    <?php
                    echo !empty($sp['MoTa'])
                        ? nl2br(htmlspecialchars($sp['MoTa']))
                        : "Chưa có mô tả cho sản phẩm này.";
                    ?>
                </p>
            </div>

            <!-- THÊM VÀO GIỎ HÀNG -->
            <?php if ((int)$sp['SoLuongTon'] > 0): ?>

                <form method="POST" action="giohang.php">

                    <input type="hidden"
                           name="hanhDong"
                           value="them">

                    <input type="hidden"
                           name="MaSP"
                           value="<?php echo (int)$sp['MaSP']; ?>">

                    <label for="SL">Số lượng mua:</label>

                    <input
                        type="number"
                        id="SL"
                        name="SL"
                        class="quantity-input"
                        value="1"
                        min="1"
                        max="<?php echo (int)$sp['SoLuongTon']; ?>"
                        required
                    >

                    <button type="submit" class="btn-cart">
                        Thêm vào giỏ hàng
                    </button>

                </form>

            <?php else: ?>

                <p style="color:red;font-weight:bold;">
                    Sản phẩm đã hết hàng
                </p>

            <?php endif; ?>

            <a href="sanpham.php" class="btn-back">
                ← Quay lại danh sách sản phẩm
            </a>

        </div>

    </div>

</main>

<!-- FOOTER -->
<footer class="footer">
    <div class="footer-container">

        <div class="footer-col">
            <h3>StudyStore</h3>
            <p>Cửa hàng dụng cụ học tập dành cho mọi người.</p>
        </div>

        <div class="footer-col">
            <h4>Thông tin liên hệ</h4>
            <p>Điện thoại: 0358564323</p>
            <p>Email: kimsarat0354399075@gmail.com</p>
            <p>Địa chỉ: Vĩnh Long, Việt Nam</p>
        </div>

        <div class="footer-col">
            <h4>Zalo và Facebook</h4>
            <p><a href="https://zalo.me/0358564323" target="_blank" rel="noopener noreferrer">Zalo: 0358564323</a></p>
            <p><a href="https://www.facebook.com/" target="_blank" rel="noopener noreferrer">Facebook: saratkim</a></p>
        </div>

    </div>

    <div class="footer-bottom">
        <p>&copy; 2026 StudyStore - Đồ án cơ sở ngành</p>
    </div>
</footer>

</body>
</html>
