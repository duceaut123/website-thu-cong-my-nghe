<?php require __DIR__ . '/bootstrap.php'; ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Báo cáo sản phẩm | Thủ Công Việt</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

    <style>
        :root {
            --primary: #78512e;
            --primary-dark: #4d321d;
            --gold: #c99b52;
            --background: #f7f5f0;
            --white: #ffffff;
            --text: #30291f;
            --muted: #81786d;
            --border: #e9e2d7;
            --green: #27845c;
            --red: #c34b43;
            --shadow: 0 5px 20px rgba(65, 45, 24, .06);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px;
            color: var(--text);
            background: var(--background);
            font-family: Arial, Helvetica, sans-serif;
        }

        .container {
            max-width: 1450px;
            margin: 0 auto;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }

        .page-header h1 {
            margin: 0 0 8px;
            font-size: 28px;
            color: var(--primary-dark);
        }

        .page-header p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .brand {
            color: var(--primary);
            font-weight: bold;
            white-space: nowrap;
        }

        .panel {
            padding: 22px;
            margin-bottom: 22px;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: var(--shadow);
        }

        .panel-title {
            margin: 0 0 18px;
            font-size: 17px;
            font-weight: bold;
            color: var(--primary-dark);
        }

        .filters {
            display: grid;
            grid-template-columns: repeat(3, minmax(160px, 1fr)) auto;
            align-items: end;
            gap: 16px;
        }

        .field label {
            display: block;
            margin-bottom: 8px;
            font-size: 13px;
            font-weight: bold;
            color: var(--muted);
        }

        input, select {
            width: 100%;
            height: 42px;
            padding: 0 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: #fff;
            color: var(--text);
            outline: none;
        }

        input:focus, select:focus {
            border-color: var(--gold);
        }

        button {
            height: 42px;
            padding: 0 17px;
            border: none;
            border-radius: 8px;
            color: white;
            background: var(--primary);
            cursor: pointer;
            font-weight: bold;
        }

        button:hover {
            background: var(--primary-dark);
        }

        .summary {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }

        .summary-card {
            padding: 22px;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: var(--shadow);
        }

        .summary-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .summary-label {
            color: var(--muted);
            font-size: 13px;
        }

        .summary-icon {
            display: grid;
            place-items: center;
            width: 40px;
            height: 40px;
            color: var(--primary);
            background: #f6eee2;
            border-radius: 10px;
        }

        .summary-value {
            margin-top: 16px;
            font-size: 27px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .summary-note {
            margin-top: 8px;
            color: var(--muted);
            font-size: 12px;
        }

        .charts {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 22px;
            margin-bottom: 22px;
        }

        .chart-box {
            position: relative;
            height: 320px;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            white-space: nowrap;
        }

        th, td {
            padding: 13px 14px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            font-size: 13px;
        }

        th {
            color: var(--primary-dark);
            background: #faf7f1;
            font-weight: bold;
        }

        tbody tr:hover {
            background: #fdfbf7;
        }

        td.empty {
            padding: 28px;
            color: var(--muted);
            text-align: center;
        }

        .status {
            padding: 12px 15px;
            margin-bottom: 22px;
            color: var(--muted);
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.6;
        }

        .status.error {
            color: var(--red);
            border-color: #f1ceca;
            background: #fff8f7;
        }

        .status.success {
            color: var(--green);
        }

        .money {
            font-weight: bold;
            color: var(--primary);
        }

        @media (max-width: 1000px) {
            .summary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .filters {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .charts {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            body {
                padding: 13px;
            }

            .page-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .page-header h1 {
                font-size: 23px;
            }

            .summary {
                gap: 10px;
            }

            .summary-card {
                padding: 15px;
            }

            .summary-value {
                font-size: 21px;
            }

            .filters {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 15px;
            }
        }
    </style>
    <script src="js/notifications.js"></script>
<script src="js/mysql-compat.js"></script>
</head>

<body>
<div class="container">

    <header class="page-header">
        <div>
            <h1><i class="fa-solid fa-chart-line"></i> Báo cáo sản phẩm</h1>
            <p>Theo dõi doanh thu và tình hình kinh doanh sản phẩm</p>
        </div>
        <div class="brand">THỦ CÔNG VIỆT</div>
    </header>

    <div id="status" class="status">
        <i class="fa-solid fa-spinner fa-spin"></i>
        Đang kết nối cơ sở dữ liệu...
    </div>

    <section class="panel">
        <h2 class="panel-title">
            <i class="fa-solid fa-filter"></i> Bộ lọc thống kê
        </h2>

        <div class="filters">
            <div class="field">
                <label for="fromDate">Từ ngày</label>
                <input type="date" id="fromDate">
            </div>

            <div class="field">
                <label for="toDate">Đến ngày</label>
                <input type="date" id="toDate">
            </div>

            <div class="field">
                <label for="categoryFilter">Danh mục</label>
                <select id="categoryFilter">
                    <option value="all">Tất cả danh mục</option>
                </select>
            </div>

            <button id="reset" type="button">
                <i class="fa-solid fa-rotate-left"></i> Đặt lại
            </button>
        </div>
    </section>

    <section class="summary">
        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Tổng sản phẩm</span>
                <span class="summary-icon">
                    <i class="fa-solid fa-box"></i>
                </span>
            </div>
            <div id="totalProducts" class="summary-value">0</div>
            <div class="summary-note">Sản phẩm thuộc danh mục đang chọn</div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Tổng đơn hàng</span>
                <span class="summary-icon">
                    <i class="fa-solid fa-receipt"></i>
                </span>
            </div>
            <div id="totalOrders" class="summary-value">0</div>
            <div class="summary-note">Không tính đơn đã hủy</div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Tổng doanh thu</span>
                <span class="summary-icon">
                    <i class="fa-solid fa-sack-dollar"></i>
                </span>
            </div>
            <div id="totalRevenue" class="summary-value">0 ₫</div>
            <div class="summary-note">Chỉ tính đơn hàng hoàn thành</div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <span class="summary-label">Nhóm có bán hàng</span>
                <span class="summary-icon">
                    <i class="fa-solid fa-layer-group"></i>
                </span>
            </div>
            <div id="activeSubs" class="summary-value">0</div>
            <div class="summary-note">Danh mục con có đơn hoàn thành</div>
        </div>
    </section>

    <section class="charts">
        <div class="panel">
            <h2 class="panel-title">Doanh thu theo nhóm sản phẩm</h2>
            <div class="chart-box">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="panel">
            <h2 class="panel-title">Số lượng bán theo nhóm sản phẩm</h2>
            <div class="chart-box">
                <canvas id="quantityChart"></canvas>
            </div>
        </div>
    </section>

    <section class="panel">
        <h2 class="panel-title">Thống kê theo danh mục</h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Danh mục</th>
                    <th>Danh mục con</th>
                    <th>Số sản phẩm</th>
                    <th>Số đơn hoàn thành</th>
                    <th>Số lượng bán</th>
                    <th>Doanh thu</th>
                    <th>Tỷ trọng</th>
                </tr>
                </thead>
                <tbody id="categoryRows">
                    <tr>
                        <td colspan="7" class="empty">Đang tải dữ liệu...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2 class="panel-title">Top sản phẩm theo doanh thu</h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Sản phẩm</th>
                    <th>Danh mục</th>
                    <th>Danh mục con</th>
                    <th>Số lượng bán</th>
                    <th>Số đơn hoàn thành</th>
                    <th>Doanh thu</th>
                </tr>
                </thead>
                <tbody id="productRows">
                    <tr>
                        <td colspan="6" class="empty">Đang tải dữ liệu...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

</div>

<script>
"use strict";

/*
 * FIREBASE
 * Giữ nguyên databaseURL của dự án.
 * Nếu cấu hình Firebase cũ có apiKey, authDomain, projectId,
 * appId hoặc các trường khác, hãy giữ lại đúng giá trị cũ.
 */
const firebaseConfig = {databaseURL: 'mysql://thucongviet'};

let db;
let products = [];
let orders = [];

let revenueChartInstance = null;
let quantityChartInstance = null;

/* =========================
   HÀM HỖ TRỢ
========================= */

function money(value) {
    const number = Number(value) || 0;

    return new Intl.NumberFormat("vi-VN", {
        style: "currency",
        currency: "VND",
        maximumFractionDigits: 0
    }).format(number);
}

function esc(value) {
    return String(value ?? "").replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;"
    })[character]);
}

