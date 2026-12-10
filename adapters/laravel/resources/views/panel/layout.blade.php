<!doctype html>
<html lang="{{ \Waffle\Laravel\Support\PanelLang::html($panelLocale) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title', 'Panel') · Waffle WAF</title>
<link rel="icon" type="image/png" href="{{ route('waffle.favicon') }}">
<script>
/* tema dan lebar sidebar dipasang sebelum render pertama, supaya tidak berkedip */
try { var t = localStorage.getItem('waffle.theme'); if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t);
  var s = localStorage.getItem('waffle.side'); if (s === 'mini' || s === 'full') document.documentElement.setAttribute('data-side', s); } catch (e) {}
</script>
<style>
/* ==========================================================================
   Waffle · sistem desain panel
   Satu blok CSS inline: tanpa build step, tanpa CDN, tanpa font eksternal. JS hanya peningkatan progresif.
   Bahasa visual:
   - permukaan netral + aksen teal; semantik tetap: amber = dicatat/shadow, rose = diblokir, hijau = baik
   - garis PUTUS-PUTUS = "prediksi / belum nyata" (shadow, "jika enforce"); garis/isi PENUH = nyata
   - mode selalu terbaca lewat TEKS + ikon, bukan warna saja
   Tema: html[data-theme="light|dark"] dipilih pengguna; tanpa atribut mengikuti sistem.
   ========================================================================== */
:root {
  color-scheme: light;
  --surface-0: #f4f6f8; --surface-1: #ffffff; --surface-2: #f8f9fb; --surface-3: #eef1f4;
  --line: #e4e7ec; --line-strong: #cfd4dc; --grid: #eceff3; --field-line: #8a93a3;
  --text-primary: #101828; --text-secondary: #5a6475;
  --accent: #0a7a73; --accent-strong: #07625c; --accent-soft: #e2f3f1; --accent-line: #b2dcd7; --accent-ink: #ffffff;
  --accent-text: #07625c; --focus: #0a7a73;
  --critical: #b42318; --critical-bg: #fdecea; --critical-line: #f1c1bb; --critical-fill: #d92d20;
  --warning: #8a4a00; --warning-bg: #fdf3d9; --warning-line: #e9cb87; --warning-fill: #c47f00;
  --good: #146c3a; --good-bg: #e6f4ea; --good-line: #b3dcc1;
  --series-1: #0f8f85; --series-2: #c47f00; --series-7: #c8283f;
  /* kategori kelas serangan (8 warna yang saling terbedakan) */
  --c1: #2563eb; --c2: #c026d3; --c3: #ea580c; --c4: #0d9488; --c5: #65a30d; --c6: #db2777; --c7: #7c3aed; --c8: #ca8a04; --c0: #94a3b8;
  --radius: 14px; --radius-sm: 10px; --radius-lg: 20px;
  --shadow: 0 1px 2px rgba(16, 24, 40, .05);
  --shadow-md: 0 4px 14px -6px rgba(16, 24, 40, .14);
  --shadow-lg: 0 16px 40px -18px rgba(16, 24, 40, .35);
  --hatch: repeating-linear-gradient(135deg, var(--warning-fill) 0 6px, transparent 6px 12px);
  --chev: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%235a6475' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  --topbar-h: 60px; --tabbar-h: 64px; --side-w: 248px;
  /* tata letak fluid: lebar konten mengikuti layar (dibatasi di layar sangat lebar), jarak ikut membesar */
  --page-max: 1920px; --page-pad: clamp(16px, 2.2vw, 40px); --gap: clamp(14px, 1.15vw, 24px);
  --ease: cubic-bezier(.2, .7, .2, 1);
}
html[data-theme="dark"] {
  color-scheme: dark;
  --surface-0: #0b0f14; --surface-1: #121820; --surface-2: #161d26; --surface-3: #0f151c;
  --line: #232c38; --line-strong: #344050; --grid: #1c2430; --field-line: #6c7889;
  --text-primary: #e7ecf3; --text-secondary: #9aa6b8;
  --accent: #3cc9bb; --accent-strong: #6fe0d3; --accent-soft: #0f2e2c; --accent-line: #1f5a55; --accent-ink: #04201d;
  --accent-text: #6fe0d3; --focus: #6fe0d3;
  --critical: #ff9188; --critical-bg: #2c1515; --critical-line: #5b2926; --critical-fill: #f0584d;
  --warning: #f2c15f; --warning-bg: #2a2110; --warning-line: #58451a; --warning-fill: #e6a21c;
  --good: #72d89c; --good-bg: #11261b; --good-line: #25533a;
  --series-1: #3cc9bb; --series-2: #e6a21c; --series-7: #f06a8a;
  --c1: #60a5fa; --c2: #e879f9; --c3: #fb923c; --c4: #2dd4bf; --c5: #a3e635; --c6: #f472b6; --c7: #a78bfa; --c8: #facc15; --c0: #64748b;
  --shadow: 0 0 0 rgba(0, 0, 0, 0); --shadow-md: 0 6px 18px -8px rgba(0, 0, 0, .6); --shadow-lg: 0 18px 40px -16px rgba(0, 0, 0, .75);
  --chev: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%239aa6b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
}
@media (prefers-color-scheme: dark) {
  html:not([data-theme="light"]) {
    color-scheme: dark;
    --surface-0: #0b0f14; --surface-1: #121820; --surface-2: #161d26; --surface-3: #0f151c;
    --line: #232c38; --line-strong: #344050; --grid: #1c2430; --field-line: #6c7889;
    --text-primary: #e7ecf3; --text-secondary: #9aa6b8;
    --accent: #3cc9bb; --accent-strong: #6fe0d3; --accent-soft: #0f2e2c; --accent-line: #1f5a55; --accent-ink: #04201d;
    --accent-text: #6fe0d3; --focus: #6fe0d3;
    --critical: #ff9188; --critical-bg: #2c1515; --critical-line: #5b2926; --critical-fill: #f0584d;
    --warning: #f2c15f; --warning-bg: #2a2110; --warning-line: #58451a; --warning-fill: #e6a21c;
    --good: #72d89c; --good-bg: #11261b; --good-line: #25533a;
    --series-1: #3cc9bb; --series-2: #e6a21c; --series-7: #f06a8a;
    --c1: #60a5fa; --c2: #e879f9; --c3: #fb923c; --c4: #2dd4bf; --c5: #a3e635; --c6: #f472b6; --c7: #a78bfa; --c8: #facc15; --c0: #64748b;
    --shadow: 0 0 0 rgba(0, 0, 0, 0); --shadow-md: 0 6px 18px -8px rgba(0, 0, 0, .6); --shadow-lg: 0 18px 40px -16px rgba(0, 0, 0, .75);
    --chev: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%239aa6b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  }
}

/* ---------- dasar ---------- */
* { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; scroll-padding-top: 84px; background: var(--surface-0);
  /* tanpa rubber-band vertikal: tepi atas/bawah tidak memperlihatkan pita kosong dan sidebar tidak ikut tergeser */
  overscroll-behavior-y: none;
  /* scrollbar tipis sewarna tema; gutter stabil agar layout tidak bergeser antara halaman pendek dan panjang */
  scrollbar-gutter: stable; scrollbar-width: thin; scrollbar-color: var(--line-strong) transparent; }
@media (prefers-reduced-motion: no-preference) {
  html { scroll-behavior: smooth; }
  /* pindah halaman: crossfade singkat, sidebar dan topbar tetap di tempat */
  @view-transition { navigation: auto; }
  ::view-transition-old(root), ::view-transition-new(root) { animation-duration: .22s; animation-timing-function: cubic-bezier(.2, .7, .2, 1); }
}
body { margin: 0; }
.wf { min-height: 100vh; display: flex; flex-direction: column; background: var(--surface-0); color: var(--text-primary);
  font: 15px/1.55 ui-sans-serif, system-ui, -apple-system, "Segoe UI Variable Text", "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
  -webkit-font-smoothing: antialiased; text-rendering: optimizeLegibility; }
.wf a { color: var(--accent-text); text-decoration: none; text-underline-offset: 3px; text-decoration-thickness: 1px; }
.wf a:hover { text-decoration: underline; }
.wf :where(p, li, dd, .hint) a:where(:not(.clist a, .checks a, .iplist a, .ex-list a, .btn, .cls)) { text-decoration: underline; }
.wf :where(a, button, input, select, textarea, summary, [tabindex]):focus-visible {
  outline: 3px solid var(--focus); outline-offset: 2px; border-radius: 8px; }
.wf h1, .wf h2, .wf h3 { margin: 0; text-wrap: balance; }
.wf h1 { font-size: clamp(22px, .6vw + 18px, 30px); line-height: 1.2; font-weight: 700; letter-spacing: -.025em; }
.wf h2 { font-size: 15.5px; line-height: 1.35; font-weight: 650; letter-spacing: -.01em; }
.wf p { margin: 0 0 10px; }
.wf .skip { position: absolute; left: -9999px; top: 0; z-index: 100; padding: 10px 14px; background: var(--surface-1);
  border: 2px solid var(--focus); border-radius: 10px; color: var(--text-primary); }
.wf .skip:focus { left: 12px; top: 12px; }
.wf .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden;
  clip: rect(0 0 0 0); white-space: nowrap; border: 0; }
.wf .ic { width: 1.15em; height: 1.15em; flex: none; fill: none; stroke: currentColor; stroke-width: 1.8;
  stroke-linecap: round; stroke-linejoin: round; vertical-align: -.2em; }
.wf :where(a, button, .btn, input, select, textarea, .tbl tr, .seg a, .lg button, .copy) {
  transition: background-color .18s var(--ease), border-color .18s var(--ease), color .18s var(--ease), box-shadow .18s var(--ease), opacity .18s var(--ease); }
.wf .muted { color: var(--text-secondary); }
.wf .small { font-size: 13px; }
.wf .num { font-variant-numeric: tabular-nums; }
.wf code, .wf .mono { font-family: ui-monospace, SFMono-Regular, "JetBrains Mono", Menlo, Consolas, monospace; font-size: 12.5px; overflow-wrap: break-word; }
.wf code { background: var(--surface-3); padding: 1px 6px; border-radius: 6px; }
/* ---------- kerangka: sidebar + area konten ---------- */
.wf .shell { display: grid; grid-template-columns: var(--side-w) minmax(0, 1fr); min-height: 100vh; }
html[data-side="mini"] .wf .shell { --side-w: 76px; }
.wf .side { position: sticky; top: 0; height: 100vh; height: 100dvh; overscroll-behavior: contain; scrollbar-width: thin; view-transition-name: wf-side; display: flex; flex-direction: column; gap: 6px; padding: 18px 14px 16px;
  background: var(--surface-1); border-right: 1px solid var(--line); overflow-y: auto; z-index: 35; }
.wf .brand { display: flex; align-items: center; gap: 10px; padding: 4px 8px 16px; color: var(--text-primary); font-weight: 700; }
.wf .brand:hover { text-decoration: none; }
.wf .brand-logo { display: block; height: 28px; width: auto; }
.wf .brand-mark { display: none; width: 28px; height: 28px; object-fit: cover; object-position: left; }
.wf .logo-dark { display: none; }
html[data-theme="dark"] .wf .logo-dark { display: block; } html[data-theme="dark"] .wf .logo-light { display: none; }
@media (prefers-color-scheme: dark) { html:not([data-theme="light"]) .wf .logo-dark { display: block; } html:not([data-theme="light"]) .wf .logo-light { display: none; } }
.wf .snav { display: grid; gap: 2px; }
.wf .snav-label { margin: 14px 10px 6px; font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--text-secondary); }
.wf .snav a { position: relative; display: flex; align-items: center; gap: 12px; min-height: 40px; padding: 8px 10px; border-radius: 10px;
  color: var(--text-secondary); font-weight: 600; font-size: 14px; white-space: nowrap; transition: background-color .18s var(--ease), color .18s var(--ease); }
.wf .snav a .ic { width: 19px; height: 19px; }
.wf .snav a:hover { background: var(--surface-3); color: var(--text-primary); text-decoration: none; }
.wf .snav a[aria-current] { background: var(--accent-soft); color: var(--accent-text); }
.wf .snav a[aria-current]::before { content: ""; position: absolute; left: -14px; top: 9px; bottom: 9px; width: 3px; border-radius: 0 3px 3px 0; background: var(--accent); }
.wf .snav .count { font-style: normal; margin-left: auto; min-width: 24px; padding: 0 7px; border-radius: 999px; font-size: 11.5px; line-height: 20px; text-align: center;
  background: var(--surface-3); color: var(--text-secondary); font-variant-numeric: tabular-nums; }
.wf .snav a[aria-current] .count { background: var(--surface-1); color: var(--accent-text); }
.wf .snav .count.hot { background: var(--critical-bg); color: var(--critical); }
.wf .side-foot { margin-top: auto; display: grid; gap: 10px; padding-top: 14px; }
.wf .side-mode { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 0 10px; align-items: center; padding: 10px 12px; border-radius: 12px;
  border: 1px solid var(--line-strong); background: var(--surface-2); color: var(--text-primary); }
