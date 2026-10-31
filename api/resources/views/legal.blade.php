<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} · Ekin</title>
<style>
  :root { color-scheme: light dark; --paper:#f4eee1; --ink:#261d14; --muted:#7c6d58; --line:#ddd2b8; --forest:#1f3a2a; --surface:#fffcf4; }
  @media (prefers-color-scheme: dark) { :root { --paper:#1b150e; --ink:#f1e8d6; --muted:#b9a98f; --line:#3a2f22; --forest:#e9a23b; --surface:#241c13; } }
  body { margin:0; background:var(--paper); color:var(--ink); font:16px/1.6 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
  main { max-width: 760px; margin: 0 auto; padding: 32px 20px 64px; }
  .brand { font: italic 700 26px/1 Georgia, serif; color: var(--forest); letter-spacing:-.5px; text-decoration:none; }
  h1, h2 { font-family: Georgia, serif; letter-spacing:-.4px; line-height:1.2; }
  h1 { font-size: 34px; margin: 28px 0 8px; } h2 { font-size: 22px; margin: 32px 0 8px; }
  a { color: var(--forest); } table { border-collapse: collapse; width: 100%; font-size: 14px; margin: 12px 0; background: var(--surface); }
  th, td { border: 1px solid var(--line); padding: 8px 10px; text-align: left; vertical-align: top; } th { background: rgba(127,127,127,.12); }
  .wrap { overflow-x: auto; }
</style>
</head>
<body><main>
<a class="brand" href="/">Ekin</a>
{!! $html !!}
</main></body>
</html>
