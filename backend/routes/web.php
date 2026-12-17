<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Response;
use Illuminate\Http\Request;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/docs', function () {
    return view('swagger');
});

Route::get('/docs/openapi.yaml', function (Request $request) {
    // A user who pastes the machine-readable source URL into a browser should
    // land on the visual documentation instead of being left with a raw YAML
    // download. Swagger UI and code generators request the same URL with a
    // non-HTML Accept header, so they continue to receive the source document.
    // `download=1`/`raw=1` provide an explicit escape hatch for browser users
    // who intentionally need the source file.
    $accept = strtolower((string) $request->header('Accept', ''));
    $isHtmlNavigation = str_contains($accept, 'text/html');
    $forceSource = $request->boolean('download') || $request->boolean('raw');

    if ($isHtmlNavigation && ! $forceSource) {
        return redirect('/docs');
    }

    $path = realpath(base_path('../openapi.yaml'));
    abort_unless($path && is_file($path), 404);

    return Response::make(file_get_contents($path), 200, [
        'Content-Type' => 'application/yaml; charset=UTF-8',
        // This is a machine-readable source for Swagger/code generators. A
        // direct browser visit should download it instead of presenting raw
        // YAML as the user-facing documentation page.
        'Content-Disposition' => 'attachment; filename="apizes-openapi.yaml"',
        'X-Robots-Tag' => 'noindex, nofollow',
        'Cache-Control' => 'public, max-age=300',
    ]);
});