.wf .side-mode:hover { text-decoration: none; border-color: var(--field-line); }
.wf .side-mode .ic { grid-row: span 2; width: 20px; height: 20px; }
.wf .side-mode b { font-size: 13.5px; } .wf .side-mode span { font-size: 12px; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.wf .side-mode.shadow { background: var(--warning-bg); border: 1px dashed var(--warning-fill); } .wf .side-mode.shadow .ic, .wf .side-mode.shadow b { color: var(--warning); }
.wf .side-mode.enforce { background: var(--accent-soft); border-color: var(--accent-line); } .wf .side-mode.enforce .ic, .wf .side-mode.enforce b { color: var(--accent-text); }
.wf .side-mode.off { background: var(--critical-bg); border-color: var(--critical-line); } .wf .side-mode.off .ic, .wf .side-mode.off b { color: var(--critical); }
.wf .side-tools { display: flex; align-items: center; gap: 6px; }
.wf .theme { display: inline-flex; gap: 2px; padding: 3px; border-radius: 10px; background: var(--surface-3); border: 1px solid var(--line); }
.wf .theme button, .wf .icon-btn { display: inline-grid; place-items: center; width: 32px; height: 30px; border: 0; border-radius: 8px; background: transparent;
  color: var(--text-secondary); cursor: pointer; }
.wf .theme button:hover, .wf .icon-btn:hover { color: var(--text-primary); background: var(--surface-1); }
.wf .theme button[aria-pressed="true"] { background: var(--surface-1); color: var(--text-primary); box-shadow: var(--shadow); }
.wf .theme .ic, .wf .icon-btn .ic { width: 16px; height: 16px; }
.wf .icon-btn.bordered { border: 1px solid var(--line); background: var(--surface-1); width: 36px; height: 36px; border-radius: 10px; }
.wf .side-tools .icon-btn { margin-left: auto; }
/* sidebar mini: hanya ikon */
html[data-side="mini"] .wf .side { padding-left: 10px; padding-right: 10px; }
html[data-side="mini"] .wf .brand { justify-content: center; padding-left: 0; padding-right: 0; }
html[data-side="mini"] .wf .brand .brand-full { display: none; } html[data-side="mini"] .wf .brand-mark { display: block; }
html[data-side="mini"] .wf .snav a { justify-content: center; padding: 8px 0; }
html[data-side="mini"] .wf .snav a > span, html[data-side="mini"] .wf .snav-label { display: none; }
html[data-side="mini"] .wf .snav .count { position: absolute; top: 2px; right: 4px; min-width: 18px; padding: 0 5px; line-height: 16px; font-size: 10px; margin: 0; }
html[data-side="mini"] .wf .snav a[aria-current]::before { left: -10px; }
html[data-side="mini"] .wf .side-mode { grid-template-columns: 1fr; justify-items: center; padding: 10px 0; }
html[data-side="mini"] .wf .side-mode b, html[data-side="mini"] .wf .side-mode span { display: none; }
html[data-side="mini"] .wf .side-tools { flex-direction: column; } html[data-side="mini"] .wf .theme { flex-direction: column; }
html[data-side="mini"] .wf .side-tools .icon-btn { margin-left: 0; }
html[data-side="mini"] .wf .side-tools .icon-btn .ic { transform: scaleX(-1); }

.wf .content { min-width: 0; display: flex; flex-direction: column; }
.wf .topbar { position: sticky; top: 0; z-index: 30; border-bottom: 1px solid var(--line); background: var(--surface-0); view-transition-name: wf-top; }
/* di puncak halaman topbar menyatu dengan latar; garis dan bayangan muncul bertahap saat konten mulai lewat di bawahnya */
@supports (animation-timeline: scroll()) {
  .wf .topbar { animation: wf-elev linear both; animation-timeline: scroll(root); animation-range: 0 72px; }
  @keyframes wf-elev { from { border-bottom-color: transparent; box-shadow: 0 0 0 transparent; } to { border-bottom-color: var(--line); box-shadow: 0 10px 28px -18px rgba(0, 0, 0, .55); } }
}
@supports (backdrop-filter: blur(8px)) { .wf .topbar { background: color-mix(in srgb, var(--surface-0) 82%, transparent); backdrop-filter: saturate(1.4) blur(14px); } }
.wf .topbar-in { max-width: var(--page-max); margin: 0 auto; min-height: var(--topbar-h); padding: 0 var(--page-pad); display: flex; align-items: center; gap: 12px; }
.wf .topbar .brand-m { display: none; }
.wf .brand-mark-m { display: none; width: 28px; height: 28px; border-radius: 8px; }
.wf .gsearch { position: relative; flex: 0 1 clamp(320px, 30vw, 560px); }
.wf .gsearch .ic { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 16px; height: 16px; color: var(--text-secondary); pointer-events: none; }
.wf .gsearch input { min-height: 38px; padding-left: 36px; padding-right: 40px; border-radius: 10px; border-color: var(--line-strong); background: var(--surface-1); }
.wf .gsearch kbd { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); font: 600 11px/1 ui-monospace, Menlo, monospace; padding: 3px 6px; border-radius: 6px;
  border: 1px solid var(--line-strong); color: var(--text-secondary); background: var(--surface-2); }
.wf .tb-right { margin-left: auto; display: flex; align-items: center; gap: 8px; }
.wf .live { display: inline-flex; align-items: center; gap: 8px; min-height: 36px; padding: 0 12px; border-radius: 10px; border: 1px solid var(--line); background: var(--surface-1);
  color: var(--text-secondary); font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
.wf .live i { width: 8px; height: 8px; border-radius: 50%; background: var(--field-line); }
.wf .live[aria-pressed="true"] { color: var(--good); border-color: var(--good-line); background: var(--good-bg); }
.wf .live[aria-pressed="true"] i { background: var(--good); box-shadow: 0 0 0 0 var(--good); animation: wf-pulse 1.8s infinite; }
@keyframes wf-pulse { 0% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--good) 60%, transparent); } 100% { box-shadow: 0 0 0 8px transparent; } }
.wf .pill.mode-m { display: none; }
.wf .offbar { background: var(--critical-bg); color: var(--critical); border-bottom: 1px solid var(--critical-line); font-size: 13.5px; font-weight: 600; }
.wf .offbar div { max-width: var(--page-max); margin: 0 auto; padding: 9px var(--page-pad); display: flex; gap: 10px; align-items: center; }
.wf .offbar a { margin-left: auto; color: var(--critical); }

/* ---------- halaman ---------- */
.wf main { flex: 1; width: 100%; max-width: var(--page-max); margin: 0 auto; padding: clamp(20px, 1.8vw, 32px) var(--page-pad) 40px; }
.wf main:focus { outline: none; }
.wf main > *, .wf .kpis > *, .wf .dash > * { animation: wf-rise .45s var(--ease) both; }
.wf .kpis > :nth-child(2) { animation-delay: .04s; } .wf .kpis > :nth-child(3) { animation-delay: .08s; } .wf .kpis > :nth-child(4) { animation-delay: .12s; }
.wf .dash > :nth-child(2) { animation-delay: .1s; } .wf .dash > :nth-child(3) { animation-delay: .16s; } .wf .dash > :nth-child(4) { animation-delay: .2s; } .wf .dash > :nth-child(n+5) { animation-delay: .24s; }
@keyframes wf-rise { from { opacity: 0; transform: translateY(8px); } }
.wf main.static, .wf main.static * { animation: none !important; }
.wf .chart.enter .bar rect { transform-box: fill-box; transform-origin: bottom; animation: wf-grow .6s var(--ease) both; animation-delay: calc(var(--i, 0) * 12ms); }
.wf .chart.enter path.ln { stroke-dasharray: 1; stroke-dashoffset: 1; animation: wf-draw .9s var(--ease) forwards; }
.wf .chart.enter path.ar { animation: wf-fade .9s var(--ease) both .2s; }
@keyframes wf-grow { from { transform: scaleY(0); } } @keyframes wf-draw { to { stroke-dashoffset: 0; } } @keyframes wf-fade { from { opacity: 0; } }
.wf .page-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin-bottom: 20px; }
.wf .page-head .ph-right { margin-left: auto; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.wf .page-head .sub { flex-basis: 100%; max-width: 70ch; color: var(--text-secondary); font-size: 14.5px; margin: 2px 0 0; }
.wf .breadcrumb { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 13px; color: var(--text-secondary); margin-bottom: 8px; }
.wf .breadcrumb a { color: var(--text-secondary); }
.wf .chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; color: var(--text-secondary);
  background: var(--surface-1); border: 1px solid var(--line); white-space: nowrap; }
.wf .chip .ic { width: 14px; height: 14px; }
.wf .grid { display: grid; gap: var(--gap); }
/* item grid boleh menyusut: tanpa ini tabel lebar memaksa kartu (dan halaman) melebar; scroll terjadi di .table-wrap */
.wf .grid > *, .wf .bans-grid > *, .wf .detail-grid > * { min-width: 0; }
.wf .cols-21 { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); align-items: start; }
.wf .cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
.wf .mb { margin-bottom: 20px; }

/* kartu */
.wf .card { background: var(--surface-1); border: 1px solid var(--line); border-radius: var(--radius); padding: clamp(16px, 1.25vw, 24px); box-shadow: var(--shadow); min-width: 0;
  transition: border-color .2s var(--ease), box-shadow .2s var(--ease); }
.wf .dash > .card:hover { border-color: var(--line-strong); box-shadow: var(--shadow-md); }
.wf .card.mb { margin-bottom: 20px; }
.wf .card-header { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; margin-bottom: 14px; }
.wf .card-header .aside { margin-left: auto; font-size: 13px; color: var(--text-secondary); }
.wf .card.flush { padding: 0; overflow: hidden; }
.wf .card.flush > .card-header { margin: 0; padding: 16px 20px; border-bottom: 1px solid var(--line); }
.wf .card .lead { color: var(--text-secondary); font-size: 13.5px; margin: -6px 0 14px; max-width: 64ch; }
/* ---------- tombol & form ---------- */
.wf .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 38px; padding: 7px 15px; border-radius: 10px;
  border: 1px solid var(--line-strong); background: var(--surface-1); color: var(--text-primary); font: inherit; font-weight: 600; font-size: 14px;
  line-height: 1.2; cursor: pointer; box-shadow: var(--shadow); text-align: center; }
.wf .btn:hover { background: var(--surface-2); border-color: var(--field-line); text-decoration: none; }
.wf .btn:active { transform: translateY(1px); }
.wf .btn .ic { width: 16px; height: 16px; }
.wf .btn.primary { background: var(--accent); border-color: var(--accent); color: var(--accent-ink); }
.wf .btn.primary:hover { background: var(--accent-strong); border-color: var(--accent-strong); }
.wf .btn.danger { color: var(--critical); border-color: var(--critical-line); background: var(--surface-1); }
.wf .btn.danger:hover { background: var(--critical-bg); border-color: var(--critical); }
.wf .btn.small { min-height: 32px; padding: 4px 11px; font-size: 13px; border-radius: 9px; }
.wf .btn.ghost { background: transparent; box-shadow: none; border-color: transparent; color: var(--accent-text); }
.wf .btn.ghost:hover { background: var(--accent-soft); }
.wf .btn[aria-disabled="true"], .wf .btn:disabled { opacity: .5; cursor: not-allowed; pointer-events: none; }
.wf .actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.wf .toolbar { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; }
.wf .field { display: flex; flex-direction: column; gap: 6px; min-width: 150px; }
.wf .field > label, .wf .field-label, .wf legend { font-weight: 600; font-size: 13px; color: var(--text-primary); }
.wf input, .wf select, .wf textarea { font: inherit; font-size: 14.5px; min-height: 40px; padding: 8px 12px; border-radius: 10px; width: 100%;
  border: 1px solid var(--field-line); background: var(--surface-1); color: var(--text-primary); max-width: 100%; }
.wf input::placeholder, .wf textarea::placeholder { color: var(--text-secondary); opacity: .85; }
.wf select { appearance: none; -webkit-appearance: none; padding-right: 36px; background-image: var(--chev); background-repeat: no-repeat;
  background-position: right 12px center; background-size: 16px; cursor: pointer; }
.wf textarea { min-height: 84px; resize: vertical; line-height: 1.5; }
.wf input[type="checkbox"], .wf input[type="radio"] { width: auto; min-height: 0; }
.wf .hint { color: var(--text-secondary); font-size: 13px; margin: 0; line-height: 1.5; }
.wf .err { color: var(--critical); font-size: 13px; margin: 0; font-weight: 550; display: flex; gap: 6px; align-items: flex-start; }
.wf .err .ic { width: 15px; height: 15px; margin-top: 2px; }
.wf [aria-invalid="true"] { border-color: var(--critical); box-shadow: 0 0 0 1px var(--critical); }
.wf .unit-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; }
.wf .unit-row input { width: 112px; }

/* ---------- pill, status ---------- */
.wf .pill { display: inline-flex; align-items: center; gap: 6px; padding: 1px 9px; border-radius: 999px; font-size: 12px; font-weight: 650; line-height: 1.7;
  border: 1px solid var(--line-strong); white-space: nowrap; color: var(--text-secondary); background: var(--surface-2); }
.wf .pill::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; flex: none; }
.wf .pill.block, .wf .pill.ban { color: var(--critical); border-color: var(--critical-line); background: var(--critical-bg); }
.wf .pill.ban::before { border-radius: 2px; }
.wf .pill.flag, .wf .pill.shadow, .wf .pill.oversize { color: var(--warning); border-color: var(--warning-line); background: var(--warning-bg); }
.wf .pill.enforce { color: var(--accent-text); border-color: var(--accent-line); background: var(--accent-soft); }
.wf .pill.error { color: var(--critical); border: 1px solid var(--critical-line); background: transparent; }
.wf .pill.error::before { border-radius: 0; clip-path: polygon(50% 0, 100% 100%, 0 100%); }
.wf .pill.off { color: var(--text-secondary); }
.wf .pill.good { color: var(--good); border-color: var(--good-line); background: var(--good-bg); }
/* prediksi shadow: garis putus-putus + bulatan kosong = "belum nyata" */
.wf .pill.would { color: var(--warning); background: transparent; border: 1px dashed var(--warning-fill); }
.wf .pill.would::before { background: transparent; border: 1.5px solid currentColor; width: 8px; height: 8px; }
.wf .pill.plain::before { display: none; }
.wf .method { display: inline-block; font: 600 11px/1.6 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; padding: 0 6px; border-radius: 6px;
  background: var(--surface-3); color: var(--text-secondary); margin-right: 6px; letter-spacing: .02em; vertical-align: 1px; }