function normalizeText(value) {
    return String(value ?? "")
        .trim()
        .toLowerCase()
        .normalize("NFC");
}

function getFirst(object, keys, fallback = "") {
    if (!object || typeof object !== "object") return fallback;

    for (const key of keys) {
        if (
            object[key] !== undefined &&
            object[key] !== null &&
            object[key] !== ""
        ) {
            return object[key];
        }
    }

    return fallback;
}

function toNumber(value) {
    if (typeof value === "number") {
        return Number.isFinite(value) ? value : 0;
    }

    if (typeof value === "string") {
        const cleaned = value
            .replace(/[₫đ\s]/gi, "")
            .trim();

        if (!cleaned) return 0;

        const parsed = Number(cleaned);
        if (Number.isFinite(parsed)) return parsed;

        const digits = cleaned.replace(/[^\d-]/g, "");
        return Number(digits) || 0;
    }

    return 0;
}

/*
 * Đọc ngày từ timestamp, chuỗi ISO hoặc định dạng dd/mm/yyyy,
 * dd-mm-yyyy. Hỗ trợ Firebase Timestamp.
 */
function dateValue(value) {
    if (value === undefined || value === null || value === "") {
        return null;
    }

    if (typeof value === "object") {
        if (typeof value.toDate === "function") {
            const date = value.toDate();
            return Number.isNaN(date.getTime()) ? null : date;
        }

        if (typeof value.seconds === "number") {
            const date = new Date(value.seconds * 1000);
            return Number.isNaN(date.getTime()) ? null : date;
        }

        if (typeof value.toMillis === "function") {
            const date = new Date(value.toMillis());
            return Number.isNaN(date.getTime()) ? null : date;
        }
    }

    if (typeof value === "number") {
        const date = new Date(
            value < 100000000000 ? value * 1000 : value
        );

        return Number.isNaN(date.getTime()) ? null : date;
    }

    const text = String(value).trim();
    if (!text) return null;

    const vietnameseDate = text.match(
        /^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/
    );

    if (vietnameseDate) {
        const day = Number(vietnameseDate[1]);
        const month = Number(vietnameseDate[2]) - 1;
        const year = Number(vietnameseDate[3]);
        const date = new Date(year, month, day);

        if (
            date.getFullYear() !== year ||
            date.getMonth() !== month ||
            date.getDate() !== day
        ) {
            return null;
        }

        return date;
    }

    const date = new Date(text);
    return Number.isNaN(date.getTime()) ? null : date;
}

