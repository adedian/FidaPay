<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Level;

/**
 * Tangga kelas: menentukan kelas tujuan saat "Naik" dan kapan santri lulus. Aturan tiap jenjang dibaca dari Master Jenjang
 * (App\Models\Level):
 *
 *   "angka" (mis. SD 1..6): "1A".."5A" -> kelas berikutnya dengan rombel yang sama ("1A" -> "2A", "3B" -> "4B").
 *                           Rombel yang sah diatur di Master Jenjang (mis. A, B, C); kosong = bebas (sampai 3 huruf).
 *                           Kelas terakhir + Naik -> jenjang berikutnya (kelas 1, rombel A) atau LULUS bila tidak ada.
 *   "label" (mis. TK):      "TK A" -> "TK B"; kelas terakhir + Naik -> kelas pertama jenjang berikutnya atau LULUS.
 *
 * Kelas yang formatnya tidak dikenali tidak dapat dinaikkan otomatis (tetap bisa diubah manual di Data Santri).
 */
final class ClassLadder
{
    /** Tangga kelas bawaan sebelum Master Jenjang dikenal: SD berhenti di kelas 6. */
    public const LAST_SD_LEVEL = 6;

    /**
     * Posisi kelas pada tangga jenjangnya.
     * @return array{kind:string, index:int, suffix:string, label:string}|null  index berbasis 1; label = nama tingkat ("4" atau "TK A")
     */
    public static function parse(string $jenjang, string $kelas): ?array
    {
        $level = Level::find($jenjang);
        return $level === null ? null : self::parseWith($level, $kelas);
    }

    /** Seperti parse(), tetapi terhadap aturan jenjang yang diberikan (dipakai Master Jenjang untuk memeriksa aturan baru). */
    public static function parseWith(array $level, string $kelas): ?array
    {
        $kelas = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $kelas)));
        if ($level['kind'] === 'angka') {
            if (!preg_match('/^(\d{1,2})\s*([A-Z]{0,3})$/', $kelas, $m)) {
                return null;
            }
            $n = (int) $m[1];
            if ($n < 1 || $n > $level['count']) {
                return null;
            }
            $sections = $level['sections'] ?? [];
            if ($sections !== [] && !in_array($m[2], $sections, true)) {
                return null;
            }
            return ['kind' => 'angka', 'index' => $n, 'suffix' => $m[2], 'label' => (string) $n];
        }
        $key = str_replace(' ', '', $kelas);
        foreach ($level['labels'] as $i => $label) {
            if (str_replace(' ', '', $label) === $key) {
                return ['kind' => 'label', 'index' => $i + 1, 'suffix' => '', 'label' => $label];
            }
        }
        return null;
    }

    /** Nama kelas pada tingkat tertentu di sebuah jenjang (rombel untuk jenjang bernomor). */
    private static function classAt(array $level, int $index, string $suffix): string
    {
        return $level['kind'] === 'angka' ? $index . $suffix : $level['labels'][$index - 1];
    }

    /**
     * Tujuan bila santri NAIK.
     * @return array{type:'naik',jenjang:string,kelas:string}|array{type:'lulus'}|null  null = tidak dapat ditentukan
     */
    public static function next(string $jenjang, string $kelas): ?array
    {
        $p = self::parse($jenjang, $kelas);
        if ($p === null) {
            return null;
        }
        $level = Level::all()[$jenjang];
        if ($p['index'] < $level['count']) {
            return ['type' => 'naik', 'jenjang' => $jenjang, 'kelas' => self::classAt($level, $p['index'] + 1, $p['suffix'])];
        }
        // kelas terakhir jenjang ini
        $to = $level['next_code'] !== null ? Level::find($level['next_code']) : null;
        if ($to === null || $to['count'] < 1) {
            return ['type' => 'lulus'];
        }
        return ['type' => 'naik', 'jenjang' => $to['code'], 'kelas' => self::classAt($to, 1, $to['kind'] === 'angka' ? ($to['sections'][0] ?? 'A') : '')];
    }

    /**
     * Validasi kelas tujuan yang diisi pengguna terhadap tangga kelas (tidak boleh lompat/mundur/ganti jenjang sembarangan).
     * @return string|null pesan galat, null bila sah
     */
    public static function checkTarget(string $jenjang, string $kelas, string $targetJenjang, string $targetKelas): ?string
    {
        $next = self::next($jenjang, $kelas);
        if ($next === null || $next['type'] !== 'naik') {
            return 'Kelas ini tidak memiliki kelas tujuan.';
        }
        if ($targetJenjang !== $next['jenjang']) {
            return 'Jenjang tujuan harus ' . $next['jenjang'] . '.';
        }
        $want = self::parse($next['jenjang'], $next['kelas']);
        $got  = self::parse($targetJenjang, mb_strtoupper(trim($targetKelas)));
        if ($want === null || $got === null || $got['index'] !== $want['index']) {
            return 'Kelas tujuan harus tingkat ' . ($want['label'] ?? $next['kelas']) . ' (mis. ' . $next['kelas'] . ').';
        }
        return null;
    }

    /** Format "TA 2025/2026": label untuk tahun mulai tertentu. */
    public static function yearLabel(int $startYear): string
    {
        return $startYear . '/' . ($startYear + 1);
    }

    /** Tahun mulai tahun ajaran asal bawaan bila belum ada tahun ajaran aktif di Master: yang baru berakhir/akan berakhir. */
    public static function defaultFromStart(?\DateTimeImmutable $today = null): int
    {
        $today = $today ?? new \DateTimeImmutable('today');
        return (int) $today->format('Y') - 1;
    }

    /** @return int|null tahun mulai bila label sah ("2025/2026"), selain itu null */
    public static function parseYear(string $label): ?int
    {
        if (!preg_match('/^(\d{4})\/(\d{4})$/', $label, $m) || (int) $m[2] !== (int) $m[1] + 1) {
            return null;
        }
        $start = (int) $m[1];
        return ($start >= 2000 && $start <= (int) date('Y') + 2) ? $start : null;
    }
}