.wf .tag { font-size: 12px; font-weight: 600; color: var(--text-secondary); }
.wf .tag.over { color: var(--accent-text); background: var(--accent-soft); border-radius: 999px; padding: 1px 8px; }
.wf .risk { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 650; padding: 2px 10px; border-radius: 999px; }
.wf .risk .ic { width: 14px; height: 14px; }
.wf .risk.high { color: var(--critical); background: var(--critical-bg); border: 1px solid var(--critical-line); }
.wf .risk.mid { color: var(--warning); background: var(--warning-bg); border: 1px solid var(--warning-line); }
.wf .risk.low { color: var(--text-secondary); background: var(--surface-3); border: 1px solid var(--line); }
.wf .key { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; flex: none; }

/* ---------- banner, flash, empty ---------- */
.wf .banner { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; padding: 14px 16px; border: 1px solid var(--line); border-radius: var(--radius);
  margin-bottom: 20px; background: var(--surface-1); }
.wf .banner > .ic { width: 22px; height: 22px; align-self: flex-start; margin-top: 1px; }
.wf .banner .grow { flex: 1 1 200px; min-width: 0; }
.wf .banner strong { display: block; margin-bottom: 2px; }
.wf .banner.warn { background: var(--warning-bg); border: 1px dashed var(--warning-fill); color: var(--text-primary); }
.wf .banner.warn > .ic { color: var(--warning); }
.wf .banner.danger { background: var(--critical-bg); border-color: var(--critical-line); }
.wf .banner.danger > .ic { color: var(--critical); }
.wf .banner.good { background: var(--good-bg); border-color: var(--good-line); }
.wf .banner.info { background: var(--accent-soft); border-color: var(--accent-line); }
.wf .banner.info > .ic { color: var(--accent-text); }
.wf .banner.inset { margin: 10px 0; padding: 10px 12px; font-size: 13.5px; }
.wf .flash { display: flex; gap: 10px; align-items: center; padding: 12px 16px; border-radius: var(--radius); border: 1px solid var(--good-line);
  background: var(--good-bg); margin-bottom: 20px; font-weight: 550; }
.wf .flash .ic { color: var(--good); }
.wf .empty { padding: 36px 16px; text-align: center; color: var(--text-secondary); display: flex; flex-direction: column; align-items: center; gap: 4px; }
.wf .empty .empty-ic { width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: var(--surface-3); color: var(--text-secondary); margin-bottom: 8px; }
.wf .empty .empty-ic .ic { width: 22px; height: 22px; }
.wf .empty strong { color: var(--text-primary); font-size: 15px; }
.wf .empty p { max-width: 46ch; margin: 0; }
.wf .empty .actions { justify-content: center; margin-top: 12px; }
.wf .empty.compact { padding: 22px 12px; }

/* ---------- disclosure ---------- */
.wf details.disclosure { background: var(--surface-1); border: 1px solid var(--line); border-radius: var(--radius); box-shadow: var(--shadow); margin-bottom: 20px; }
.wf details.disclosure > summary { list-style: none; display: flex; align-items: center; gap: 10px; cursor: pointer; padding: 13px 18px; font-weight: 600; font-size: 14px;
  color: var(--text-primary); border-radius: var(--radius); }
.wf details.disclosure > summary::-webkit-details-marker { display: none; }
.wf details.disclosure > summary .ic { color: var(--text-secondary); }
.wf details.disclosure > summary .chev { margin-left: auto; transition: transform .15s ease; }
.wf details.disclosure[open] > summary .chev { transform: rotate(180deg); }
.wf details.disclosure[open] > summary { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
.wf details.disclosure > .disc-body { padding: 4px 18px 18px; }
.wf details.inline { margin-top: 14px; border-top: 1px solid var(--line); padding-top: 4px; }
.wf details.inline > summary { cursor: pointer; padding: 10px 0; font-size: 13.5px; font-weight: 600; color: var(--accent-text); list-style: none; display: flex; gap: 8px; align-items: center; }
.wf details.inline > summary::-webkit-details-marker { display: none; }
.wf details.inline[open] .chev { transform: rotate(180deg); }
.wf .gloss { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; font-size: 13.5px; }
.wf .gloss li { display: flex; gap: 10px; align-items: baseline; }
.wf .gloss code { flex: none; min-width: 78px; text-align: center; }
/* ---------- KPI ---------- */
.wf .kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--gap); margin-bottom: var(--gap); }
.wf .kpi { position: relative; display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "label label" "value spark" "delta spark";
  gap: 2px 12px; padding: clamp(14px, 1.1vw, 20px) clamp(16px, 1.25vw, 22px); background: var(--surface-1); border: 1px solid var(--line); border-radius: var(--radius); box-shadow: var(--shadow);
  transition: border-color .2s var(--ease), box-shadow .2s var(--ease), transform .2s var(--ease); }
.wf a.kpi { color: inherit; } .wf a.kpi:hover { text-decoration: none; border-color: var(--line-strong); box-shadow: var(--shadow-md); transform: translateY(-1px); }
.wf .kpi .k-label { grid-area: label; display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--text-secondary); }
.wf .kpi .k-label .ic { width: 16px; height: 16px; color: var(--tone, var(--text-secondary)); }
.wf .kpi .k-value { grid-area: value; font-size: clamp(26px, 1.1vw + 13px, 36px); font-weight: 750; letter-spacing: -.035em; line-height: 1.15; font-variant-numeric: tabular-nums; }
.wf .kpi .k-delta { grid-area: delta; justify-self: start; display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 650; color: var(--text-secondary); }
.wf .kpi .k-delta.up-bad { color: var(--critical); } .wf .kpi .k-delta.down-good { color: var(--good); }
.wf .kpi .k-delta .ic { width: 13px; height: 13px; }
.wf .kpi .spark { grid-area: spark; align-self: end; width: clamp(88px, 7.5vw, 160px); height: clamp(36px, 2.4vw, 46px); color: var(--tone, var(--series-1)); }
.wf .kpi.would { border: 1px dashed var(--warning-fill); background: linear-gradient(180deg, var(--warning-bg), var(--surface-1) 70%); }
.wf .t-req { --tone: var(--series-1); } .wf .t-flag { --tone: var(--series-2); } .wf .t-block { --tone: var(--series-7); }
.wf .t-ban { --tone: var(--critical); } .wf .t-would { --tone: var(--warning-fill); }

/* ---------- grid dashboard ---------- */
.wf .dash { display: grid; gap: var(--gap); grid-template-columns: repeat(12, minmax(0, 1fr)); margin-bottom: var(--gap); }
.wf .dash > * { min-width: 0; margin: 0; }
/* baris kedua (kelas + IP) tidak ditarik setinggi tetangganya: daftar pendek tidak meninggalkan kotak kosong besar */
.wf .dash > .span-5, .wf .dash > .span-7 { align-self: start; }
.wf .span-8 { grid-column: span 8; } .wf .span-4 { grid-column: span 4; } .wf .span-6 { grid-column: span 6; } .wf .span-5 { grid-column: span 5; } .wf .span-7 { grid-column: span 7; } .wf .span-12 { grid-column: span 12; }
.wf .card-header h2 { display: flex; align-items: center; gap: 8px; }
.wf .card-header h2 .ic { width: 17px; height: 17px; color: var(--text-secondary); }
.wf .card-header .aside a { font-weight: 600; }

/* ---------- grafik SVG interaktif ---------- */
.wf .chart { position: relative; width: 100%; outline: none; }
.wf .chart svg { display: block; width: 100%; overflow: visible; }
.wf .chart .ax text { font-size: 11px; fill: var(--text-secondary); font-variant-numeric: tabular-nums; }
.wf .chart .gl { stroke: var(--grid); stroke-width: 1; } .wf .chart .gl.base { stroke: var(--line-strong); }
.wf .chart .cross { stroke: var(--text-secondary); stroke-width: 1; stroke-dasharray: 3 3; opacity: 0; }
.wf .chart.hover .cross { opacity: .7; }
.wf .chart .dot { opacity: 0; stroke: var(--surface-1); stroke-width: 2; } .wf .chart.hover .dot { opacity: 1; }
.wf .chart .bar { transition: opacity .12s; } .wf .chart.hover .bar { opacity: .45; } .wf .chart.hover .bar.on { opacity: 1; }
.wf .chart:focus-visible { outline: 3px solid var(--focus); outline-offset: 4px; border-radius: 8px; }
.wf .chart-tip { position: absolute; z-index: 20; pointer-events: none; min-width: 150px; padding: 9px 11px; border-radius: 10px; background: var(--surface-1);
  border: 1px solid var(--line-strong); box-shadow: var(--shadow-lg); font-size: 12.5px; line-height: 1.5; opacity: 0; transform: translateY(4px); transition: opacity .1s, transform .1s; }
.wf .chart.hover .chart-tip { opacity: 1; transform: none; }
.wf .chart-tip b { display: block; margin-bottom: 4px; font-size: 12px; color: var(--text-secondary); font-weight: 650; }
.wf .chart-tip div { display: flex; align-items: center; gap: 8px; } .wf .chart-tip div span { margin-left: auto; padding-left: 14px; font-weight: 700; font-variant-numeric: tabular-nums; }
.wf .chart-tip i, .wf .lg i { width: 10px; height: 10px; border-radius: 3px; flex: none; display: inline-block; }
.wf .lg { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 12px; }
.wf .lg button { display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px; border-radius: 999px; border: 1px solid var(--line); background: var(--surface-1);
  color: var(--text-primary); font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer; }
.wf .lg button:hover { border-color: var(--line-strong); }
.wf .lg button[aria-pressed="false"] { color: var(--text-secondary); background: transparent; text-decoration: line-through; }
.wf .lg button[aria-pressed="false"] i { opacity: .35; }
.wf .lg .tot { margin-left: 2px; color: var(--text-secondary); font-weight: 600; font-variant-numeric: tabular-nums; }
.wf .chart-sub { display: flex; justify-content: space-between; gap: 12px; margin: 16px 0 6px; font-size: 12.5px; font-weight: 650; color: var(--text-secondary); }
.wf .chart-sub:first-child { margin-top: 0; }
.wf [data-chart] > .fallback { display: block; } .wf [data-chart].ready > .fallback { display: none; }

/* ---------- donut kelas ---------- */
.wf .donut-wrap { --donut: clamp(150px, 10vw, 200px); display: grid; grid-template-columns: var(--donut) minmax(0, 1fr); gap: clamp(16px, 1.5vw, 32px); align-items: center; }
.wf .donut { position: relative; width: var(--donut); height: var(--donut); }
.wf .donut svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.wf .donut circle.seg { fill: none; stroke-width: 18; transition: stroke-width .15s, opacity .15s; cursor: pointer; }
.wf .donut circle.track { fill: none; stroke: var(--surface-3); stroke-width: 18; }
.wf .donut.dim circle.seg { opacity: .3; } .wf .donut.dim circle.seg.on { opacity: 1; stroke-width: 22; }
.wf .donut-c { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; pointer-events: none; }
.wf .donut-c b { font-size: clamp(24px, .9vw + 12px, 32px); font-weight: 750; letter-spacing: -.03em; line-height: 1.1; font-variant-numeric: tabular-nums; }
.wf .donut-c span { font-size: 12px; color: var(--text-secondary); }
.wf .clist { list-style: none; margin: 0; padding: 0; display: grid; gap: 2px; }
.wf .clist a { display: grid; grid-template-columns: auto minmax(0, 1fr) auto auto; align-items: center; gap: 10px; padding: 6px 8px; border-radius: 8px; color: var(--text-primary); font-size: 13.5px; }
.wf .clist a:hover, .wf .clist a.on { background: var(--surface-3); text-decoration: none; }
.wf .clist .pct { color: var(--text-secondary); font-size: 12px; font-variant-numeric: tabular-nums; min-width: 4ch; text-align: right; }
.wf .clist b { font-variant-numeric: tabular-nums; min-width: 3ch; text-align: right; }
.wf .dotc { width: 10px; height: 10px; border-radius: 3px; background: var(--cc, var(--c0)); flex: none; }
/* warna per kelas: sama di donut, daftar, tag, dan tabel */
.wf [data-c] { --cc: var(--c0); }
.wf [data-c="sqli"] { --cc: var(--c1); } .wf [data-c="xss"] { --cc: var(--c2); } .wf [data-c="traversal"] { --cc: var(--c3); } .wf [data-c="cmdi"] { --cc: var(--c4); }
.wf [data-c="recon"] { --cc: var(--c5); } .wf [data-c="ssrf"] { --cc: var(--c6); } .wf [data-c="crlf"] { --cc: var(--c7); } .wf [data-c="codei"], .wf [data-c="ssti"] { --cc: var(--c8); }
.wf .donut circle.seg { stroke: var(--cc); }
.wf .cls { display: inline-flex; align-items: center; gap: 6px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12.5px; color: var(--text-primary); }
.wf .cls::before { content: ""; width: 8px; height: 8px; border-radius: 2px; background: var(--cc); flex: none; }
.wf a.cls:hover { color: var(--accent-text); }

