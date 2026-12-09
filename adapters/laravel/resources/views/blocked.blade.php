{{--
  Halaman untuk request yang dihentikan Waffle. Dikirim ke klien yang mungkin penyerang:
  - jangan tampilkan alasan, kelas serangan, skor, atau aturan (membantu menyetel payload); cukup kode insiden;
  - tanpa aset eksternal dan tetap kecil (halaman ini bisa dikirim ribuan kali saat serangan);
  - JavaScript hanya untuk tombol salin dan hitung mundur; tanpa JS halaman tetap lengkap.
--}}
@php
  $kind = in_array($kind ?? 'block', ['block', 'ban', 'rate'], true) ? ($kind ?? 'block') : 'block';
  $status = (int) ($status ?? 403);
  $locale = in_array($locale ?? null, ['id', 'en', 'zh', 'ru'], true) ? $locale : 'en';
  $t = fn (string $key, array $replace = []) => trans('waffle::blocked.'.$key, $replace, $locale);
  [$title, $lead, $chip] = [$t($kind.'.title'), $t($kind.'.lead'), $t($kind.'.chip')];
  // Pesan dari config waffle.response.message menggantikan teks bawaan bila pengelola mengubahnya.
  if (isset($message) && $message !== 'Request diblokir oleh firewall.' && trim((string) $message) !== '') {
      $lead = (string) $message;
  }
  // [label, nilai, sel]: kode insiden dan IP (IPv6 panjang) selebar kartu; waktu dan status berdampingan.
  $details = array_values(array_filter([
      [$t('incident'), $incident ?? null, 'wide code'],
      [$t('time'), $time ?? gmdate('Y-m-d H:i:s').' UTC', 'left'],
      [$t('status'), 'HTTP '.$status, 'right'],
      [$t('ip'), $ip ?? null, 'wide'],
  ], fn ($d) => $d[1] !== null && $d[1] !== ''));
  $plain = collect($details)->map(fn ($d) => $d[0].': '.$d[1])->implode("\n");
  // Hitung mundur: angka dibungkus <span data-left> agar JS bisa memperbaruinya; sisa kalimat tetap di-escape.
  $waitHtml = str_replace('@@S@@', '<span data-left>'.(int) ($retry ?? 0).'</span>', e($t('wait', ['seconds' => '@@S@@'])));
@endphp
<!doctype html>
<html lang="{{ $locale === 'zh' ? 'zh-Hans' : $locale }}" data-kind="{{ $kind }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<title>{{ $status }} · {{ $title }}</title>
<style>
:root {
  color-scheme: light dark;
  --bg: #f3f5f7; --bg-2: #e9edf1; --card: #ffffff; --line: #e3e7ec; --line-2: #d3d9e0;
  --text: #0f1419; --muted: #57606b; --soft: #f6f8fa;
  --tone: #c8243e; --tone-soft: #fdecef; --tone-line: #f3c2cb;
  --accent: #0a7a73; --accent-text: #fff; --focus: #0a7a73;
  --shadow: 0 1px 2px rgba(15, 20, 25, .04), 0 24px 48px -24px rgba(15, 20, 25, .22);
}
:root[data-kind="rate"] { --tone: #a15c00; --tone-soft: #fff4e0; --tone-line: #f1d39a; }
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #0b0f12; --bg-2: #0f1519; --card: #12181c; --line: #1f282e; --line-2: #2b363d;
    --text: #e9eef1; --muted: #98a4ad; --soft: #0e1418;
    --tone: #ff6b81; --tone-soft: #2a1418; --tone-line: #5a2630;
    --accent: #3cc9bb; --accent-text: #06201d; --focus: #6fe0d3;
    --shadow: 0 1px 0 rgba(255, 255, 255, .03) inset, 0 30px 60px -30px rgba(0, 0, 0, .7);
  }
  :root[data-kind="rate"] { --tone: #f5b84a; --tone-soft: #2a2010; --tone-line: #5c4518; }
}
* { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; }
body {
  margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 32px 20px;
  font: 15px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI Variable Text", "Segoe UI", Roboto, sans-serif;
  color: var(--text); -webkit-font-smoothing: antialiased;
  background: radial-gradient(1200px 520px at 50% -10%, var(--tone-soft), transparent 70%), linear-gradient(var(--bg), var(--bg-2));
  background-attachment: fixed;
}
.card { position: relative; width: 100%; max-width: 560px; overflow: hidden;
  background: var(--card); border: 1px solid var(--line); border-radius: 18px; box-shadow: var(--shadow); }
