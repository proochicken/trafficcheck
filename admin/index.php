<?php
/**
 * QUẢN LÝ HỒ SƠ VI PHẠM (thêm / sửa / xóa bằng AJAX)
 * Dữ liệu bảng lấy từ admin/api.php?action=list, form thêm/sửa nằm trong modal.
 */
require '../config.php';
if (empty($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '/login.php');   // chưa đăng nhập -> về trang login
    exit;
}

// Dữ liệu cho 2 ô chọn trong form
$vehicles = db('SELECT id, license_plate FROM vehicles ORDER BY license_plate')->fetchAll();
$types = db('SELECT id, code, name, reference_fine FROM violation_types ORDER BY code')->fetchAll();

$title = 'Hồ sơ vi phạm';
$menu = 'violations';
require '../includes/header.php';
?>
<div class="container my-4">
    <!-- 4 thẻ thống kê (JS điền số) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3"><div class="card card-body stat"><span>Tổng hồ sơ</span><b id="sTotal">–</b></div></div>
        <div class="col-6 col-lg-3"><div class="card card-body stat"><span>Chờ xác minh</span><b id="sPending" class="text-warning">–</b></div></div>
        <div class="col-6 col-lg-3"><div class="card card-body stat"><span>Chưa nộp phạt</span><b id="sUnpaid" class="text-danger">–</b></div></div>
        <div class="col-6 col-lg-3"><div class="card card-body stat"><span>Đã thu</span><b id="sCollected" class="text-success">–</b></div></div>
    </div>

    <div class="card">
        <div class="card-header bg-white d-flex flex-wrap gap-2 py-3">
            <input id="q" class="form-control" style="max-width:260px" placeholder="Tìm biển số / địa điểm...">
            <select id="filterStatus" class="form-select" style="max-width:200px">
                <option value="">Mọi trạng thái</option>
                <?php foreach (STATUS as $k => $text): ?><option value="<?= $k ?>"><?= $text ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-primary ms-auto" onclick="openForm(0)"><i class="bi bi-plus-lg"></i> Thêm hồ sơ</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>#</th><th>Biển số</th><th>Lỗi vi phạm</th><th>Thời gian / Địa điểm</th>
                    <th class="text-end">Tiền phạt</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                <tbody id="rows"></tbody>
            </table>
        </div>
    </div>
</div>

