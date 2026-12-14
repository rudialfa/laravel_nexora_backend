<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="referrer" content="no-referrer">
<title>Atur ulang kata sandi - Nexora</title>
<style>
body{font-family:system-ui,sans-serif;background:#f6f6f6;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}
.card{background:#fff;border-radius:12px;padding:28px;width:100%;max-width:380px;box-shadow:0 2px 12px rgba(0,0,0,.08)}
h1{font-size:20px;margin:0 0 8px;color:#FF5F00}
p{color:#555;font-size:14px;line-height:1.5}
label{display:block;font-size:13px;margin-top:14px;color:#333}
input{width:100%;box-sizing:border-box;padding:10px;margin-top:6px;border:1px solid #ccc;border-radius:8px;font-size:15px}
button{width:100%;margin-top:20px;padding:12px;border:0;border-radius:8px;background:#FF5F00;color:#fff;font-size:15px;cursor:pointer}
button:disabled{opacity:.6}
#msg{margin-top:14px;font-size:14px}
.err{color:#c00}.ok{color:#0a7a2f}
</style>
</head>
<body>
<main class="card">
<h1>Atur ulang kata sandi</h1>
<p>Masukkan kata sandi baru untuk akun Nexora Anda.</p>
<form id="f">
<label>Kata sandi baru<input type="password" id="p1" minlength="8" required autocomplete="new-password"></label>
<label>Ulangi kata sandi<input type="password" id="p2" minlength="8" required autocomplete="new-password"></label>
<button id="b" type="submit">Simpan kata sandi</button>
</form>
<p id="msg" role="status"></p>
</main>
@verbatim
<script>
var q = new URLSearchParams(location.search);
var token = q.get('token') || '';
var email = q.get('email') || '';
var msg = document.getElementById('msg');
var btn = document.getElementById('b');
if (!token || !email) {
  msg.className = 'err';
  msg.textContent = 'Tautan tidak lengkap. Minta tautan baru dari aplikasi.';
  btn.disabled = true;
}
document.getElementById('f').addEventListener('submit', function (e) {
  e.preventDefault();
  var p1 = document.getElementById('p1').value;
  var p2 = document.getElementById('p2').value;
  if (p1 !== p2) { msg.className = 'err'; msg.textContent = 'Kedua kata sandi tidak sama.'; return; }
  btn.disabled = true;
  msg.className = '';
  msg.textContent = 'Menyimpan...';
  fetch('/api/v1/auth/reset-password', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
    body: JSON.stringify({ token: token, email: email, password: p1, password_confirmation: p2 })
  }).then(function (res) {
    return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, data: data }; });
  }).then(function (r) {
    if (r.ok) {
      msg.className = 'ok';
      msg.textContent = 'Kata sandi berhasil diubah. Silakan masuk di aplikasi Nexora.';
      document.getElementById('f').style.display = 'none';
    } else {
      var first = r.data && r.data.errors ? Object.values(r.data.errors).flat()[0] : '';
      msg.className = 'err';
      msg.textContent = first || (r.data && r.data.message) || 'Gagal mengubah kata sandi. Minta tautan baru.';
      btn.disabled = false;
    }
  }).catch(function () {
    msg.className = 'err';
    msg.textContent = 'Tidak dapat terhubung. Coba lagi.';
    btn.disabled = false;
  });
});
</script>
@endverbatim
</body>
</html>