<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\Response;

class PwaController extends Controller
{
    public function manifest(): Response
    {
        $startPath = $this->posPath();
        $scope = $startPath.'/';

        return response()->json([
            'id' => $scope,
            'name' => 'HiFive POS',
            'short_name' => 'HiFive POS',
            'description' => 'HiFive Hardware & Construction Supplies point of sale',
            'start_url' => $scope,
            'scope' => $scope,
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#f8fafc',
            'theme_color' => '#111827',
            'categories' => ['business', 'shopping', 'productivity'],
            'prefer_related_applications' => false,
            'icons' => [
                [
                    'src' => $this->assetPath('pwa-icons/pos-192.png'),
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $this->assetPath('pwa-icons/pos-512.png'),
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $this->assetPath('pwa-icons/pos-maskable-512.png'),
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any maskable',
                ],
            ],
            'screenshots' => [
                [
                    'src' => $this->assetPath('pwa-icons/pos-screenshot-wide.png'),
                    'sizes' => '1280x720',
                    'type' => 'image/png',
                    'form_factor' => 'wide',
                    'label' => 'HiFive POS desktop view',
                ],
                [
                    'src' => $this->assetPath('pwa-icons/pos-screenshot-narrow.png'),
                    'sizes' => '750x1334',
                    'type' => 'image/png',
                    'form_factor' => 'narrow',
                    'label' => 'HiFive POS mobile view',
                ],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    public function serviceWorker(): Response
    {
        $source = resource_path('js/pos-service-worker.js');

        if (! is_file($source)) {
            abort(404);
        }

        $scope = $this->posPath().'/';

        return response(file_get_contents($source), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => $scope,
        ]);
    }

    private function posPath(): string
    {
        $path = parse_url(route('pos.index', [], false), PHP_URL_PATH) ?: '/pos';

        return rtrim($path, '/') ?: '/pos';
    }

    private function assetPath(string $path): string
    {
        $base = rtrim(request()->getBaseUrl(), '/');

        return $base.'/'.ltrim($path, '/');
    }
}