/* ---------- daftar IP ---------- */
.wf .iplist { list-style: none; margin: 0; padding: 0; }
.wf .iplist li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 12px; padding: 10px 0; border-bottom: 1px solid var(--line); }
.wf .iplist li:last-child { border-bottom: 0; }
.wf .iplist .ip { display: flex; align-items: center; gap: 8px; min-width: 0; }
.wf .iplist .ip a { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wf .iplist .n { font-weight: 700; font-variant-numeric: tabular-nums; text-align: right; }
.wf .iplist .bar { grid-column: 1 / -1; display: flex; align-items: center; gap: 10px; font-size: 12px; color: var(--text-secondary); }
.wf .iplist .bar i { flex: 1; height: 6px; border-radius: 99px; background: var(--grid); overflow: hidden; }
.wf .iplist .bar i::after { content: ""; display: block; height: 100%; width: var(--w); border-radius: 99px; background: var(--series-1); }

/* ---------- kartu status (mode) ---------- */
.wf .status { display: flex; flex-direction: column; gap: 14px; }
.wf .status.shadow { border: 1px dashed var(--warning-fill); background: linear-gradient(180deg, var(--warning-bg), var(--surface-1) 55%); }
.wf .status.enforce { border-color: var(--accent-line); background: linear-gradient(180deg, var(--accent-soft), var(--surface-1) 55%); }
.wf .status.off { border-color: var(--critical-line); background: linear-gradient(180deg, var(--critical-bg), var(--surface-1) 55%); }
.wf .eyebrow { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; margin: 0; color: var(--text-secondary); }
.wf .eyebrow .ic { width: 16px; height: 16px; }
.wf .status.shadow .eyebrow { color: var(--warning); } .wf .status.enforce .eyebrow { color: var(--accent-text); } .wf .status.off .eyebrow { color: var(--critical); }
.wf .big { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
.wf .big b { font-size: clamp(40px, 1.6vw + 22px, 56px); font-weight: 780; letter-spacing: -.045em; line-height: 1; font-variant-numeric: tabular-nums; }
.wf .big a { color: inherit; } .wf .big a:hover { text-decoration: none; color: var(--accent-text); }
.wf .big span { color: var(--text-secondary); font-size: 13.5px; }
.wf .meter { height: 8px; border-radius: 99px; background: color-mix(in srgb, var(--text-secondary) 18%, transparent); overflow: hidden; }
.wf .meter > span { transform-origin: left; animation: wf-meter .9s var(--ease) both .15s; }
@keyframes wf-meter { from { transform: scaleX(0); } }
.wf .meter > span { display: block; height: 100%; min-width: 3px; border-radius: 99px; background: var(--hatch); background-color: var(--warning-bg); box-shadow: inset 0 0 0 1px var(--warning-fill); }
.wf .meter.solid > span { background: var(--critical-fill); box-shadow: none; }
.wf .checks { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; }
.wf .checks a, .wf .checks div { display: grid; grid-template-columns: 20px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 8px 10px; border-radius: 10px; color: var(--text-primary); font-size: 13.5px; }
.wf .checks a:hover { background: color-mix(in srgb, var(--surface-3) 80%, transparent); text-decoration: none; }
.wf .checks .ic { width: 18px; height: 18px; } .wf .checks .ok .ic { color: var(--good); } .wf .checks .attn .ic { color: var(--warning); } .wf .checks .idle .ic { color: var(--text-secondary); }
.wf .checks small { color: var(--text-secondary); font-size: 12.5px; white-space: nowrap; }
.wf .status .actions { margin-top: auto; }
.wf .status > * { min-width: 0; }
.wf .ex { display: grid; grid-template-columns: minmax(0, 1fr); gap: 6px; }
.wf .ex-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: minmax(0, 1fr); gap: 6px; }
.wf .ex-list a { display: flex; align-items: center; gap: 8px; min-width: 0; padding: 7px 10px; border-radius: 10px; border: 1px dashed var(--warning-line); background: var(--surface-1);
  color: var(--text-primary); font-size: 12.5px; }
.wf .ex-list a:hover { border-color: var(--warning-fill); text-decoration: none; }
.wf .ex-list.solid a { border-style: solid; border-color: var(--line); } .wf .ex-list.solid a:hover { border-color: var(--critical-line); }
.wf .ex-list .mono { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1; }
.wf .ex-title { margin: 0; font-size: 12px; font-weight: 650; color: var(--text-secondary); }

/* ---------- filter event ---------- */
.wf .filterbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.wf .filterbar .gsearch { flex: 1 1 280px; max-width: none; }
.wf .filterbar select { width: auto; min-width: 150px; min-height: 38px; }
.wf .filterbar .btn { min-height: 38px; }
.wf.js .filterbar .apply { display: none; }
.wf .segbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin: 16px 0 0; }
.wf .seg { margin-bottom: 0; }
.wf .seg a { display: inline-flex; align-items: center; gap: 8px; }
.wf .seg .n { font-size: 11.5px; padding: 0 7px; border-radius: 999px; background: var(--surface-1); color: var(--text-secondary); font-variant-numeric: tabular-nums; line-height: 19px; }
.wf .seg a[aria-current] .n { background: var(--accent-soft); color: var(--accent-text); }
.wf .timeline { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--line); }
.wf .timeline .chart-sub { margin-top: 0; }

/* ---------- tabel event ---------- */
.wf .tbl tr[data-href] { cursor: pointer; }
.wf .tbl tr[data-href]:hover td:first-child { box-shadow: inset 3px 0 0 var(--accent); }
.wf .sev { display: inline-grid; place-items: center; min-width: 30px; height: 24px; padding: 0 7px; border-radius: 8px; font-weight: 750; font-size: 12.5px; font-variant-numeric: tabular-nums;
  background: var(--surface-3); color: var(--text-secondary); }
.wf .sev.mid { background: var(--warning-bg); color: var(--warning); } .wf .sev.high { background: var(--critical-bg); color: var(--critical); }
.wf .when { white-space: nowrap; } .wf .when .sub { display: block; font-size: 12px; color: var(--text-secondary); }
.wf .copy { display: inline-grid; place-items: center; width: 26px; height: 26px; margin-left: 2px; border: 0; border-radius: 7px; background: transparent; color: var(--text-secondary); cursor: pointer; vertical-align: middle; }
.wf .copy:hover { background: var(--surface-3); color: var(--text-primary); } .wf .copy .ic { width: 14px; height: 14px; }
.wf .copy.done { color: var(--good); }
.wf .toast { position: fixed; left: 50%; bottom: 24px; transform: translate(-50%, 20px); z-index: 60; padding: 9px 14px; border-radius: 10px; background: var(--text-primary);
  color: var(--surface-1); font-size: 13px; font-weight: 600; opacity: 0; transition: opacity .15s, transform .15s; pointer-events: none; }
.wf .toast.show { opacity: 1; transform: translate(-50%, 0); }
.wf .tfilter { max-width: 260px; min-height: 34px; padding: 6px 10px; font-size: 13.5px; }

/* ---------- grafik kolom (HTML + CSS, tanpa JS) ---------- */
.wf .legend { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 13px; color: var(--text-secondary); margin: 0 0 12px; }
.wf .legend span { display: inline-flex; align-items: center; }
.wf .legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 7px; }
.wf .chart-title { display: flex; justify-content: space-between; gap: 12px; margin: 14px 0 6px; font-size: 12.5px; font-weight: 650; color: var(--text-secondary); }
.wf .chart-title:first-of-type { margin-top: 0; }
.wf .cols { margin: 0; display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 8px; --h: 120px; }
.wf .cols-y { display: flex; flex-direction: column; justify-content: space-between; height: var(--h); font-size: 11px; line-height: 1; text-align: right;
  color: var(--text-secondary); font-variant-numeric: tabular-nums; min-width: 22px; }
.wf .cols-plot { position: relative; min-width: 0; }
.wf .cols-grid { position: absolute; left: 0; right: 0; top: 0; height: var(--h); display: flex; flex-direction: column; justify-content: space-between; pointer-events: none; }
.wf .cols-grid i { display: block; height: 1px; background: var(--grid); }
.wf .cols-grid i:last-child { background: var(--line-strong); }
.wf .cols-bars { position: relative; height: var(--h); display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); }
.wf .cb { position: relative; display: flex; justify-content: center; height: var(--h); padding: 0 1.5px; border-radius: 4px; }
.wf .cb:hover { background: rgba(120, 130, 130, .14); }
.wf .cb-stack { width: 100%; max-width: 20px; height: 100%; display: flex; flex-direction: column-reverse; justify-content: flex-start; gap: 2px; }
.wf .cb-stack i { display: block; min-height: 3px; }
.wf .cb-stack i:last-child { border-radius: 4px 4px 0 0; }
.wf .cb-stack i:only-child { border-radius: 4px 4px 1px 1px; }
.wf .cb::after { content: attr(data-tip); position: absolute; left: 50%; bottom: calc(100% + 6px); transform: translateX(-50%); z-index: 20; display: none;
  padding: 6px 10px; border-radius: 8px; background: var(--text-primary); color: var(--surface-1); font-size: 12px; line-height: 1.35; white-space: nowrap; pointer-events: none; box-shadow: var(--shadow-lg); }
.wf .cb:hover::after { display: block; }
.wf .cb[data-edge="l"]::after { left: 0; transform: none; }
.wf .cb[data-edge="r"]::after { left: auto; right: 0; transform: none; }
.wf .cols-x { display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); margin-top: 6px; font-size: 11px; color: var(--text-secondary); font-variant-numeric: tabular-nums; }
.wf .cols-x span { white-space: nowrap; }

/* bar horizontal */
.wf .hbar { display: grid; grid-template-columns: minmax(70px, 104px) minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 6px 0; }
.wf .hbar .track { height: 10px; background: var(--grid); border-radius: 99px; overflow: hidden; }
.wf .hbar .fill { height: 100%; background: var(--series-1); border-radius: 99px; min-width: 4px; }
.wf .hbar .count { min-width: 3ch; text-align: right; font-weight: 650; font-variant-numeric: tabular-nums; }
.wf .hbar a { font-weight: 550; }

/* ---------- tabel ---------- */
.wf .table-wrap { position: relative; overflow-x: auto; -webkit-overflow-scrolling: touch; } /* relative: elemen absolute (.sr-only) ikut terpotong, tidak melebarkan halaman */
.wf .tbl { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
.wf .tbl th { text-align: left; padding: 10px 14px; font-size: 12px; font-weight: 650; letter-spacing: .02em; color: var(--text-secondary);
  background: var(--surface-2); border-bottom: 1px solid var(--line); white-space: nowrap; }
.wf .tbl td { padding: 12px 14px; border-bottom: 1px solid var(--line); vertical-align: top; }
.wf .tbl tbody tr:last-child td { border-bottom: 0; }
.wf .tbl tbody tr:hover { background: var(--surface-2); }
.wf .tbl th:first-child, .wf .tbl td:first-child { padding-left: 20px; }
.wf .tbl th:last-child, .wf .tbl td:last-child { padding-right: 20px; }
.wf .tbl td.num, .wf .tbl th.num { text-align: right; }
.wf .tbl .sub { display: block; font-size: 12px; color: var(--text-secondary); margin-top: 2px; }
.wf .tbl .stack-actions { display: flex; flex-direction: column; align-items: flex-start; gap: 5px; }
.wf .tbl .path { max-width: clamp(56ch, 42vw, 120ch); overflow-wrap: anywhere; }
.wf .tbl .req { display: inline-flex; align-items: baseline; gap: 2px; max-width: 100%; }
.wf .tbl td.c-req { min-width: 260px; }
.wf .score { display: inline-grid; place-items: center; min-width: 28px; height: 24px; padding: 0 7px; border-radius: 8px; font-weight: 700; font-size: 13px;
  background: var(--surface-3); font-variant-numeric: tabular-nums; }
.wf .tbl-empty td { color: var(--text-secondary); padding: 28px 20px; text-align: center; }

/* ---------- daftar kunci-nilai, split ---------- */
.wf .kv { display: grid; grid-template-columns: minmax(120px, 170px) minmax(0, 1fr); margin: 0; }
.wf .kv > dt { padding: 10px 0; color: var(--text-secondary); font-size: 13px; border-bottom: 1px solid var(--line); }
.wf .kv > dd { margin: 0; padding: 10px 0; border-bottom: 1px solid var(--line); overflow-wrap: anywhere; }
.wf .kv > dt:last-of-type, .wf .kv > dd:last-of-type { border-bottom: 0; }
.wf .detail-grid { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr) minmax(300px, 380px); grid-template-areas: "quick side" "detail side" "find side"; align-items: start; }
.wf .detail-grid > .a-quick { grid-area: quick; } .wf .detail-grid > .a-detail { grid-area: detail; }
.wf .detail-grid > .a-find { grid-area: find; } .wf .detail-grid > .a-side { grid-area: side; position: sticky; top: 84px; }
.wf .detail-grid .card { margin: 0; }
.wf .bans-grid { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); grid-template-areas: "form" "active" "hist"; }
.wf .bans-grid > .a-active { grid-area: active; } .wf .bans-grid > .a-hist { grid-area: hist; } .wf .bans-grid > .a-form { grid-area: form; }
.wf .bans-grid .card { margin: 0; }
.wf .ban-form { display: grid; gap: 14px; grid-template-columns: minmax(0, 1.5fr) minmax(0, .8fr) minmax(0, 1.3fr) auto; align-items: end; }
.wf .steps-row { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.wf .steps-row li { padding: 8px 10px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface-2); display: grid; gap: 1px; }
.wf .steps-row b { font-size: 13.5px; } .wf .steps-row span { font-size: 11.5px; color: var(--text-secondary); }

