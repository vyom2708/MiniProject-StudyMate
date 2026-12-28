{{-- HTML document shell: head, fonts, theme (before first paint), toasts. --}}
@props(['title' => null, 'bodyClass' => ''])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">

    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name', 'StudyMate') }}</title>
    <meta name="description" content="StudyMate turns your study material into summaries, flashcards and quizzes, then tells you what to revise next.">

    {{-- Apply the remembered theme and sidebar state before anything renders (no flash). --}}
    <script>
        (function () {
            try {
                var root = document.documentElement;
                var theme = localStorage.getItem('sm-theme');
                var dark = theme ? theme === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (dark) root.classList.add('dark');
                if (localStorage.getItem('sm-sidebar') === 'collapsed') root.classList.add('sidebar-collapsed');
            } catch (e) {}
        })();
    </script>

    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='9' fill='%23c96442'/><path d='M16 10v13M9 9h4a3 3 0 0 1 3 3 3 3 0 0 1 3-3h4v12h-4a3 3 0 0 0-3 2 3 3 0 0 0-3-2H9z' fill='none' stroke='white' stroke-width='2' stroke-linejoin='round'/></svg>">

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full {{ $bodyClass }}">
    <a href="#main" class="sr-only z-[70] rounded-control bg-surface px-4 py-2 text-sm font-medium text-ink shadow-popover focus:not-sr-only focus:fixed focus:left-4 focus:top-4">Skip to content</a>

    {{ $slot }}

    <x-toasts />
</body>
</html>
