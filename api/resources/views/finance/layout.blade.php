<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
  body { font-family: "Inter", "IBM Plex Sans Arabic", "Noto Sans Arabic", Arial, sans-serif; color: #0f172a; margin: 32px; font-size: 13px; }
  .row { display: flex; justify-content: space-between; gap: 24px; }
  .ar { direction: rtl; text-align: right; font-family: "IBM Plex Sans Arabic", "Noto Sans Arabic", Tahoma, sans-serif; }
  h1 { font-size: 20px; margin: 0 0 4px; }
  table { width: 100%; border-collapse: collapse; margin-top: 16px; }
  th, td { border-bottom: 1px solid #e2e8f0; padding: 6px 8px; text-align: left; vertical-align: top; }
  th { background: #f8fafc; font-weight: 600; }
  td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .totals td { border: none; }
  .muted { color: #64748b; }
  @media print { body { margin: 12mm; } }
</style>
</head>
<body>
@yield('content')
</body>
</html>
