<?php require __DIR__ . '/bootstrap.php'; ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<script>window.__TC_PRELOADED = <?php echo json_encode($preloaded, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}'; ?>;</script>
    <meta charset="UTF-8">
    <title>Đăng nhập | Thủ Công Việt</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Quicksand:wght@500;700&display=swap');
        :root { --primary: #8d6e63; --glass-bg: rgba(255, 250, 245, 0.9); --text-dark: #4e342e; }
        body { margin: 0; height: 100vh; display: flex; justify-content: center; align-items: center; font-family: 'Quicksand', sans-serif; background: linear-gradient(135deg, #fdfbfb 0%, #eee5db 100%); }
        .box { background: var(--glass-bg); width: 100%; max-width: 400px; padding: 50px 40px; border-radius: 30px; box-shadow: 0 15px 35px rgba(0,0,0,0.1); text-align: center; }
        h2 { font-family: 'Playfair Display', serif; color: var(--text-dark); margin-bottom: 30px; }
        input { width: 100%; padding: 15px; margin-bottom: 15px; border-radius: 10px; border: 1px solid #ddd; box-sizing: border-box; }
        button { width: 100%; padding: 15px; background: #6d4c41; color: white; border: none; border-radius: 10px; font-weight: bold; cursor: pointer; transition: 0.3s; }
        button:hover { background: #5d4037; }
        .switch { margin-top: 20px; font-size: 14px; color: #888; }
        .switch a { color: #5d4037; font-weight: bold; cursor: pointer; text-decoration: underline; }
        .hidden { display: none; }
        #errorMsg { margin-top: 15px; font-size: 14px; min-height: 20px; }
    </style>
    <script src="js/notifications.js"></script>
<script src="js/mysql-compat.js"></script>
</head>
<body>
<div class="box">
    <h2 id="title">Đăng nhập</h2>
    <form id="loginForm">
        <input id="loginEmail" type="email" placeholder="Email" required>
        <input id="loginPassword" type="password" placeholder="Mật khẩu" required>
        <button type="submit">Đăng nhập</button>
    </form>

    <form id="registerForm" class="hidden">
        <input id="regName" type="text" placeholder="Họ và tên" required>
        <input id="regEmail" type="email" placeholder="Email đăng ký" required>
        <input id="regPassword" type="password" placeholder="Mật khẩu (>=6 ký tự)" required>
        <input id="regConfirm" type="password" placeholder="Xác nhận mật khẩu" required>
        <button type="submit">Đăng ký</button>
    </form>

    <div class="switch">
        <span id="toRegister">Chưa có tài khoản? <a>Đăng ký</a></span>
        <span id="toLogin" class="hidden">Đã có tài khoản? <a>Đăng nhập</a></span>
    </div>
    <div id="errorMsg"></div>
</div>

<script type="module">
import { initializeApp, getApps, getApp } from "./js/mysql-app.js";
import { getAuth, onAuthStateChanged, signInWithEmailAndPassword, signOut } from "./js/mysql-auth.js";

const app = getApps().length ? getApp() : initializeApp({ databaseURL: "mysql://thucongviet" });
const auth = getAuth(app);
const $ = id => document.getElementById(id);
const loginForm = $("loginForm");
const registerForm = $("registerForm");
const title = $("title");
const errorMsg = $("errorMsg");
const toRegister = $("toRegister");
const toLogin = $("toLogin");
let submitting = false;

function showMessage(message, color = "red") {
  errorMsg.style.color = color;
  errorMsg.textContent = message;
}
function switchMode(register) {
  loginForm.classList.toggle("hidden", register);
  registerForm.classList.toggle("hidden", !register);
  toRegister.classList.toggle("hidden", register);
  toLogin.classList.toggle("hidden", !register);
  title.textContent = register ? "Đăng ký tài khoản" : "Đăng nhập";
  showMessage("");
}
toRegister.addEventListener("click", () => switchMode(true));
toLogin.addEventListener("click", () => switchMode(false));

function redirectByRole(user) {
  const role = user?.role || "khachhang";
  const destination = role === "quanly" || role === "admin"
    ? "quanly.php"
    : role === "nhanvien"
      ? "nhanvien.php"
      : (sessionStorage.getItem("redirectAfterLogin") || "index.php");
  sessionStorage.removeItem("redirectAfterLogin");
  window.location.replace(destination);
}

// Cho phép nhập tài khoản khác tại trang đăng nhập; không tự động
// chuyển hướng sang tài khoản cũ khi mở /login.php từ tab khác.
// Mỗi lần xác thực thành công máy chủ sẽ thay mới PHP Session.

registerForm.addEventListener("submit", async event => {
  event.preventDefault();
  if (submitting) return;
  const name = $("regName").value.trim();
  const email = $("regEmail").value.trim().toLowerCase();
  const password = $("regPassword").value;
  const confirm = $("regConfirm").value;
  if (!name) return showMessage("Vui lòng nhập họ và tên.");
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return showMessage("Email không hợp lệ.");
  if (password.length < 6) return showMessage("Mật khẩu phải có ít nhất 6 ký tự.");
  if (password !== confirm) return showMessage("Mật khẩu xác nhận không khớp.");

  submitting = true;
  const button = registerForm.querySelector('button[type="submit"]');
  button.disabled = true;
  button.textContent = "Đang tạo tài khoản...";
  try {
    const response = await fetch("api.php?action=register", {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ name, email, password })
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || "Không thể đăng ký.");
    $("loginEmail").value = email;
    $("loginPassword").value = "";
    switchMode(false);
    showMessage("Đăng ký thành công. Hãy đăng nhập bằng tài khoản vừa tạo.", "green");
  } catch (error) {
    showMessage(error.message || "Đăng ký thất bại. Vui lòng thử lại.");
  } finally {
    submitting = false;
    button.disabled = false;
    button.textContent = "Đăng ký";
  }
});

loginForm.addEventListener("submit", async event => {
  event.preventDefault();
  if (submitting) return;
  const email = $("loginEmail").value.trim().toLowerCase();
  const password = $("loginPassword").value;
  if (!email || !password) return showMessage("Vui lòng nhập email và mật khẩu.");

  submitting = true;
  const button = loginForm.querySelector('button[type="submit"]');
  button.disabled = true;
  button.textContent = "Đang đăng nhập...";
  try {
    const credential = await signInWithEmailAndPassword(auth, email, password);
    const user = credential.user;
    // Không lưu danh tính đăng nhập trong localStorage: PHP Session là nguồn duy nhất.
    localStorage.removeItem('user');
    localStorage.removeItem('userRole');
    localStorage.removeItem('role');
    redirectByRole(user);
  } catch (error) {
    showMessage(error.message || "Email hoặc mật khẩu không chính xác.");
  } finally {
    submitting = false;
    button.disabled = false;
    button.textContent = "Đăng nhập";
  }
});
</script>
</body>
</html>