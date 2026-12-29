<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ isset($title) ? $title.' | ' : '' }}Trợ lý học tập ảo VLUTE</title>
<link rel="icon" type="image/png" href="{{ asset('images/logo-vlute.png') }}">
@vite(['resources/css/app.css', 'resources/js/app.js'])