/* payload */
.wf .payload { margin: 0; }
.wf .payload figcaption { font-size: 12.5px; font-weight: 650; color: var(--text-secondary); margin-bottom: 6px; }
.wf .payload pre { margin: 0; padding: 14px 16px; border-radius: 12px; background: #11171a; color: #e7efee; border: 1px solid var(--line);
  font: 13px/1.6 ui-monospace, SFMono-Regular, "JetBrains Mono", Menlo, Consolas, monospace; white-space: pre-wrap; overflow-wrap: anywhere; max-height: 220px; overflow: auto; }
.wf .payload pre code { background: none; padding: 0; border-radius: 0; color: inherit; font: inherit; }
.wf .chips { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px; }
.wf .fact { display: inline-flex; flex-direction: column; gap: 1px; padding: 6px 12px; border: 1px solid var(--line); border-radius: 10px; background: var(--surface-2); min-width: 84px; }
.wf .fact span { font-size: 11.5px; color: var(--text-secondary); font-weight: 600; }
.wf .fact b { font-size: 15px; font-weight: 700; }

/* filter & presets */
.wf .seg { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; background: var(--surface-3); border: 1px solid var(--line); border-radius: 12px; margin-bottom: 14px; }
.wf .seg a { padding: 6px 13px; border-radius: 9px; color: var(--text-secondary); font-weight: 600; font-size: 13.5px; }
.wf .seg a:hover { color: var(--text-primary); text-decoration: none; background: var(--surface-1); }
.wf .seg a[aria-current] { background: var(--surface-1); color: var(--text-primary); box-shadow: var(--shadow); }
.wf .filter-grid { display: grid; gap: 14px; grid-template-columns: minmax(0, 1.3fr) repeat(3, minmax(0, 1fr)) auto; align-items: end; }
.wf .active-filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; color: var(--text-secondary); }
.wf .fchip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 6px 3px 11px; border-radius: 999px; background: var(--accent-soft); color: var(--accent-text); border: 1px solid var(--accent-line); font-size: 13px; font-weight: 600; }
.wf .fchip a { display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; color: inherit; }
.wf .fchip a:hover { background: var(--accent-line); text-decoration: none; }
.wf .fchip .ic { width: 13px; height: 13px; }
.wf .pager { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; padding: 14px 20px; border-top: 1px solid var(--line); background: var(--surface-2); }