function orderDate(order) {
    return dateValue(getFirst(order, [
        "createdAt",
        "created_at",
        "ngayDat",
        "ngay_dat",
        "orderDate",
        "order_date",
        "date",
        "timestamp",
        "created",
        "thoiGianDat",
        "ngayTao"
    ], null));
}

function orderStatus(order) {
    return normalizeText(getFirst(order, [
        "status",
        "trangThai",
        "trang_thai",
        "orderStatus",
        "order_status",
        "tinhTrang"
    ], ""));
}

function isCancelled(order) {
    const status = orderStatus(order);

    return status.includes("hủy") ||
           status.includes("huỷ") ||
           status.includes("cancel");
}

function isCompleted(order) {
    const status = orderStatus(order);

    return [
        "hoàn thành",
        "hoan thanh",
        "xong"
    ].includes(status);
}

function subOf(product) {
    return String(getFirst(product, [
        "subcategory",
        "subCategory",
        "danhMucCon",
        "danh_muc_con",
        "loaiSanPham",
        "loai",
        "info2"
    ], "Chưa phân loại"));
}

function productCategory(product) {
    return String(getFirst(product, [
        "category",
        "danhMuc",
        "danh_muc",
        "categoryName"
    ], "Chưa phân loại"));
}

function productName(product) {
    return String(getFirst(product, [
        "info1",
        "name",
        "tenSanPham",
        "ten_san_pham",
        "productName",
        "title"
    ], "Sản phẩm"));
}

function productId(product) {
    return String(getFirst(product, [
        "id",
        "productId",
        "product_id",
        "maSanPham",
        "ma_san_pham",
        "key"
    ], ""));
}

