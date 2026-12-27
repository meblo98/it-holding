<script>
(function () {
    var url = @json(route('track.event'));
    var token = @json(csrf_token());

    function classify(el) {
        var t = el.getAttribute('data-track');
        if (t) return t;
        var href = (el.getAttribute('href') || '').toLowerCase();
        if (href.indexOf('wa.me/') !== -1 || href.indexOf('api.whatsapp.com') !== -1) return 'whatsapp_click';
        if (href.indexOf('tel:') === 0) return 'phone_click';
        if (href.indexOf('mailto:') === 0) return 'email_click';
        return null;
    }

    document.addEventListener('click', function (e) {
        var el = e.target.closest('a[href], [data-track]');
        if (!el) return;
        var type = classify(el);
        if (!type) return;

        var data = new FormData();
        data.append('_token', token);
        data.append('type', type);
        data.append('label', el.getAttribute('data-track-label') || el.getAttribute('aria-label') || '');
        data.append('path', location.pathname);

        if (navigator.sendBeacon) { navigator.sendBeacon(url, data); }
        else { fetch(url, { method: 'POST', body: data, keepalive: true }); }
    }, true);
})();
</script>
