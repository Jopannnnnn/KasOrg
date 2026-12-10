{{-- Data saja: tidak memuat password, file, cookie, atau token sesi. --}}
<script type="application/json" id="kasorg-validation-state">{!! \Illuminate\Support\Js::encode([
    'errors' => $errors->messages(),
    'modal' => old('_modal'),
    'memberForm' => session('anggota_form'),
    'memberRestore' => session('anggota_restore'),
    'input' => collect(session()->getOldInput())->except(['password', 'password_confirmation', 'current_password', '_token', 'bukti'])->filter(fn ($value) => is_scalar($value) || $value === null)->all(),
]) !!}</script>
<link rel="stylesheet" href="{{ asset('css/kasorg-validation.css') }}">
<script src="{{ asset('js/kasorg-validation.js') }}" defer></script>