function orderItems(order) {
    const items = getFirst(order, [
        "items",
        "products",
        "chiTiet",
        "chi_tiet",
        "orderItems",
        "order_items",
        "details"
    ], null);

    if (Array.isArray(items)) return items;

    if (items && typeof items === "object") {
        return Object.entries(items).map(([key, item]) => ({
            ...item,
            _key: key
        }));
    }

    return [];
}

function orderProductReference(order) {
    return getFirst(order, [
        "productId",
        "product_id",
        "idSanPham",
        "maSanPham",
        "product",
        "productName",
        "tenSanPham"
    ], "");
}

function productFor(order) {
    const reference = orderProductReference(order);

    const matched = products.find(product => {
        const id = productId(product);
        const name = productName(product);

        return (
            (id && String(reference) === id) ||
            (name && String(reference) === name)
        );
    });

    if (matched) return matched;

    const nameFromOrder = getFirst(order, [
        "productName",
        "tenSanPham",
        "product",
        "name"
    ], "");

    return {
        id: reference,
        info1: nameFromOrder || "Sản phẩm chưa xác định",
        category: getFirst(order, [
            "category",
            "danhMuc"
        ], "Không xác định"),
        subcategory: getFirst(order, [
            "subcategory",
            "danhMucCon"
        ], "Chưa phân loại")
    };
}

function orderQty(order) {
    return toNumber(getFirst(order, [
        "quantity",
        "qty",
        "soLuong",
        "so_luong",
        "totalQuantity",
        "tongSoLuong"
    ], 1));
}

/*
 * Tổng tiền của một đơn hàng.
 * Nếu dữ liệu có nhiều sản phẩm trong items, ưu tiên tổng tiền
 * ở cấp đơn hàng. Nếu không có, cộng thành tiền từng mặt hàng.
 */
function orderTotal(order) {
    const total = getFirst(order, [
        "totalAmount",
        "total",
        "tongTien",
        "tong_tien",
        "thanhTien",
        "thanh_tien",
        "amount",
        "grandTotal",
        "finalTotal"
    ], null);

    if (total !== null) {
        return toNumber(total);
    }

    const items = orderItems(order);

    if (items.length > 0) {
        return items.reduce((sum, item) => {
            const lineTotal = getFirst(item, [
                "subtotal",
                "lineTotal",
                "thanhTien",
                "thanh_tien",
                "total"
            ], null);

            if (lineTotal !== null) {
                return sum + toNumber(lineTotal);
            }

            const price = toNumber(getFirst(item, [
                "price",
                "unitPrice",
                "gia",
                "donGia"
            ], 0));

            const quantity = toNumber(getFirst(item, [
                "quantity",
                "qty",
                "soLuong"
            ], 1));

            return sum + price * quantity;
        }, 0);
    }

    const price = toNumber(getFirst(order, [
        "price",
        "unitPrice",
        "gia",
        "donGia"
    ], 0));

    return price * orderQty(order);
}

/* =========================
   XÂY DỰNG DANH MỤC LỌC
========================= */

function build() {
    const select = document.getElementById("categoryFilter");
    const selectedValue = select.value || "all";

    const categories = [
        ...new Set(products.map(productCategory))
    ].sort((a, b) => a.localeCompare(b, "vi"));

    select.innerHTML =
        '<option value="all">Tất cả danh mục</option>' +
        categories.map(category =>
            `<option value="${esc(category)}">${esc(category)}</option>`
        ).join("");

    if (categories.includes(selectedValue)) {
        select.value = selectedValue;
    } else {
        select.value = "all";
    }

    render();
}

/* =========================
   RENDER THỐNG KÊ
========================= */

