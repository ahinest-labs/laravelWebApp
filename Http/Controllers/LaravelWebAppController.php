<?php

namespace LaravelWebApp\Http\Controllers;

use Illuminate\Routing\Controller;
use LaravelWebApp\Services\ManifestService;
use Throwable;

/** Sirve el manifiesto dinámico y la página sin conexión del consumidor. */
class LaravelWebAppController extends Controller
{
    public function manifestJson()
    {
        try {
            return response()->json((new ManifestService())->generate(), 200, [], JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['error' => 'No se pudo generar el manifiesto.'], 500);
        }
    }

    public function offline(){
        return view('laravelwebapp::offline');
    }
}
