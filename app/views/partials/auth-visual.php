<?php /** Ilustrasi dekoratif panel kiri halaman login (celengan ayam jago, koin, uang kertas). Hanya tampil di layar lebar. */ ?>
<div class="auth-visual" aria-hidden="true">
    <span class="av-glow"></span>
    <span class="av-ring av-ring--1"></span>
    <span class="av-ring av-ring--2"></span>
    <span class="av-coin av-coin--1"></span>
    <span class="av-coin av-coin--2"></span>
    <span class="av-coin av-coin--3"></span>
    <span class="av-note av-note--1"></span>
    <span class="av-note av-note--2"></span>
    <svg class="av-piggy" viewBox="0 0 320 290" focusable="false">
        <defs>
            <linearGradient id="av-body" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFF9E8"/><stop offset="1" stop-color="#EBD59C"/></linearGradient>
        </defs>
        <ellipse cx="156" cy="278" rx="104" ry="9" fill="rgba(0,0,0,.28)"/>
        <?php $this->partial('partials/rooster', ['grad' => 'av-body', 'slot' => true]); ?>
    </svg>
</div>