<!-- MODAL FORM THÊM / SỬA -->
<div class="modal fade" id="formModal">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="form">
            <div class="modal-header"><h5 class="modal-title" id="formTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <input type="hidden" name="id">
                <div class="col-md-6">
                    <label class="form-label">Phương tiện</label>
                    <select name="vehicle_id" class="form-select" required>
                        <?php foreach ($vehicles as $x): ?>
                            <option value="<?= $x['id'] ?>"><?= e(format_plate($x['license_plate'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Loại vi phạm</label>
                    <select name="violation_type_id" class="form-select" required>
                        <?php foreach ($types as $t): ?>
                            <!-- data-fine: mức phạt tham khảo, chọn loại lỗi thì tự điền vào ô tiền phạt -->
                            <option value="<?= $t['id'] ?>" data-fine="<?= (int) $t['reference_fine'] ?>"><?= e($t['code'] . ' – ' . $t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Thời gian vi phạm</label>
                    <input type="datetime-local" name="occurred_at" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Tiền phạt (₫)</label>
                    <input type="number" name="fine_amount" min="0" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Địa điểm</label>
                    <input name="location" class="form-control" required>
                </div>
                <div class="col-md-4"><label class="form-label">Vĩ độ (không bắt buộc)</label><input name="latitude" class="form-control"></div>
                <div class="col-md-4"><label class="form-label">Kinh độ (không bắt buộc)</label><input name="longitude" class="form-control"></div>
                <div class="col-md-4">
                    <label class="form-label">Trạng thái</label>
                    <select name="status" class="form-select">
                        <option value="pending">Chờ xác minh</option>
                        <option value="unpaid">Chưa nộp phạt</option>
                        <option value="cancelled">Đã hủy</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Ảnh bằng chứng (JPG/PNG, chọn được nhiều ảnh)</label>
                    <div id="images" class="mb-2"></div>
                    <input type="file" name="images[]" class="form-control" accept="image/jpeg,image/png" multiple>
                </div>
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

  // ---------- 1. Tải danh sách (READ) ----------
  async function load() {
    const q = document.getElementById("q").value;
    const status = document.getElementById("filterStatus").value;
    const data = await api(`admin/api.php?action=list&q=${encodeURIComponent(q)}&status=${status}`);

    document.getElementById("sTotal").textContent = data.stats.total;
    document.getElementById("sPending").textContent = data.stats.pending;
    document.getElementById("sUnpaid").textContent = data.stats.unpaid;
    document.getElementById("sCollected").textContent = money(data.stats.collected);

    document.getElementById("rows").innerHTML = data.rows.map((v) => `
      <tr>
        <td>${v.id}</td>
        <td><span class="plate">${formatPlate(v.license_plate)}</span></td>
        <td>${escapeHtml(v.type_name)}</td>
        <td class="small">${formatDate(v.occurred_at)}<div class="text-muted">${escapeHtml(v.location)}</div></td>
        <td class="text-end fw-semibold">${money(v.fine_amount)}</td>
        <td>${badge(v.status)}</td>
        <td class="text-end text-nowrap">
          <button class="btn btn-sm btn-light" onclick="openForm(${v.id})" title="Sửa"><i class="bi bi-pencil"></i></button>
          <button class="btn btn-sm btn-light text-danger" onclick="remove(${v.id})" title="Xóa"><i class="bi bi-trash"></i></button>
        </td>
      </tr>`).join("") || `<tr><td colspan="7" class="text-center text-muted py-4">Không có hồ sơ</td></tr>`;
  }

  // Gõ ô tìm kiếm / đổi trạng thái -> tải lại bảng
  document.getElementById("q").addEventListener("input", load);
  document.getElementById("filterStatus").addEventListener("change", load);

  // ---------- 2. Mở form: id = 0 là thêm mới, id > 0 là sửa ----------
  async function openForm(id) {
    form.reset();
    form.elements.id.value = 0;
    document.getElementById("images").innerHTML = "";
    document.getElementById("formTitle").textContent = id ? "Sửa hồ sơ #" + id : "Thêm hồ sơ";

    if (id) {
      const { violation: v } = await api("admin/api.php?action=get&id=" + id);
      // Đổ dữ liệu vào các ô theo đúng tên cột
      for (const name of ["id", "vehicle_id", "violation_type_id", "location", "latitude", "longitude", "status"]) {
        form.elements[name].value = v[name] ?? "";
      }
      form.elements.occurred_at.value = v.occurred_at.slice(0, 16).replace(" ", "T");
      form.elements.fine_amount.value = parseInt(v.fine_amount);
      showImages(v.images);
    }
    modal.show();
  }

  // Chọn loại vi phạm -> tự điền mức phạt tham khảo
  form.elements.violation_type_id.addEventListener("change", (e) => {
    form.elements.fine_amount.value = e.target.selectedOptions[0].dataset.fine;
  });

  // Ảnh đã có của hồ sơ, mỗi ảnh có nút xóa
  function showImages(images) {
    document.getElementById("images").innerHTML = images.map((img) => `
      <span class="thumb" id="img${img.id}">
        <img src="${APP.base}/${img.file_path}">
        <button type="button" class="btn btn-danger btn-sm" onclick="removeImage(${img.id})">×</button>
      </span>`).join("");
  }

  async function removeImage(id) {
    await api("admin/api.php", { action: "delete_image", id });
    document.getElementById("img" + id).remove();
  }

  // ---------- 3. Lưu (CREATE / UPDATE) ----------
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const data = new FormData(form); // FormData gửi được cả file ảnh
    data.append("action", "save");
    try {
      await api("admin/api.php", data);
      modal.hide();
      toast("Đã lưu hồ sơ");
      load();
    } catch (err) {
      toast(err.message, "danger");
    }
  });

  // ---------- 4. Xóa (DELETE) ----------
  async function remove(id) {
    if (!confirm("Xóa hồ sơ #" + id + "?")) return;
    try {
      await api("admin/api.php", { action: "delete", id });
      toast("Đã xóa hồ sơ");
      load();
    } catch (err) {
      toast(err.message, "danger");
    }
  }

  load();
</script>
</body>
</html>
