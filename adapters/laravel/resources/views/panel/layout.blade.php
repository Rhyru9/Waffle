<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title', 'Panel') · Wafer WAF</title>
<style>
/* ==========================================================================
   Wafer · sistem desain panel
   Satu blok CSS inline: tanpa build step, tanpa CDN, tanpa font eksternal.
   Bahasa visual:
   - kanvas hangat + aksen teal; semantik tetap: amber = dicatat/shadow, rose = diblokir, hijau = baik
   - garis PUTUS-PUTUS = "prediksi / belum nyata" (shadow, "jika enforce"); garis/isi PENUH = nyata
   - mode selalu terbaca lewat TEKS + ikon, bukan warna saja
   ========================================================================== */
.wf {
  color-scheme: light;
  /* permukaan */
  --surface-0: #f4f3ef; --surface-1: #ffffff; --surface-2: #faf9f6; --surface-3: #efede7;
  --line: #e7e4dd; --line-strong: #d0ccc1; --grid: #ece9e2; --field-line: #868b94;
  /* teks */
  --text-primary: #14181c; --text-secondary: #565e68;
  /* aksen */
  --accent: #0a7a73; --accent-strong: #07625c; --accent-soft: #e1f2f0; --accent-line: #b2dcd7; --accent-ink: #ffffff;
  --accent-text: #07625c; --focus: #0a7a73;
  /* semantik */
  --critical: #b42318; --critical-bg: #fdecea; --critical-line: #f1c1bb; --critical-fill: #d92d20;
  --warning: #8a4a00; --warning-bg: #fdf3d9; --warning-line: #e9cb87; --warning-fill: #c47f00;
  --good: #146c3a; --good-bg: #e6f4ea; --good-line: #b3dcc1;
  /* seri grafik: requests / ditandai / diblokir */
  --series-1: #0f8f85; --series-2: #c47f00; --series-7: #c8283f;
  /* bentuk */
  --radius: 14px; --radius-sm: 10px; --radius-lg: 20px;
  --shadow: 0 1px 2px rgba(20, 24, 28, .05), 0 1px 1px rgba(20, 24, 28, .03);
  --shadow-lg: 0 12px 32px -16px rgba(20, 24, 28, .28);
  --hatch: repeating-linear-gradient(135deg, var(--warning-fill) 0 6px, transparent 6px 12px);
  --chev: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23565e68' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  --topbar-h: 60px; --tabbar-h: 64px;
}
@media (prefers-color-scheme: dark) {
  .wf {
    color-scheme: dark;
    --surface-0: #0c1011; --surface-1: #141a1b; --surface-2: #1a2122; --surface-3: #101516;
    --line: #242d2f; --line-strong: #34403f; --grid: #1f2829; --field-line: #6a7676;
    --text-primary: #e8eeed; --text-secondary: #9aa7a6;
    --accent: #3cc9bb; --accent-strong: #6fe0d3; --accent-soft: #10302e; --accent-line: #1f5a55; --accent-ink: #04201d;
    --accent-text: #6fe0d3; --focus: #6fe0d3;
    --critical: #ff9188; --critical-bg: #2e1514; --critical-line: #5b2926; --critical-fill: #f0584d;
    --warning: #f2c15f; --warning-bg: #2b2210; --warning-line: #58451a; --warning-fill: #e6a21c;
    --good: #72d89c; --good-bg: #11261b; --good-line: #25533a;
    --series-1: #3cc9bb; --series-2: #e6a21c; --series-7: #f06a8a;
    --shadow: 0 0 0 rgba(0, 0, 0, 0); --shadow-lg: 0 14px 34px -16px rgba(0, 0, 0, .7);
    --chev: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%239aa7a6' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  }
}

/* ---------- dasar ---------- */
* { box-sizing: border-box; }
html { -webkit-text-size-adjust: 100%; scroll-padding-top: 84px; background: #f4f3ef; }
@media (prefers-color-scheme: dark) { html { background: #0c1011; } }
body { margin: 0; }
.wf { min-height: 100vh; display: flex; flex-direction: column; background: var(--surface-0); color: var(--text-primary);
  font: 15px/1.55 ui-sans-serif, system-ui, -apple-system, "Segoe UI Variable Text", "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
  -webkit-font-smoothing: antialiased; text-rendering: optimizeLegibility; }
.wf a { color: var(--accent-text); text-decoration: none; text-underline-offset: 3px; text-decoration-thickness: 1px; }
.wf a:hover { text-decoration: underline; }
.wf :where(p, li, dd, .hint) a { text-decoration: underline; }
.wf :where(a, button, input, select, textarea, summary, [tabindex]):focus-visible {
  outline: 3px solid var(--focus); outline-offset: 2px; border-radius: 8px; }
.wf h1, .wf h2, .wf h3 { margin: 0; text-wrap: balance; }
.wf h1 { font-size: 26px; line-height: 1.2; font-weight: 700; letter-spacing: -.025em; }
.wf h2 { font-size: 15.5px; line-height: 1.35; font-weight: 650; letter-spacing: -.01em; }
.wf p { margin: 0 0 10px; }
.wf .skip { position: absolute; left: -9999px; top: 0; z-index: 100; padding: 10px 14px; background: var(--surface-1);
  border: 2px solid var(--focus); border-radius: 10px; color: var(--text-primary); }
.wf .skip:focus { left: 12px; top: 12px; }
.wf .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden;
  clip: rect(0 0 0 0); white-space: nowrap; border: 0; }
.wf .ic { width: 1.15em; height: 1.15em; flex: none; fill: none; stroke: currentColor; stroke-width: 1.8;
  stroke-linecap: round; stroke-linejoin: round; vertical-align: -.2em; }
.wf .muted { color: var(--text-secondary); }
.wf .small { font-size: 13px; }
.wf .num { font-variant-numeric: tabular-nums; }
.wf code, .wf .mono { font-family: ui-monospace, SFMono-Regular, "JetBrains Mono", Menlo, Consolas, monospace; font-size: 12.5px; overflow-wrap: break-word; }
.wf code { background: var(--surface-3); padding: 1px 6px; border-radius: 6px; }

/* ---------- topbar ---------- */
.wf .topbar { position: sticky; top: 0; z-index: 30; background: var(--surface-1); border-bottom: 1px solid var(--line); }
@supports (backdrop-filter: blur(8px)) {
  .wf .topbar { background: color-mix(in srgb, var(--surface-1) 86%, transparent); backdrop-filter: saturate(1.5) blur(14px); }
}
.wf .topbar-in { max-width: 1240px; margin: 0 auto; min-height: var(--topbar-h); padding: 0 28px; display: flex; align-items: center; gap: 24px; }
.wf .brand { display: inline-flex; align-items: center; gap: 10px; color: var(--text-primary); font-weight: 700; font-size: 16px; letter-spacing: -.01em; }
.wf .brand:hover { text-decoration: none; }
.wf .brand-mark { width: 32px; height: 32px; border-radius: 10px; display: grid; place-items: center; color: var(--accent-ink);
  background: var(--accent-strong); /* fallback untuk browser tanpa color-mix() */
  background: linear-gradient(150deg, var(--accent), color-mix(in srgb, var(--accent) 62%, #000)); box-shadow: inset 0 1px 0 rgba(255,255,255,.25); }
.wf .brand-mark .ic { width: 19px; height: 19px; stroke-width: 2; }
.wf .brand-tag { font-size: 10.5px; font-weight: 700; letter-spacing: .1em; color: var(--text-secondary);
  border: 1px solid var(--line-strong); padding: 1px 7px; border-radius: 999px; }
.wf .nav { display: flex; gap: 4px; align-items: center; }
.wf .nav a { display: inline-flex; align-items: center; gap: 8px; padding: 8px 13px; border-radius: 10px; color: var(--text-secondary);
  font-weight: 550; white-space: nowrap; }
.wf .nav a:hover { background: var(--surface-3); color: var(--text-primary); text-decoration: none; }
.wf .nav a[aria-current] { background: var(--accent-soft); color: var(--accent-text); font-weight: 650; }
.wf .topbar-right { margin-left: auto; display: flex; align-items: center; gap: 8px; }

/* chip mode: selalu ikon + teks. shadow = garis putus-putus (belum nyata) */
.wf .mode { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px 6px 10px; border-radius: 999px; font-size: 13px; font-weight: 650;
  white-space: nowrap; border: 1px solid var(--line-strong); background: var(--surface-2); color: var(--text-primary); }
.wf .mode:hover { text-decoration: none; filter: brightness(.98); }
.wf .mode .ic { width: 16px; height: 16px; }
.wf .mode.shadow { background: var(--warning-bg); color: var(--warning); border: 1px dashed var(--warning-fill); }
.wf .mode.enforce { background: var(--accent-soft); color: var(--accent-text); border: 1px solid var(--accent-line); }
.wf .mode.off { background: var(--critical-bg); color: var(--critical); border: 1px solid var(--critical-line); }

/* pita mode di bawah topbar: konsekuensi mode, tampil di setiap halaman */
.wf .modebar { border-bottom: 1px solid var(--line); font-size: 13.5px; }
.wf .errlist { margin: 6px 0 0; padding-left: 18px; }
.wf .errlist a { display: inline-block; padding: 4px 0; min-height: 24px; }
@media (pointer: coarse) { .wf .errlist a { padding: 11px 0; } }
.wf .modebar-in { max-width: 1240px; margin: 0 auto; padding: 9px 28px; display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; }
.wf .modebar .ic { width: 17px; height: 17px; margin-right: 6px; vertical-align: -.28em; }
.wf .modebar a { margin-left: auto; font-weight: 600; white-space: nowrap; }
.wf .modebar.shadow { background: var(--warning-bg); color: var(--warning); border-bottom: 1px dashed var(--warning-fill); }
.wf .modebar.shadow a { color: var(--warning); }
.wf .modebar.enforce { background: var(--accent-soft); color: var(--accent-text); border-bottom-color: var(--accent-line); }
.wf .modebar.off { background: var(--critical-bg); color: var(--critical); border-bottom-color: var(--critical-line); }
.wf .modebar.off a { color: var(--critical); }

/* ---------- halaman ---------- */
.wf main { flex: 1; width: 100%; max-width: 1240px; margin: 0 auto; padding: 28px 28px 48px; }
.wf main:focus { outline: none; }
.wf .page-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin-bottom: 20px; }
.wf .page-head .sub { flex-basis: 100%; max-width: 70ch; color: var(--text-secondary); font-size: 14.5px; margin: 2px 0 0; }
.wf .breadcrumb { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; font-size: 13px; color: var(--text-secondary); margin-bottom: 8px; }
.wf .breadcrumb a { color: var(--text-secondary); }
.wf .chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; color: var(--text-secondary);
  background: var(--surface-1); border: 1px solid var(--line); white-space: nowrap; }
.wf .chip .ic { width: 14px; height: 14px; }
.wf .grid { display: grid; gap: 20px; }
/* item grid boleh menyusut: tanpa ini tabel lebar memaksa kartu (dan halaman) melebar; scroll terjadi di .table-wrap */
.wf .grid > *, .wf .bans-grid > *, .wf .detail-grid > * { min-width: 0; }
.wf .cols-21 { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); align-items: start; }
.wf .cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
.wf .mb { margin-bottom: 20px; }

/* kartu */
.wf .card { background: var(--surface-1); border: 1px solid var(--line); border-radius: var(--radius); padding: 20px; box-shadow: var(--shadow); min-width: 0; }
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

/* ---------- hero (dashboard) ---------- */
.wf .hero { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(280px, 1fr); background: var(--surface-1); border: 1px solid var(--line);
  border-radius: var(--radius-lg); box-shadow: var(--shadow-lg); overflow: hidden; margin-bottom: 20px; }
.wf .hero::before { content: ""; grid-column: 1 / -1; height: 6px; background: var(--accent); }
.wf .hero.shadow::before { background: var(--hatch); background-color: var(--warning-bg); border-bottom: 1px dashed var(--warning-fill); }
.wf .hero.off::before { background: var(--critical-fill); }
.wf .hero-main { padding: 24px 28px; display: flex; flex-direction: column; gap: 10px; align-items: flex-start; }
.wf .eyebrow { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--text-secondary); margin: 0; }
.wf .eyebrow .ic { width: 16px; height: 16px; }
.wf .hero.shadow .eyebrow { color: var(--warning); }
.wf .hero.enforce .eyebrow { color: var(--accent-text); }
.wf .hero.off .eyebrow { color: var(--critical); }
.wf .hero-main h2 { font-size: clamp(1.25rem, 2.3vw, 1.65rem); line-height: 1.25; letter-spacing: -.022em; font-weight: 700; }
.wf .hero-main p { color: var(--text-secondary); max-width: 58ch; margin: 0; }
.wf .hero-main .actions { margin-top: 8px; }
.wf .hero-stat { padding: 24px 28px; display: flex; flex-direction: column; justify-content: center; gap: 6px; background: var(--surface-2); border-left: 1px solid var(--line); }
.wf .hero.shadow .hero-stat { background: var(--warning-bg); border-left: 1px dashed var(--warning-fill); }
.wf .hero.off .hero-stat { background: var(--critical-bg); }
.wf .hs-label { margin: 0; font-size: 13px; font-weight: 650; color: var(--text-secondary); display: flex; gap: 8px; align-items: center; }
.wf .hero.shadow .hs-label { color: var(--warning); }
.wf .hs-value { margin: 0; font-size: clamp(2.6rem, 6vw, 3.6rem); font-weight: 750; letter-spacing: -.04em; line-height: 1; font-variant-numeric: tabular-nums; }
.wf .hs-value a { color: inherit; text-decoration: none; }
.wf .hs-value a:hover { text-decoration: underline; text-decoration-thickness: 3px; text-underline-offset: 6px; }
.wf .hs-foot { margin: 0; font-size: 13px; color: var(--text-secondary); }
.wf .meter { height: 8px; border-radius: 99px; background: var(--surface-3); background: color-mix(in srgb, var(--text-secondary) 18%, transparent); overflow: hidden; margin: 8px 0 2px; }
.wf .meter > span { display: block; height: 100%; min-width: 3px; border-radius: 99px; background: var(--hatch); background-color: var(--warning-bg); box-shadow: inset 0 0 0 1px var(--warning-fill); }
.wf .meter.solid > span { background: var(--critical-fill); box-shadow: none; }
.wf .hero-check { grid-column: 1 / -1; border-top: 1px solid var(--line); padding: 18px 28px 20px; }
.wf .hero-check h3 { font-size: 13px; font-weight: 700; color: var(--text-secondary); letter-spacing: .02em; margin-bottom: 12px; }
.wf .checks { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px 24px; }
.wf .checks li { display: grid; grid-template-columns: 22px minmax(0, 1fr); gap: 2px 10px; font-size: 13.5px; }
.wf .checks .ic { width: 20px; height: 20px; margin-top: 1px; }
.wf .checks .ok .ic { color: var(--good); }
.wf .checks .attn .ic { color: var(--warning); }
.wf .checks .idle .ic { color: var(--text-secondary); }
.wf .checks b { display: block; font-size: 13.5px; }
.wf .checks span { color: var(--text-secondary); display: block; }
.wf .examples { list-style: none; margin: 16px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px; }
.wf .examples li { min-width: 0; max-width: 100%; }
.wf .examples a { display: inline-flex; align-items: center; gap: 8px; max-width: 100%; padding: 6px 12px; border: 1px dashed var(--warning-fill); border-radius: 10px; background: var(--surface-1);
  color: var(--text-primary); font-size: 12.5px; }
.wf .examples a:hover { background: var(--warning-bg); text-decoration: none; }
.wf .examples .mono { min-width: 0; max-width: 38ch; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wf .examples .pill, .wf .examples .muted { flex: none; }
.wf .examples-title { margin: 16px 0 0; font-size: 12.5px; font-weight: 650; color: var(--text-secondary); }

/* ---------- stat ---------- */
.wf .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 20px; }
.wf .stat { position: relative; display: flex; flex-direction: column; gap: 2px; padding: 16px 18px; transition: border-color .12s; }
.wf .stat:hover { border-color: var(--line-strong); }
.wf .stat .label { display: flex; align-items: center; gap: 8px; color: var(--text-secondary); font-size: 13px; font-weight: 600; }
.wf .stat .label .ic { width: 17px; height: 17px; color: var(--tone, var(--text-secondary)); }
.wf .stat .row { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; margin-top: 4px; }
.wf .stat .value { font-size: 32px; font-weight: 700; letter-spacing: -.035em; line-height: 1.1; font-variant-numeric: tabular-nums; }
.wf .stat .value a { color: inherit; }
.wf .stat .value a:hover { text-decoration: none; }
.wf .stat .value a::after { content: ""; position: absolute; inset: 0; border-radius: var(--radius); }
.wf .stat:has(a:focus-visible) { box-shadow: 0 0 0 3px var(--focus); }
.wf .stat .foot { margin-top: 6px; font-size: 12.5px; color: var(--text-secondary); line-height: 1.45; }
.wf .stat .spark { width: 92px; height: 34px; flex: none; color: var(--tone, var(--series-1)); }
.wf .t-req { --tone: var(--series-1); } .wf .t-flag { --tone: var(--series-2); } .wf .t-block { --tone: var(--series-7); }
.wf .t-ban { --tone: var(--critical); } .wf .t-would { --tone: var(--warning); }
.wf .stat.would { border: 1px dashed var(--warning-fill); }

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
.wf .tbl .path { display: block; max-width: 56ch; overflow-wrap: anywhere; }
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
.wf .footer { max-width: 1240px; width: 100%; margin: 0 auto; padding: 0 28px 32px; color: var(--text-secondary); font-size: 12.5px; display: flex; flex-wrap: wrap; gap: 6px 16px; }
.wf .tabbar { display: none; }

/* ---------- responsif ---------- */
@media (max-width: 1060px) {
  .wf .filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .wf .filter-grid .span-all { grid-column: 1 / -1; }
  .wf .checks { grid-template-columns: 1fr; }
  .wf .cols-21 { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 900px) {
  /* tablet sempit (761–900px): topbar dipadatkan supaya nav + chip mode tidak melebihi layar */
  .wf .topbar-in { padding: 0 20px; gap: 14px; }
  .wf .brand-tag { display: none; }
  .wf .nav { gap: 2px; }
  .wf .nav a { padding: 8px 10px; gap: 6px; }
  .wf .detail-grid { grid-template-columns: minmax(0, 1fr); grid-template-areas: "quick" "side" "detail" "find"; }
  .wf .detail-grid > .a-side { position: static; }
  .wf .bans-grid { grid-template-areas: "active" "form" "hist"; }
  .wf .ban-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .wf .ban-form .field:first-child, .wf .ban-form .field:nth-child(3) { grid-column: 1 / -1; }
  .wf .hero { grid-template-columns: minmax(0, 1fr); }
  .wf .hero-stat { border-left: 0 !important; border-top: 1px solid var(--line); }
  .wf .hero.shadow .hero-stat { border-top: 1px dashed var(--warning-fill); }
  .wf .mode-grid { grid-template-columns: minmax(0, 1fr); }
  .wf .cols-2 { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 760px) {
  .wf { --topbar-h: 54px; }
  .wf .topbar-in { padding: 0 16px; gap: 12px; }
  .wf .nav { display: none; }
  .wf .brand-tag { display: none; }
  .wf .modebar-in { padding: 9px 16px; }
  .wf .modebar a { margin-left: 0; }
  .wf main { padding: 18px 16px calc(var(--tabbar-h) + 28px + env(safe-area-inset-bottom)); }
  .wf .footer { padding: 0 16px calc(var(--tabbar-h) + 24px + env(safe-area-inset-bottom)); }
  .wf h1 { font-size: 23px; }
  .wf .card { padding: 16px; }
  .wf .card.flush { padding: 0; }
  .wf .card.flush > .card-header { padding: 14px 16px; }
  .wf .hero-main, .wf .hero-stat { padding: 20px 18px; }
  .wf .hero-check { padding: 16px 18px 18px; }
  .wf .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
  .wf .stat { padding: 14px; }
  .wf .stat .value { font-size: 26px; }
  .wf .stat .spark { display: none; }
  .wf .fields.two { grid-template-columns: minmax(0, 1fr); }
  .wf .set-head { padding: 14px 16px; } .wf .set-body { padding: 16px; }
  .wf .pager { padding: 12px 16px; }
  .wf .kv { grid-template-columns: minmax(0, 1fr); }
  .wf .kv > dt { border-bottom: 0; padding: 10px 0 0; }
  .wf .kv > dd { padding: 2px 0 10px; }
  .wf .ladder ol { grid-template-columns: repeat(5, minmax(0, 1fr)); }
  .wf .savebar { bottom: calc(var(--tabbar-h) + env(safe-area-inset-bottom)); }
  .wf .tabbar { display: grid; grid-template-columns: repeat(4, 1fr); gap: 2px; position: fixed; left: 0; right: 0; bottom: 0; z-index: 40; padding: 6px 8px calc(6px + env(safe-area-inset-bottom));
    background: var(--surface-1); border-top: 1px solid var(--line); }
  @supports (backdrop-filter: blur(8px)) { .wf .tabbar { background: color-mix(in srgb, var(--surface-1) 90%, transparent); backdrop-filter: saturate(1.5) blur(14px); } }
  .wf .tabbar a { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; min-height: 50px; border-radius: 12px; font-size: 11.5px; font-weight: 600; color: var(--text-secondary); }
  .wf .tabbar a:hover { text-decoration: none; }
  .wf .tabbar a .ic { width: 22px; height: 22px; }
  .wf .tabbar a[aria-current] { background: var(--accent-soft); color: var(--accent-text); font-weight: 700; }
}
/* tabel menjadi daftar kartu di bawah 980px (bukan hanya ponsel): di lebar tablet tabel 800–950px akan menggulir
   dan menyembunyikan kolom aksi. role ARIA tetap menjaga semantik tabel. */
@media (max-width: 980px) {
  /* tabel menjadi daftar kartu; role ARIA tetap menjaga semantik tabel */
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
  .wf .tbl.stack.ident td:first-child .sub { font-weight: 400; }
  .wf .cols-x .lx-opt { visibility: hidden; }
  .wf .tbl.ev tr { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; grid-template-areas: "act act time" "req req req" "ip class score"; gap: 8px 12px; align-items: center; }
  .wf .tbl.ev td, .wf .tbl.ev td:first-child, .wf .tbl.ev td:last-child { display: block; position: static; padding: 0; min-height: 0; }
  .wf .tbl.ev td::before { display: none; }
  .wf .tbl.ev .c-act { grid-area: act; } .wf .tbl.ev .c-time { grid-area: time; text-align: right; } .wf .tbl.ev .c-req { grid-area: req; }
  .wf .tbl.ev .c-ip { grid-area: ip; } .wf .tbl.ev .c-class { grid-area: class; } .wf .tbl.ev .c-score { grid-area: score; text-align: right; }
  .wf .tbl.ev .c-score::before { display: inline; position: static; width: auto; content: "skor "; font-size: 12px; }
  .wf .tbl .path { max-width: none; }
  .wf .tbl-empty td { padding: 24px 16px; }
  .wf .tbl.ev .stack-actions { flex-direction: row; flex-wrap: wrap; align-items: center; gap: 6px; }
}
@media (min-width: 761px) and (max-width: 980px) {
  /* tablet: IP, kelas, skor rapat dalam satu baris, waktu di kanan atas */
  .wf .tbl.ev tr { grid-template-columns: auto auto auto minmax(0, 1fr) auto; grid-template-areas: "act act act act time" "req req req req req" "ip class score . ."; column-gap: 20px; }
}
@media (max-width: 420px) {
  .wf .hs-value { font-size: 2.6rem; }
  .wf .filter-grid { grid-template-columns: minmax(0, 1fr); }
  .wf .ban-form { grid-template-columns: minmax(0, 1fr); }
  .wf .steps-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (pointer: coarse) {
  .wf .btn, .wf input:not([type="checkbox"]):not([type="radio"]), .wf select { min-height: 44px; }
  .wf .btn.small { min-height: 44px; }
  .wf .nav a, .wf .brand, .wf .mode, .wf .seg a, .wf .toc a, .wf .examples a { min-height: 44px; }
  .wf .modebar a, .wf .breadcrumb a { display: inline-flex; align-items: center; min-height: 44px; }
  .wf .breadcrumb { gap: 2px 6px; margin-bottom: 0; }
  .wf .breadcrumb a { padding: 0 6px; margin-left: -6px; }
  .wf .modebar-in { padding-top: 2px; padding-bottom: 2px; }
  .wf .tbl a.mono, .wf .tbl .c-act a, .wf .hbar a { display: inline-flex; align-items: center; min-height: 44px; min-width: 44px; }
  .wf details.disclosure > summary, .wf details.inline > summary { min-height: 44px; }
  .wf .card-header .aside a { display: inline-flex; align-items: center; min-height: 44px; }
  .wf .chip-x, .wf .active-filters a { display: inline-flex; align-items: center; min-height: 44px; }
  .wf .pager a, .wf .pager .btn { min-height: 44px; }
  .wf .errlist a { padding: 11px 0; }
}
@media (prefers-reduced-motion: reduce) {
  .wf *, .wf *::before, .wf *::after { transition: none !important; animation: none !important; scroll-behavior: auto !important; }
}
@media (forced-colors: active) {
  .wf .cb-stack i, .wf .hbar .fill, .wf .meter > span, .wf .stat .spark { forced-color-adjust: none; }
  .wf input.switch:checked { background: Highlight; }
  .wf .mode-card input:checked + .mc-body { outline: 2px solid Highlight; }
}
@media print {
  .wf .topbar, .wf .tabbar, .wf .modebar, .wf .skip { display: none; }
  .wf .card, .wf .hero { box-shadow: none; }
}
</style>
</head>
<body>
@php
  $mode = $waferMode ?? 'shadow';
  $modeLabels = ['off' => 'Nonaktif', 'shadow' => 'Shadow', 'enforce' => 'Enforce'];
  $modeHelp = [
      'off' => 'Firewall tidak memeriksa request.',
      'shadow' => 'Semua dicatat, tidak ada yang diblokir.',
      'enforce' => 'Request berbahaya diblokir dan IP dapat di-ban.',
  ];
  $modeIcon = ['off' => 'power', 'shadow' => 'eye', 'enforce' => 'shield-check'];
  $modeBar = [
      'off' => ['Wafer nonaktif:', 'tidak ada request yang diperiksa.', 'Aktifkan'],
      'shadow' => ['Mode shadow:', 'hanya mencatat, tidak ada request yang diblokir.', 'Ubah mode'],
      'enforce' => ['Mode enforce:', 'request di atas ambang diblokir dan IP berulang dapat di-ban.', 'Tinjau pengaturan'],
  ];
  $nav = [
      ['wafer.dashboard', 'wafer.dashboard', 'Ringkasan', 'grid'],
      ['wafer.events', 'wafer.event*', 'Event', 'list'],
      ['wafer.bans', 'wafer.ban*', 'Ban IP', 'ban'],
      ['wafer.settings', 'wafer.settings*', 'Pengaturan', 'sliders'],
  ];
@endphp
<div class="wf">
<a class="skip" href="#main">Lewati ke konten</a>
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
  </defs>
</svg>
<header class="topbar">
  <div class="topbar-in">
    <a class="brand" href="{{ route('wafer.dashboard') }}" aria-label="Wafer, kembali ke ringkasan">
      <span class="brand-mark">@include('wafer::panel.partials.icon', ['n' => 'shield-check'])</span>
      <span>Wafer</span>
      <span class="brand-tag">WAF</span>
    </a>
    <nav class="nav" aria-label="Navigasi panel">
      @foreach ($nav as [$route, $match, $label, $icon])
        <a href="{{ route($route) }}" @if (request()->routeIs($match)) aria-current="page" @endif>@include('wafer::panel.partials.icon', ['n' => $icon]){{ $label }}</a>
      @endforeach
    </nav>
    <div class="topbar-right">
      <a class="mode {{ $mode }}" href="{{ route('wafer.settings') }}" title="{{ $modeHelp[$mode] ?? '' }} Klik untuk mengubah mode.">
        @include('wafer::panel.partials.icon', ['n' => $modeIcon[$mode] ?? 'eye'])
        <span>{{ $modeLabels[$mode] ?? $mode }}</span>
        <span class="sr-only">— {{ $modeHelp[$mode] ?? '' }}</span>
      </a>
    </div>
  </div>
</header>
<section class="modebar {{ $mode }}" aria-label="Mode Wafer">
  <div class="modebar-in">
    <span>@include('wafer::panel.partials.icon', ['n' => $modeIcon[$mode] ?? 'eye'])<strong>{{ $modeBar[$mode][0] ?? '' }}</strong> {{ $modeBar[$mode][1] ?? '' }}</span>
    <a href="{{ route('wafer.settings') }}">{{ $modeBar[$mode][2] ?? 'Pengaturan' }} →</a>
  </div>
</section>
<main id="main" tabindex="-1">
  @if (session('wafer.status'))
    <div class="flash" role="status" aria-live="polite">@include('wafer::panel.partials.icon', ['n' => 'check-circle']){{ session('wafer.status') }}</div>
  @endif
  @yield('content')
</main>
<footer class="footer">
  <span>Wafer · {{ $modeLabels[$mode] ?? $mode }}</span>
  <span>Panel ini hanya untuk pengelola. Jangan bagikan tautannya.</span>
</footer>
<nav class="tabbar" aria-label="Navigasi panel">
  @foreach ($nav as [$route, $match, $label, $icon])
    <a href="{{ route($route) }}" @if (request()->routeIs($match)) aria-current="page" @endif>@include('wafer::panel.partials.icon', ['n' => $icon])<span>{{ $label }}</span></a>
  @endforeach
</nav>
</div>
</body>
</html>
