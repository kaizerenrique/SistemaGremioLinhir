<?php

namespace App\Http\Controllers;

use App\Models\Edificio;
use App\Models\Propiedades;
use App\Services\Cofres\CofreAccess;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CofreImageController extends Controller
{
    public function propertyMap(Propiedades $property): BinaryFileResponse
    {
        abort_unless(app(CofreAccess::class)->allows(auth()->user()), 403);

        return $this->privateImage($property->map_image_path);
    }

    public function buildingMap(Edificio $building): BinaryFileResponse
    {
        abort_unless(app(CofreAccess::class)->allows(auth()->user()), 403);

        return $this->privateImage($building->chest_map_image_path);
    }

    public function apiPropertyMap(Propiedades $property): BinaryFileResponse
    {
        abort_unless($property->is_active, 404);

        return $this->privateImage($property->map_image_path);
    }

    public function apiBuildingMap(Edificio $building): BinaryFileResponse
    {
        abort_unless($building->activo && $building->property?->is_active, 404);

        return $this->privateImage($building->chest_map_image_path);
    }

    private function privateImage(?string $path): BinaryFileResponse
    {
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        $response = response()->file(Storage::disk('local')->path($path));
        $response->setPrivate();
        $response->setMaxAge(0);
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('must-revalidate');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive, nosnippet');

        return $response;
    }
}
