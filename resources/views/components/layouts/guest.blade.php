<!DOCTYPE html>
<html lang="es" class="light">

<head>
    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Atalaya') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @fluxAppearance
</head>

<body class="min-h-screen bg-slate-100 antialiased">

    <main class="flex min-h-screen items-center justify-center px-6 py-12">

        {{ $slot }}

    </main>

    @fluxScripts
</body>

</html>
