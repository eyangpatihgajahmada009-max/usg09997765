/*! Unusa Souvenir Gallery — interaksi antarmuka.
 *  Tanpa pustaka. Perilaku dipasang lewat atribut data-*, sehingga seluruh form tetap berfungsi
 *  sebagai form biasa bila JavaScript gagal dimuat. Kompatibel CSP: tidak ada skrip/handler sebaris. */
(() => {
  'use strict';

  /* ---------- Util ---------- */
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const body = document.body;
  const BASE = body.dataset.base || '/';
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const rp = n => 'Rp' + String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const csrf = () => $('meta[name=csrf]')?.content || '';
  const loginUrl = next => `${BASE}login.php?next=${encodeURIComponent(next)}`;
  const here = () => location.pathname + location.search;
  const svg = p => `<svg class="ic" aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${p}</svg>`;
  const ICON = {
    ok: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    err: '<path d="m21.7 18-8-14a2 2 0 0 0-3.5 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3Z"/><path d="M12 9v4M12 17h.01"/>',
    info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
    eye: '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
    hide: '<path d="M9.9 4.2A9.1 9.1 0 0 1 12 4c7 0 10 8 10 8a13.2 13.2 0 0 1-1.7 2.7M6.6 6.6A13.5 13.5 0 0 0 2 12s3 8 10 8a9.7 9.7 0 0 0 5.4-1.6M2 2l20 20M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
  };

  /** POST lewat fetch dengan token CSRF. Selalu mengembalikan objek {ok, pesan, ...}, tidak pernah melempar galat. */
  const post = async (path, data) => {
    const fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) Object.entries(data).forEach(([k, v]) => fd.set(k, v));
    if (!fd.has('csrf')) fd.set('csrf', csrf());
    try {
      const res = await fetch(/^(https?:)?\//.test(path) ? path : BASE + path, {
        method: 'POST', body: fd, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'fetch', 'X-CSRF': csrf(), Accept: 'application/json' },
      });
      return (await res.json().catch(() => null)) || { ok: false, pesan: `Server tidak merespons dengan benar (${res.status}).` };
    } catch {
      return { ok: false, pesan: 'Koneksi bermasalah. Periksa jaringan Anda lalu coba lagi.' };
    }
  };

  /* ---------- Toast ---------- */
  const dismiss = t => { t.classList.add('out'); setTimeout(() => t.remove(), 300); };
  const autoHide = t => setTimeout(() => dismiss(t), t.classList.contains('err') ? 7000 : 4500);
  const toast = (msg, type = 'ok') => {
    const box = $('.toasts') || body.appendChild(Object.assign(document.createElement('div'), { className: 'toasts' }));
    const t = document.createElement('div');
    t.className = `toast ${type}`; t.setAttribute('role', 'status'); t.insertAdjacentHTML('afterbegin', svg(ICON[type] || ICON.info));
    t.append(Object.assign(document.createElement('span'), { textContent: msg }));
    box.append(t); autoHide(t);
  };
  $$('.toast').forEach(autoHide);

  /* ---------- Modal, isian otomatis, dan konfirmasi ---------- */
  const FOKUS = 'a[href],button:not([disabled]),input:not([type=hidden]):not([disabled]),select,textarea,[tabindex]:not([tabindex="-1"])';
  const openModal = (m, from = document.activeElement) => {
    m._from = from; m.hidden = false; body.classList.add('lock');
    const box = $('.modal-box', m); box.tabIndex = -1;
    ($('[autofocus]', m) || $('input:not([type=hidden]):not([disabled]), select, textarea', m) || box).focus({ preventScroll: true });
  };
  const closeModal = m => {
    m.hidden = true;
    if (!$('.modal:not([hidden])')) body.classList.remove('lock');
    m._from?.focus?.({ preventScroll: true });
  };
  const fill = (m, d) => $$('[data-f]', m).forEach(el => {
    if (!(el.dataset.f in d)) return;
    const v = d[el.dataset.f] ?? '';
    if (el.hasAttribute('data-t')) el.textContent = v;
    else if (el.type === 'radio') el.checked = el.value === String(v);
    else if (el.type === 'checkbox') el.checked = !!v && v !== '0';
    else el.value = v;
  });
  const konfirmasi = (pesan, lanjut) => {
    const m = $('#confirmModal'); if (!m) return lanjut();
    $('#cfMsg', m).textContent = pesan;
    const ok = $('#cfOk', m); ok.onclick = () => { closeModal(m); lanjut(); };
    openModal(m); ok.focus();
  };
  /* form / tombol dengan data-confirm: tampilkan dialog dulu, kirim setelah disetujui (fase capture agar mendahului handler lain) */
  document.addEventListener('submit', e => {
    const f = e.target, sub = e.submitter, pesan = sub?.dataset.confirm || f.dataset.confirm;
    if (!pesan) return;
    if (f._ok) { f._ok = false; return; }
    e.preventDefault(); e.stopImmediatePropagation();
    konfirmasi(pesan, () => { f._ok = true; f.requestSubmit ? f.requestSubmit(sub?.form === f ? sub : undefined) : f.submit(); });
  }, true);

  let tekan = null;
  document.addEventListener('mousedown', e => { tekan = e.target; });
  document.addEventListener('click', e => {
    const buka = e.target.closest('[data-modal]');
    if (buka) {
      const m = document.getElementById(buka.dataset.modal); if (!m) return;
      $('form', m)?.reset();
      try { if (buka.dataset.fill) fill(m, JSON.parse(buka.dataset.fill)); } catch { /* data-fill rusak: abaikan */ }
      return openModal(m, buka);
    }
    const tutup = e.target.closest('[data-close]');
    if (tutup) return closeModal(tutup.closest('.modal'));
    if (e.target.classList.contains('modal') && tekan === e.target) closeModal(e.target);     // klik latar (bukan sisa seret teks)
  });

  /* ---------- Menu tarik-turun, navigasi admin, papan ketik ---------- */
  const tutupDd = kecuali => $$('.dd.open').forEach(d => {
    if (d === kecuali) return;
    d.classList.remove('open'); $('.dd-btn', d)?.setAttribute('aria-expanded', 'false');
  });
  const navAdmin = buka => { body.classList.toggle('nav-open', buka); $('[data-nav-toggle]')?.setAttribute('aria-expanded', String(buka)); };
  document.addEventListener('click', e => {
    const btn = e.target.closest('.dd-btn'), dd = btn?.closest('.dd');
    tutupDd(dd);
    if (dd) btn.setAttribute('aria-expanded', String(dd.classList.toggle('open')));
    if (e.target.closest('[data-nav-toggle]')) navAdmin(!body.classList.contains('nav-open'));
    if (e.target.closest('[data-nav-close]')) navAdmin(false);
  });
  document.addEventListener('keydown', e => {
    const m = $('.modal:not([hidden])');
    if (e.key === 'Escape') { if (m) closeModal(m); tutupDd(); navAdmin(false); return; }
    if (e.key !== 'Tab' || !m) return;
    const f = $$(FOKUS, m).filter(x => x.offsetParent !== null); if (!f.length) return;
    const [a, z] = [f[0], f[f.length - 1]];
    if (e.shiftKey && document.activeElement === a) { e.preventDefault(); z.focus(); }
    else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
  });

  /* ---------- Butuh login (tamu) ---------- */
  document.addEventListener('click', e => {
    const t = e.target.closest('[data-need-login]'), m = $('#loginModal');
    if (!t || !m || body.dataset.login !== '0') return;
    e.preventDefault();
    const next = t.matches('a[href]') ? new URL(t.href).pathname + new URL(t.href).search : here();
    $('#lmMasuk').href = loginUrl(next); $('#lmDaftar').href = `${BASE}register.php?next=${encodeURIComponent(next)}`;
    openModal(m, t);
  });

  /* ---------- Utilitas kecil: sandi, salin, cetak, kembali, isi contoh ---------- */
  document.addEventListener('click', async e => {
    const pw = e.target.closest('[data-pw]');
    if (pw) {
      const i = $('input', pw.parentElement), tampil = i.type === 'password';
      i.type = tampil ? 'text' : 'password'; pw.innerHTML = svg(tampil ? ICON.hide : ICON.eye);
      pw.setAttribute('aria-label', tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'); return;
    }
    const cp = e.target.closest('[data-copy]');
    if (cp) {
      let ok = true;
      try { await navigator.clipboard.writeText(cp.dataset.copy); } catch {
        const t = Object.assign(document.createElement('textarea'), { value: cp.dataset.copy });
        t.style.cssText = 'position:fixed;opacity:0'; body.append(t); t.select(); ok = document.execCommand('copy'); t.remove();
      }
      return toast(ok ? 'Berhasil disalin.' : 'Gagal menyalin, silakan salin secara manual.', ok ? 'ok' : 'err');
    }
    if (e.target.closest('[data-print]')) return print();
    const back = e.target.closest('[data-back]');
    if (back && history.length > 1 && document.referrer.startsWith(location.origin)) { e.preventDefault(); history.back(); return; }
    const isi = e.target.closest('[data-isi]');
    if (isi) {
      const f = isi.closest('.auth-card').querySelector('form');
      f.elements.login.value = isi.dataset.isi; f.elements.password.value = $('.demo code')?.textContent.trim() || '';
      $('button[type=submit]', f).focus();
    }
  });

  /* ---------- Unggah foto: pratinjau, validasi, seret-lepas ---------- */
  const MAKS = 8 * 1024 * 1024;
  document.addEventListener('change', e => {
    const f = e.target; if (f.type !== 'file') return;
    let file = f.files[0];
    if (file && !/^image\/(jpeg|png|webp)$/.test(file.type)) { toast('Format foto harus JPG, PNG, atau WEBP.', 'err'); f.value = ''; file = null; }
    else if (file && file.size > MAKS) { toast('Ukuran foto maksimal 8 MB.', 'err'); f.value = ''; file = null; }
    const img = f.dataset.preview && $(f.dataset.preview);
    if (img) {
      if (img.dataset.asal === undefined) img.dataset.asal = img.getAttribute('src') || '';
      if (img._url) URL.revokeObjectURL(img._url);
      img._url = file ? URL.createObjectURL(file) : '';
      if (img._url || img.dataset.asal) { img.src = img._url || img.dataset.asal; img.hidden = false; } else img.hidden = true;
    }
    f.closest('[data-drop]')?.classList.toggle('has', !!file);
  });
  $$('[data-drop]').forEach(d => {
    ['dragenter', 'dragover'].forEach(ev => d.addEventListener(ev, () => d.classList.add('over')));
    ['dragleave', 'drop'].forEach(ev => d.addEventListener(ev, () => d.classList.remove('over')));
  });

  /* ---------- Cegah kirim ganda ---------- */
  document.addEventListener('submit', e => {
    const f = e.target;
    if (e.defaultPrevented || !(f.hasAttribute('data-once') || e.submitter?.hasAttribute('data-once'))) return;
    setTimeout(() => $$('button:not([type=button]), input[type=submit]', f).forEach(b => { b.disabled = true; b.classList.add('loading'); }), 0);   // setelah data form terbaca
  });
  addEventListener('pageshow', e => e.persisted && $$('button.loading').forEach(b => { b.disabled = false; b.classList.remove('loading'); }));

  /* ---------- Gambar rusak -> gambar pengganti ---------- */
  document.addEventListener('error', e => {
    const i = e.target; if (i.tagName !== 'IMG' || i.dataset.fb || i.hidden || !i.getAttribute('src') || i.src.startsWith('blob:')) return;
    i.dataset.fb = '1'; i.src = `${BASE}assets/img/no-image.svg`;
  }, true);

  /* ---------- Spanduk geser (beranda) ---------- */
  $$('[data-slider]').forEach(s => {
    const track = $('.slides', s), slides = [...track.children], dots = $('.dots', s);
    let i = 0, timer, x0 = null, geser = false;
    slides.forEach((el, k) => { el.draggable = false; el.setAttribute('role', 'group'); el.setAttribute('aria-roledescription', 'slide'); el.setAttribute('aria-label', `${k + 1} dari ${slides.length}`); });
    dots.innerHTML = slides.map((_, k) => `<button type="button" role="tab" aria-label="Banner ${k + 1}"></button>`).join('');
    const go = k => {
      i = (k + slides.length) % slides.length; track.style.transform = `translateX(${-100 * i}%)`;
      $$('button', dots).forEach((d, j) => { d.classList.toggle('on', j === i); d.setAttribute('aria-selected', String(j === i)); });
    };
    const stop = () => clearInterval(timer);
    const play = () => { stop(); if (!reduce && slides.length > 1 && !document.hidden) timer = setInterval(() => go(i + 1), 5500); };
    dots.addEventListener('click', e => { const k = $$('button', dots).indexOf(e.target.closest('button')); if (k >= 0) { go(k); play(); } });
    $('.prev', s).onclick = () => { go(i - 1); play(); };
    $('.next', s).onclick = () => { go(i + 1); play(); };
    s.addEventListener('pointerdown', e => { x0 = e.clientX; geser = false; });
    s.addEventListener('pointercancel', () => { x0 = null; });
    s.addEventListener('pointerup', e => {
      if (x0 === null) return;
      const dx = e.clientX - x0; x0 = null;
      if (Math.abs(dx) > 45) { geser = true; go(i + (dx < 0 ? 1 : -1)); play(); }
    });
    s.addEventListener('click', e => { if (geser) { e.preventDefault(); geser = false; } }, true);     // habis digeser: jangan buka tautan
    ['mouseenter', 'focusin'].forEach(ev => s.addEventListener(ev, stop));
    ['mouseleave', 'focusout'].forEach(ev => s.addEventListener(ev, play));
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : play()));
    go(0); play();
  });

  /* ---------- Header: bayangan saat halaman digulir ---------- */
  const kepala = $('.top');
  if (kepala) { const f = () => kepala.classList.toggle('scrolled', scrollY > 8); addEventListener('scroll', f, { passive: true }); f(); }

  /* ---------- Katalog: urutkan, rentang harga, hapus filter, dan pindah halaman tanpa memuat ulang ----------
     Tautan & form tetap tautan/form biasa (tetap berfungsi tanpa JS). Dengan JS, hanya bagian daftar produk yang diganti. */
  let katalogPush = false;
  const muatKatalog = async (url, push = true) => {
    const k = $('[data-katalog]');
    if (!k) { location.href = url; return; }
    k.classList.add('memuat'); k.setAttribute('aria-busy', 'true');
    try {
      const res = await fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'katalog' } });
      if (!res.ok) throw new Error(String(res.status));
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const baru = $('[data-katalog]', doc);
      if (!baru) throw new Error('katalog');
      k.replaceWith(baru);
      [['.catbar-in'], ['#kategori .cats']].forEach(([s]) => { const lama = $(s), b = $(s, doc); if (lama && b) lama.replaceWith(b); });
      document.title = doc.title;
      if (push) { history.pushState({ katalog: 1 }, '', url); katalogPush = true; }
      const h = $('h2', baru); h.tabIndex = -1; h.focus({ preventScroll: true });
      const atas = baru.getBoundingClientRect().top;
      if (atas < 0 || atas > innerHeight * 0.55) baru.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    } catch {
      location.href = url;
    }
  };
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-katalog] a[data-ajax], [data-katalog] .pager a');
    if (!a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault(); muatKatalog(a.href);
  });
  document.addEventListener('submit', e => {
    const f = e.target;
    if (!f.matches('[data-katalog] form[data-ajax]') || e.defaultPrevented) return;
    e.preventDefault();
    const u = new URL(f.getAttribute('action') || location.href, location.href);
    u.search = new URLSearchParams([...new FormData(f)].filter(([, v]) => String(v).trim() !== '')).toString();
    muatKatalog(u.href);
  });
  addEventListener('popstate', () => { if (katalogPush && $('[data-katalog]')) muatKatalog(location.href, false); });

  /* ---------- Kuantitas (+/-) dan stok varian ---------- */
  const jepit = i => {          // pastikan nilai di antara min..maks; kembalikan true bila terpotong karena stok
    const min = +i.min || 1, maks = +i.max || 999, v = parseInt(i.value, 10) || min, hasil = Math.min(maks, Math.max(min, v));
    i.value = hasil; if (v > maks) toast(`Stok tersedia hanya ${maks}.`, 'info');
    return hasil !== v;
  };
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-qty]'), i = b && $('input', b.parentElement);
    if (!i || i.disabled) return;
    const lama = i.value, v = (parseInt(i.value, 10) || 1) + +b.dataset.qty;
    i.value = v; jepit(i);
    if (i.value !== lama) i.dispatchEvent(new Event('change', { bubbles: true }));
  });
  document.addEventListener('change', e => {
    const r = e.target, info = $('#stokInfo');
    if (r.matches('.qty input') && !r.matches('[data-jml]')) jepit(r);
    if (r.name !== 'varian' || !info) return;
    const stok = +r.dataset.stok, q = $('.qty input', r.closest('form'));
    info.textContent = `${stok} tersedia`;
    if (q) { q.max = Math.max(1, stok); jepit(q); }
  });

  /* ---------- Tambah ke keranjang / Beli sekarang (AJAX) ---------- */
  document.addEventListener('submit', async e => {
    const f = e.target;
    if (!f.matches('form[data-cart]') || e.defaultPrevented) return;
    e.preventDefault();
    if ($('input[name=varian]', f) && !$('input[name=varian]:checked', f)) {
      toast('Pilih ukuran/varian terlebih dahulu.', 'err'); return $('.varian', f)?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
    }
    const sub = e.submitter, fd = new FormData(f);
    if (sub?.name) fd.set(sub.name, sub.value);
    sub?.classList.add('loading');
    const r = await post(f.action, fd);
    sub?.classList.remove('loading');
    if (r.login) return (location.href = loginUrl(here()));
    if (!r.ok) return toast(r.pesan || 'Gagal memproses permintaan.', 'err');
    if (r.redirect) return (location.href = r.redirect);
    const dot = $('#cartCount'); if (dot) { dot.textContent = r.jumlah; dot.hidden = !r.jumlah; }
    toast(r.pesan);
  });

  /* ---------- Halaman keranjang ---------- */
  const cart = $('[data-keranjang]');
  if (cart) {
    const rows = $$('[data-row]', cart), semua = $$('[data-all]', cart), hapus = $('.cart-bar .linklike', cart);
    const aktif = r => !r.classList.contains('off');
    const pilih = r => $('[data-pilih]', r);
    const hitung = () => {
      const dipilih = rows.filter(r => pilih(r).checked), ada = rows.filter(aktif);
      $('#selN').textContent = dipilih.length;
      $('#selTotal').textContent = rp(dipilih.reduce((s, r) => s + r.dataset.harga * $('[data-jml]', r).value, 0));
      $('#coBtn').disabled = !dipilih.length; if (hapus) hapus.disabled = !dipilih.length;
      semua.forEach(a => { a.checked = ada.length > 0 && ada.every(r => pilih(r).checked); });
    };
    /* perubahan jumlah: tampilkan langsung, simpan ke server setelah jeda singkat */
    const antre = new Map(), jalan = new Set();
    const simpan = (row, input) => {
      clearTimeout(antre.get(row)?.t);
      const kerja = async () => {
        antre.delete(row);
        const r = await post('keranjang.php', { aksi: 'qty', id: row.dataset.id, jumlah: input.value });
        if (r.login) return (location.href = loginUrl(here()));
        if (!r.ok) return toast(r.pesan || 'Gagal memperbarui jumlah.', 'err');
        input.value = r.jumlah; input.max = Math.max(1, r.stok); $('[data-sub]', row).textContent = r.subtotal_f;
        if (r.pesan) toast(r.pesan, 'info');
        hitung();
      };
      antre.set(row, { t: setTimeout(() => { const p = kerja(); jalan.add(p); p.finally(() => jalan.delete(p)); }, 400), kerja });
    };
    cart.addEventListener('change', e => {
      const t = e.target;
      if (t.matches('[data-all]')) rows.filter(aktif).forEach(r => { pilih(r).checked = t.checked; });
      if (t.matches('[data-jml]')) {
        const row = t.closest('[data-row]'); jepit(t);
        $('[data-sub]', row).textContent = rp(row.dataset.harga * t.value); simpan(row, t);
      }
      hitung();
    });
    cart.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('[data-jml]')) { e.preventDefault(); e.target.blur(); } });   // Enter tidak boleh memicu tombol hapus pertama
    cart.addEventListener('submit', e => {      // pastikan jumlah terbaru tersimpan sebelum checkout
      if (e.submitter?.id !== 'coBtn' || !(antre.size || jalan.size)) return;
      e.preventDefault();
      Promise.all([...[...antre.values()].map(j => { clearTimeout(j.t); return j.kerja(); }), ...jalan]).then(() => cart.requestSubmit(e.submitter));
    });
    hitung();
  }

  /* ---------- Halaman checkout ---------- */
  const co = $('[data-checkout]');
  if (co) {
    const ongkir = +co.dataset.ongkir, gratis = +co.dataset.gratis, sub = +co.dataset.sub;
    const alamat = $('#boxAlamat'), isi = $('textarea', alamat);
    const ubah = () => {
      const kirim = co.elements.ambil.value === 'dikirim', biaya = kirim && !(gratis > 0 && sub >= gratis) ? ongkir : 0;
      alamat.hidden = !kirim; isi.required = kirim;
      $('#sumOngkir').textContent = biaya ? rp(biaya) : 'Gratis'; $('#sumTotal').textContent = rp(sub + biaya);
    };
    co.addEventListener('change', e => { if (e.target.name === 'ambil') ubah(); });
    ubah();
  }

  /* ---------- Hitung mundur batas pembayaran ---------- */
  $$('[data-deadline]').forEach(el => {
    const akhir = Date.parse(el.dataset.deadline), asal = el.textContent.trim(), dua = n => String(n).padStart(2, '0');
    const tik = () => {
      const s = Math.floor((akhir - Date.now()) / 1000);
      if (s > 0) { el.textContent = `${asal} · sisa ${Math.floor(s / 3600)}:${dua(Math.floor(s % 3600 / 60))}:${dua(s % 60)}`; return; }
      el.textContent = 'Batas waktu pembayaran telah lewat. Muat ulang halaman untuk memperbarui status.'; el.classList.add('late'); clearInterval(h);
    };
    const h = setInterval(tik, 1000); tik();
  });

  /* ---------- Penilaian layanan: label kepuasan ---------- */
  const label = $('[data-kepuasan]'), daftar = $('#kepuasan');
  if (label && daftar) {
    const teks = JSON.parse(daftar.textContent);
    label.closest('form').addEventListener('change', e => { if (e.target.name === 'rating') label.textContent = teks[e.target.value] || ''; });
  }

  /* ---------- Panel admin: varian produk & matriks hak akses ---------- */
  const stokTunggal = () => { const t = $('#stokTunggal'); if (t) t.hidden = !!$('.vrow'); };
  document.addEventListener('click', e => {
    const tambah = e.target.closest('[data-add-row]');
    if (tambah) {
      const tpl = $(tambah.dataset.addRow), target = $(tambah.dataset.into);
      if (!tpl || !target) return;
      target.append(tpl.content.cloneNode(true)); target.lastElementChild.querySelector('input:not([type=hidden])')?.focus(); stokTunggal();
    }
    const hapus = e.target.closest('[data-del-row]');
    if (hapus) { hapus.closest('[data-row]').remove(); stokTunggal(); }
  });
  stokTunggal();

  /* ---------- Panel Super Admin: jumlah terjual (reset ke 0 + konfirmasi bila diubah) ---------- */
  const terjual = $('#terjual[data-awal]');
  if (terjual) {
    const angka = v => String(v).replace(/[.,\s]/g, '');
    const fmt = n => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const sinkronTerjual = () => {
      const f = terjual.form, awal = terjual.dataset.awal, baru = angka(terjual.value);
      if (/^\d+$/.test(baru) && +baru !== +awal) f.dataset.confirm = `Ubah jumlah terjual produk ini dari ${fmt(awal)} menjadi ${fmt(+baru)}? Penjualan berikutnya yang berstatus Selesai tetap menambah otomatis dari angka ini.`;
      else delete f.dataset.confirm;
    };
    terjual.addEventListener('input', sinkronTerjual);
    document.addEventListener('click', e => {
      if (!e.target.closest('[data-reset-terjual]')) return;
      terjual.value = '0'; sinkronTerjual(); terjual.focus();
      toast('Jumlah terjual diatur ke 0. Klik "Simpan Produk" untuk menerapkan.', 'info');
    });
    sinkronTerjual();
  }
  const kolom = a => $$(`[data-col="${a}"]`);
  const sinkron = a => { const h = $(`[data-colall="${a}"]`), c = kolom(a).filter(x => !x.disabled); if (h) { h.checked = c.length > 0 && c.every(x => x.checked); h.indeterminate = !h.checked && c.some(x => x.checked); } };
  document.addEventListener('change', e => {
    const t = e.target;
    if (t.dataset.colall) { kolom(t.dataset.colall).forEach(x => { if (!x.disabled) x.checked = t.checked; }); sinkron(t.dataset.colall); }
    else if (t.dataset.col) sinkron(t.dataset.col);
  });
  $$('[data-colall]').forEach(h => sinkron(h.dataset.colall));

  /* ---------- Tab aktif terlihat pada layar sempit ---------- */
  $$('.tabs, .akun-nav').forEach(t => {
    const a = $('.on', t);
    if (a && t.scrollWidth > t.clientWidth) t.scrollLeft = a.offsetLeft - (t.clientWidth - a.offsetWidth) / 2;
  });
})();
