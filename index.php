<?php
/**
 * TRANG CHỦ - TRA CỨU VI PHẠM THEO BIỂN SỐ
 * Nhập biển số -> JS gọi AJAX tới api.php?action=search -> vẽ kết quả, không tải lại trang.
 */
require 'config.php';
$title = 'Tra cứu phương tiện vi phạm';
$menu = 'lookup';
require 'includes/header.php';
?>
<section class="hero">
    <div class="container text-center">
        <h1 class="fw-bold mb-2">Tra cứu phạt nguội</h1>
        <p class="text-white-50 mb-4">Nhập biển số xe để xem các lỗi vi phạm và nộp phạt trực tuyến</p>
        <form id="searchForm" class="d-flex justify-content-center gap-2 flex-wrap">
            <input id="plate" class="plate-input" placeholder="51A-123.45" maxlength="12" autocomplete="off">
            <button class="btn btn-warning btn-lg fw-bold px-4"><i class="bi bi-search"></i> Tra cứu</button>
        </form>
        <p class="small text-white-50 mt-3 mb-0">Dữ liệu thử: 51A-123.45 · 59B1-234.56 · 30H-678.90</p>
    </div>
</section>

<div class="container my-4" style="max-width: 860px">
    <div id="result"></div>
</div>

<?php require 'includes/footer.php'; ?>
<script>
  const form = document.getElementById("searchForm");
  const input = document.getElementById("plate");
  const result = document.getElementById("result");

  form.addEventListener("submit", async (e) => {
    e.preventDefault(); // chặn tải lại trang
    const plate = normalizePlate(input.value);
    result.innerHTML = `<div class="text-center py-4"><div class="spinner-border text-primary"></div></div>`;

    try {
      const data = await api("api.php?action=search&plate=" + plate); // GỌI AJAX
      input.value = formatPlate(plate);
      history.replaceState(null, "", "?plate=" + plate); // để nút "quay lại" giữ kết quả
      render(data);
    } catch (err) {
      result.innerHTML = `<div class="alert alert-danger">${escapeHtml(err.message)}</div>`;
    }
  });

  function render(data) {
    if (!data.vehicle) {
      result.innerHTML = `<div class="card card-body text-center py-5">
        <i class="bi bi-emoji-smile fs-1 text-success"></i>
        <h4 class="mt-2">Không có vi phạm</h4>
        <p class="text-muted mb-0">Biển số này không có hồ sơ vi phạm nào.</p></div>`;
      return;
    }

    const v = data.vehicle;
    const unpaid = data.violations.filter((x) => x.status === "unpaid");
    const total = unpaid.reduce((sum, x) => sum + Number(x.fine_amount), 0);

    const items = data.violations.map((x) => `
      <div class="violation-item st-border-${x.status}">
        <div>
          <div class="fw-semibold">${escapeHtml(x.type_name)} ${badge(x.status)}</div>
          <div class="small text-muted">
            <i class="bi bi-clock"></i> ${formatDate(x.occurred_at)} &nbsp;
            <i class="bi bi-geo-alt"></i> ${escapeHtml(x.location)}
          </div>
        </div>
        <div class="text-end">
          <div class="fw-bold fs-5">${money(x.fine_amount)}</div>
          <a class="btn btn-sm btn-outline-primary" href="violation.php?id=${x.id}">Chi tiết</a>
        </div>
      </div>`).join("");

    result.innerHTML = `
      <div class="card card-body">
        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
          <span class="plate fs-3">${formatPlate(v.license_plate)}</span>
          <div class="text-muted">${VEHICLE_TYPES[v.vehicle_type]} · ${escapeHtml(v.brand || "")} · ${escapeHtml(v.color || "")}</div>
        </div>
        ${unpaid.length
          ? `<div class="alert alert-danger"><b>Còn ${unpaid.length} lỗi chưa nộp phạt</b> – tổng ${money(total)}</div>`
          : `<div class="alert alert-success"><b>Không còn lỗi nào chưa nộp phạt.</b></div>`}
        ${items || '<p class="text-muted mb-0">Chưa có hồ sơ nào được công bố.</p>'}
      </div>`;
  }

  // Mở trang dạng index.php?plate=51A12345 -> tự tra cứu luôn
  const urlPlate = new URLSearchParams(location.search).get("plate");
  if (urlPlate) {
    input.value = urlPlate;
    form.requestSubmit();
  }
</script>
</body>
</html>
