<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\FeatureService;

/** Menolak akses bila fitur dimatikan Super Admin (Pengaturan), mis. 'feature:tabungan'. Berlaku untuk semua peran. */
final class FeatureMiddleware implements MiddlewareInterface
{
    private const LABELS = ['tabungan' => 'Menu Tabungan'];

    public function __construct(private string $feature)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!FeatureService::enabled($this->feature)) {
            throw new HttpException(403, (self::LABELS[$this->feature] ?? 'Fitur ini') . ' sedang dinonaktifkan oleh Super Admin.');
        }
        return $next($request);
    }
}