function render() {
    const fromValue = document.getElementById("fromDate").value;
    const toValue = document.getElementById("toDate").value;
    const selectedCategory =
        document.getElementById("categoryFilter").value || "all";

    const fromDate = fromValue
        ? new Date(fromValue + "T00:00:00")
        : null;

    const toDate = toValue
        ? new Date(toValue + "T23:59:59.999")
        : null;

    /*
     * BƯỚC 1:
     * Lọc đơn theo ngày, danh mục và loại đơn đã hủy.
     * Đây là danh sách dùng để đếm tổng đơn hàng.
     */
    const filteredOrders = orders.filter(order => {
        if (isCancelled(order)) return false;

        const date = orderDate(order);

        if (fromDate && (!date || date < fromDate)) {
            return false;
        }

        if (toDate && (!date || date > toDate)) {
            return false;
        }

        const items = orderItems(order);

        if (selectedCategory === "all") {
            return true;
        }

        if (items.length > 0) {
            return items.some(item => {
                const reference = getFirst(item, [
                    "productId",
                    "product_id",
                    "idSanPham",
                    "product",
                    "productName",
                    "name"
                ], "");

                const found = products.find(product =>
                    productId(product) === String(reference) ||
                    productName(product) === String(reference)
                );

                const category = found
                    ? productCategory(found)
                    : String(getFirst(item, [
                        "category",
                        "danhMuc"
                    ], "Không xác định"));

                return category === selectedCategory;
            });
        }

        return productCategory(productFor(order)) === selectedCategory;
    });

    /*
     * BƯỚC 2:
     * Chỉ đơn hoàn thành mới được tính doanh thu và lượng bán.
     */
    const completedOrders = filteredOrders.filter(isCompleted);

    /*
     * BƯỚC 3:
     * Lọc danh sách sản phẩm theo danh mục.
     */
    const filteredProducts = selectedCategory === "all"
        ? products
        : products.filter(product =>
            productCategory(product) === selectedCategory
        );

    const groups = new Map();
    const productStats = new Map();

    function groupFor(product) {
        const category = productCategory(product);
        const subcategory = subOf(product);
        const key = category + "|||" + subcategory;

        if (!groups.has(key)) {
            groups.set(key, {
                category,
                sub: subcategory,
                productCount: 0,
                orders: 0,
                qty: 0,
                revenue: 0
            });
        }

        return groups.get(key);
    }

    /* Đếm sản phẩm thuộc từng nhóm. */
    filteredProducts.forEach(product => {
        groupFor(product).productCount++;
    });

    /*
     * Thống kê doanh thu và số lượng bán.
     * Không đưa đơn đang xử lý, chờ xác nhận hoặc đã hủy vào đây.
     */
    completedOrders.forEach(order => {
        const items = orderItems(order);

        /*
         * Đơn có nhiều mặt hàng: thống kê theo từng dòng hàng
         * nếu dữ liệu có danh sách items.
         */
        if (items.length > 0) {
            const selectedItems = items.filter(item => {
                if (selectedCategory === "all") return true;

                const reference = getFirst(item, [
                    "productId",
                    "product_id",
                    "idSanPham",
                    "product",
                    "productName",
                    "name"
                ], "");

                const found = products.find(product =>
                    productId(product) === String(reference) ||
                    productName(product) === String(reference)
                );

                const category = found
                    ? productCategory(found)
                    : String(getFirst(item, [
                        "category",
                        "danhMuc"
                    ], "Không xác định"));

                return category === selectedCategory;
            });

            selectedItems.forEach(item => {
                const reference = getFirst(item, [
                    "productId",
                    "product_id",
                    "idSanPham",
                    "product",
                    "productName",
                    "name"
                ], "");

                const product = products.find(candidate =>
                    productId(candidate) === String(reference) ||
                    productName(candidate) === String(reference)
                ) || {
                    id: reference,
                    info1: getFirst(item, [
                        "productName",
                        "name",
                        "tenSanPham"
                    ], "Sản phẩm chưa xác định"),
                    category: getFirst(item, [
                        "category",
                        "danhMuc"
                    ], "Không xác định"),
                    subcategory: getFirst(item, [
                        "subcategory",
                        "danhMucCon"
                    ], "Chưa phân loại")
                };

                const quantity = toNumber(getFirst(item, [
                    "quantity",
                    "qty",
                    "soLuong"
                ], 1));

                const lineTotalValue = getFirst(item, [
                    "subtotal",
                    "lineTotal",
                    "thanhTien",
                    "thanh_tien",
                    "total"
                ], null);

                const unitPrice = toNumber(getFirst(item, [
                    "price",
                    "unitPrice",
                    "gia",
                    "donGia"
                ], 0));

                const lineRevenue = lineTotalValue !== null
                    ? toNumber(lineTotalValue)
                    : unitPrice * quantity;

                addProductStatistics(
                    product,
                    quantity,
                    lineRevenue
                );
            });

            return;
        }

        /*
         * Đơn chỉ có một sản phẩm hoặc dùng cấu trúc cũ.
         */
        const product = productFor(order);

        if (
            selectedCategory !== "all" &&
            productCategory(product) !== selectedCategory
        ) {
            return;
        }

        addProductStatistics(
            product,
            orderQty(order),
            orderTotal(order)
        );
    });

    function addProductStatistics(product, quantity, revenue) {
        const group = groupFor(product);

        group.orders++;
        group.qty += quantity;
        group.revenue += revenue;

        const id = productId(product);
        const key = id || productName(product);

        if (!productStats.has(key)) {
            productStats.set(key, {
                name: productName(product),
                category: productCategory(product),
                sub: subOf(product),
                qty: 0,
                orders: 0,
                revenue: 0
            });
        }

        const stats = productStats.get(key);

        stats.qty += quantity;
        stats.orders++;
        stats.revenue += revenue;
    }

    /* =========================
       TỔNG HỢP KẾT QUẢ
    ========================= */

    const groupStats = [...groups.values()]
        .sort((a, b) => b.revenue - a.revenue);

    const topProducts = [...productStats.values()]
        .sort((a, b) => b.revenue - a.revenue);

    const totalRevenue = completedOrders.reduce(
        (sum, order) => {
            const items = orderItems(order);

            if (items.length > 0 && selectedCategory !== "all") {
                const matchingItems = items.filter(item => {
                    const reference = getFirst(item, [
                        "productId",
                        "product_id",
                        "idSanPham",
                        "product",
                        "productName",
                        "name"
                    ], "");

                    const found = products.find(product =>
                        productId(product) === String(reference) ||
                        productName(product) === String(reference)
                    );

                    const category = found
                        ? productCategory(found)
                        : String(getFirst(item, [
                            "category",
                            "danhMuc"
                        ], "Không xác định"));

                    return category === selectedCategory;
                });

                return sum + matchingItems.reduce((subtotal, item) => {
                    const lineTotal = getFirst(item, [
                        "subtotal",
                        "lineTotal",
                        "thanhTien",
                        "thanh_tien",
                        "total"
                    ], null);

                    if (lineTotal !== null) {
                        return subtotal + toNumber(lineTotal);
                    }

                    return subtotal +
                        toNumber(getFirst(item, [
                            "price",
                            "unitPrice",
                            "gia",
                            "donGia"
                        ], 0)) *
                        toNumber(getFirst(item, [
                            "quantity",
                            "qty",
                            "soLuong"
                        ], 1));
                }, 0);
            }

            return sum + orderTotal(order);
        },
        0
    );

    /* =========================
       HIỂN THỊ THẺ THỐNG KÊ
    ========================= */

    document.getElementById("totalProducts").textContent =
        filteredProducts.length;

    document.getElementById("totalOrders").textContent =
        filteredOrders.length;

    document.getElementById("totalRevenue").textContent =
        money(totalRevenue);

    document.getElementById("activeSubs").textContent =
        groupStats.filter(group => group.orders > 0).length;

    /* =========================
       BẢNG DANH MỤC
    ========================= */

    const categoryRows = document.getElementById("categoryRows");

    categoryRows.innerHTML = groupStats.length
        ? groupStats.map(group => {
            const percentage = totalRevenue > 0
                ? (group.revenue / totalRevenue * 100).toFixed(1)
                : "0.0";

            return `
                <tr>
                    <td>${esc(group.category)}</td>
                    <td>${esc(group.sub)}</td>
                    <td>${group.productCount}</td>
                    <td>${group.orders}</td>
                    <td>${group.qty}</td>
                    <td class="money">${money(group.revenue)}</td>
                    <td>${percentage}%</td>
                </tr>
            `;
        }).join("")
        : `
            <tr>
                <td colspan="7" class="empty">
                    Không có dữ liệu phù hợp.
                </td>
            </tr>
        `;

    /* =========================
       BẢNG TOP SẢN PHẨM
    ========================= */

    const productRows = document.getElementById("productRows");

    productRows.innerHTML = topProducts.length
        ? topProducts.slice(0, 15).map(product => `
            <tr>
                <td>${esc(product.name)}</td>
                <td>${esc(product.category)}</td>
                <td>${esc(product.sub)}</td>
                <td>${product.qty}</td>
                <td>${product.orders}</td>
                <td class="money">${money(product.revenue)}</td>
            </tr>
        `).join("")
        : `
            <tr>
                <td colspan="6" class="empty">
                    Chưa có đơn hàng hoàn thành phù hợp.
                </td>
            </tr>
        `;

    /* =========================
       VẼ BIỂU ĐỒ
    ========================= */

    drawCharts(
        groupStats.filter(group =>
            group.orders > 0 || group.productCount > 0
        )
    );

    /* =========================
       TRẠNG THÁI
    ========================= */

    document.getElementById("status").textContent =
        `Đã tải ${products.length} sản phẩm và ${orders.length} đơn hàng. ` +
        `Có ${filteredOrders.length} đơn chưa bị hủy, trong đó ` +
        `${completedOrders.length} đơn hoàn thành. ` +
        "Doanh thu và số lượng bán chỉ tính đơn hoàn thành.";
}

