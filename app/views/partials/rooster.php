<?php
/**
 * Celengan ayam jago (menghadap kanan) — bentuk SVG dalam kanvas viewBox "0 0 320 290".
 * Dipakai animasi pembuka (partials/intro) dan panel kiri halaman login (partials/auth-visual).
 *
 * @var string $grad    id <linearGradient> badan yang didefinisikan pemanggil (mis. "ig-body")
 * @var bool   $slot    true = gambar celah koin di punggung (x 130–180, y 116–126; garis masuk koin = y 118)
 *
 * Kelas "pg-eye" pada mata dipakai untuk animasi berkedip di intro.
 */
$grad = $grad ?? 'rooster-body';
$slot = $slot ?? true;
?>
<!-- ekor: lima bulu hijau & emas -->
<path d="M84 152C64 122 62 84 80 54C94 82 104 114 106 142Z" fill="#14532D" stroke="#0E3B20" stroke-width="3" stroke-linejoin="round"/>
<path d="M74 170C40 156 16 120 22 76C46 92 72 116 90 144Z" fill="#166534" stroke="#0E3B20" stroke-width="3" stroke-linejoin="round"/>
<path d="M72 186C30 186 4 154 8 116C34 128 60 148 88 168Z" fill="#2F9E5B" stroke="#166534" stroke-width="3" stroke-linejoin="round"/>
<path d="M74 202C38 218 8 202 4 170C30 172 56 182 86 192Z" fill="#E8C25A" stroke="#B8923A" stroke-width="3" stroke-linejoin="round"/>
<path d="M62 150C48 128 40 108 42 90M56 170C40 156 28 138 24 118M50 188C36 178 24 164 20 146" fill="none" stroke="#FFF3C4" stroke-width="2" stroke-linecap="round" opacity=".55"/>

<!-- kaki -->
<g fill="none" stroke="#E0A030" stroke-linecap="round" stroke-linejoin="round">
    <path d="M140 244V268M140 268L122 275M140 268V277M140 268L158 275" stroke-width="6"/>
    <path d="M184 244V268M184 268L166 275M184 268V277M184 268L202 275" stroke-width="6"/>
</g>

<!-- leher & kepala (di belakang badan, pangkal leher tertutup badan) -->
<path d="M184 138C198 122 212 108 218 92C218 72 232 58 250 58C268 58 278 70 278 84C278 96 270 106 264 112C262 128 256 144 238 162L190 170Z" fill="#FFF3D2" stroke="#D9B862" stroke-width="4" stroke-linejoin="round"/>
<path d="M205 108q10 4 14 14M198 124q12 4 18 16M214 98q8 4 10 12" fill="none" stroke="#D9B862" stroke-width="3" stroke-linecap="round"/>

<!-- badan -->
<ellipse cx="156" cy="182" rx="94" ry="70" fill="url(#<?= e($grad) ?>)" stroke="#D9B862" stroke-width="4"/>
<path d="M176 192C196 178 224 186 234 206C218 216 192 216 176 192Z" fill="#F6E6B8" stroke="#D9B862" stroke-width="3" stroke-linejoin="round"/>
<path d="M188 199C204 198 218 201 228 207" fill="none" stroke="#D9B862" stroke-width="2.5" stroke-linecap="round"/>
<ellipse cx="112" cy="150" rx="26" ry="11" transform="rotate(-24 112 150)" fill="#fff" opacity=".4"/>

<!-- jengger, paruh, pial, mata -->
<path d="M232 63C226 46 236 36 243 46C245 31 258 30 260 45C269 41 275 54 267 65Z" fill="#D64545" stroke="#A82A2A" stroke-width="3" stroke-linejoin="round"/>
<path d="M273 74L304 85L273 97Z" fill="#F2A93B" stroke="#C9801A" stroke-width="3" stroke-linejoin="round"/>
<path d="M276 86L299 86" stroke="#C9801A" stroke-width="2.5" stroke-linecap="round"/>
<path d="M266 99C272 114 268 126 259 121C256 112 258 104 262 99Z" fill="#D64545" stroke="#A82A2A" stroke-width="3" stroke-linejoin="round"/>
<ellipse cx="252" cy="96" rx="7" ry="4.2" fill="#F2B9A0" opacity=".6"/>
<circle class="pg-eye" cx="258" cy="79" r="5.5" fill="#14532D"/><circle cx="260" cy="77" r="1.7" fill="#fff"/>

<!-- lencana Rp -->
<circle cx="150" cy="188" r="29" fill="#166534"/>
<circle cx="150" cy="188" r="24" fill="none" stroke="#D9B862" stroke-width="1.6"/>
<text x="150" y="197" text-anchor="middle" font-family="Plus Jakarta Sans, Segoe UI, sans-serif" font-size="25" font-weight="800" fill="#FAF3E0">Rp</text>
<?php if ($slot): ?>

<!-- celah koin di punggung -->
<rect x="130" y="116" width="50" height="10" rx="5" fill="#14532D"/>
<?php endif; ?>
