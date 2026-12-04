<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - WAYPOINT</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            red: '#DC2626',
                            dark: '#1E293B'
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'],
                    }
                }
            }
        }
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    @if(file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif

    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-[#1E293B] min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-md">

        {{-- Logo & Branding --}}
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-red-600 rounded-full flex items-center justify-center text-white font-black text-2xl shadow-xl mx-auto mb-4">
                yfi
            </div>
            <h1 class="text-white font-extrabold text-2xl tracking-wider">WAYPOINT</h1>
            <p class="text-slate-400 text-xs mt-1 font-medium">PT Yoke Food Industries Indonesia</p>
        </div>

        {{-- Card Pemulihan Kata Sandi --}}
        <div class="bg-white rounded-2xl shadow-2xl p-8">

            <div class="mb-6">
                <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">Lupa Kata Sandi</h2>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                    Masukkan alamat email akun Anda yang terdaftar untuk menerima tautan pengaturan ulang kata sandi.
                </p>
            </div>

            {{-- Peringatan jika mailer belum dikonfigurasi --}}
            @if(! $mailConfigured && ! session('warning'))
                <div class="mb-4 bg-amber-50 border border-amber-200 text-amber-900 text-xs font-medium px-4 py-3 rounded-xl flex items-start space-x-2.5">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 shrink-0"></i>
                    <span>
                        Konfigurasi pengiriman email aktif (SMTP) belum tersedia pada server (driver: <b>{{ $mailDriver }}</b>). Pengiriman tautan reset ke inbox email belum aktif.
                    </span>
                </div>
            @endif

            {{-- Status Pengiriman --}}
            @if(session('status'))
                <div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold px-4 py-3 rounded-xl flex items-start space-x-2.5">
                    <i class="fa-solid fa-circle-check text-emerald-600 mt-0.5 shrink-0"></i>
                    <span class="leading-relaxed">{{ session('status') }}</span>
                </div>
            @endif

            {{-- Peringatan Kegagalan Konfigurasi Mail --}}
            @if(session('warning'))
                <div class="mb-4 bg-amber-50 border border-amber-200 text-amber-900 text-xs font-semibold px-4 py-3 rounded-xl flex items-start space-x-2.5">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 shrink-0"></i>
                    <span class="leading-relaxed">{{ session('warning') }}</span>
                </div>
            @endif

            {{-- Error Validasi --}}
            @if($errors->any())
                <div class="mb-4 bg-red-50 border border-red-200 text-red-700 text-xs font-semibold px-4 py-3 rounded-xl space-y-1">
                    @foreach($errors->all() as $error)
                        <div class="flex items-start space-x-2">
                            <i class="fa-solid fa-circle-exclamation text-red-500 text-[11px] mt-0.5 shrink-0"></i>
                            <span>{{ $error }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
                @csrf

                <div>
                    <label for="email" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                        ALAMAT EMAIL TERDAFTAR
                    </label>
                    <div class="relative">
                        <input type="email"
                               id="email"
                               name="email"
                               value="{{ old('email') }}"
                               placeholder="nama@perusahaan.id"
                               required
                               autofocus
                               class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl pl-10 pr-4 py-3 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-red-500 focus:border-transparent transition {{ $errors->has('email') ? 'ring-2 ring-red-400' : '' }}">
                        <i class="fa-solid fa-envelope absolute left-3.5 top-3.5 text-slate-400 text-sm"></i>
                    </div>
                </div>

                <button type="submit"
                        class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl text-sm shadow-lg hover:shadow-xl transition-all duration-200 flex items-center justify-center space-x-2 cursor-pointer">
                    <i class="fa-solid fa-paper-plane text-xs"></i>
                    <span>Kirim Tautan Reset Kata Sandi</span>
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                <a href="{{ route('login') }}"
                   class="inline-flex items-center space-x-1.5 text-xs font-semibold text-slate-600 hover:text-red-600 transition">
                    <i class="fa-solid fa-arrow-left text-[11px]"></i>
                    <span>Kembali ke Halaman Login</span>
                </a>
            </div>
        </div>

        {{-- Footer --}}
        <div class="text-center mt-6">
            <p class="text-slate-500 text-[10px] font-medium">
                &copy; {{ date('Y') }} PT Yoke Food Industries Indonesia — PPSI Kelompok 9 (SI-UNAND)
            </p>
        </div>
    </div>

</body>
</html>
