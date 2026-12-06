<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<title>{{ $message }} · Waffle</title>
<style>
:root { color-scheme: light dark;
  --bg: #f4f3ef; --card: #ffffff; --line: #e7e4dd; --text: #14181c; --muted: #565e68;
  --accent: #0a7a73; --accent-soft: #e1f2f0; --accent-text: #07625c; --code-bg: #efede7; --focus: #0a7a73; }
@media (prefers-color-scheme: dark) { :root {
  --bg: #0c1011; --card: #141a1b; --line: #242d2f; --text: #e8eeed; --muted: #9aa7a6;
  --accent: #3cc9bb; --accent-soft: #10302e; --accent-text: #6fe0d3; --code-bg: #101516; --focus: #6fe0d3; } }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px;
  font: 16px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI Variable Text", "Segoe UI", Roboto, sans-serif;
  background: var(--bg); color: var(--text); -webkit-font-smoothing: antialiased; }
.box { width: 100%; max-width: 520px; padding: 32px 28px 26px; border-radius: 20px; background: var(--card);
  border: 1px solid var(--line); box-shadow: 0 14px 40px -22px rgba(20, 24, 28, .35); }
.mark { width: 56px; height: 56px; border-radius: 18px; display: grid; place-items: center; margin-bottom: 20px;
  background: var(--accent-soft); color: var(--accent-text); }
.mark svg { width: 30px; height: 30px; }
.brand { display: flex; align-items: center; gap: 8px; margin-bottom: 18px; font-size: 13px; font-weight: 700; letter-spacing: .02em; color: var(--muted); }
h1 { font-size: 24px; line-height: 1.25; letter-spacing: -.02em; margin: 0 0 8px; text-wrap: balance; }
p { margin: 0 0 14px; }
.muted { color: var(--muted); }
.incident { margin: 18px 0; padding: 14px 16px; border-radius: 14px; background: var(--code-bg); border: 1px dashed var(--muted); }
.incident small { display: block; font-size: 12.5px; font-weight: 650; color: var(--muted); margin-bottom: 4px; }
.incident code { display: block; font: 700 20px/1.3 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .04em; user-select: all; -webkit-user-select: all; overflow-wrap: anywhere; }
.steps { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; font-size: 14.5px; color: var(--muted); }
.steps li { display: grid; grid-template-columns: 22px 1fr; gap: 10px; }
.steps b { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: var(--code-bg); color: var(--text); font-size: 12px; }
.foot { margin: 22px 0 0; padding-top: 16px; border-top: 1px solid var(--line); font-size: 12.5px; color: var(--muted); display: flex; gap: 8px; align-items: center; }
.foot svg { width: 15px; height: 15px; flex: none; }
@media (max-width: 420px) { body { padding: 14px; } .box { padding: 24px 20px 20px; } h1 { font-size: 21px; } }
@media (forced-colors: active) { .incident { border: 1px solid CanvasText; } }
</style>
</head>
<body>
<main class="box">
<div role="alert">
  <div class="mark">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/>
      <path d="M12 8.5v4.2M12 15.6h.01"/>
    </svg>
  </div>
  <div class="brand">Waffle</div>
  <h1>{{ $message }}</h1>
  <p class="muted">Permintaan Anda dihentikan oleh lapisan keamanan situs ini sebelum diproses.</p>
  @if ($incident)
    <div class="incident">
      <small>Kode insiden</small>
      <code>{{ $incident }}</code>
    </div>
    <p>Jika menurut Anda ini keliru, hubungi pengelola situs dan sebutkan kode insiden berikut.</p>
  @else
    <p>Jika menurut Anda ini keliru, hubungi pengelola situs.</p>
  @endif
  <ul class="steps">
    <li><b aria-hidden="true">1</b><span>Periksa kembali alamat dan data yang Anda kirim, lalu coba lagi.</span></li>
    <li><b aria-hidden="true">2</b><span>Jangan mengulang permintaan yang sama berkali-kali; percobaan berulang dapat memperpanjang pemblokiran.</span></li>
  </ul>
  <p class="foot">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/><path d="m8.8 12 2.2 2.2 4.2-4.4"/></svg>
    <span>Dilindungi oleh Waffle</span>
  </p>
</div>
</main>
</body>
</html>
