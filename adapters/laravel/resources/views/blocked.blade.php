<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>{{ $message }}</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;font:15px/1.6 system-ui,sans-serif;background:#f6f6f6;color:#191919}
@media (prefers-color-scheme:dark){body{background:#111;color:#efefef}.box{background:#191919!important;border-color:#2c2c2c!important}}
.box{max-width:440px;padding:32px;background:#fff;border:1px solid #e4e4e4;border-radius:12px;text-align:center}
h1{font-size:20px;margin:0 0 8px}code{font-size:13px}
</style></head>
<body><div class="box">
<h1>{{ $message }}</h1>
<p>Jika menurut Anda ini keliru, hubungi pengelola situs @if ($incident) dan sebutkan kode <code>{{ $incident }}</code>@endif.</p>
</div></body></html>
