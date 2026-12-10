{{--
  Halaman untuk request yang dihentikan Waffle. Dikirim ke klien yang mungkin penyerang:
  - jangan tampilkan alasan, kelas serangan, skor, atau aturan (membantu menyetel payload); cukup kode referensi;
  - tanpa aset eksternal dan tetap kecil (halaman ini bisa dikirim ribuan kali saat serangan): logo berupa SVG inline;
  - JavaScript hanya untuk tombol salin, tombol kembali, waktu lokal, dan hitung mundur; tanpa JS halaman tetap lengkap;
  - animasi hanya bila pengunjung tidak meminta gerak dikurangi (prefers-reduced-motion).
--}}
@php
  $kind = in_array($kind ?? 'block', ['block', 'ban', 'rate'], true) ? ($kind ?? 'block') : 'block';
  $status = (int) ($status ?? 403);
  $locale = in_array($locale ?? null, ['id', 'en', 'zh', 'ru'], true) ? $locale : 'en';
  $t = fn (string $key, array $replace = []) => trans('waffle::blocked.'.$key, $replace, $locale);
  [$title, $lead, $chip, $state] = [$t($kind.'.title'), $t($kind.'.lead'), $t($kind.'.chip'), $t($kind.'.state')];
  // Pesan dari config waffle.response.message menggantikan teks bawaan bila pengelola mengubahnya.
  if (isset($message) && $message !== 'Request diblokir oleh firewall.' && trim((string) $message) !== '') {
      $lead = (string) $message;
  }
  $time ??= gmdate('Y-m-d H:i:s').' UTC';
  $iso = preg_match('/^(\d{4}-\d\d-\d\d) (\d\d:\d\d:\d\d) UTC$/', $time, $m) === 1 ? $m[1].'T'.$m[2].'Z' : null;
  $plain = collect([
      [$t('incident'), $incident ?? null], [$t('time'), $time], [$t('status'), 'HTTP '.$status], [$t('ip'), $ip ?? null],
  ])->filter(fn ($d) => $d[1] !== null && $d[1] !== '')->map(fn ($d) => $d[0].': '.$d[1])->implode("\n");
  // Teks dengan bagian HTML: placeholder diganti setelah teks di-escape, jadi isi terjemahan tetap aman.
  $waitHtml = str_replace('@@S@@', '<span data-left>'.(int) ($retry ?? 0).'</span>', e($t('wait', ['seconds' => '@@S@@'])));
  $brandHtml = '<span class="by"><svg aria-hidden="true"><use href="#wf"/></svg>Waffle</span>';
  $protectedHtml = str_replace('@@B@@', $brandHtml, e($t('protected', ['brand' => '@@B@@'])));
  $flow = $t('you').': '.$t('you_state').' → Waffle: '.$state.' → '.$t('site').': '.$t('site_state');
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
  --bg: #f4f7f6; --card: rgba(255, 255, 255, .86); --solid: #fff; --line: #e2e8e6; --line-2: #cfd8d5;
  --text: #0d1a16; --muted: #56645f; --soft: #f3f6f5; --grid: rgba(13, 26, 22, .055);
  --tone: #d92d4b; --tone-soft: #fde8ec; --tone-line: #f4bfca;
  --ok: #0f9a6c; --ok-soft: #e2f6ee;
  --accent: #0b7a5a; --accent-text: #fff; --focus: #0b7a5a; --word: #0c2b22;
  --shadow: 0 1px 2px rgba(13, 26, 22, .05), 0 30px 60px -30px rgba(13, 26, 22, .28);
}
:root[data-kind="rate"] { --tone: #b45309; --tone-soft: #fff3df; --tone-line: #f2d29b; }
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #070d0b; --card: rgba(16, 24, 21, .82); --solid: #101815; --line: #1d2a25; --line-2: #2a3a34;
    --text: #e8f0ed; --muted: #95a59f; --soft: #0c1411; --grid: rgba(255, 255, 255, .045);
    --tone: #ff6b81; --tone-soft: #2b1318; --tone-line: #5c2531;
    --ok: #45d6a0; --ok-soft: #0f2a20;
    --accent: #45d6a0; --accent-text: #04241a; --focus: #7be6bf; --word: #e8f0ed;
    --shadow: 0 1px 0 rgba(255, 255, 255, .04) inset, 0 40px 80px -40px rgba(0, 0, 0, .8);
  }
  :root[data-kind="rate"] { --tone: #f5b84a; --tone-soft: #2a1f0c; --tone-line: #5c4518; }
}
* { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; }
body {
  margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 40px 20px; overflow-x: hidden;
  font: 15px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI Variable Text", "Segoe UI", Roboto, sans-serif;
  color: var(--text); background: var(--bg); -webkit-font-smoothing: antialiased;
}
/* Latar: kisi wafel yang memudar ke tepi dan cahaya lembut sesuai jenis halaman. */
.bg { position: fixed; inset: 0; z-index: -1; pointer-events: none;
  background-image: linear-gradient(var(--grid) 1px, transparent 1px), linear-gradient(90deg, var(--grid) 1px, transparent 1px);
  background-size: 34px 34px; background-position: center top;
  -webkit-mask-image: radial-gradient(ellipse 75% 65% at 50% 22%, #000 25%, transparent 72%);
  mask-image: radial-gradient(ellipse 75% 65% at 50% 22%, #000 25%, transparent 72%); }
.bg::before, .bg::after { content: ""; position: absolute; width: 620px; height: 620px; border-radius: 50%; filter: blur(70px); opacity: .55; }
.bg::before { top: -320px; left: calc(50% - 470px); background: var(--tone-soft); }
.bg::after { top: -300px; left: calc(50% - 90px); background: var(--ok-soft); }
.wrap { width: 100%; max-width: 640px; }
.brand { display: flex; align-items: center; gap: 10px; margin: 0 4px 18px; }
.mark { width: 30px; height: 27px; flex: none; }
.word { font-weight: 800; font-size: 19px; letter-spacing: -.03em; color: var(--word); }
.chip { margin-left: auto; display: inline-flex; align-items: center; gap: 7px; padding: 4px 11px 4px 9px; border-radius: 999px;
  font-size: 12px; font-weight: 650; line-height: 1.4; color: var(--tone); background: var(--tone-soft); border: 1px solid var(--tone-line);
  font-variant-numeric: tabular-nums; white-space: nowrap; }
.chip i { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.card { position: relative; overflow: hidden; background: var(--card); border: 1px solid var(--line); border-radius: 22px;
  box-shadow: var(--shadow); -webkit-backdrop-filter: blur(14px); backdrop-filter: blur(14px); }
.card::before { content: ""; position: absolute; inset: 0 0 auto; height: 3px; background: linear-gradient(90deg, transparent, var(--tone), transparent); }
.head { padding: 32px 32px 0; text-align: center; }
h1 { margin: 0 0 8px; font-size: 28px; line-height: 1.2; letter-spacing: -.03em; text-wrap: balance; }
.lead { margin: 0 auto; max-width: 30rem; color: var(--muted); font-size: 16px; text-wrap: pretty; }
/* Alur: Anda -> Waffle -> Situs. Titik berjalan dari perangkat dan berhenti di perisai. */
.flow { display: flex; align-items: flex-start; justify-content: center; margin: 28px 24px 4px; }
.node { flex: none; width: 92px; display: grid; justify-items: center; gap: 4px; text-align: center; }
.disc { position: relative; width: 58px; height: 58px; border-radius: 18px; display: grid; place-items: center;
  background: var(--solid); border: 1px solid var(--line-2); color: var(--muted); }
.disc svg { width: 26px; height: 26px; }
.guard .disc { width: 66px; height: 66px; margin-top: -4px; border-radius: 20px; border-color: var(--tone-line);
  box-shadow: 0 0 0 6px var(--tone-soft); }
.guard .disc .mark { width: 36px; height: 33px; }
.ring { position: absolute; inset: -7px; border-radius: 24px; border: 2px solid var(--tone); opacity: 0; }
.name { font-weight: 650; font-size: 13.5px; margin-top: 6px; }
.state { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 600; color: var(--ok); }
.state svg { width: 13px; height: 13px; }
.guard .state { color: var(--tone); }
.link { position: relative; flex: 1 1 auto; min-width: 28px; max-width: 120px; height: 2px; margin-top: 29px; border-radius: 2px;
  background: linear-gradient(90deg, var(--ok), var(--tone)); opacity: .9; }
.link.cut { background: repeating-linear-gradient(90deg, var(--line-2) 0 6px, transparent 6px 11px); }
.link.cut b { position: absolute; left: 50%; top: 50%; width: 18px; height: 18px; margin: -9px 0 0 -9px; border-radius: 50%;
  display: grid; place-items: center; background: var(--solid); border: 1px solid var(--tone-line); color: var(--tone); }
.link.cut b svg { width: 10px; height: 10px; }
.packet { position: absolute; top: -4px; left: 0; width: 10px; height: 10px; border-radius: 50%; background: var(--ok); opacity: 0;
  box-shadow: 0 0 0 4px var(--ok-soft); }
.wait { margin: 18px 32px 0; display: flex; align-items: center; gap: 12px; font-weight: 600; font-variant-numeric: tabular-nums; }
.wait .bar { flex: 1; height: 6px; border-radius: 99px; background: var(--soft); border: 1px solid var(--line); overflow: hidden; }
.wait .bar span { display: block; height: 100%; background: var(--tone); transform-origin: left; }
.info { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin: 24px 32px 0; }
.info section { padding: 16px 18px; border-radius: 14px; background: var(--soft); border: 1px solid var(--line); }
h2 { margin: 0 0 4px; font-size: 14.5px; letter-spacing: -.01em; }
.info p { margin: 0; color: var(--muted); font-size: 14px; }
.ref { margin: 14px 32px 0; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; }
.ref .code { display: flex; align-items: center; gap: 12px; padding: 12px 14px 12px 18px; background: var(--solid); }
.ref .code > div { min-width: 0; }
.ref small, dt { display: block; font-size: 12px; font-weight: 600; color: var(--muted); }
.ref .code strong { display: block; font: 700 20px/1.3 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; letter-spacing: .04em;
  user-select: all; -webkit-user-select: all; }
.ref .hint { margin: 2px 0 0; font-size: 12.5px; color: var(--muted); }
dl { margin: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); border-top: 1px solid var(--line); background: var(--soft); }
.ref > dl:first-child { border-top: 0; }
dl div { padding: 10px 18px; min-width: 0; }
dl div + div { border-left: 1px solid var(--line); }
dd { margin: 1px 0 0; font: 500 13.5px/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; overflow-wrap: anywhere; }
.actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; padding: 24px 32px 30px; }
.btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 42px; padding: 0 18px; border-radius: 12px;
  font: 600 14px/1 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; text-decoration: none; cursor: pointer; white-space: nowrap;
  border: 1px solid var(--line-2); background: var(--solid); color: var(--text); transition: transform .15s, background-color .15s, filter .15s; }
.btn:hover { background: var(--soft); }
.btn:active { transform: translateY(1px); }
.btn.primary { background: var(--accent); border-color: var(--accent); color: var(--accent-text); }
.btn.primary:hover { filter: brightness(1.08); }
.btn svg { width: 16px; height: 16px; flex: none; }
.btn[hidden] { display: none; }
.btn.small { min-height: 34px; padding: 0 12px; font-size: 13px; margin-left: auto; }
.btn.done { color: var(--ok); border-color: var(--ok); }
:focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
.foot { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 6px 10px; margin-top: 20px;
  color: var(--muted); font-size: 12.5px; text-align: center; }
.by { display: inline-flex; align-items: center; gap: 5px; margin: 0 2px; font-weight: 750; color: var(--text); letter-spacing: -.01em; }
.by svg { width: 15px; height: 14px; }
.foot .dot { opacity: .5; }
@media (max-width: 560px) {
  body { padding: 20px 12px; place-items: start center; }
  .head { padding: 26px 20px 0; }
  h1 { font-size: 23px; }
  .lead { font-size: 15px; }
  .flow { margin: 24px 8px 0; }
  .node { width: 74px; }
  .info { grid-template-columns: minmax(0, 1fr); margin: 20px 16px 0; }
  .ref, .wait { margin-left: 16px; margin-right: 16px; }
  .actions { padding: 20px 16px 22px; }
  .actions .btn { flex: 1 1 auto; }
}
@media (max-width: 380px) { dl { grid-template-columns: minmax(0, 1fr); } dl div + div { border-left: 0; border-top: 1px solid var(--line); } }
@media (prefers-reduced-motion: no-preference) {
  .in { animation: rise .55s cubic-bezier(.2, .7, .2, 1) both; animation-delay: calc(var(--i, 0) * 70ms); }
  @keyframes rise { from { opacity: 0; transform: translateY(10px); } }
  .packet { animation: travel 2.8s .6s ease-in infinite; }
  @keyframes travel {
    0% { left: 0; opacity: 0; transform: scale(.6); }
    12% { opacity: 1; transform: scale(1); }
    62% { left: calc(100% - 10px); background: var(--ok); transform: scale(1); opacity: 1; }
    70% { left: calc(100% - 10px); background: var(--tone); transform: scale(1.5); opacity: 1; }
    100% { left: calc(100% - 10px); background: var(--tone); transform: scale(.2); opacity: 0; }
  }
  .ring { animation: ripple 2.8s .6s ease-out infinite; }
  @keyframes ripple { 0%, 62% { opacity: 0; transform: scale(.85); } 68% { opacity: .7; } 100% { opacity: 0; transform: scale(1.35); } }
  .guard .disc { animation: knock 2.8s .6s infinite; }
  @keyframes knock { 0%, 61%, 100% { transform: none; } 65% { transform: translateX(3px) rotate(2deg); } 70% { transform: translateX(-2px); } 75% { transform: none; } }
  .state path.tick { stroke-dasharray: 24; animation: draw .6s .9s ease-out both; }
  @keyframes draw { from { stroke-dashoffset: 24; } }
  .bg { animation: drift 40s linear infinite; }
  @keyframes drift { to { background-position: 34px 34px; } }
  .bg::before { animation: float 14s ease-in-out infinite alternate; }
  .bg::after { animation: float 18s ease-in-out infinite alternate-reverse; }
  @keyframes float { to { transform: translate(60px, 40px) scale(1.08); } }
}
@media (forced-colors: active) { .card::before, .wait .bar span, .packet { background: CanvasText; } .chip, .disc { border-color: CanvasText; } }
@media print { .bg, .actions, .flow { display: none; } .card { box-shadow: none; backdrop-filter: none; } .in { animation: none; } }
</style>
</head>
<body>
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <defs>
    <linearGradient id="wa" gradientUnits="userSpaceOnUse" x2="800"><stop offset=".465" stop-color="#3ccb9b"/><stop offset=".465" stop-color="#5fdcab"/><stop offset="1" stop-color="#7beabf"/></linearGradient>
    <linearGradient id="wb" gradientUnits="userSpaceOnUse" x2="800"><stop stop-color="#27a67f"/><stop offset=".13" stop-color="#2dae85"/><stop offset=".13" stop-color="#36bb8e"/><stop offset=".315" stop-color="#36bb8e"/><stop offset=".315" stop-color="#2fb187"/><stop offset=".467" stop-color="#3cc194"/><stop offset=".467" stop-color="#46cc9c"/><stop offset=".625" stop-color="#46cc9c"/><stop offset=".625" stop-color="#5ad9a8"/><stop offset=".78" stop-color="#5ad9a8"/><stop offset=".78" stop-color="#6fe5b8"/><stop offset="1" stop-color="#79eabe"/></linearGradient>
    <linearGradient id="wc" gradientUnits="userSpaceOnUse" x2="800"><stop stop-color="#26a27c"/><stop offset=".357" stop-color="#2fb287"/><stop offset=".357" stop-color="#3bc495"/><stop offset=".467" stop-color="#3bc495"/><stop offset=".467" stop-color="#47cf9e"/><stop offset=".585" stop-color="#47cf9e"/><stop offset=".585" stop-color="#5fdcab"/><stop offset="1" stop-color="#78e9bd"/></linearGradient>
    <symbol id="wf" viewBox="0 0 800 724"><g stroke-width="14" stroke-linejoin="round">
      <path fill="url(#wa)" stroke="url(#wa)" d="M70 130 350 6h42l266 124-98 54-188-80-196 80Z"/>
      <path fill="url(#wb)" stroke="url(#wb)" d="M6 172l98 64v16l148 74 120-64 128 62 124-76v-32l98-48v172L500 482l-126-66-122 66L6 340Z"/>
      <path fill="url(#wc)" stroke="url(#wc)" d="M14 438l272 138 88-64 94 64 246-138v118L432 716l-56-68-48 68L14 556Z"/>
    </g></symbol>
  </defs>
</svg>
<div class="bg" aria-hidden="true"></div>
<div class="wrap">
  <header class="brand in">
    <svg class="mark" aria-hidden="true"><use href="#wf"/></svg>
    <span class="word">Waffle</span>
    <span class="chip"><i aria-hidden="true"></i>{{ $status }} · {{ $chip }}</span>
  </header>

  <main class="card in" style="--i:1" aria-labelledby="t">
    <div class="head" role="alert">
      <h1 id="t">{{ $title }}</h1>
      <p class="lead">{{ $lead }}</p>
    </div>

    <div class="flow in" style="--i:2" role="img" aria-label="{{ $flow }}">
      <div class="node">
        <span class="disc"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="12" rx="2"/><path d="M8.5 20h7M12 16.5V20"/></svg></span>
        <span class="name">{{ $t('you') }}</span>
        <span class="state"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path class="tick" d="m5 12.5 4.5 4.5L19 7.5"/></svg>{{ $t('you_state') }}</span>
      </div>
      <span class="link"><i class="packet"></i></span>
      <div class="node guard">
        <span class="disc"><span class="ring"></span><svg class="mark"><use href="#wf"/></svg></span>
        <span class="name">Waffle</span>
        <span class="state">
          @if ($kind === 'rate')
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>
          @elseif ($kind === 'ban')
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round"><path d="M9 6.5v11M15 6.5v11"/></svg>
          @else
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/></svg>
          @endif
          {{ $state }}
        </span>
      </div>
      <span class="link cut"><b><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linecap="round"><path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/></svg></b></span>
      <div class="node">
        <span class="disc"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.4 5.3 3.4 8.5s-1 6.1-3.4 8.5c-2.4-2.4-3.4-5.3-3.4-8.5s1-6.1 3.4-8.5Z"/></svg></span>
        <span class="name">{{ $t('site') }}</span>
        <span class="state"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path class="tick" d="m5 12.5 4.5 4.5L19 7.5"/></svg>{{ $t('site_state') }}</span>
      </div>
    </div>

    @if ($kind === 'rate' && ! empty($retry))
      <p class="wait in" style="--i:3" data-retry="{{ (int) $retry }}" data-ready="{{ $t('ready') }}">
        <span>{!! $waitHtml !!}</span>
        <span class="bar" aria-hidden="true"><span></span></span>
      </p>
    @endif

    <div class="info in" style="--i:3">
      <section>
        <h2>{{ $t('what') }}</h2>
        <p>{{ $t($kind.'.why') }}</p>
      </section>
      <section>
        <h2>{{ $t('todo') }}</h2>
        <p>{{ $t($kind.'.fix') }}</p>
      </section>
    </div>

    <div class="ref in" style="--i:4">
      @if (! empty($incident))
        <div class="code">
          <div>
            <small>{{ $t('incident') }}</small>
            <strong>{{ $incident }}</strong>
            <p class="hint">{{ $t('help_incident') }}</p>
          </div>
          <button type="button" class="btn small" data-copy="{{ $plain }}" data-copied="{{ $t('copied') }}" hidden>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2.2"/><path d="M15.5 8.5V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7.5a2 2 0 0 0 2 2h2.5"/></svg>
            <span data-copy-label>{{ $t('copy') }}</span>
          </button>
        </div>
      @endif
      <dl>
        <div>
          <dt>{{ $t('time') }}</dt>
          <dd>@if ($iso)<time datetime="{{ $iso }}">{{ $time }}</time>@else{{ $time }}@endif</dd>
        </div>
        @if (! empty($ip))
          <div>
            <dt>{{ $t('ip') }}</dt>
            <dd>{{ $ip }}</dd>
          </div>
        @endif
      </dl>
    </div>

    <div class="actions in" style="--i:5">
      @if (! empty($retryUrl))
        <a class="btn primary" href="{{ $retryUrl }}">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/></svg>
          {{ $t('retry') }}
        </a>
      @endif
      <button type="button" class="btn" data-back hidden>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg>
        {{ $t('back') }}
      </button>
      <a class="btn" href="/">{{ $t('home') }}</a>
    </div>
  </main>

  <footer class="foot in" style="--i:6">
    <span>{!! $protectedHtml !!}</span>
    <span class="dot" aria-hidden="true">·</span>
    <span>© {{ gmdate('Y') }} Velarist</span>
  </footer>
</div>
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
  var back = document.querySelector('[data-back]');
  if (back && history.length > 1) {
    back.hidden = false;
    back.addEventListener('click', function () { history.back(); });
  }
  // Waktu ditampilkan dalam zona waktu pengunjung; teks salinan tetap UTC.
  var time = document.querySelector('time[datetime]');
  if (time) {
    try {
      time.textContent = new Date(time.getAttribute('datetime')).toLocaleString(document.documentElement.lang, { dateStyle: 'medium', timeStyle: 'medium' });
      time.title = time.getAttribute('datetime');
    } catch (e) {}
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
