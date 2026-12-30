@php($nonceAttribute = $nonce ? new \Illuminate\Support\HtmlString(' nonce="' . e($nonce) . '"') : '')
<div {{ $attributes->merge(['style' => 'max-width: 100%; aspect-ratio: 16 / 9']) }}><div id="{{ $elementId }}" style="width: 100%; height: 100%"></div></div>
@once
<script src="{{ $script }}"@if ($integrity) integrity="{{ $integrity }}" crossorigin="anonymous"@endif{{ $nonceAttribute }}></script>
@endonce
<script{{ $nonceAttribute }}>
(function (player) {
    window.GuardVideoPlayer.create(player.id, player.video, player.options);
})({!! $settings !!});
</script>
