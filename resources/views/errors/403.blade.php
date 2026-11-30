<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - Akses Ditolak | WAYPOINT</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-slate-100/90 font-sans antialiased text-slate-800 min-h-screen flex items-center justify-center p-4">

    <div class="max-w-md w-full bg-white rounded-3xl p-8 shadow-xl border border-slate-200/80 text-center relative overflow-hidden">
        {{-- Top Accent Bar --}}
        <div class="absolute top-0 left-0 right-0 h-2 bg-gradient-to-r from-red-600 via-amber-500 to-red-600"></div>

        {{-- Logo WAYPOINT --}}
        <div class="flex items-center justify-center space-x-2.5 mb-6">
            <div class="w-10 h-10 bg-red-600 rounded-full flex items-center justify-center text-white font-black text-xl shadow-md">
                yfi
            </div>
            <div class="text-left">
                <span class="block text-slate-900 font-extrabold tracking-wider text-base leading-none">WAYPOINT</span>
                <span class="block text-[10px] text-slate-400 font-medium tracking-tight">PT Yoke Food Industries Indonesia</span>
            </div>
        </div>

        {{-- Shield Icon --}}
        <div class="w-16 h-16 rounded-2xl bg-red-50 text-red-600 flex items-center justify-center text-3xl mx-auto mb-4 border border-red-100 shadow-xs">
            <i class="fa-solid fa-shield-halved"></i>
        </div>

        {{-- Heading --}}
        <span class="inline-block px-3 py-1 bg-red-100 text-red-700 text-[11px] font-bold rounded-full mb-2 uppercase tracking-wider">
            HTTP 403 Forbidden
        </span>
        <h1 class="text-2xl font-black text-slate-900 tracking-tight">Akses Ditolak</h1>
        <p class="text-xs text-slate-500 mt-2 leading-relaxed">
            Halaman atau modul yang Anda tuju dibatasi khusus untuk wewenang peran tertentu. Anda tidak dapat mengakses modul milik peran lain.
        </p>

        @auth
            <div class="mt-4 p-3 bg-slate-50 rounded-xl border border-slate-200/70 text-left text-xs space-y-1">
                <div class="flex items-center justify-between text-slate-600">
                    <span class="font-medium">Akun Masuk:</span>
                    <span class="font-bold text-slate-900">{{ Auth::user()->nama }}</span>
                </div>
                <div class="flex items-center justify-between text-slate-600">
                    <span class="font-medium">Peran Akun:</span>
                    <span class="inline-block px-2 py-0.5 bg-slate-800 text-white rounded text-[10px] font-semibold">
                        {{ Auth::user()->peran?->nama_peran ?? '-' }}
                    </span>
                </div>
            </div>
        @endauth

        {{-- Action Buttons --}}
        <div class="mt-6 flex flex-col space-y-2">
            <a href="{{ route('login') }}" 
               class="w-full py-2.5 px-4 bg-[#1E293B] hover:bg-slate-900 text-white rounded-xl text-xs font-bold transition shadow-xs flex items-center justify-center space-x-2">
                <i class="fa-solid fa-house text-slate-400"></i>
                <span>Kembali ke Halaman Saya</span>
            </a>
            
            @auth
                <form action="{{ route('logout') }}" method="POST" class="w-full">
                    @csrf
                    <button type="submit" 
                            class="w-full py-2 px-4 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-xs font-semibold transition">
                        Keluar Akun
                    </button>
                </form>
            @endauth
        </div>

        <div class="mt-6 text-[11px] text-slate-400">
            Hubungi Administrator Sistem jika Anda memerlukan otorisasi peran tambahan.
        </div>
    </div>

</body>
</html>
