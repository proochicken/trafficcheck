<?php
/**
 * QUẢN LÝ PHƯƠNG TIỆN (thêm / sửa / xóa bằng AJAX) - cùng cách làm với admin/index.php
 */
require '../config.php';
if (empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}
$title = 'Phương tiện';
$menu = 'vehicles';
require '../includes/header.php';
?>
<div class="container my-4" style="max-width: 1000px">
    <div class="card">
        <div class="card-header bg-white d-flex gap-2 py-3">
            <input id="q" class="form-control" style="max-width:260px" placeholder="Tìm biển số / hãng xe...">
            <button class="btn btn-primary ms-auto" onclick="openForm(null)"><i class="bi bi-plus-lg"></i> Thêm phương tiện</button>
        </div>
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Biển số</th><th>Loại xe</th><th>Hãng</th><th>Màu</th><th class="text-center">Số lỗi</th><th class="text-end">Thao tác</th></tr></thead>
            <tbody id="rows"></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="formModal">
    <div class="modal-dialog">
        <form class="modal-content" id="form">
            <div class="modal-header"><h5 class="modal-title" id="formTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id">
                <label class="form-label">Biển số</label>
                <input name="license_plate" class="form-control mb-3 text-uppercase" placeholder="51A-123.45" required>
                <label class="form-label">Loại xe</label>
                <select name="vehicle_type" class="form-select mb-3">
                    <?php foreach (VEHICLE_TYPES as $k => $text): ?><option value="<?= $k ?>"><?= $text ?></option><?php endforeach; ?>
                </select>
                <label class="form-label">Hãng xe</label>
                <input name="brand" class="form-control mb-3">
                <label class="form-label">Màu</label>
                <input name="color" class="form-control">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Đóng</button>
                <button class="btn btn-primary">Lưu</button>
            </div>
        </form>
    </div>
</div>

<?php require '../includes/footer.php'; ?>
<script>
  const form = document.getElementById("form");
  const modal = new bootstrap.Modal("#formModal");
  let rows = [];

  async function load() {
    const q = document.getElementById("q").value;
    rows = (await api("admin/api.php?action=vehicle_list&q=" + encodeURIComponent(q))).rows;
    document.getElementById("rows").innerHTML = rows.map((x, i) => `
      <tr>
        <td><span class="plate">${formatPlate(x.license_plate)}</span></td>
        <td>${VEHICLE_TYPES[x.vehicle_type]}</td>
        <td>${escapeHtml(x.brand)}</td>
        <td>${escapeHtml(x.color)}</td>
        <td class="text-center">${x.total}</td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-light" onclick="openForm(rows[${i}])"><i class="bi bi-pencil"></i></button>
          <button class="btn btn-sm btn-light text-danger" onclick="remove(${x.id})"><i class="bi bi-trash"></i></button>
        </td>
      </tr>`).join("");
  }
  document.getElementById("q").addEventListener("input", load);

  // x = null: thêm mới ; x = 1 dòng trong bảng: sửa (dữ liệu đã có sẵn, không cần gọi API)
  function openForm(x) {
    form.reset();
    form.elements.id.value = x ? x.id : 0;
    document.getElementById("formTitle").textContent = x ? "Sửa phương tiện" : "Thêm phương tiện";
    if (x) {
      form.elements.license_plate.value = formatPlate(x.license_plate);
      form.elements.vehicle_type.value = x.vehicle_type;
      form.elements.brand.value = x.brand;
      form.elements.color.value = x.color;
    }
    modal.show();
  }

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(form)); // { id, license_plate, vehicle_type, brand, color }
    data.action = "vehicle_save";
    try {
      await api("admin/api.php", data);
      modal.hide();
      toast("Đã lưu phương tiện");
      load();
    } catch (err) {
      toast(err.message, "danger");
    }
  });

  async function remove(id) {
    if (!confirm("Xóa phương tiện này?")) return;
    try {
      await api("admin/api.php", { action: "vehicle_delete", id });
      toast("Đã xóa phương tiện");
      load();
    } catch (err) {
      toast(err.message, "danger");
    }
  }

  load();
</script>
</body>
</html>
