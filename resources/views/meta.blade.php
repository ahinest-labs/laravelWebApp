@php
    $icon = \LaravelWebApp\Services\MetaService::primaryIcon($config['icons']);
    $screens = [
        '640x1136' => [320, 568, 2],
        '750x1334' => [375, 667, 2],
        '828x1792' => [414, 896, 2],
        '1125x2436' => [375, 812, 3],
        '1242x2208' => [414, 736, 3],
        '1242x2688' => [414, 896, 3],
        '1284x2778' => [428, 926, 3],
        '1536x2048' => [768, 1024, 2],
        '1668x2224' => [834, 1112, 2],
        '1668x2388' => [834, 1194, 2],
        '2048x2732' => [1024, 1366, 2],
    ];
@endphp
<link rel="manifest" href="{{ route('laravelwebapp.manifest') }}">
<meta name="theme-color" content="{{ $config['theme_color'] }}">
<meta name="mobile-web-app-capable" content="{{ $config['display'] === 'standalone' ? 'yes' : 'no' }}">
<meta name="application-name" content="{{ $config['short_name'] }}">
<meta name="apple-mobile-web-app-capable" content="{{ $config['display'] === 'standalone' ? 'yes' : 'no' }}">
<meta name="apple-mobile-web-app-status-bar-style" content="{{ $config['status_bar'] }}">
<meta name="apple-mobile-web-app-title" content="{{ $config['short_name'] }}">
<meta name="msapplication-TileColor" content="{{ $config['background_color'] }}">
@if ($icon)
    <link rel="icon" @isset($icon['sizes'])sizes="{{ $icon['sizes'] }}" @endisset href="{{ $icon['src'] }}">
    <link rel="apple-touch-icon" href="{{ $icon['src'] }}">
    <meta name="msapplication-TileImage" content="{{ $icon['src'] }}">
@endif
@foreach ($screens as $size => [$width, $height, $ratio])
    @isset($config['splash'][$size])
        <link href="{{ $config['splash'][$size] }}" media="(device-width: {{ $width }}px) and (device-height: {{ $height }}px) and (-webkit-device-pixel-ratio: {{ $ratio }})" rel="apple-touch-startup-image">
    @endisset
@endforeach

<script type="text/javascript">
    (async () => {
        if (!window.isSecureContext || !('serviceWorker' in navigator)) {
            return;
        }

        const script = new URL({{ \Illuminate\Support\Js::from(url('serviceworker.js')) }});
        if (script.origin !== location.origin) {
            return;
        }

        const scope = new URL('./', script).href;
        const registrations = await navigator.serviceWorker.getRegistrations();
        const current = registrations.find(registration => registration.scope === scope);
        if (current && [current.active, current.waiting, current.installing].some(
            worker => worker && worker.scriptURL !== script.href
        )) {
            return;
        }

        await navigator.serviceWorker.register(script.href, { scope });
    })().catch(() => {
        console.warn('Laravel Web App: Service Worker registration failed.');
    });
</script>
