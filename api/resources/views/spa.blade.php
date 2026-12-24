{{--
    The catch-all SPA route (routes/web.php) renders this for any non-API path. It must return
    whatever Vite actually built to public/index.html -- deploy.sh copies FRONTEND/dist/* there on
    every deploy, and Vite content-hashes every entry/chunk filename on every build (confirmed:
    index-i7BtD2H-.js, not a fixed name), so this view can never hardcode a script/link src itself.
    An earlier hand-written version tried to (asset src="/assets/app.js?v=..."), which never matched
    a real build output; nothing caught it because local dev and the e2e suite both talk to Vite's
    own dev server directly and never render this view at all -- it was first exercised by this
    project's very first production deploy.
--}}
{!! file_get_contents(public_path('index.html')) !!}
