<?php
/**
 * CHI TIẾT HỒ SƠ VI PHẠM + NỘP PHẠT BẰNG MÃ QR
 *   violation.php?id=12
 */
require 'config.php';

$id = (int) ($_GET['id'] ?? 0);
$v = db(
    "SELECT v.*, x.license_plate, x.vehicle_type, x.brand, x.color,
            t.name AS type_name, t.description AS type_desc, u.full_name AS officer
     FROM violations v
     JOIN vehicles x        ON x.id = v.vehicle_id
     JOIN violation_types t ON t.id = v.violation_type_id
     JOIN users u           ON u.id = v.created_by
     WHERE v.id = ? AND v.status <> 'pending'",
    [$id]
)->fetch();

if (!$v) {
    http_response_code(404);
    exit('Không tìm thấy hồ sơ. <a href="' . BASE_URL . '/">Về trang chủ</a>');
}

$images = db('SELECT file_path FROM violation_evidence WHERE violation_id = ?', [$id])->fetchAll();

$title = 'Hồ sơ #' . $v['id'];
require 'includes/header.php';
?>
<div class="container my-4" style="max-width: 960px">
    <a href="<?= BASE_URL ?>/?plate=<?= e($v['license_plate']) ?>"><i class="bi bi-arrow-left"></i> Quay lại kết quả tra cứu</a>

    <div class="row g-4 mt-1">
        <!-- Thông tin hồ sơ -->
        <div class="col-lg-8">
            <div class="card card-body">
                <h3 class="mb-3">Hồ sơ #<?= $v['id'] ?>
                    <span class="badge st-<?= $v['status'] ?> fs-6 align-middle"><?= STATUS[$v['status']] ?></span></h3>

                <table class="table mb-0">
                    <tr><th style="width:170px">Biển số</th>
                        <td><span class="plate"><?= e(format_plate($v['license_plate'])) ?></span>
                            <?= VEHICLE_TYPES[$v['vehicle_type']] ?> · <?= e($v['brand']) ?> · <?= e($v['color']) ?></td></tr>
                    <tr><th>Lỗi vi phạm</th>
                        <td><b><?= e($v['type_name']) ?></b><div class="small text-muted"><?= e($v['type_desc']) ?></div></td></tr>
                    <tr><th>Thời gian</th><td><?= date('H:i d/m/Y', strtotime($v['occurred_at'])) ?></td></tr>
                    <tr><th>Địa điểm</th>
                        <td><?= e($v['location']) ?>
                            <?php if ($v['latitude']): ?>
                                <!-- Có tọa độ GPS -> link mở Google Maps -->
                                <a target="_blank" href="https://www.google.com/maps?q=<?= $v['latitude'] ?>,<?= $v['longitude'] ?>">
                                    <i class="bi bi-map"></i> Xem bản đồ</a>
                            <?php endif; ?></td></tr>
                    <tr><th>Cán bộ ghi nhận</th><td><?= e($v['officer']) ?></td></tr>
                </table>
            </div>

            <div class="card card-body mt-4">
                <h5><i class="bi bi-camera"></i> Ảnh bằng chứng</h5>
                <div class="row g-2">
                    <?php foreach ($images as $img): ?>
                        <div class="col-6 col-md-4">
                            <a href="<?= BASE_URL . '/' . e($img['file_path']) ?>" target="_blank">
                                <img src="<?= BASE_URL . '/' . e($img['file_path']) ?>" class="img-fluid rounded border"></a>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$images): ?><p class="text-muted mb-0">Chưa có ảnh.</p><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Tiền phạt + nút nộp phạt -->
        <div class="col-lg-4">
            <div class="card card-body fine-card">
                <div class="text-muted small">SỐ TIỀN PHẠT</div>
                <div class="fs-2 fw-bold text-danger mb-3"><?= money($v['fine_amount']) ?></div>

                <?php if ($v['status'] === 'unpaid'): ?>
                    <label class="form-label small">Phương thức thanh toán</label>
                    <select id="method" class="form-select mb-3">
                        <option value="bank_transfer">Chuyển khoản ngân hàng (VietQR)</option>
                        <option value="gateway">Ví điện tử MoMo</option>
                    </select>
                    <button id="btnPay" class="btn btn-danger w-100"><i class="bi bi-qr-code"></i> Nộp phạt trực tuyến</button>
                <?php else: ?>
                    <div class="alert alert-secondary mb-0">Hồ sơ <?= mb_strtolower(STATUS[$v['status']]) ?>.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal hiện mã QR -->
