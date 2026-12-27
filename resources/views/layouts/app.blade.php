<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name')) | IT-Holding Sénégal</title>
    
    <!-- Primary Meta Tags -->
    <meta name="description" content="@yield('meta_description', 'IT-Holding est votre partenaire de confiance au Sénégal pour toutes vos solutions numériques : maintenance informatique, infrastructure réseau, vidéosurveillance et vente de matériel.')">
    <meta name="keywords" content="@yield('meta_keywords', 'IT-Holding, maintenance informatique Sénégal, infrastructure réseau Dakar, vidéosurveillance IP, vente matériel informatique, solutions numériques Sénégal')">
    <meta name="author" content="IT-Holding">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ url()->current() }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:url" content="{{ request()->query('ref') ? url()->current() . '?ref=' . urlencode(request()->query('ref')) : url()->current() }}">
    <meta property="og:title" content="@yield('title', config('app.name')) | IT-Holding Sénégal">
    <meta property="og:description" content="@yield('meta_description', 'IT-Holding est votre partenaire de confiance au Sénégal pour toutes vos solutions numériques.')">
    <meta property="og:image" content="@yield('og_image', asset('logo.jpeg'))">

    <!-- Twitter -->
    <meta property="twitter:card" content="summary_large_image">
    <meta property="twitter:url" content="{{ request()->query('ref') ? url()->current() . '?ref=' . urlencode(request()->query('ref')) : url()->current() }}">
    <meta property="twitter:title" content="@yield('title', config('app.name')) | IT-Holding Sénégal">
    <meta property="twitter:description" content="@yield('meta_description', 'IT-Holding est votre partenaire de confiance au Sénégal pour toutes vos solutions numériques.')">
    <meta property="twitter:image" content="@yield('og_image', asset('logo.jpeg'))">

    <!-- Structured Data (JSON-LD) -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "IT-Holding",
        "url": "{{ url('/') }}",
        "logo": "{{ asset('logo.jpeg') }}",
        "contactPoint": {
            "@@type": "ContactPoint",
            "telephone": "+221 77 351 87 16",
            "contactType": "customer service",
            "areaServed": "SN",
            "availableLanguage": "French"
        },
        "sameAs": [
            @if(config('social.facebook'))"{{ config('social.facebook') }}"@if(config('social.instagram')),@endif @endif
            @if(config('social.instagram'))"{{ config('social.instagram') }}"@endif
        ]
    }
    </script>
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "WebSite",
        "url": "{{ url('/') }}",
        "name": "IT-Holding Sénégal",
        "potentialAction": {
            "@@type": "SearchAction",
            "target": "{{ url('/shop?q={search_term_string}') }}",
            "query-input": "required name=search_term_string"
        }
    }
    </script>
    <link rel="icon" type="image/jpeg" href="{{ asset('logo.jpeg') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Tailwind CSS (CDN) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Public Sans', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        navy: {
                            50: '#f3f6f9',
                            100: '#e3eaf1',
                            200: '#c7d4e0',
                            300: '#94a9bd',
                            400: '#627d96',
                            500: '#3b5873',
                            600: '#1d3b57',
                            700: '#152c43',
                            800: '#0e1f30',
                            900: '#0a1724',
                        },
                        gold: {
                            50: '#fdf6e7',
                            100: '#faeac2',
                            200: '#f4d58a',
                            300: '#ecbd55',
                            400: '#e3a62f',
                            500: '#e0a526',
                            600: '#a56a0c',
                            700: '#85540a',
                            800: '#664108',
                            900: '#4d3106',
                        },
                        gray: {
                            50: '#fafafa',
                            100: '#f4f4f5',
                            200: '#e6e7eb',
                            300: '#d1d5db',
                            400: '#9ca3af',
                            500: '#6b7280',
                            600: '#4b5563',
                            700: '#374151',
                            800: '#1f2937',
                            900: '#111827',
                        }
                    }
                }
            }
        }
    </script>

    <!-- Dark Mode Script -->
    <script>
        // Initialize dark mode from localStorage before page renders
        if (localStorage.getItem('darkMode') === 'true' ||
            (!localStorage.getItem('darkMode') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }

        // Toggle dark mode function
        function toggleDarkMode() {
            document.documentElement.classList.toggle('dark');
            const isDark = document.documentElement.classList.contains('dark');
            localStorage.setItem('darkMode', isDark);
        }
    </script>

    <!-- Alpine.js (CDN) -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        body {
            font-family: 'Public Sans', ui-sans-serif, system-ui, sans-serif;
        }


        /* Boutons partagés */
        .btn-primary-gold {
            background-color: #e0a526;
            color: #0a1724;
            padding: 0.7rem 1.4rem;
            border-radius: 0.375rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.15s ease;
        }
        .btn-primary-gold:hover { background-color: #cf951a; }
        .btn-outline-navy {
            border: 1.5px solid #1d3b57;
            color: #1d3b57;
            padding: 0.7rem 1.4rem;
            border-radius: 0.375rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            transition: background-color 0.15s ease, color 0.15s ease;
        }
        .btn-outline-navy:hover { background-color: #1d3b57; color: #fff; }
        :focus-visible { outline: 2px solid #1d3b57; outline-offset: 2px; }

        /* Lisibilité sur tout le site public : pas de majuscules forcées, pas d'italique,
           pas de texte minuscule, champs de saisie en noir. */
        .uppercase { text-transform: none !important; }
        .italic { font-style: normal !important; }
        [class*="tracking-widest"], [class*="tracking-wider"], [class*="tracking-tighter"], [class*="tracking-["] { letter-spacing: normal !important; }
        .font-black { font-weight: 600 !important; }
        .text-\[8px\], .text-\[9px\] { font-size: 0.75rem !important; line-height: 1rem !important; }
        .text-\[10px\] { font-size: 0.8125rem !important; line-height: 1.15rem !important; }
        .text-\[11px\] { font-size: 0.875rem !important; line-height: 1.25rem !important; }
        input:not([type=checkbox]):not([type=radio]):not([type=hidden]):not([type=submit]):not([type=button]):not([type=file]):not([type=range]),
        textarea, select { color: #000 !important; border-color: #94a9bd; }
        input::placeholder, textarea::placeholder { color: #6b7280 !important; opacity: 1; }
        input:not([type=checkbox]):not([type=radio]):focus, textarea:focus, select:focus { border-color: #1d3b57 !important; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; animation: none !important; } }

        [x-cloak] {
            display: none !important;
        }

        /* Cross-browser fixes for text gradients and color rendering (improves Firefox) */
        :root {
            color-scheme: light dark;
        }

        /* Ensure background-clip:text works in Firefox/Chrome and text becomes transparent to show gradient */
        .bg-clip-text,
        .text-gradient {
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            color: transparent;
        }

        /* Ensure SVG icons inherit color consistently */
        svg {
            color: inherit;
        }

        /* ── Style des champs de formulaire for client-side forms and selects ── */
        body:not(.partner-page) select, 
        body:not(.partner-page) textarea,
        body:not(.partner-page) input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]) {
            border: 1.5px solid #c7d4e0 !important; /* bordure par défaut */
            transition: all 0.2s ease-in-out !important;
        }

        /* Border hover states: red-500 */
        body:not(.partner-page) select:hover:not(:focus),
        body:not(.partner-page) textarea:hover:not(:focus),
        body:not(.partner-page) input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]):hover:not(:focus) {
            border-color: #94a9bd !important; /* survol */
        }

        /* Focus states: bordure marine et anneau de focus */
        body:not(.partner-page) select:focus,
        body:not(.partner-page) textarea:focus,
        body:not(.partner-page) input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]):focus {
            border-color: #1d3b57 !important; /* focus */
            --tw-ring-color: #94a9bd !important; /* survol */
            --tw-ring-opacity: 0.25 !important;
            --tw-ring-offset-shadow: var(--tw-ring-inset) 0 0 0 var(--tw-ring-offset-width) var(--tw-ring-offset-color) !important;
            --tw-ring-shadow: var(--tw-ring-inset) 0 0 0 calc(3px + var(--tw-ring-offset-width)) var(--tw-ring-color) !important;
            box-shadow: var(--tw-ring-offset-shadow) var(--tw-ring-shadow), var(--tw-shadow, 0 0 #0000) !important;
            outline: none !important;
        }

        /* Checkbox & Radio inputs: couleur d'accent */
        body:not(.partner-page) input[type="checkbox"],
        body:not(.partner-page) input[type="radio"] {
            accent-color: #1d3b57 !important;
        }

        body:not(.partner-page) input[type="checkbox"]:focus,
        body:not(.partner-page) input[type="radio"]:focus {
            --tw-ring-color: #94a9bd !important;
            box-shadow: 0 0 0 3px rgba(29, 59, 87, 0.25) !important;
        }

        /* ── Espace Partenaire Inputs ── */
        body.partner-page select,
        body.partner-page textarea,
        body.partner-page input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]) {
            border: 1.5px solid #cbd5e1 !important; /* slate-300 */
            background-color: #ffffff !important;
            color: #27272a !important; /* navy-600 (neutre) */
            border-radius: 0.5rem !important; /* rounded-lg */
            transition: all 0.15s ease-in-out !important;
        }

        body.partner-page select:hover:not(:focus),
        body.partner-page textarea:hover:not(:focus),
        body.partner-page input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]):hover:not(:focus) {
            border-color: #94a3b8 !important; /* slate-400 */
        }

        body.partner-page select:focus,
        body.partner-page textarea:focus,
        body.partner-page input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]):focus {
            border-color: #1d3b57 !important; /* focus */
            --tw-ring-color: #94a9bd !important; /* survol */
            --tw-ring-opacity: 0.25 !important;
            --tw-ring-offset-shadow: var(--tw-ring-inset) 0 0 0 var(--tw-ring-offset-width) var(--tw-ring-offset-color) !important;
            --tw-ring-shadow: var(--tw-ring-inset) 0 0 0 calc(3px + var(--tw-ring-offset-width)) var(--tw-ring-color) !important;
            box-shadow: var(--tw-ring-offset-shadow) var(--tw-ring-shadow), var(--tw-shadow, 0 0 #0000) !important;
            outline: none !important;
        }

        body.partner-page input[type="checkbox"],
        body.partner-page input[type="radio"] {
            accent-color: #1d3b57 !important; /* focus */
        }

        body.partner-page input[type="checkbox"]:focus,
        body.partner-page input[type="radio"]:focus {
            --tw-ring-color: #94a9bd !important;
            box-shadow: 0 0 0 3px rgba(29, 59, 87, 0.25) !important;
        }
    </style>
    @stack('styles')
</head>

<body
    class="antialiased bg-gray-50 dark:bg-gray-800 text-gray-900 dark:text-gray-200 flex flex-col min-h-screen transition-colors duration-200 {{ request()->is('partner*') || request()->is('dashboard/partner*') ? 'partner-page' : '' }}">

    @include('layouts.navigation')

    @if (session('success') || session('error'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 8000)" x-transition
            class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-6">
            @if (session('success'))
                <div class="flex items-start gap-3 p-4 bg-green-50 border border-green-100 rounded-xl text-green-700 text-sm font-semibold">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span class="flex-1">{{ session('success') }}</span>
                    <button @click="show = false" class="text-green-400 hover:text-green-600">&times;</button>
                </div>
            @endif
            @if (session('error'))
                <div class="flex items-start gap-3 p-4 bg-red-50 border border-red-100 rounded-xl text-red-600 text-sm font-semibold">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span class="flex-1">{{ session('error') }}</span>
                    <button @click="show = false" class="text-red-400 hover:text-red-600">&times;</button>
                </div>
            @endif
        </div>
    @endif

    <main class="flex-grow">
        @yield('content')
    </main>

    @include('layouts.footer')

    @include('partials.chat_widget')

    @include('partials.whatsapp-button')
    @include('partials.tracking')

    @stack('scripts')
</body>

</html>
