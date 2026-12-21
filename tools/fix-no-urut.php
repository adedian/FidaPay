<?php
declare(strict_types=1);

/**
 * Merapikan No. Urut santri: yang kembar atau kosong dalam satu kelas diberi nomor baru; yang sudah unik tidak diubah.
 *   php tools/fix-no-urut.php
 * Aman dijalankan ulang. Cadangkan dulu:  php tools/backup.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Models\Student;

Config::load(BASE_PATH . '/app/config');
$n = Database::transaction(static fn (): int => Student::fixUrut());
echo "Selesai: $n santri diberi nomor urut baru.\n";
