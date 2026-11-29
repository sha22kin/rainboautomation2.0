@extends('cms.layouts.app')
@section('title')
<title>{{ $crm['title'] }} | Rainbow Automation</title>
@endsection
@push('css')
<style>
/* The CRM keeps its own design inside the frame; the admin sidebar holds its menu */
.crm-frame{display:block;width:100%;border:0;border-radius:16px;background:#f3f6fc;box-shadow:0 1px 0 #e5eaf4,0 10px 30px rgba(17,28,56,.06)}
/* CRM pop-up open: the same dark layer as the CRM's own covers the admin sidebar and top bar too */
.crm-dim{position:fixed;inset:0;background:#101b39a6;z-index:60;display:none}
body.crm-modal .crm-dim{display:block}
body.crm-modal .crm-frame{position:relative;z-index:61;box-shadow:none;border-radius:0}
</style>
@endpush
@section('screen')
{{-- A CRM (CrmController) inside the admin page: admin sidebar → CRM → item opens that page of the CRM --}}
<iframe id="crmFrame" class="crm-frame" title="{{ $crm['title'] }}" data-src="{{ $crm['appUrl'] }}" data-menu="{{ $crm['menu'] }}" data-title="{{ $crm['title'] }}" data-home="{{ $crm['home'] }}"></iframe>
{{-- Same dark colour as the CRM's own pop-up background --}}
<div class="crm-dim" id="crmDim" style="background:{{ $crm['dim'] }}"></div>
@endsection
@push('js')
<script>
(function () {
    var frame = document.getElementById('crmFrame');
    var menu = '#' + frame.dataset.menu, home = frame.dataset.home, title = frame.dataset.title;
    var links = document.querySelectorAll(menu + ' [data-crm-tab]');
    var due = document.querySelector(menu + ' [data-crm-due]');

    // The frame fills the screen below the top bar
    function fit() {
        frame.style.height = Math.max(420, window.innerHeight - frame.getBoundingClientRect().top - 16) + 'px';
    }
    fit();
    window.addEventListener('resize', fit);

    // The CRM opens on the page in the link (admin sidebar → CRM → item)
    frame.src = frame.dataset.src + (location.hash || '#' + home);
    frame.addEventListener('load', fit);
    // Another item while the CRM is open: only the # of this page changes
    window.addEventListener('hashchange', function () {
        var tab = decodeURIComponent(location.hash.slice(1)) || home;
        try { frame.contentWindow.location.hash = tab; } catch (e) {}
    });
    links.forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.innerWidth < 1000) document.getElementById('sidebar').classList.remove('open');
        });
    });

    // A CRM pop-up is open: dim the whole screen; a click on the dark area closes it (as inside the CRM)
    window.crmModal = function (open) {
        document.body.classList.toggle('crm-modal', !!open);
    };
    document.getElementById('crmDim').addEventListener('click', function () {
        try { frame.contentWindow.crmCloseModal(); } catch (e) {}
    });

    // The CRM tells which tab is open (also when changed inside the CRM) and the follow-ups due
    window.crmTabOpened = function (tab, dueCount) {
        if (!tab) return;
        links.forEach(function (link) { link.classList.toggle('active', link.dataset.crmTab === tab); });
        if (location.hash.slice(1) !== tab) history.replaceState(null, '', '#' + tab);
        var label = document.querySelector(menu + ' [data-crm-tab="' + tab + '"] span:nth-child(2)');
        if (label) document.getElementById('topTitle').textContent = title + ' · ' + label.textContent;
        if (due) {
            var n = parseInt(dueCount, 10) || 0;
            due.textContent = n;
            due.hidden = !n;
        }
    };
})();
</script>
@endpush