/* =========================
   BIỂU ĐỒ CHART.JS
========================= */

function drawCharts(groupStats) {
    const labels = groupStats.map(group =>
        group.sub === "Chưa phân loại"
            ? group.category
            : group.sub
    );

    const revenues = groupStats.map(group => group.revenue);
    const quantities = groupStats.map(group => group.qty);

    const revenueCanvas = document.getElementById("revenueChart");
    const quantityCanvas = document.getElementById("quantityChart");

    if (revenueChartInstance) {
        revenueChartInstance.destroy();
    }

    if (quantityChartInstance) {
        quantityChartInstance.destroy();
    }

    revenueChartInstance = new Chart(revenueCanvas, {
        type: "bar",
        data: {
            labels,
            datasets: [{
                label: "Doanh thu (VNĐ)",
                data: revenues,
                backgroundColor: "#b98b51",
                borderColor: "#78512e",
                borderWidth: 1,
                borderRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label(context) {
                            return money(context.raw);
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback(value) {
                            return new Intl.NumberFormat("vi-VN", {
                                notation: "compact"
                            }).format(value);
                        }
                    }
                }
            }
        }
    });

    quantityChartInstance = new Chart(quantityCanvas, {
        type: "bar",
        data: {
            labels,
            datasets: [{
                label: "Số lượng bán",
                data: quantities,
                backgroundColor: "#668b69",
                borderColor: "#426647",
                borderWidth: 1,
                borderRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        precision: 0
                    }
                }
            }
        }
    });
}

