<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Ulang Kata Sandi - WAYPOINT</title>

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
<body class="bg-[#1E293B] min-h-screen flex items-center justify-center p-4"
      x-data="{
          showPassword: false,
          showConfirm: false,
          password: '',
          confirm: '',
          get hasMinLen() { return this.password.length >= 8; },
          get hasUpper() { return /[A-Z]/.test(this.password); },
          get hasLower() { return /[a-z]/.test(this.password); },
          get hasNumber() { return /[0-9]/.test(this.password); },
          get isStrong() { return this.hasMinLen && this.hasUpper && this.hasLower && this.hasNumber; },
          get matches() { return this.confirm.length > 0 && this.password === this.confirm; }
      }">

    <div class="w-full max-w-md">

        {{-- Logo & Branding --}}
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-red-600 rounded-full flex items-center justify-center text-white font-black text-2xl shadow-xl mx-auto mb-4">
                yfi
            </div>
            <h1 class="text-white font-extrabold text-2xl tracking-wider">WAYPOINT</h1>
            <p class="text-slate-400 text-xs mt-1 font-medium">PT Yoke Food Industries Indonesia</p>
        </div>

        {{-- Card Reset Kata Sandi --}}
        <div class="bg-white rounded-2xl shadow-2xl p-8">

            <div class="mb-6">
                <h2 class="text-xl font-extrabold text-slate-900 tracking-tight">Atur Ulang Kata Sandi</h2>
                <p class="text-xs text-slate-500 mt-1">
                    Buat kata sandi baru yang kuat untuk mengamankan akun WAYPOINT Anda.
                </p>
            </div>

            @if(! $tokenValid)
                <div class="mb-5 bg-red-50 border border-red-200 text-red-800 text-xs px-4 py-4 rounded-xl space-y-2">
                    <div class="flex items-start space-x-2 font-bold">
                        <i class="fa-solid fa-circle-exclamation text-red-600 mt-0.5 shrink-0"></i>
                        <span>Tautan Reset Tidak Valid atau Kedaluwarsa</span>
                    </div>
                    <p class="text-red-700 leading-relaxed pl-5">
                        Tautan pengaturan ulang kata sandi ini sudah tidak berlaku, sudah digunakan sebelumnya, atau melewati batas waktu 60 menit.
                    </p>
                    <div class="pt-2 pl-5">
                        <a href="{{ route('password.request') }}"
                           class="inline-flex items-center space-x-1.5 bg-red-600 hover:bg-red-700 text-white font-semibold px-4 py-2 rounded-lg text-xs transition">
                            <i class="fa-solid fa-rotate-right text-[11px]"></i>
                            <span>Ajukan Tautan Reset Baru</span>
                        </a>
                    </div>
                </div>
            @else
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

                <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    {{-- Email --}}
                    <div>
                        <label for="email" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            ALAMAT EMAIL
                        </label>
                        <div class="relative">
                            <input type="email"
                                   id="email"
                                   name="email"
                                   value="{{ old('email', $email) }}"
                                   placeholder="nama@perusahaan.id"
                                   required
                                   class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl pl-10 pr-4 py-3 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-red-500 focus:border-transparent transition {{ $errors->has('email') ? 'ring-2 ring-red-400' : '' }}">
                            <i class="fa-solid fa-envelope absolute left-3.5 top-3.5 text-slate-400 text-sm"></i>
                        </div>
                    </div>

                    {{-- Kata Sandi Baru --}}
                    <div>
                        <label for="password" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            KATA SANDI BARU
                        </label>
                        <div class="relative">
                            <input :type="showPassword ? 'text' : 'password'"
                                   id="password"
                                   name="password"
                                   x-model="password"
                                   placeholder="Minimal 8 karakter"
                                   required
                                   autofocus
                                   class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl pl-10 pr-10 py-3 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-red-500 focus:border-transparent transition {{ $errors->has('password') ? 'ring-2 ring-red-400' : '' }}">
                            <i class="fa-solid fa-lock absolute left-3.5 top-3.5 text-slate-400 text-sm"></i>
                            <button type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute right-3.5 top-3.5 text-slate-400 hover:text-slate-600 transition"
                                    tabindex="-1">
                                <i :class="showPassword ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" class="text-sm"></i>
                            </button>
                        </div>

                        {{-- Indikator Kekuatan Password --}}
                        <div class="mt-2.5 grid grid-cols-2 gap-1.5 text-[11px]">
                            <div class="flex items-center space-x-1.5" :class="hasMinLen ? 'text-emerald-600 font-semibold' : 'text-slate-400'">
                                <i class="fa-solid" :class="hasMinLen ? 'fa-circle-check' : 'fa-circle'"></i>
                                <span>Min. 8 karakter</span>
                            </div>
                            <div class="flex items-center space-x-1.5" :class="hasUpper ? 'text-emerald-600 font-semibold' : 'text-slate-400'">
                                <i class="fa-solid" :class="hasUpper ? 'fa-circle-check' : 'fa-circle'"></i>
                                <span>Huruf besar (A-Z)</span>
                            </div>
                            <div class="flex items-center space-x-1.5" :class="hasLower ? 'text-emerald-600 font-semibold' : 'text-slate-400'">
                                <i class="fa-solid" :class="hasLower ? 'fa-circle-check' : 'fa-circle'"></i>
                                <span>Huruf kecil (a-z)</span>
                            </div>
                            <div class="flex items-center space-x-1.5" :class="hasNumber ? 'text-emerald-600 font-semibold' : 'text-slate-400'">
                                <i class="fa-solid" :class="hasNumber ? 'fa-circle-check' : 'fa-circle'"></i>
                                <span>Angka (0-9)</span>
                            </div>
                        </div>
                    </div>

                    {{-- Konfirmasi Kata Sandi --}}
                    <div>
                        <label for="password_confirmation" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                            KONFIRMASI KATA SANDI BARU
                        </label>
                        <div class="relative">
                            <input :type="showConfirm ? 'text' : 'password'"
                                   id="password_confirmation"
                                   name="password_confirmation"
                                   x-model="confirm"
                                   placeholder="Ulangi kata sandi baru"
                                   required
                                   class="w-full bg-[#EBF3FB] border border-blue-100 rounded-xl pl-10 pr-10 py-3 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-red-500 focus:border-transparent transition">
                            <i class="fa-solid fa-shield-halved absolute left-3.5 top-3.5 text-slate-400 text-sm"></i>
                            <button type="button"
                                    @click="showConfirm = !showConfirm"
                                    class="absolute right-3.5 top-3.5 text-slate-400 hover:text-slate-600 transition"
                                    tabindex="-1">
                                <i :class="showConfirm ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye'" class="text-sm"></i>
                            </button>
                        </div>
                        <p x-show="confirm.length > 0 && !matches" style="display: none;" class="mt-1.5 text-[11px] font-semibold text-red-600">
                            Konfirmasi kata sandi belum cocok.
                        </p>
                        <p x-show="matches" style="display: none;" class="mt-1.5 text-[11px] font-semibold text-emerald-600">
                            Konfirmasi kata sandi cocok.
                        </p>
                    </div>

                    <button type="submit"
                            class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl text-sm shadow-lg hover:shadow-xl transition-all duration-200 flex items-center justify-center space-x-2 cursor-pointer mt-2">
                        <i class="fa-solid fa-key text-xs"></i>
                        <span>Simpan Kata Sandi Baru</span>
                    </button>
                </form>
            @endif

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

    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
</body>
</html>
