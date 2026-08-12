<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="description" content="منصة المعتمر لخدمات عمرة البدل والحجوزات">
  <link rel="icon" href="/favicon.svg"><title>{{ $title ?? 'المعتمر' }}</title>
  @viteReactRefresh
  @vite('resources/js/app.tsx')
</head>
<body><div id="app" data-bootstrap="{{ json_encode($bootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"></div></body>
</html>
