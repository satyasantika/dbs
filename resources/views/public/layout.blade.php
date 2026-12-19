<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<title>@yield('title')</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #f1f1f1; color: #111; font: 16px/1.55 "Times New Roman", Times, serif; }
    .page { max-width: 800px; margin: 16px auto; background: #fff; padding: 32px 40px; border: 1px solid #ddd; }
    .toolbar { text-align: right; margin-bottom: 8px; }
    button, .btn { font: 14px/1 sans-serif; padding: 8px 14px; border: 1px solid #444; background: #fff; color: #111; cursor: pointer; text-decoration: none; display: inline-block; }
    .scroll { overflow-x: auto; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #111; padding: 4px 8px; text-align: left; vertical-align: top; }
    .kop { text-align: center; border-bottom: 3px double #111; padding-bottom: 8px; margin-bottom: 16px; }
    .kop p { margin: 0; }
    .kop .l1, .kop .l2, .kop .l3 { font-weight: bold; }
    .center { text-align: center; }
    .muted { color: #444; }
    .notice { border: 2px solid #111; padding: 12px 16px; margin: 12px 0; }
    .data td { border: 0; padding: 1px 8px 1px 0; }
    .sign { margin-top: 24px; }
    @media (max-width: 600px) { .page { margin: 0; border: 0; padding: 16px; } body { font-size: 15px; } }
    @media print {
        body { background: #fff; color: #000; }
        .page { margin: 0; border: 0; padding: 0; max-width: none; }
        .noprint, button { display: none !important; }
        @page { size: A4; margin: 20mm; }
    }
</style>
</head>
<body>
<main class="page">
    @yield('content')
</main>
</body>
</html>
