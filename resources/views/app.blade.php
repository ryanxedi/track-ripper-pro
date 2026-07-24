<!doctype html>
<html lang="en" class="bg-[#09090b]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Track Ripper Pro</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-[#09090b] text-zinc-100 antialiased">
        <div id="app"></div>
    </body>
</html>