/* ---------- pengaturan ---------- */
.wf .toc { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
.wf .toc a { display: inline-flex; gap: 6px; align-items: center; padding: 5px 12px; border-radius: 999px; border: 1px solid var(--line-strong); background: var(--surface-1); color: var(--text-primary); font-size: 13px; font-weight: 600; }
.wf .toc a:hover { background: var(--surface-2); text-decoration: none; }
.wf .set-card { padding: 0; overflow: hidden; margin-bottom: 20px; scroll-margin-top: 84px; }
.wf .set-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; padding: 16px 22px; border-bottom: 1px solid var(--line); background: var(--surface-2); }
.wf .set-head .aside { margin-left: auto; color: var(--text-secondary); font-size: 13px; }
.wf .set-body { padding: 22px; display: grid; gap: 22px; }
.wf .set-card.high { border-color: var(--critical-line); box-shadow: inset 4px 0 0 var(--critical-fill), var(--shadow); }
.wf .fields { display: grid; gap: 22px; }
.wf .fields.two { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
.wf .field-head { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; }
.wf fieldset { border: 0; padding: 0; margin: 0; min-width: 0; }
.wf fieldset:focus { outline: none; }
.wf legend { padding: 0; margin-bottom: 8px; display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: center; }
.wf .mode-grid { display: grid; gap: 12px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.wf .mode-card { position: relative; display: block; cursor: pointer; }
.wf .mode-card input { position: absolute; opacity: 0; inset: 0; width: 100%; height: 100%; margin: 0; cursor: pointer; }
.wf .mc-body { display: grid; gap: 6px; height: 100%; padding: 14px 16px; border-radius: var(--radius); border: 1px solid var(--line-strong); background: var(--surface-1); }
.wf .mc-head { display: flex; align-items: center; gap: 9px; font-weight: 700; font-size: 15px; }
.wf .mc-head .ic { width: 20px; height: 20px; }
.wf .mc-radio { margin-left: auto; width: 20px; height: 20px; border-radius: 50%; border: 2px solid var(--field-line); display: grid; place-items: center; flex: none; }
.wf .mc-radio::after { content: ""; width: 10px; height: 10px; border-radius: 50%; background: var(--accent); transform: scale(0); transition: transform .12s; }
.wf .mc-desc { font-size: 13px; color: var(--text-secondary); line-height: 1.45; }
.wf .mc-note { font-size: 12px; font-weight: 650; }
.wf .mode-card.shadow .mc-head .ic { color: var(--warning); }
.wf .mode-card.enforce .mc-head .ic { color: var(--accent-text); }
.wf .mode-card.off .mc-head .ic { color: var(--text-secondary); }
.wf .mode-card.shadow .mc-body { border-style: dashed; }
.wf .mode-card:hover .mc-body { background: var(--surface-2); }
.wf .mode-card input:checked + .mc-body { border-color: var(--accent); box-shadow: 0 0 0 1px var(--accent); background: var(--accent-soft); }
.wf .mode-card.shadow input:checked + .mc-body { border-color: var(--warning-fill); box-shadow: 0 0 0 1px var(--warning-fill); background: var(--warning-bg); }
.wf .mode-card input:checked + .mc-body .mc-radio { border-color: var(--accent); }
.wf .mode-card input:checked + .mc-body .mc-radio::after { transform: scale(1); }
.wf .mode-card input:focus-visible + .mc-body { outline: 3px solid var(--focus); outline-offset: 2px; }
.wf .switch-row { display: flex; align-items: center; gap: 14px; min-height: 44px; cursor: pointer; font-weight: 600; font-size: 14.5px; }
.wf input.switch { appearance: none; -webkit-appearance: none; flex: none; width: 46px; height: 26px; padding: 0; min-height: 0; border-radius: 999px; border: 1px solid var(--field-line);
  background: var(--surface-3); position: relative; cursor: pointer; transition: background .15s; }
.wf input.switch::after { content: ""; position: absolute; top: 3px; left: 3px; width: 18px; height: 18px; border-radius: 50%; background: var(--field-line); transition: transform .15s, background .15s; }
.wf input.switch:checked { background: var(--accent); border-color: var(--accent); }
.wf input.switch:checked::after { transform: translateX(20px); background: var(--accent-ink); }
.wf .switch-state { margin-left: auto; font-size: 12.5px; font-weight: 650; color: var(--text-secondary); }
.wf .ladder { border: 1px solid var(--line); border-radius: var(--radius); background: var(--surface-2); padding: 16px 18px; }
.wf .ladder h3 { font-size: 13px; font-weight: 700; margin-bottom: 10px; }
.wf .ladder ol { list-style: none; margin: 0 0 12px; padding: 0; display: grid; grid-template-columns: repeat(10, minmax(0, 1fr)); gap: 6px; }
.wf .ladder li { text-align: center; padding: 8px 0 6px; border-radius: 9px; font-weight: 700; font-size: 14px; font-variant-numeric: tabular-nums; border: 1px solid var(--line-strong); background: var(--surface-1); color: var(--text-secondary); display: grid; gap: 2px; }
.wf .ladder li small { font-size: 10px; font-weight: 650; letter-spacing: .02em; }
.wf .ladder li.z-flag { background: var(--warning-bg); border: 1px dashed var(--warning-fill); color: var(--warning); }
.wf .ladder li.z-block { background: var(--critical-bg); border: 1px solid var(--critical); color: var(--critical); }
.wf .ladder ul { margin: 0; padding: 0; list-style: none; display: grid; gap: 4px; font-size: 13px; }
.wf .ladder ul li { display: block; text-align: left; padding: 0; border: 0; background: none; font-weight: 500; font-size: 13px; color: var(--text-primary); }
.wf .ladder .ex { margin: 10px 0 0; font-size: 12.5px; color: var(--text-secondary); }
.wf .savebar { position: sticky; bottom: 0; z-index: 25; margin-top: 4px; }
.wf .savebar-in { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; padding: 12px 16px; border: 1px solid var(--line-strong); border-radius: var(--radius);
  background: var(--surface-1); box-shadow: var(--shadow-lg); }
.wf .savebar-in .hint { flex: 1 1 220px; display: flex; gap: 8px; align-items: center; }
.wf .savebar-in .dirty { color: var(--warning); font-weight: 650; }
.wf .reset-zone { margin-top: 28px; display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; padding: 16px 20px; border: 1px dashed var(--line-strong); border-radius: var(--radius); }
.wf .reset-zone p { margin: 0; flex: 1 1 280px; font-size: 13.5px; color: var(--text-secondary); }
/* ---------- footer, tab bar ---------- */
.wf .footer { max-width: var(--page-max); width: 100%; margin: 0 auto; padding: 0 var(--page-pad) 28px; color: var(--text-secondary); font-size: 12.5px; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; }
.wf .footer .lang { display: inline-flex; align-items: center; gap: 6px; margin: 0; }
.wf .footer .lang select { width: auto; min-height: 28px; padding: 2px 28px 2px 8px; font-size: 12.5px; border-radius: 8px; background-position: right 6px center; color: var(--text-secondary); }
.wf.js .footer .lang .apply { display: none; }
.wf .tabbar { display: none; }

/* ---------- responsif ---------- */
@media (min-width: 1700px) {
  .wf .clist a { padding: 7px 10px; font-size: 14px; }
  .wf .chart .ax text { font-size: 12px; }
}
@media (max-width: 1240px) {
  .wf .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .wf .span-8, .wf .span-4 { grid-column: span 12; }
  .wf .status { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; }
  .wf .status > .eyebrow, .wf .status > .actions { grid-column: 1 / -1; }
}
@media (max-width: 1060px) {
  .wf .filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .wf .filter-grid .span-all { grid-column: 1 / -1; }
  .wf .cols-21 { grid-template-columns: minmax(0, 1fr); }
  .wf .span-6, .wf .span-5, .wf .span-7 { grid-column: span 12; }
  html:not([data-side]) .wf .shell, html[data-side="full"] .wf .shell { --side-w: 76px; }
  html:not([data-side]) .wf .side, html[data-side="full"] .wf .side { padding-left: 10px; padding-right: 10px; }
  html:not([data-side]) .wf .brand .brand-full, html[data-side="full"] .wf .brand .brand-full { display: none; }
  html:not([data-side]) .wf .brand-mark, html[data-side="full"] .wf .brand-mark { display: block; }
  html:not([data-side]) .wf .brand, html[data-side="full"] .wf .brand { justify-content: center; padding-left: 0; padding-right: 0; }
  html:not([data-side]) .wf .snav a, html[data-side="full"] .wf .snav a { justify-content: center; padding: 8px 0; }
  html:not([data-side]) .wf .snav a > span, html:not([data-side]) .wf .snav-label, html[data-side="full"] .wf .snav a > span, html[data-side="full"] .wf .snav-label { display: none; }
  html:not([data-side]) .wf .snav .count, html[data-side="full"] .wf .snav .count { position: absolute; top: 2px; right: 4px; min-width: 18px; padding: 0 5px; line-height: 16px; font-size: 10px; margin: 0; }
  html:not([data-side]) .wf .side-mode, html[data-side="full"] .wf .side-mode { grid-template-columns: 1fr; justify-items: center; padding: 10px 0; }
  html:not([data-side]) .wf .side-mode b, html:not([data-side]) .wf .side-mode span, html[data-side="full"] .wf .side-mode b, html[data-side="full"] .wf .side-mode span { display: none; }
  html:not([data-side]) .wf .side-tools, html[data-side="full"] .wf .side-tools, html:not([data-side]) .wf .theme, html[data-side="full"] .wf .theme { flex-direction: column; }
  .wf .side-tools .icon-btn { display: none; }
}
@media (max-width: 900px) {
  .wf .detail-grid { grid-template-columns: minmax(0, 1fr); grid-template-areas: "quick" "side" "detail" "find"; }
  .wf .detail-grid > .a-side { position: static; }
  .wf .bans-grid { grid-template-areas: "active" "form" "hist"; }
  .wf .ban-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .wf .ban-form .field:first-child, .wf .ban-form .field:nth-child(3) { grid-column: 1 / -1; }
  .wf .mode-grid { grid-template-columns: minmax(0, 1fr); }
  .wf .cols-2 { grid-template-columns: minmax(0, 1fr); }
  .wf .status { display: flex; align-items: stretch; }
  .wf .donut-wrap { grid-template-columns: 140px minmax(0, 1fr); } .wf .donut { width: 140px; height: 140px; }
}
@media (max-width: 760px) {
  .wf { --topbar-h: 56px; }
  .wf .shell { grid-template-columns: minmax(0, 1fr) !important; }
  .wf .side { display: none; }
  .wf .topbar-in { padding: 0 16px; gap: 10px; }
  .wf .topbar .brand-m { display: flex; align-items: center; flex: none; } .wf .topbar .brand-m img { height: 24px; width: auto; }
  .wf .gsearch kbd, .wf .live span { display: none; } .wf .live { padding: 0 11px; }
  .wf .pill.mode-m { display: inline-flex; }
  .wf .tb-right .gsearch { display: none; }
  .wf .offbar div { padding: 9px 16px; }
  .wf main { padding: 18px 16px calc(var(--tabbar-h) + 28px + env(safe-area-inset-bottom)); }
  .wf .footer { padding: 0 16px calc(var(--tabbar-h) + 24px + env(safe-area-inset-bottom)); }
  .wf h1 { font-size: 22px; }
  .wf .card { padding: 16px; } .wf .card.flush { padding: 0; } .wf .card.flush > .card-header { padding: 14px 16px; }
  .wf .kpis { gap: 12px; } .wf .kpi { padding: 14px; grid-template-areas: "label label" "value value" "delta delta"; } .wf .kpi .k-value { font-size: 24px; } .wf .kpi .spark { display: none; }
  .wf .fields.two { grid-template-columns: minmax(0, 1fr); }
  .wf .set-head { padding: 14px 16px; } .wf .set-body { padding: 16px; }
  .wf .pager { padding: 12px 16px; }
  .wf .kv { grid-template-columns: minmax(0, 1fr); } .wf .kv > dt { border-bottom: 0; padding: 10px 0 0; } .wf .kv > dd { padding: 2px 0 10px; }
  .wf .ladder ol { grid-template-columns: repeat(5, minmax(0, 1fr)); }
  .wf .savebar { bottom: calc(var(--tabbar-h) + env(safe-area-inset-bottom)); }
  .wf .donut-wrap { grid-template-columns: minmax(0, 1fr); justify-items: center; } .wf .clist { width: 100%; }
  .wf .filterbar select { flex: 1 1 140px; }
  .wf .tabbar { display: grid; grid-template-columns: repeat(4, 1fr); gap: 2px; position: fixed; left: 0; right: 0; bottom: 0; z-index: 40; padding: 6px 8px calc(6px + env(safe-area-inset-bottom));
    background: var(--surface-1); border-top: 1px solid var(--line); }
  @supports (backdrop-filter: blur(8px)) { .wf .tabbar { background: color-mix(in srgb, var(--surface-1) 90%, transparent); backdrop-filter: saturate(1.5) blur(14px); } }
  .wf .tabbar a { position: relative; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; min-height: 50px; border-radius: 12px; font-size: 11.5px; font-weight: 600; color: var(--text-secondary); }
  .wf .tabbar a:hover { text-decoration: none; }
  .wf .tabbar a .ic { width: 22px; height: 22px; }
  .wf .tabbar a[aria-current] { background: var(--accent-soft); color: var(--accent-text); font-weight: 700; }
}
/* tabel menjadi daftar kartu di bawah 980px; role ARIA tetap menjaga semantik tabel */
@media (max-width: 980px) {
  .wf .tbl.stack, .wf .tbl.stack tbody, .wf .tbl.stack tr, .wf .tbl.stack td { display: block; }
  .wf .tbl.stack thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
  .wf .tbl.stack tr { padding: 12px 16px; border-bottom: 1px solid var(--line); }
  .wf .tbl.stack tbody tr:last-child { border-bottom: 0; }
  .wf .tbl.stack td, .wf .tbl.stack td:first-child, .wf .tbl.stack td:last-child { border: 0; padding: 4px 0 4px 108px; display: block; position: relative; min-height: 28px; }
  .wf .tbl.stack td::before { content: attr(data-label); position: absolute; left: 0; top: 5px; width: 98px; color: var(--text-secondary); font-size: 12.5px; }
  .wf .tbl.stack td.num { text-align: left; }
  .wf .tbl.stack td.no-label, .wf .tbl.stack td.no-label:first-child, .wf .tbl.stack td.no-label:last-child { padding-left: 0; }
  .wf .tbl.stack td.no-label::before { display: none; }
  .wf .tbl.stack.ident td:first-child { padding: 0 0 6px; font-weight: 600; min-height: 0; }
  .wf .tbl.stack.ident td:first-child::before { display: none; }
  .wf .cols-x .lx-opt { visibility: hidden; }
  .wf .tbl.ev tr { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; grid-template-areas: "act act time" "req req req" "ip class score"; gap: 8px 12px; align-items: center; }
  .wf .tbl.ev td, .wf .tbl.ev td:first-child, .wf .tbl.ev td:last-child { display: block; position: static; padding: 0; min-height: 0; }
  .wf .tbl.ev td::before { display: none; }
  .wf .tbl.ev .c-act { grid-area: act; } .wf .tbl.ev .c-time { grid-area: time; text-align: right; } .wf .tbl.ev .c-req { grid-area: req; }
  .wf .tbl.ev .c-ip { grid-area: ip; } .wf .tbl.ev .c-class { grid-area: class; } .wf .tbl.ev .c-score { grid-area: score; text-align: right; }
  .wf .tbl .path { max-width: none; }
  .wf .tbl-empty td { padding: 24px 16px; }
}
@media (min-width: 761px) and (max-width: 980px) {
  .wf .tbl.ev tr { grid-template-columns: auto auto auto minmax(0, 1fr) auto; grid-template-areas: "act act act act time" "req req req req req" "ip class score . ."; column-gap: 20px; }
}
@media (max-width: 480px) {
  .wf .topbar .brand-m .logo-light, .wf .topbar .brand-m .logo-dark { display: none; } .wf .topbar .brand-m .brand-mark-m { display: block; }
}
@media (max-width: 420px) {
  .wf .kpi .k-value { font-size: 22px; } .wf .kpi .k-label { font-size: 12px; }
  .wf .filter-grid { grid-template-columns: minmax(0, 1fr); }
  .wf .ban-form { grid-template-columns: minmax(0, 1fr); }
  .wf .steps-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .wf .big b { font-size: 36px; }
}
@media (pointer: coarse) {
  .wf .btn, .wf input:not([type="checkbox"]):not([type="radio"]), .wf select { min-height: 44px; }
  .wf .footer .lang select { min-height: 36px; }
  .wf .btn.small { min-height: 44px; }
  .wf .snav a, .wf .brand, .wf .seg a, .wf .toc a, .wf .lg button, .wf .live { min-height: 44px; }
  .wf .breadcrumb a { display: inline-flex; align-items: center; min-height: 44px; }
  .wf .breadcrumb { gap: 2px 6px; margin-bottom: 0; } .wf .breadcrumb a { padding: 0 6px; margin-left: -6px; }
  .wf .tbl a.mono, .wf .hbar a, .wf .clist a, .wf .checks a { min-height: 44px; }
  .wf details.disclosure > summary, .wf details.inline > summary { min-height: 44px; }
  .wf .card-header .aside a { display: inline-flex; align-items: center; min-height: 44px; }
  .wf .active-filters a { display: inline-flex; align-items: center; min-height: 44px; }
  .wf .pager a, .wf .pager .btn { min-height: 44px; }
  .wf .errlist a { padding: 11px 0; }
  .wf .copy { width: 44px; height: 44px; }
}
@media (prefers-reduced-motion: reduce) {
  .wf *, .wf *::before, .wf *::after { transition: none !important; animation: none !important; scroll-behavior: auto !important; }
}
@media (forced-colors: active) {
  .wf .cb-stack i, .wf .hbar .fill, .wf .meter > span, .wf .spark, .wf .donut circle, .wf .chart svg *, .wf .dotc, .wf .cls::before { forced-color-adjust: none; }
  .wf input.switch:checked { background: Highlight; }
  .wf .mode-card input:checked + .mc-body { outline: 2px solid Highlight; }
}
@media print {
  .wf .side, .wf .topbar, .wf .tabbar, .wf .skip, .wf .offbar { display: none; }
  .wf .shell { grid-template-columns: minmax(0, 1fr); }
  .wf .card { box-shadow: none; }
}

</style>
</head>
<body>
@php
  $mode = $waffleMode ?? 'shadow';
  $nav = $waffleNav ?? ['events' => null, 'bans' => null];
  $modeLabels = ['off' => $tr('mode.off'), 'shadow' => $tr('mode.shadow'), 'enforce' => $tr('mode.enforce')];
  $modeShort = ['off' => $tr('mode.short.off'), 'shadow' => $tr('mode.short.shadow'), 'enforce' => $tr('mode.short.enforce')];
  $modeIcon = ['off' => 'power', 'shadow' => 'eye', 'enforce' => 'shield-check'];
  $items = [
      ['waffle.dashboard', 'waffle.dashboard', $tr('nav.summary'), 'grid', null],
      ['waffle.events', 'waffle.event*', $tr('nav.events'), 'list', $nav['events']],
      ['waffle.bans', 'waffle.ban*', $tr('nav.bans'), 'ban', $nav['bans']],
      ['waffle.settings', 'waffle.settings*', $tr('nav.settings'), 'sliders', null],
  ];
  $dec = \Waffle\Laravel\Support\PanelLang::decimal($panelLocale);
  $fmtCount = fn ($n) => $n === null ? null : ($n >= 1000 ? rtrim(rtrim($num($n / 1000, 1), '0'), $dec).'K' : (string) $n);
  // Teks untuk JavaScript panel (salin, legenda, live) dan format angka.
  $jsText = ['intl' => \Waffle\Laravel\Support\PanelLang::intl($panelLocale), 'dec' => $dec,
      'copied' => $tr('js.copied'), 'toggle' => $tr('js.toggle'), 'updated' => $tr('js.updated')];
@endphp
<div class="wf">
<a class="skip" href="#main">{{ $tr('nav.skip') }}</a>
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
  <defs>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/></symbol>
    <symbol id="i-shield-check" viewBox="0 0 24 24"><path d="M12 2.8 4.8 5.6v5.6c0 4.5 3 8.5 7.2 9.9 4.2-1.4 7.2-5.4 7.2-9.9V5.6L12 2.8Z"/><path d="m8.8 12 2.2 2.2 4.2-4.4"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-power" viewBox="0 0 24 24"><path d="M12 3v8"/><path d="M6.6 6.8a8 8 0 1 0 10.8 0"/></symbol>
    <symbol id="i-grid" viewBox="0 0 24 24"><rect x="3.5" y="3.5" width="7" height="8" rx="1.8"/><rect x="13.5" y="3.5" width="7" height="5" rx="1.8"/><rect x="13.5" y="11.5" width="7" height="9" rx="1.8"/><rect x="3.5" y="14.5" width="7" height="6" rx="1.8"/></symbol>
    <symbol id="i-list" viewBox="0 0 24 24"><path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/></symbol>
    <symbol id="i-ban" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="m6 6 12 12"/></symbol>
    <symbol id="i-sliders" viewBox="0 0 24 24"><path d="M4 7h9M18 7h2M4 17h2M11 17h9"/><circle cx="15.5" cy="7" r="2.3"/><circle cx="8.5" cy="17" r="2.3"/></symbol>
    <symbol id="i-alert" viewBox="0 0 24 24"><path d="M12 3.8 2.9 19.6h18.2L12 3.8Z"/><path d="M12 10v4.2M12 17.2h.01"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12.5 4.2 4.2L19 7"/></symbol>
    <symbol id="i-check-circle" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8.2 12.3 2.6 2.6 5-5.4"/></symbol>
    <symbol id="i-arrow-right" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
    <symbol id="i-arrow-left" viewBox="0 0 24 24"><path d="M19 12H5M11 6l-6 6 6 6"/></symbol>
    <symbol id="i-chevron-down" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
    <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></symbol>
    <symbol id="i-x" viewBox="0 0 24 24"><path d="m6.5 6.5 11 11M17.5 6.5l-11 11"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.4-4.4"/></symbol>
    <symbol id="i-flag" viewBox="0 0 24 24"><path d="M5.5 21V4"/><path d="M5.5 4.5h11l-2.2 4 2.2 4h-11"/></symbol>
    <symbol id="i-activity" viewBox="0 0 24 24"><path d="M3 12h4l3-7.5 4 15 3-7.5h4"/></symbol>
    <symbol id="i-undo" viewBox="0 0 24 24"><path d="M4.5 9.5h9a5 5 0 0 1 0 10H8"/><path d="m8 5.5-4 4 4 4"/></symbol>
    <symbol id="i-inbox" viewBox="0 0 24 24"><path d="M3.5 13.5 6 5.5h12l2.5 8"/><path d="M3.5 13.5v5h17v-5h-5l-1.5 2.5h-4L8.5 13.5h-5Z"/></symbol>
    <symbol id="i-radar" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4.5"/><path d="M12 12 18 6"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><rect x="5" y="10.5" width="14" height="10" rx="2.2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></symbol>
    <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></symbol>
    <symbol id="i-moon" viewBox="0 0 24 24"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5Z"/></symbol>
    <symbol id="i-monitor" viewBox="0 0 24 24"><rect x="3" y="4.5" width="18" height="12" rx="2"/><path d="M8.5 20h7M12 16.5V20"/></symbol>
    <symbol id="i-sidebar" viewBox="0 0 24 24"><rect x="3.5" y="4" width="17" height="16" rx="2.5"/><path d="M9.5 4v16M15.5 10l-2 2 2 2"/></symbol>
    <symbol id="i-copy" viewBox="0 0 24 24"><rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2.2"/><path d="M15.5 8.5V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v7.5a2 2 0 0 0 2 2h2.5"/></symbol>
    <symbol id="i-trend-up" viewBox="0 0 24 24"><path d="m4 16 5.5-5.5 4 4L20 8"/><path d="M14.5 8H20v5.5"/></symbol>
    <symbol id="i-trend-down" viewBox="0 0 24 24"><path d="m4 8 5.5 5.5 4-4L20 16"/><path d="M14.5 16H20v-5.5"/></symbol>
    <symbol id="i-pie" viewBox="0 0 24 24"><path d="M12 3a9 9 0 1 0 9 9h-9V3Z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15V3.5Z"/></symbol>
    <symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></symbol>
    <symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8.5" r="3.5"/><path d="M3 19.5a6 6 0 0 1 12 0"/><path d="M16 5.2a3.5 3.5 0 0 1 0 6.6M21 19.5a6 6 0 0 0-3.5-5.4"/></symbol>
  </defs>
</svg>
</svg>
<div class="shell">
  <aside class="side" aria-label="{{ $tr('nav.aria') }}">
    <a class="brand" href="{{ route('waffle.dashboard') }}" aria-label="{{ $tr('nav.home') }}">
      <span class="brand-full">
        <img class="brand-logo logo-light" src="{{ route('waffle.logo') }}" alt="" width="133" height="30">
        <img class="brand-logo logo-dark" src="{{ route('waffle.logo.light') }}" alt="" width="133" height="30">
      </span>
      <img class="brand-mark" src="{{ route('waffle.favicon') }}" alt="" width="28" height="28">
    </a>
    <nav class="snav" aria-label="{{ $tr('nav.pages') }}">
      @foreach ($items as [$route, $match, $label, $icon, $count])
        <a href="{{ route($route) }}" @if (request()->routeIs($match)) aria-current="page" @endif title="{{ $label }}">
          @include('waffle::panel.partials.icon', ['n' => $icon])<span>{{ $label }}</span>
          @if ($count)<em class="count {{ $route === 'waffle.bans' ? 'hot' : '' }}" title="{{ $route === 'waffle.bans' ? $tc('nav.n_bans', $count) : $tc('nav.n_events', $count) }}">{{ $fmtCount($count) }}</em>@endif
        </a>
      @endforeach
    </nav>
    <div class="side-foot">
      <a class="side-mode {{ $mode }}" href="{{ route('waffle.settings') }}#sec-mode" title="{{ $tr('nav.change_mode') }}">
        @include('waffle::panel.partials.icon', ['n' => $modeIcon[$mode] ?? 'eye'])
        <b>{{ $modeLabels[$mode] ?? $mode }}</b><span>{{ $modeShort[$mode] ?? '' }}</span>
      </a>
      <div class="side-tools">
        <div class="theme" role="group" aria-label="{{ $tr('nav.theme') }}">
          <button type="button" data-theme-set="auto" aria-pressed="true" title="{{ $tr('nav.theme_auto') }}">@include('waffle::panel.partials.icon', ['n' => 'monitor'])<span class="sr-only">{{ $tr('nav.theme_auto') }}</span></button>
          <button type="button" data-theme-set="light" aria-pressed="false" title="{{ $tr('nav.theme_light') }}">@include('waffle::panel.partials.icon', ['n' => 'sun'])<span class="sr-only">{{ $tr('nav.theme_light') }}</span></button>
          <button type="button" data-theme-set="dark" aria-pressed="false" title="{{ $tr('nav.theme_dark') }}">@include('waffle::panel.partials.icon', ['n' => 'moon'])<span class="sr-only">{{ $tr('nav.theme_dark') }}</span></button>
        </div>
        <button type="button" class="icon-btn" data-side-toggle aria-expanded="true" title="{{ $tr('nav.collapse') }}">@include('waffle::panel.partials.icon', ['n' => 'sidebar'])<span class="sr-only">{{ $tr('nav.collapse') }}</span></button>
      </div>
    </div>
  </aside>
  <div class="content">
    <header class="topbar">
      <div class="topbar-in">
        <a class="brand-m" href="{{ route('waffle.dashboard') }}" aria-label="{{ $tr('nav.home') }}">
          <img class="logo-light" src="{{ route('waffle.logo') }}" alt="" width="107" height="24"><img class="logo-dark" src="{{ route('waffle.logo.light') }}" alt="" width="107" height="24"><img class="brand-mark-m" src="{{ route('waffle.favicon') }}" alt="" width="28" height="28">
        </a>
        <form class="gsearch" method="get" action="{{ route('waffle.events') }}" role="search">
          @include('waffle::panel.partials.icon', ['n' => 'search'])
          <label class="sr-only" for="gsearch">{{ $tr('nav.search') }}</label>
          <input id="gsearch" name="q" data-search placeholder="{{ $tr('nav.search_ph') }}" autocomplete="off" value="{{ request()->routeIs('waffle.events') ? request('q') : '' }}">
          <kbd aria-hidden="true">/</kbd>
        </form>
        <div class="tb-right">
          @hasSection('live')
            <button type="button" class="live" data-live aria-pressed="false" title="{{ $tr('nav.live') }}"><i aria-hidden="true"></i><span>{{ $tr('nav.live_label') }}</span></button>
          @endif
          <a class="pill {{ $mode }} mode-m" href="{{ route('waffle.settings') }}#sec-mode">{{ $modeLabels[$mode] ?? $mode }}</a>
        </div>
      </div>
    </header>
    @if ($mode === 'off')
      <div class="offbar" role="status"><div>@include('waffle::panel.partials.icon', ['n' => 'power']){{ $tr('nav.off_bar') }}<a href="{{ route('waffle.settings') }}#sec-mode">{{ $tr('nav.activate') }}</a></div></div>
    @endif
    <main id="main" tabindex="-1">
      @if (session('waffle.status'))
        <div class="flash" role="status" aria-live="polite">@include('waffle::panel.partials.icon', ['n' => 'check-circle']){{ session('waffle.status') }}</div>
      @endif
      @yield('content')
    </main>
    <footer class="footer">
      <span>Waffle WAF</span>
      <span title="{{ $tr('nav.tz') }}">@include('waffle::panel.partials.icon', ['n' => 'clock']){{ \Waffle\Laravel\Support\PanelTime::label() }}</span>
      <form class="lang" method="post" action="{{ route('waffle.locale') }}" data-auto>@csrf
        @include('waffle::panel.partials.icon', ['n' => 'globe'])
        <label class="sr-only" for="f-locale">{{ $tr('nav.language') }}</label>
        <select id="f-locale" name="locale" title="{{ $tr('nav.language') }}">
          @foreach (\Waffle\Laravel\Support\PanelLang::LOCALES as $code => $name)
            <option value="{{ $code }}" lang="{{ \Waffle\Laravel\Support\PanelLang::html($code) }}" @selected($panelLocale === $code)>{{ $name }}</option>
          @endforeach
        </select>
        <button class="btn small apply" type="submit">{{ $tr('apply') }}</button>
      </form>
      <span>{{ $tr('nav.private') }}</span>
    </footer>
  </div>
</div>
<nav class="tabbar" aria-label="{{ $tr('nav.aria') }}">
  @foreach ($items as [$route, $match, $label, $icon, $count])
    <a href="{{ route($route) }}" @if (request()->routeIs($match)) aria-current="page" @endif>@include('waffle::panel.partials.icon', ['n' => $icon])<span>{{ $label }}</span></a>
  @endforeach
</nav>
</div>
<script type="application/json" id="wf-text">@json($jsText)</script>
<script>
/* Waffle panel: peningkatan progresif. Tanpa blok ini panel tetap berfungsi (grafik cadangan HTML, form biasa). */
(function () {
  'use strict';
  var doc = document, root = doc.documentElement, store = window.localStorage;
  var T = JSON.parse(doc.getElementById('wf-text').textContent);
  var fmt = new Intl.NumberFormat(T.intl);
  var NS = 'http://www.w3.org/2000/svg';
  function get(k) { try { return store.getItem(k); } catch (e) { return null; } }
  function put(k, v) { try { v === null ? store.removeItem(k) : store.setItem(k, v); } catch (e) {} }
  function $$(sel, el) { return Array.prototype.slice.call((el || doc).querySelectorAll(sel)); }
  function svg(tag, attrs, parent) {
    var n = doc.createElementNS(NS, tag);
    for (var k in attrs) if (attrs[k] !== null && attrs[k] !== undefined) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  function nice(v) {
    if (v <= 4) return 4;
    var mag = Math.pow(10, Math.floor(Math.log10(v))), steps = [1, 1.2, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10];
    for (var i = 0; i < steps.length; i++) if (steps[i] * mag >= v) return Math.ceil(steps[i] * mag);
    return v;
  }
  function short(n) {
    if (n >= 999950) return (Math.round(n / 1e5) / 10).toString().replace('.', T.dec) + 'M';
    return n >= 10000 ? (Math.round(n / 100) / 10).toString().replace('.', T.dec) + 'K' : fmt.format(n);
  }
  doc.querySelector('.wf').classList.add('js');

  /* ---- tema & sidebar ---- */
  function applyTheme(t) {
    if (t === 'light' || t === 'dark') root.setAttribute('data-theme', t); else root.removeAttribute('data-theme');
    $$('[data-theme-set]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-theme-set') === (t || 'auto'))); });
  }
  applyTheme(get('waffle.theme') || root.getAttribute('data-theme'));
  $$('[data-theme-set]').forEach(function (b) {
    b.addEventListener('click', function () { var t = b.getAttribute('data-theme-set'); put('waffle.theme', t === 'auto' ? null : t); applyTheme(t); redrawAll(); });
  });
  $$('[data-side-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var mini = root.getAttribute('data-side') !== 'mini';
      root.setAttribute('data-side', mini ? 'mini' : 'full'); put('waffle.side', mini ? 'mini' : 'full');
      b.setAttribute('aria-expanded', String(!mini)); setTimeout(redrawAll, 60);
    });
  });

  /* ---- toast & salin ---- */
  var toastEl;
  function toast(msg) {
    if (!toastEl) { toastEl = doc.createElement('div'); toastEl.className = 'toast'; toastEl.setAttribute('role', 'status'); doc.querySelector('.wf').appendChild(toastEl); }
    toastEl.textContent = msg; toastEl.classList.add('show'); clearTimeout(toastEl._t);
    toastEl._t = setTimeout(function () { toastEl.classList.remove('show'); }, 1600);
  }
  function copyText(text, btn) {
    function done() { toast(T.copied); if (btn) { btn.classList.add('done'); setTimeout(function () { btn.classList.remove('done'); }, 1200); } }
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done, function () {}); return; }
    var ta = doc.createElement('textarea'); ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0'; doc.body.appendChild(ta); ta.select();
    try { doc.execCommand('copy'); done(); } catch (e) {} doc.body.removeChild(ta);
  }

  /* ---- delegasi klik: salin, baris tabel ---- */
  doc.addEventListener('click', function (e) {
    var c = e.target.closest('[data-copy]');
    if (c) { e.preventDefault(); copyText(c.getAttribute('data-copy'), c); return; }
    var tr = e.target.closest('tr[data-href]');
    if (tr && !e.target.closest('a, button, input, select, textarea, label, form')) {
      if (e.metaKey || e.ctrlKey) window.open(tr.getAttribute('data-href'), '_blank'); else location.href = tr.getAttribute('data-href');
    }
  });

  /* ---- pintasan: "/" ke pencarian ---- */
  doc.addEventListener('keydown', function (e) {
    if (e.key !== '/' || e.metaKey || e.ctrlKey || e.altKey) return;
    var t = e.target; if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) return;
    var s = doc.querySelector('[data-search]:not([hidden])'); if (s && s.offsetParent !== null) { e.preventDefault(); s.focus(); s.select(); }
  });

  /* ---- grafik ---- */
  var charts = [];
  function Chart(el) {
    this.el = el;
    var src = el.querySelector('script[type="application/json"]');
    this.d = JSON.parse(src.textContent);
    this.off = {};
    this.idx = -1;
    el.classList.add('ready');
    el.setAttribute('tabindex', '0');
    el.setAttribute('role', 'group');
    if (this.d.legend !== false) this.legend();
    this.host = doc.createElement('div'); this.host.setAttribute('role', 'img'); el.appendChild(this.host);
    this.tip = doc.createElement('div'); this.tip.className = 'chart-tip'; this.tip.setAttribute('aria-hidden', 'true'); el.appendChild(this.tip);
    // Animasi tumbuh hanya pada muat pertama halaman, tidak saat live refresh mengganti isi.
    this.enter = !el.closest('main.static');
    if (ro) ro.observe(this.host);
    var self = this;
    el.addEventListener('keydown', function (e) {
      var n = self.d.labels.length;
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); self.show(Math.max(0, Math.min(n - 1, (self.idx < 0 ? n - 1 : self.idx + (e.key === 'ArrowRight' ? 1 : -1)))), true); }
      if (e.key === 'Escape') self.hide(true);
    });
    el.addEventListener('blur', function () { self.hide(true); });
    this.draw();
  }
  Chart.prototype.visible = function () { var off = this.off; return this.d.series.filter(function (s) { return !off[s.name]; }); };
  Chart.prototype.legend = function () {
    var self = this, lg = doc.createElement('div'); lg.className = 'lg';
    this.d.series.forEach(function (s) {
      var b = doc.createElement('button'); b.type = 'button'; b.setAttribute('aria-pressed', 'true');
      var total = s.values.reduce(function (a, v) { return a + v; }, 0);
      b.innerHTML = '<i></i>' + s.name + '<span class="tot"></span>';
      b.querySelector('i').style.background = 'var(' + s.color + ')'; b.querySelector('.tot').textContent = short(total);
      b.title = T.toggle.replace(':name', s.name);
      b.addEventListener('click', function () {
        if (!self.off[s.name] && self.visible().length === 1) return;
        self.off[s.name] = !self.off[s.name]; b.setAttribute('aria-pressed', String(!self.off[s.name])); self.draw(true);
      });
      lg.appendChild(b);
    });
    this.el.insertBefore(lg, this.el.firstChild);
  };
  // Jalur kubik monotone (Fritsch-Carlson): melengkung halus tetapi tidak pernah melampaui titik data (tidak ada lonjakan palsu di bawah 0).
  function smoothPath(pts) {
    var n = pts.length, i, f = function (v) { return v.toFixed(1); };
    if (n < 3) return pts.map(function (p, k) { return (k ? 'L' : 'M') + f(p[0]) + ' ' + f(p[1]); }).join('');
    var dx = [], m = [], t = [];
    for (i = 0; i < n - 1; i++) { dx[i] = pts[i + 1][0] - pts[i][0]; m[i] = (pts[i + 1][1] - pts[i][1]) / dx[i]; }
    t[0] = m[0]; t[n - 1] = m[n - 2];
    for (i = 1; i < n - 1; i++) t[i] = m[i - 1] * m[i] <= 0 ? 0 : (m[i - 1] + m[i]) / 2;
    for (i = 0; i < n - 1; i++) {
      if (m[i] === 0) { t[i] = 0; t[i + 1] = 0; continue; }
      var a = t[i] / m[i], b = t[i + 1] / m[i], h = a * a + b * b;
      if (h > 9) { var sc = 3 / Math.sqrt(h); t[i] = sc * a * m[i]; t[i + 1] = sc * b * m[i]; }
    }
    var d = 'M' + f(pts[0][0]) + ' ' + f(pts[0][1]);
    for (i = 0; i < n - 1; i++) { var q = dx[i] / 3;
      d += 'C' + f(pts[i][0] + q) + ' ' + f(pts[i][1] + t[i] * q) + ' ' + f(pts[i + 1][0] - q) + ' ' + f(pts[i + 1][1] - t[i + 1] * q) + ' ' + f(pts[i + 1][0]) + ' ' + f(pts[i + 1][1]); }
    return d;
  }
  Chart.prototype.draw = function (force) {
    var d = this.d, self = this, W = Math.max(200, this.host.clientWidth || this.el.clientWidth), base = d.height || 150;
    // Tinggi mengikuti lebar (rasio ~ base/760), tidak lebih pendek dari base dan tidak lebih dari 1,6 x base: tidak gepeng di layar lebar.
    var H = Math.round(Math.min(base * 1.6, Math.max(base, W * base / 760)));
    if (!force && W === this.lastW && H === this.lastH && this.host.firstChild) { if (this.idx >= 0) this.show(this.idx, false); return; }
    this.lastW = W; this.lastH = H;
    var showX = d.xEvery !== 0, L = 40, R = 6, T = 8, B = showX ? 24 : 6, n = d.labels.length;
    var vis = this.visible(), bars = vis.filter(function (s) { return s.type === 'bar'; }), lines = vis.filter(function (s) { return s.type !== 'bar'; });
    var max = 0;
    for (var i = 0; i < n; i++) {
      var st = 0; bars.forEach(function (s) { st += s.values[i]; }); max = Math.max(max, st);
      lines.forEach(function (s) { max = Math.max(max, s.values[i]); });
    }
    var ymax = nice(max), pw = W - L - R, ph = H - T - B, bw = pw / n;
    var y = function (v) { return T + ph - (v / ymax) * ph; }, xc = function (i) { return L + (i + 0.5) * bw; };
    this.host.innerHTML = '';
    var s = svg('svg', { viewBox: '0 0 ' + W + ' ' + H, width: W, height: H, 'aria-hidden': 'true' }, this.host);
    var ax = svg('g', { class: 'ax' }, s);
    [0, 0.5, 1].forEach(function (f) {
      var v = Math.round(ymax * f), yy = Math.round(y(v)) + 0.5;
      svg('line', { x1: L, x2: W - R, y1: yy, y2: yy, class: 'gl' + (f === 0 ? ' base' : '') }, ax);
      svg('text', { x: L - 8, y: yy + 4, 'text-anchor': 'end' }, ax).textContent = short(v);
    });
    if (showX) {
      var every = Math.max(d.xEvery || 1, Math.ceil(n / Math.max(2, Math.floor(pw / 52))));
      for (var j = 0; j < n; j += every) svg('text', { x: xc(j), y: H - 6, 'text-anchor': 'middle' }, ax).textContent = d.labels[j];
    }
    this.groups = [];
    var gap = Math.min(3, bw * 0.18), barW = Math.max(1, Math.min(26, bw - gap * 2));
    for (var k = 0; k < n; k++) {
      var g = svg('g', { class: 'bar', style: '--i:' + k }, s), acc = 0;
      bars.forEach(function (sr) {
        var v = sr.values[k]; if (v <= 0) return;
        var y1 = y(acc + v), y0 = y(acc), h = Math.max(1.5, y0 - y1);
        svg('rect', { x: xc(k) - barW / 2, y: y0 - h, width: barW, height: h, rx: Math.min(3, barW / 3), style: 'fill:var(' + sr.color + ')' }, g);
        acc += v;
      });
      this.groups.push(g);
    }
    var defs = svg('defs', {}, s);
    lines.forEach(function (sr, li) {
      var id = 'g' + Math.random().toString(36).slice(2, 8), grad = svg('linearGradient', { id: id, x1: 0, x2: 0, y1: 0, y2: 1 }, defs);
      svg('stop', { offset: '0%', style: 'stop-color:var(' + sr.color + ');stop-opacity:.28' }, grad);
      svg('stop', { offset: '100%', style: 'stop-color:var(' + sr.color + ');stop-opacity:0' }, grad);
      var p = smoothPath(sr.values.map(function (v, i) { return [xc(i), y(v)]; }));
      if (sr.type === 'area') svg('path', { class: 'ar', d: p + 'L' + xc(n - 1).toFixed(1) + ' ' + (T + ph) + 'L' + xc(0).toFixed(1) + ' ' + (T + ph) + 'Z', fill: 'url(#' + id + ')' }, s);
      svg('path', { class: 'ln', pathLength: 1, d: p, fill: 'none', style: 'stroke:var(' + sr.color + ')', 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, s);
    });
    this.cross = svg('line', { class: 'cross', y1: T, y2: T + ph }, s);
    this.dots = lines.map(function (sr) { return { s: sr, c: svg('circle', { r: 4, class: 'dot', style: 'fill:var(' + sr.color + ')' }, s) }; });
    var ov = svg('rect', { x: L, y: 0, width: pw, height: H, fill: 'transparent' }, s);
    function at(e) { var r = s.getBoundingClientRect(); return Math.max(0, Math.min(n - 1, Math.floor(((e.clientX - r.left) * (W / r.width) - L) / bw))); }
    ov.addEventListener('pointermove', function (e) { self.show(at(e), true); });
    ov.addEventListener('pointerleave', function () { self.hide(true); });
    if (d.href) ov.addEventListener('click', function (e) { var i = at(e); if (d.href[i]) location.href = d.href[i]; });
    if (d.href) ov.style.cursor = 'pointer';
    this.geo = { xc: xc, y: y, W: W, H: H };
    this.el.setAttribute('aria-label', d.aria || ''); this.host.setAttribute('aria-label', d.aria || '');
    if (this.idx >= 0) this.show(this.idx, false);
    if (this.enter) { var host = this.el; this.enter = false; host.classList.add('enter'); setTimeout(function () { host.classList.remove('enter'); }, 1400); }
  };
  Chart.prototype.show = function (i, sync) {
    var d = this.d, g = this.geo, vis = this.visible(); this.idx = i;
    this.el.classList.add('hover');
    this.groups.forEach(function (gr, k) { gr.classList.toggle('on', k === i); });
    this.cross.setAttribute('x1', g.xc(i)); this.cross.setAttribute('x2', g.xc(i));
    this.dots.forEach(function (o) { o.c.setAttribute('cx', g.xc(i)); o.c.setAttribute('cy', g.y(o.s.values[i])); });
    var html = '<b>' + (d.tips ? d.tips[i] : d.labels[i]) + '</b>';
    vis.forEach(function (s) { html += '<div><i style="background:var(' + s.color + ')"></i>' + s.name + '<span>' + fmt.format(s.values[i]) + '</span></div>'; });
    this.tip.innerHTML = html;
    var host = this.host.getBoundingClientRect(), box = this.el.getBoundingClientRect(), sc = host.width / g.W;
    var x = (host.left - box.left) + g.xc(i) * sc, tw = this.tip.offsetWidth;
    var left = x + 14 + tw > box.width ? x - 14 - tw : x + 14;
    this.tip.style.left = Math.max(0, left) + 'px'; this.tip.style.top = (host.top - box.top + 4) + 'px';
    if (sync && this.el.dataset.sync) { var me = this; charts.forEach(function (c) { if (c !== me && c.el.dataset.sync === me.el.dataset.sync && c.d.labels.length === d.labels.length) c.show(i, false); }); }
  };
  Chart.prototype.hide = function (sync) {
    this.idx = -1; this.el.classList.remove('hover');
    if (sync && this.el.dataset.sync) { var me = this; charts.forEach(function (c) { if (c !== me && c.el.dataset.sync === me.el.dataset.sync) c.hide(false); }); }
  };
  function redrawAll() { charts.forEach(function (c) { if (c.el.isConnected) c.draw(); }); }
  var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(redrawAll, 120); });
  // Lebar kontainer bisa berubah tanpa resize jendela (sidebar dilipat, kolom grid berpindah): gambar ulang lewat ResizeObserver.
  var ro = window.ResizeObserver ? new ResizeObserver(function () { cancelAnimationFrame(ro.f); ro.f = requestAnimationFrame(redrawAll); }) : null;

  /* ---- donut ---- */
  function donut(box) {
    var d = box.querySelector('.donut'), center = d.querySelector('.donut-c'), def = center.innerHTML;
    function on(c) {
      d.classList.toggle('dim', !!c);
      $$('[data-c]', box).forEach(function (n) { n.classList.toggle('on', !!c && n.getAttribute('data-c') === c); });
      if (!c) { center.innerHTML = def; return; }
      var it = box.querySelector('.clist a[data-c="' + c + '"]');
      if (!it) return;
      var b = doc.createElement('b'), sp = doc.createElement('span');
      b.textContent = it.getAttribute('data-n'); sp.textContent = c + ' · ' + it.getAttribute('data-pct');
      center.innerHTML = ''; center.appendChild(b); center.appendChild(sp);
    }
    $$('[data-c]', box).forEach(function (n) {
      n.addEventListener('mouseenter', function () { on(n.getAttribute('data-c')); });
      n.addEventListener('focus', function () { on(n.getAttribute('data-c')); });
      n.addEventListener('mouseleave', function () { on(null); });
      n.addEventListener('blur', function () { on(null); });
    });
  }

  /* ---- filter tabel di sisi klien ---- */
  function tfilter(inp) {
    var t = doc.getElementById(inp.getAttribute('data-tfilter')); if (!t) return;
    inp.addEventListener('input', function () {
      var q = inp.value.trim().toLowerCase();
      $$('tbody tr', t).forEach(function (tr) { if (!tr.classList.contains('tbl-empty')) tr.hidden = q !== '' && tr.textContent.toLowerCase().indexOf(q) === -1; });
    });
  }

  function init(scope) {
    // Grafik dari isi lama (live refresh) dilepas dari ResizeObserver: observer memegang targetnya, jadi tanpa unobserve
    // seluruh DOM lama tertahan di memori setiap 30 detik.
    charts = charts.filter(function (c) { if (c.el.isConnected) return true; if (ro) ro.unobserve(c.host); return false; });
    $$('[data-chart]', scope).forEach(function (el) { if (!el.classList.contains('ready')) charts.push(new Chart(el)); });
    $$('[data-donut]', scope).forEach(donut);
    $$('[data-tfilter]', scope).forEach(tfilter);
    $$('form[data-auto]', scope).forEach(function (f) {
      $$('select', f).forEach(function (s) { s.addEventListener('change', function () { f.requestSubmit ? f.requestSubmit() : f.submit(); }); });
    });
  }
  init(doc);

  /* ---- live: muat ulang isi halaman tiap 30 detik ---- */
  var live = doc.querySelector('[data-live]'), timer = null;
  function refresh() {
    if (doc.hidden) return;
    fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : null; }).then(function (html) {
      if (!html) return;
      var next = new DOMParser().parseFromString(html, 'text/html');
      var m = next.querySelector('main'), nav = next.querySelector('.snav'), main = doc.querySelector('main');
      if (!m || !main || doc.activeElement && main.contains(doc.activeElement) && /^(INPUT|SELECT|TEXTAREA)$/.test(doc.activeElement.tagName)) return;
      main.classList.add('static'); main.innerHTML = m.innerHTML; if (nav) doc.querySelector('.snav').innerHTML = nav.innerHTML;
      init(main);
      live.title = T.updated.replace(':time', new Date().toLocaleTimeString(T.intl, { hour: '2-digit', minute: '2-digit', second: '2-digit' }));
    }).catch(function () {});
  }
  function setLive(on) {
    if (!live) return;
    live.setAttribute('aria-pressed', String(on)); put('waffle.live', on ? '1' : null);
    clearInterval(timer); timer = on ? setInterval(refresh, 30000) : null;
  }
  if (live) { setLive(get('waffle.live') === '1'); live.addEventListener('click', function () { var on = live.getAttribute('aria-pressed') !== 'true'; setLive(on); if (on) refresh(); }); }
})();

</script>
@stack('scripts')
</body>
</html>
