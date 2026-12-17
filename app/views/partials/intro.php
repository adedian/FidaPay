<?php
/**
 * Animasi pembuka sebelum halaman login (uang + tabungan, nuansa hijau).
 * Hanya tampil bila <html data-intro> (lihat layouts/auth.php) dan pengguna tidak meminta
 * gerak berkurang. Seluruh logika ada di assets/js/intro.js, gaya di assets/css/intro.css.
 * Setiap benda jatuh diatur lewat data-drop (detik jeda) dan data-amount (rupiah yang bertambah).
 */
$sparks = [0, 45, 90, 135, 180, 225, 270, 315];
?>
<div class="intro" id="intro" role="dialog" aria-label="Pembuka FidaPay">
    <div class="intro-decor" aria-hidden="true">
        <div class="intro-bg"></div>
        <div class="intro-floaters">
            <span class="fl fl-coin" style="--x:8%;  --s:30px; --d:11s; --w:0s"></span>
            <span class="fl fl-note" style="--x:18%; --s:46px; --d:14s; --w:2.2s"></span>
            <span class="fl fl-coin" style="--x:29%; --s:20px; --d:9s;  --w:4s"></span>
            <span class="fl fl-note" style="--x:41%; --s:38px; --d:13s; --w:.8s"></span>
            <span class="fl fl-coin" style="--x:54%; --s:26px; --d:12s; --w:5.5s"></span>
            <span class="fl fl-note" style="--x:66%; --s:50px; --d:15s; --w:1.5s"></span>
            <span class="fl fl-coin" style="--x:77%; --s:34px; --d:10s; --w:3.2s"></span>
            <span class="fl fl-note" style="--x:88%; --s:40px; --d:13s; --w:6s"></span>
            <span class="fl fl-coin" style="--x:94%; --s:22px; --d:9.5s; --w:1s"></span>
        </div>

        <div class="intro-stage">
            <div class="intro-counter">
                <span class="intro-counter-label">Saldo tabungan</span>
                <span class="intro-counter-value" id="intro-count">Rp 0</span>
            </div>

            <div class="intro-piggy-wrap">
                <span class="intro-ring"></span>
                <?php foreach ($sparks as $a): ?><span class="sp" style="--a:<?= $a ?>deg"></span><?php endforeach; ?>
                <svg class="intro-piggy" viewBox="0 0 320 290" focusable="false">
                    <defs>
                        <linearGradient id="ig-body" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFF9E8"/><stop offset="1" stop-color="#EBD59C"/></linearGradient>
                        <linearGradient id="ig-coin" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F8E39A"/><stop offset="1" stop-color="#C99B2C"/></linearGradient>
                        <linearGradient id="ig-note" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#CBF0D4"/><stop offset="1" stop-color="#7FCB98"/></linearGradient>
                        <!-- Benda hanya tampak di atas celah (y &lt; 104): terlihat "masuk" ke celengan -->
                        <clipPath id="ig-clip"><rect x="-120" y="-420" width="560" height="524"/></clipPath>
                    </defs>
                    <ellipse class="pg-shadow" cx="160" cy="278" rx="104" ry="9" fill="rgba(0,0,0,.3)"/>
                    <g class="pg-in"><g class="pg">
                        <rect x="92" y="222" width="30" height="48" rx="12" fill="#E1C987"/>
                        <rect x="200" y="222" width="30" height="48" rx="12" fill="#E1C987"/>
                        <path d="M62 170c-27-4-31-27-15-35 11-5 21 4 13 13" fill="none" stroke="#D9B862" stroke-width="5" stroke-linecap="round"/>
                        <ellipse cx="160" cy="176" rx="104" ry="78" fill="url(#ig-body)" stroke="#D9B862" stroke-width="4"/>
                        <rect x="112" y="230" width="32" height="42" rx="13" fill="#F6E6B8" stroke="#D9B862" stroke-width="3"/>
                        <rect x="180" y="230" width="32" height="42" rx="13" fill="#F6E6B8" stroke="#D9B862" stroke-width="3"/>
                        <path d="M204 104 226 74 242 114Z" fill="#F0DAA0" stroke="#D9B862" stroke-width="3" stroke-linejoin="round"/>
                        <ellipse cx="266" cy="180" rx="22" ry="19" fill="#F6DDA6" stroke="#D9B862" stroke-width="3"/>
                        <ellipse cx="260" cy="180" rx="3" ry="5" fill="#B8923A"/><ellipse cx="272" cy="180" rx="3" ry="5" fill="#B8923A"/>
                        <ellipse cx="236" cy="174" rx="10" ry="6" fill="#F2B9A0" opacity=".55"/>
                        <circle class="pg-eye" cx="232" cy="152" r="5.5" fill="#14532D"/><circle cx="234" cy="150" r="1.6" fill="#fff"/>
                        <rect x="130" y="98" width="60" height="11" rx="5.5" fill="#14532D"/>
                        <circle cx="150" cy="184" r="31" fill="#166534"/>
                        <circle cx="150" cy="184" r="26" fill="none" stroke="#D9B862" stroke-width="1.6"/>
                        <text x="150" y="194" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, sans-serif" font-size="27" font-weight="800" fill="#FAF3E0">Rp</text>
                    </g></g>

                    <g clip-path="url(#ig-clip)">
                        <?php
                        // [jenis, jeda detik, x relatif terhadap celah, rupiah]
                        $drops = [
                            ['coin', .05, -10,   5000000],
                            ['coin', .50,  12,  25000000],
                            ['note', .95,   0, 120000000],
                            ['coin', 1.40, -8, 150000000],
                            ['note', 1.85,  2, 400000000],
                            ['coin', 2.30, 10, 299999999],
                        ];
                        foreach ($drops as [$kind, $delay, $dx, $amount]): ?>
                        <g class="drop drop-<?= $kind ?>" data-drop="<?= $delay ?>" data-amount="<?= $amount ?>" style="--dx:<?= $dx ?>px">
                            <g transform="translate(160 90)">
                            <?php if ($kind === 'coin'): ?>
                                <g class="coin-spin">
                                    <circle r="16" fill="url(#ig-coin)" stroke="#B8923A" stroke-width="2"/>
                                    <circle r="11.5" fill="none" stroke="#FFF3C4" stroke-width="1.2" opacity=".85"/>
                                    <text y="4.6" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, sans-serif" font-size="12" font-weight="800" fill="#8A6414">Rp</text>
                                </g>
                            <?php else: ?>
                                <g class="note-art">
                                    <rect x="-23" y="-12" width="46" height="24" rx="3.5" fill="url(#ig-note)" stroke="#2F9E5B" stroke-width="1.8"/>
                                    <circle r="6.5" fill="none" stroke="#2F9E5B" stroke-width="1.5"/>
                                    <rect x="-19" y="-8" width="7" height="3" rx="1" fill="#2F9E5B"/><rect x="12" y="5" width="7" height="3" rx="1" fill="#2F9E5B"/>
                                </g>
                            <?php endif; ?>
                            </g>
                        </g>
                        <?php endforeach; ?>
                    </g>
                </svg>
            </div>

            <div class="intro-brand">
                <p class="intro-brand-name">FidaPay</p>
                <p class="intro-brand-tag">Tabungan santri, tercatat rapi dan tepercaya.</p>
            </div>
        </div>
    </div>
    <button type="button" class="intro-skip" id="intro-skip">Lewati <span aria-hidden="true">›</span></button>
</div>
