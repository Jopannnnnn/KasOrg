(() => {
    'use strict';
    if (window.kasorgValidationLoaded) return;
    window.kasorgValidationLoaded = true;
    const start = () => {
        const stateElement = document.getElementById('kasorg-validation-state');
        const state = stateElement ? JSON.parse(stateElement.textContent) : { errors: {}, input: {} };
        const names = {
            name: 'Nama anggota', nim: 'NIM', email: 'Alamat email', password: 'Kata sandi',
            password_confirmation: 'Konfirmasi kata sandi', nama: 'Nama jenis iuran', nominal: 'Nominal',
            user_id: 'Anggota', jenis_iuran_id: 'Jenis iuran', periode_id: 'Periode',
            metode: 'Metode pembayaran', tanggal_bayar: 'Tanggal pembayaran', bukti: 'Bukti transfer',
            tanggal: 'Tanggal transaksi', jenis: 'Jenis transaksi', kategori_transaksi_id: 'Kategori transaksi',
            keterangan: 'Keterangan transaksi', alasan_penolakan: 'Alasan penolakan',
            catatan: 'Catatan pembayaran', deskripsi: 'Deskripsi jenis iuran', konfirmasi: 'Konfirmasi',
            q: 'Kata pencarian', status: 'Status', status_akun: 'Status akun', aktif: 'Status jenis iuran',
            per_page: 'Jumlah data per halaman', page: 'Nomor halaman', jatuh_tempo: 'Jatuh tempo',
        };
        let sequence = 0;
        const controls = form => [...form.querySelectorAll('input[name], select[name], textarea[name]')]
            .filter(el => el.type !== 'hidden' && el.type !== 'submit' && el.type !== 'button' && !el.matches(':disabled'));
        const field = (form, name) => form.elements.namedItem(name);
        const messageNode = el => document.getElementById(el.dataset.validationErrorId || '');
        const show = (el, message) => {
            let node = messageNode(el);
            if (!message && !node && !el.hasAttribute('aria-invalid')) return;
            if (!node) {
                // Gunakan ulang feedback Blade yang sudah ada, jangan gandakan pesan.
                node = el.id ? document.getElementById(`${el.id}-error`) : null;
                node ||= [...el.form.querySelectorAll('[data-field-error]')].find(item => item.dataset.fieldError === el.name);
                if (node && !node.id) node.id = `ko-field-error-${++sequence}`;
                if (!node) {
                    node = document.createElement('span');
                    node.id = `ko-field-error-${++sequence}`;
                    const label = el.closest('label');
                    const passwordWrapper = el.type === 'password' || el.autocomplete === 'new-password' || el.autocomplete === 'current-password';
                    const anchor = label || (passwordWrapper ? el.parentElement : el);
                    if (label && el.type !== 'checkbox') label.append(node);
                    else anchor.insertAdjacentElement('afterend', node);
                }
                el.dataset.validationErrorId = node.id;
                node.classList.add('ko-field-error', 'invalid-feedback');
                node.setAttribute('role', 'alert');
            }
            node.textContent = message;
            node.hidden = !message;
            node.style.display = message ? 'block' : 'none';
            el.classList.toggle('is-invalid', !!message);
            if (message) {
                el.setAttribute('aria-invalid', 'true');
                const ids = new Set((el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
                ids.add(node.id);
                el.setAttribute('aria-describedby', [...ids].join(' '));
            } else {
                el.removeAttribute('aria-invalid');
                const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== node.id);
                if (ids.length) el.setAttribute('aria-describedby', ids.join(' '));
                else el.removeAttribute('aria-describedby');
            }
        };
        const validate = (el, submitter = null) => {
            const form = el.form, name = el.name, label = names[name] || 'Kolom ini';
            const value = String(el.value || '').trim();
            const decision = submitter?.name === 'keputusan' ? submitter.value : form.dataset.validationDecision;
            let required = el.required;
            // Edit boleh tanpa reset; ketika salah satu diisi, pasangannya wajib diisi.
            if (form.dataset.passwordOptional === 'true' && ['password', 'password_confirmation'].includes(name)) {
                required = !!field(form, name === 'password' ? 'password_confirmation' : 'password')?.value;
            }
            if (name === 'bukti') required = field(form, 'metode')?.value === 'transfer';
            if (name === 'alasan_penolakan') required = decision === 'ditolak';
            if (name === 'konfirmasi' && form.querySelector('[name="keputusan"]')) required = decision === 'disetujui';
            let error = '';
            if (required && ((el.type === 'checkbox' && !el.checked) || !value)) {
                error = el.type === 'checkbox' ? `${label} wajib dicentang sebelum melanjutkan.`
                    : name === 'bukti' ? 'Bukti transfer wajib diunggah.'
                    : el.tagName === 'SELECT' ? `Silakan pilih ${label.toLowerCase()}.` : `${label} wajib diisi.`;
            } else if (el.type === 'file' && el.files?.length) {
                const file = el.files[0];
                if (file.size > 5242880) error = 'Ukuran file bukti pembayaran maksimal 5 MB.';
                else if (!/\.(jpe?g|png|webp)$/i.test(file.name) || (file.type && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type))) {
                    error = 'Format file bukti pembayaran harus JPG, JPEG, PNG, atau WebP.';
                }
                // Isi dan MIME sebenarnya tetap wajib diverifikasi server.
            } else if (value) {
                if (el.type === 'email' && el.validity.typeMismatch) error = 'Masukkan alamat email yang valid.';
                else if (name === 'nim' && !/^[0-9]+$/.test(value)) error = 'NIM hanya boleh berisi angka.';
                else if (el.maxLength > -1 && [...el.value].length > el.maxLength) error = `${label} maksimal ${el.maxLength} karakter.`;
                else if (el.minLength > -1 && [...el.value].length < el.minLength) error = `${label} minimal ${el.minLength} karakter.`;
                else if (name === 'nominal') {
                    if (!/^[0-9]{1,13}(?:\.[0-9]{1,2})?$/.test(value)) error = 'Nominal harus berupa angka positif dengan maksimal 13 angka utuh dan 2 angka desimal.';
                    else if (!/[1-9]/.test(value)) error = 'Nominal harus lebih besar dari Rp0.';
                } else if (el.type === 'date' && (!/^\d{4}-\d{2}-\d{2}$/.test(value) || el.validity.badInput)) error = `${label} harus berupa tanggal yang valid.`;
                else if (el.type === 'date' && el.min && value < el.min) error = `${label} tidak boleh sebelum ${el.min}.`;
                else if (el.type === 'date' && el.max && value > el.max) error = `${label} tidak boleh melewati ${el.max}.`;
                else if (el.tagName === 'SELECT' && el.selectedOptions[0]?.disabled) error = `Pilihan ${label.toLowerCase()} tidak tersedia.`;
                if (!error && name === 'password' && el.autocomplete === 'new-password') {
                    if (new TextEncoder().encode(el.value).length > 72) error = 'Kata sandi maksimal 72 byte, termasuk karakter multibyte.';
                    else if (!/\p{Ll}/u.test(el.value) || !/\p{Lu}/u.test(el.value)) error = 'Kata sandi harus mengandung huruf besar dan huruf kecil.';
                    else if (!/\p{N}/u.test(el.value)) error = 'Kata sandi harus mengandung angka.';
                    else if (!/[\p{Z}\p{S}\p{P}]/u.test(el.value)) error = 'Kata sandi harus mengandung simbol.';
                }
                if (!error && name === 'password_confirmation' && el.value !== field(form, 'password')?.value) error = 'Konfirmasi kata sandi tidak cocok.';
            }
            show(el, error);
            return !error;
        };
        document.querySelectorAll('form').forEach(form => {
            form.noValidate = true;
            const fields = controls(form);
            const modal = form.querySelector('[name="_modal"]')?.value;
            const ownsErrors = state.modal ? modal === state.modal
                : state.memberForm ? form.id === 'form-anggota'
                    : state.memberRestore ? form.dataset.restoreMember === String(state.memberRestore)
                    : !modal && (form.method.toLowerCase() === 'get' || /\/login\/?$/.test(form.action));
            if (ownsErrors) {
                fields.forEach(el => {
                    if (Object.hasOwn(state.input || {}, el.name) && !['password', 'file', 'hidden'].includes(el.type)) {
                        if (el.type === 'checkbox') el.checked = String(state.input[el.name]) === el.value;
                        else el.value = String(state.input[el.name] ?? '');
                    }
                    if (state.errors?.[el.name]?.length) show(el, state.errors[el.name][0]);
                });
            }
            form.addEventListener('submit', event => {
                if (event.submitter?.name === 'keputusan') form.dataset.validationDecision = event.submitter.value;
                let first = null;
                controls(form).forEach(el => { if (!validate(el, event.submitter) && !first) first = el; });
                if (first) {
                    event.preventDefault();
                    // Empat handler modal lama tetap digunakan; hanya submit invalid dihentikan.
                    event.stopImmediatePropagation();
                    first.focus();
                }
            }, true);
            form.addEventListener('input', event => {
                const el = event.target;
                if (el.name && el.hasAttribute('aria-invalid')) validate(el);
                if (el.name === 'password') {
                    const confirmation = field(form, 'password_confirmation');
                    if (confirmation?.hasAttribute('aria-invalid')) validate(confirmation);
                }
            });
            form.addEventListener('change', event => {
                if (event.target.name && event.target.type !== 'hidden') validate(event.target);
                if (event.target.name === 'metode') {
                    const proof = field(form, 'bukti');
                    if (proof && event.target.value === 'tunai') show(proof, '');
                }
            });
            form.addEventListener('reset', () => {
                form.querySelectorAll('[aria-invalid="true"]').forEach(el => show(el, ''));
                delete form.dataset.validationDecision;
            });
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
