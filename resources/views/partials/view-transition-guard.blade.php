{{-- Koreksi orkestrator (T16b): tangani promise View Transition lintas dokumen SEBELUM modul Vite dimuat.
     Bila browser membatalkan transisi (navigasi cepat / halaman tujuan tanpa opt-in), promise ditolak dan
     tanpa penanganan muncul sebagai galat konsol "Transition was aborted…". Animasi tidak terpengaruh. --}}
<script>
    (function () {
        function guard(event) {
            var t = event && event.viewTransition;
            if (!t) return;
            ['ready', 'finished', 'updateCallbackDone'].forEach(function (k) {
                if (t[k] && typeof t[k].catch === 'function') t[k].catch(function () {});
            });
        }
        window.addEventListener('pageswap', guard);
        window.addEventListener('pagereveal', guard);
    })();
</script>