.card::before { content: ""; position: absolute; inset: 0 0 auto; height: 3px; background: var(--tone); }
.top { display: flex; align-items: center; gap: 10px; padding: 18px 24px; border-bottom: 1px solid var(--line); }
.logo { display: flex; align-items: center; gap: 8px; font-weight: 700; letter-spacing: -.01em; font-size: 14px; }
.logo svg { width: 20px; height: 20px; color: var(--accent); }
.chip { margin-left: auto; display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px 4px 8px; border-radius: 999px;
  font-size: 12px; font-weight: 650; line-height: 1.4; color: var(--tone); background: var(--tone-soft); border: 1px solid var(--tone-line);
  font-variant-numeric: tabular-nums; }
.chip i { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.body { padding: 28px 24px 4px; }
.icon { width: 48px; height: 48px; border-radius: 14px; display: grid; place-items: center; margin-bottom: 18px;
  color: var(--tone); background: var(--tone-soft); border: 1px solid var(--tone-line); }
.icon svg { width: 24px; height: 24px; }
h1 { margin: 0 0 6px; font-size: 26px; line-height: 1.2; letter-spacing: -.025em; text-wrap: balance; }
.lead { margin: 0; color: var(--muted); font-size: 15.5px; text-wrap: pretty; }
.wait { margin: 16px 0 0; display: flex; align-items: center; gap: 12px; font-weight: 600; font-variant-numeric: tabular-nums; }
.wait .bar { flex: 1; height: 6px; border-radius: 99px; background: var(--soft); border: 1px solid var(--line); overflow: hidden; }
.wait .bar span { display: block; height: 100%; background: var(--tone); transform-origin: left; }
dl { margin: 22px 0 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); border: 1px solid var(--line); border-radius: 12px;
  overflow: hidden; background: var(--soft); }
dl div { padding: 11px 14px; min-width: 0; }
dl div + div { border-top: 1px solid var(--line); }
dl div.left:first-child + div.right { border-top: 0; } /* tanpa kode insiden: waktu dan status di baris pertama */
dl div.wide { grid-column: 1 / -1; }
dl div.right { border-left: 1px solid var(--line); }
dt { font-size: 12px; font-weight: 600; color: var(--muted); }
dd { margin: 2px 0 0; min-width: 0; font: 500 13.5px/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; overflow-wrap: anywhere; }
dl div.code dd { font-size: 19px; font-weight: 700; letter-spacing: .03em; user-select: all; -webkit-user-select: all; }
.actions { display: flex; flex-wrap: wrap; gap: 10px; padding: 22px 24px 24px; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 40px; padding: 0 16px; border-radius: 10px;
  font: 600 14px/1 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; text-decoration: none; cursor: pointer;
  border: 1px solid var(--line-2); background: var(--card); color: var(--text); }
.btn:hover { background: var(--soft); }
.btn.primary { background: var(--accent); border-color: var(--accent); color: var(--accent-text); }
.btn.primary:hover { background: var(--accent); filter: brightness(1.07); }
.btn svg { width: 16px; height: 16px; flex: none; }
.btn[hidden] { display: none; }
.btn.copy { margin-left: auto; }
.btn.copy.done { color: var(--accent); border-color: var(--accent); }
:focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
.foot { display: flex; flex-wrap: wrap; gap: 6px 14px; justify-content: space-between; padding: 13px 24px; border-top: 1px solid var(--line);
  background: var(--soft); color: var(--muted); font-size: 12.5px; }
