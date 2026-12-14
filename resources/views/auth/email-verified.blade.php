<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Verifikasi email - Nexora</title>
<style>
body{font-family:system-ui,sans-serif;background:#f6f6f6;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}
.card{background:#fff;border-radius:12px;padding:28px;width:100%;max-width:380px;box-shadow:0 2px 12px rgba(0,0,0,.08);text-align:center}
h1{font-size:20px;margin:0 0 8px}
p{color:#555;font-size:14px;line-height:1.5}
</style>
</head>
<body>
<main class="card">
<h1 style="color: {{ $ok ? '#0a7a2f' : '#c00' }}">{{ $ok ? 'Email terverifikasi' : 'Verifikasi gagal' }}</h1>
<p>{{ $pesan }}</p>
</main>
</body>
</html>