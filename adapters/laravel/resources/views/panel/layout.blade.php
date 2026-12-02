<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>@yield('title', 'Wafer') · Wafer WAF</title>
<style>
.wf {
  color-scheme: light;
  --surface-0: #f6f6f6; --surface-1: #ffffff; --line: #e4e4e4; --grid: #ececec;
  --text-primary: #191919; --text-secondary: #666666;
  --series-1: #257de0; --series-2: #f47230; --series-7: #6a4ce2;
  --critical: #dc3c3d; --good: #0aac23; --warning: #fbb315;
  --accent-text: #1b64be;
}
@media (prefers-color-scheme: dark) {
  .wf {
    color-scheme: dark;
    --surface-0: #111111; --surface-1: #191919; --line: #2c2c2c; --grid: #262626;
    --text-primary: #efefef; --text-secondary: #9c9c9c;
    --series-1: #338ced; --series-2: #e76624; --series-7: #9887ef;
    --accent-text: #84b9f3;
  }
}
* { box-sizing: border-box; }
body { margin: 0; }
.wf { min-height: 100vh; background: var(--surface-0); color: var(--text-primary);
  font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
.wf a { color: var(--accent-text); text-decoration: none; }
.wf a:hover { text-decoration: underline; }
.wf header { display: flex; align-items: center; gap: 24px; padding: 12px 24px; background: var(--surface-1); border-bottom: 1px solid var(--line); }
.wf header .brand { font-weight: 700; letter-spacing: .02em; }
.wf nav { display: flex; gap: 4px; }
.wf nav a { padding: 6px 12px; border-radius: 6px; color: var(--text-secondary); }
.wf nav a.on { background: var(--surface-0); color: var(--text-primary); font-weight: 600; }
.wf main { max-width: 1200px; margin: 0 auto; padding: 24px; }
.wf h1 { font-size: 20px; margin: 0 0 16px; }
.wf h2 { font-size: 15px; margin: 0 0 12px; }
.wf .card { background: var(--surface-1); border: 1px solid var(--line); border-radius: 10px; padding: 16px; margin-bottom: 16px; }
.wf .grid { display: grid; gap: 16px; }
.wf .g4 { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); }
.wf .g2 { grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); }
.wf .tile .label { color: var(--text-secondary); font-size: 13px; }
.wf .tile .value { font-size: 28px; font-weight: 700; font-variant-numeric: tabular-nums; }
.wf .tile .key { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; vertical-align: 0; }
.wf .muted { color: var(--text-secondary); }
.wf table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
.wf th, .wf td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--line); vertical-align: top; }
.wf th { color: var(--text-secondary); font-weight: 500; font-size: 13px; }
.wf td.num, .wf th.num { text-align: right; }
.wf code, .wf .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; word-break: break-all; }
.wf .pill { display: inline-flex; align-items: center; gap: 5px; padding: 1px 8px; border-radius: 999px; font-size: 12px; border: 1px solid var(--line); white-space: nowrap; }
.wf .pill::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--text-secondary); }
.wf .pill.block::before, .wf .pill.ban::before, .wf .pill.enforce::before { background: var(--critical); }
.wf .pill.flag::before, .wf .pill.shadow::before { background: var(--warning); }
.wf .pill.off::before { background: var(--text-secondary); }
.wf .btn { display: inline-block; padding: 6px 14px; border-radius: 6px; border: 1px solid var(--line); background: var(--surface-1); color: var(--text-primary); font: inherit; cursor: pointer; }
.wf .btn.primary { background: var(--series-1); border-color: var(--series-1); color: #fff; }
.wf .btn.danger { color: var(--critical); }
.wf input, .wf select { font: inherit; padding: 6px 8px; border-radius: 6px; border: 1px solid var(--line); background: var(--surface-1); color: var(--text-primary); }
.wf form.inline { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.wf .flash { padding: 10px 14px; border-radius: 8px; border: 1px solid var(--line); background: var(--surface-1); margin-bottom: 16px; }
.wf .flash::before { content: "✓ "; color: var(--good); font-weight: 700; }
.wf .err { color: var(--critical); font-size: 13px; }
.wf details summary { cursor: pointer; color: var(--text-secondary); font-size: 13px; margin-top: 8px; }
.wf .legend { display: flex; gap: 16px; font-size: 13px; color: var(--text-secondary); margin-bottom: 8px; }
.wf .legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; }
.wf svg text { fill: var(--text-secondary); font-size: 11px; font-variant-numeric: tabular-nums; }
.wf .chart g.bar:hover rect.hit, .wf .chart g.bar:focus rect.hit { fill: var(--grid); }
.wf .chart g.bar:focus { outline: none; }
.wf .hbar { display: grid; grid-template-columns: 110px 1fr 56px; gap: 10px; align-items: center; margin: 6px 0; }
.wf .hbar .track { height: 14px; }
.wf .hbar .fill { height: 14px; background: var(--series-1); border-radius: 0 4px 4px 0; min-width: 2px; }
.wf .pager { display: flex; gap: 8px; margin-top: 12px; }
@media (forced-colors: active) { .wf .hbar .fill, .wf svg path { forced-color-adjust: none; } }
</style>
</head>
<body>
<div class="wf">
<header>
  <span class="brand">🛡 Wafer</span>
  <nav>
    <a href="{{ route('wafer.dashboard') }}" class="{{ request()->routeIs('wafer.dashboard') ? 'on' : '' }}">Ringkasan</a>
    <a href="{{ route('wafer.events') }}" class="{{ request()->routeIs('wafer.event*') ? 'on' : '' }}">Event</a>
    <a href="{{ route('wafer.bans') }}" class="{{ request()->routeIs('wafer.ban*') ? 'on' : '' }}">Ban IP</a>
    <a href="{{ route('wafer.settings') }}" class="{{ request()->routeIs('wafer.settings*') ? 'on' : '' }}">Pengaturan</a>
  </nav>
</header>
<main>
  @if (session('wafer.status'))<div class="flash">{{ session('wafer.status') }}</div>@endif
  @yield('content')
</main>
</div>
</body>
</html>