/* =========================
   ĐỌC DỮ LIỆU FIREBASE
========================= */

function snapshotToArray(snapshot) {
    const result = [];

    snapshot.forEach(child => {
        const value = child.val();

        if (value && typeof value === "object") {
            result.push({
                ...value,
                id: value.id ?? child.key,
                _firebaseKey: child.key
            });
        }
    });

    return result;
}

async function loadData() {
    const statusElement = document.getElementById("status");

    try {
        if (!firebase.apps.length) {
            firebase.initializeApp(firebaseConfig);
        }

        db = firebase.database();

        const [productsSnapshot, ordersSnapshot] = await Promise.all([
            db.ref("products").once("value"),
            db.ref("orders").once("value")
        ]);

        products = snapshotToArray(productsSnapshot);
        orders = snapshotToArray(ordersSnapshot);

        build();

        statusElement.className = "status success";
    } catch (error) {
        console.error("Lỗi tải dữ liệu Firebase:", error);

        statusElement.className = "status error";
        statusElement.textContent =
            "Không thể tải dữ liệu từ Firebase. " +
            "Hãy kiểm tra cấu hình Firebase, quyền đọc dữ liệu " +
            "và tên các nhánh products, orders.";
    }
}

/* =========================
   SỰ KIỆN BỘ LỌC
========================= */

document.getElementById("fromDate").addEventListener("change", render);
document.getElementById("toDate").addEventListener("change", render);
document.getElementById("categoryFilter").addEventListener("change", render);

document.getElementById("reset").addEventListener("click", () => {
    document.getElementById("fromDate").value = "";
    document.getElementById("toDate").value = "";
    document.getElementById("categoryFilter").value = "all";

    render();
});

/* Khởi chạy */
loadData();
</script>
</body>
</html>