<div class="modal fade" id="payModal" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content text-center">
            <div class="modal-header"><h5 class="modal-title">Quét mã để thanh toán</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="payBody"></div>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
<script src="<?= BASE_URL ?>/assets/vendor/qrcode/qrcode.js"></script>
<script>
  const violationId = <?= $v['id'] ?>;
  const amount = <?= (int) $v['fine_amount'] ?>;
  const demo = <?= DEMO_MODE ? 'true' : 'false' ?>;
  const modal = new bootstrap.Modal("#payModal");
  const body = document.getElementById("payBody");
  let code, seconds, timer;

  document.getElementById("btnPay")?.addEventListener("click", async () => {
    try {
      // 1. Gọi AJAX tạo mã thanh toán
      const method = document.getElementById("method").value;
      const data = await api("api.php", { action: "pay_create", violation_id: violationId, method });
      code = data.code;
      seconds = data.seconds;

      // 2. Vẽ mã QR (nội dung: số tài khoản + số tiền + mã giao dịch)
      const qr = qrcode(0, "M");
      qr.addData(`TRAFFICCHECK|STK:0123456789|SOTIEN:${amount}|ND:${code}`);
      qr.make();

      body.innerHTML = `
        <div class="qr-box mx-auto">${qr.createSvgTag({ cellSize: 5, scalable: true })}</div>
        <p class="mt-3 mb-1">Số tiền: <b class="text-danger">${money(amount)}</b></p>
        <p class="mb-1">Nội dung chuyển khoản: <b>${code}</b></p>
        <p>Mã hết hạn sau <b id="countdown"></b></p>
        <div class="small text-muted"><span class="spinner-grow spinner-grow-sm text-success"></span> Đang chờ thanh toán...</div>
        ${demo ? `<button class="btn btn-success btn-sm mt-3" id="btnSim">Giả lập: ngân hàng đã nhận tiền</button>` : ""}`;
      document.getElementById("btnSim")?.addEventListener("click", () => api("api.php", { action: "pay_simulate", code }));

      modal.show();
      clearInterval(timer);
      timer = setInterval(tick, 1000); // mỗi giây chạy hàm tick()
      tick();
    } catch (err) {
      toast(err.message, "danger");
    }
  });

  // 3. Mỗi giây: giảm đồng hồ; cứ 3 giây hỏi server 1 lần xem đã thanh toán chưa (polling)
  async function tick() {
    document.getElementById("countdown").textContent =
      String(Math.floor(seconds / 60)).padStart(2, "0") + ":" + String(seconds % 60).padStart(2, "0");
    seconds--;
    if (seconds % 3 !== 0 && seconds > 0) return;

    const { payment } = await api("api.php?action=pay_status&code=" + code);
    if (payment.status === "succeeded") {
      clearInterval(timer);
      body.innerHTML = `
        <i class="bi bi-check-circle-fill text-success" style="font-size:4rem"></i>
        <h4 class="mt-2">Nộp phạt thành công!</h4>
        <p class="mb-1">Mã thanh toán: <b>${code}</b></p>
        <p class="mb-1">Mã giao dịch ngân hàng: <b>${payment.provider_transaction_id}</b></p>
        <p>Thời gian: ${formatDate(payment.paid_at)}</p>
        <button class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> In biên lai</button>
        <button class="btn btn-primary" onclick="location.reload()">Xong</button>`;
    } else if (payment.status !== "pending" || seconds < 0) {
      clearInterval(timer);
      body.innerHTML = `<i class="bi bi-x-circle-fill text-danger" style="font-size:4rem"></i>
        <h5 class="mt-2">Mã thanh toán đã hết hạn</h5><p>Vui lòng đóng và tạo mã mới.</p>`;
    }
  }

  // Đóng modal -> dừng đồng hồ
  document.getElementById("payModal").addEventListener("hidden.bs.modal", () => clearInterval(timer));
</script>
</body>
</html>
