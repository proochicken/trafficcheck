// APP.JS - các hàm JavaScript dùng chung cho mọi trang

/**
 * Gọi API bằng AJAX (fetch) và nhận JSON.
 *   api("api.php?action=search&plate=51A12345")         -> GET
 *   api("admin/api.php", { action: "delete", id: 3 })    -> POST
 *   api("admin/api.php", formData)                       -> POST có file
 * Server trả { ok: false, message } thì ném lỗi để nơi gọi bắt bằng try/catch.
 */
async function api(path, data = null) {
  const options = { headers: { "X-CSRF-Token": APP.csrf } };
  if (data) {
    options.method = "POST";
    options.body = data instanceof FormData ? data : new URLSearchParams(data);
  }
  const res = await fetch(APP.base + "/" + path, options);
  const json = await res.json();
  if (!json.ok) throw new Error(json.message || "Có lỗi xảy ra");
  return json;
}

/** Hiện thông báo nhỏ góc màn hình. type: success | danger | warning */
function toast(message, type = "success") {
  const el = document.createElement("div");
  el.className = `toast text-bg-${type} border-0`;
  el.innerHTML = `<div class="toast-body">${escapeHtml(message)}</div>`;
  document.getElementById("toastArea").appendChild(el);
  new bootstrap.Toast(el, { delay: 3000 }).show();
}

/** Chống XSS khi chèn chữ vào innerHTML */
function escapeHtml(s) {
  return String(s ?? "").replace(/[&<>"']/g, (c) =>
    ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c],
  );
}

/** 1500000 -> "1.500.000 ₫" */
function money(n) {
  return Number(n).toLocaleString("vi-VN") + " ₫";
}

/** "51a-123.45" -> "51A12345" */
function normalizePlate(p) {
  return String(p).toUpperCase().replace(/[^A-Z0-9]/g, "");
}

/** "51A12345" -> "51A-123.45" (giống format_plate bên PHP) */
function formatPlate(p) {
  const m = String(p).match(/^([0-9]{2}[A-Z]{1,2}[0-9]??)([0-9]{4,5})$/);
  if (!m) return p;
  return m[1] + "-" + (m[2].length == 5 ? m[2].slice(0, 3) + "." + m[2].slice(3) : m[2]);
}

/** "2026-10-05 07:30:00" -> "07:30 05/10/2026" */
function formatDate(s) {
  const [d, t] = s.split(" ");
  return t.slice(0, 5) + " " + d.split("-").reverse().join("/");
}

const STATUS = { pending: "Chờ xác minh", unpaid: "Chưa nộp phạt", paid: "Đã nộp phạt", cancelled: "Đã hủy" };
const VEHICLE_TYPES = { car: "Ô tô", motorbike: "Xe máy", truck: "Xe tải" };

/** Huy hiệu trạng thái có màu */
function badge(status) {
  return `<span class="badge st-${status}">${STATUS[status]}</span>`;
}
