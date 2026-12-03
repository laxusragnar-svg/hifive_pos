<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\Response;

class PwaController extends Controller
{
    public function manifest(): Response
    {
        $startPath = $this->posPath();

        return response()->json([
            'id' => $startPath,
            'name' => 'HiFive POS',
            'short_name' => 'HiFive POS',
            'description' => 'HiFive Hardware & Construction Supplies point of sale',
            'start_url' => $startPath,
            'scope' => $startPath.'/',
            'display' => 'standalone',
            'orientation' => 'any',
            'background_color' => '#f8fafc',
            'theme_color' => '#111827',
            'categories' => ['business', 'shopping', 'productivity'],
            'icons' => [
                [
                    'src' => $this->assetPath('icons/pos-192.png'),
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $this->assetPath('icons/pos-512.png'),
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any',
                ],
                [
                    'src' => $this->assetPath('icons/pos-maskable-512.png'),
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'maskable',
                ],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function serviceWorker(): Response
    {
        $source = resource_path('js/pos-service-worker.js');

        if (! is_file($source)) {
            abort(404);
        }

        return response(file_get_contents($source), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => $this->posPath().'/',
        ]);
    }

    private function posPath(): string
    {
        $path = parse_url(route('pos.index'), PHP_URL_PATH) ?: '/pos';

        return rtrim($path, '/') ?: '/pos';
    }

    private function assetPath(string $path): string
    {
        $resolved = parse_url(asset($path), PHP_URL_PATH);

        return $resolved ?: '/'.$path;
    }
}