.foot span { display: inline-flex; align-items: center; gap: 6px; }
.foot svg { width: 14px; height: 14px; }
@media (max-width: 480px) {
  body { padding: 16px 12px; place-items: start center; }
  .top, .body, .actions, .foot { padding-left: 18px; padding-right: 18px; }
  .body { padding-top: 22px; }
  h1 { font-size: 22px; }
  dl { grid-template-columns: minmax(0, 1fr); }
  dl div.right, dl div.left:first-child + div.right { border-left: 0; border-top: 1px solid var(--line); }
  .btn { flex: 1 1 auto; } .btn.copy { margin-left: 0; }
}
@media (prefers-reduced-motion: no-preference) {
  .card { animation: rise .35s ease-out both; }
  @keyframes rise { from { opacity: 0; transform: translateY(6px); } }
}
@media (forced-colors: active) { .card::before, .wait .bar span { background: CanvasText; } .chip, .icon { border-color: CanvasText; } }
@media print { body { background: none; } .actions { display: none; } .card { box-shadow: none; animation: none; } }
</style>
</head>
<body>
<main class="card" aria-labelledby="t">
  <header class="top">
    <span class="logo">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/><path d="m8.8 12 2.2 2.2 4.2-4.4"/></svg>
      Waffle
    </span>
    <span class="chip"><i aria-hidden="true"></i>{{ $status }} · {{ $chip }}</span>
  </header>

  <div class="body" role="alert">
    <div class="icon" aria-hidden="true">
      @if ($kind === 'rate')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9.5 2.5h5"/></svg>
      @elseif ($kind === 'ban')
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m5.6 5.6 12.8 12.8"/></svg>
      @else
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/><path d="M12 8.5v4.2M12 15.6h.01"/></svg>
      @endif
    </div>
    <h1 id="t">{{ $title }}</h1>
    <p class="lead">{{ $lead }}</p>

    @if ($kind === 'rate' && ! empty($retry))
      <p class="wait" data-retry="{{ (int) $retry }}" data-ready="{{ $t('ready') }}">
        <span>{!! $waitHtml !!}</span>
        <span class="bar" aria-hidden="true"><span></span></span>
      </p>
    @endif

    <dl>
      @foreach ($details as [$label, $value, $cell])
        <div class="{{ $cell }}">
          <dt>{{ $label }}</dt>
          <dd>{{ $value }}</dd>
        </div>
      @endforeach
    </dl>
  </div>

  <div class="actions">
    @if (! empty($retryUrl))
      <a class="btn primary" href="{{ $retryUrl }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg>
        {{ $t('retry') }}
      </a>
    @endif
    <a class="btn" href="/">{{ $t('home') }}</a>
    <button type="button" class="btn copy" data-copy="{{ $plain }}" data-copied="{{ $t('copied') }}" hidden>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2.2"/><path d="M15.5 8.5V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7.5a2 2 0 0 0 2 2h2.5"/></svg>
      <span data-copy-label>{{ $t('copy') }}</span>
    </button>
  </div>

  <footer class="foot">
    <span>{{ ! empty($incident) ? $t('help_incident') : $t('help') }}</span>
    <span>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/></svg>
      {{ $t('protected') }}
    </span>
  </footer>
</main>
<script>
(function () {
  var copy = document.querySelector('[data-copy]');
  if (copy && navigator.clipboard && window.isSecureContext) {
    copy.hidden = false;
    copy.addEventListener('click', function () {
      navigator.clipboard.writeText(copy.getAttribute('data-copy')).then(function () {
        var label = copy.querySelector('[data-copy-label]'), idle = label.textContent;
        copy.classList.add('done'); label.textContent = copy.getAttribute('data-copied');
        setTimeout(function () { copy.classList.remove('done'); label.textContent = idle; }, 1600);
      }, function () {});
    });
  }
  var wait = document.querySelector('[data-retry]');
  if (wait) {
    var total = parseInt(wait.getAttribute('data-retry'), 10), end = Date.now() + total * 1000;
    var left = wait.querySelector('[data-left]'), bar = wait.querySelector('.bar span');
    var tick = function () {
      var s = Math.max(0, Math.ceil((end - Date.now()) / 1000));
      left.textContent = s; bar.style.transform = 'scaleX(' + (s / total) + ')';
      if (s > 0) { setTimeout(tick, 250); return; }
      wait.textContent = wait.getAttribute('data-ready');
    };
    tick();
  }
})();
</script>
</body>
</html>
