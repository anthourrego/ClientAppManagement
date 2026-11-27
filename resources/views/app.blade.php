<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <title>Gestión de clientes</title>
    <script>
        try {
            document.documentElement.dataset.theme = localStorage.getItem('panel.theme') === 'dark' ? 'dark' : 'light';
        } catch (error) {
            if (error.name !== 'SecurityError') throw error;
            console.warn('El navegador no permite leer la preferencia del tema.', error);
        }
    </script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    <x-inertia::head />
</head>
<body>
    <x-inertia::app />
</body>
</html>
