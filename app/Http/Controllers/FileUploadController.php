<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileUploadController extends Controller
{
    public function upload(Request $request)
    {
        // Validar que el archivo es un CSV / de otra forma no sera aceptado.
        $request->validate([
            'csv_file' => 'required|mimes:csv,txt|max:2048',
        ]);

        // Almacenar archivo
        $fileName = time() . '-' . $request->file('csv_file')->getClientOriginalName();
        // Disco local (privado): el CSV no queda accesible por URL aunque exista storage:link.
        $path = $request->file('csv_file')->storeAs('uploads', $fileName, 'local');

        // Procesar el archivo CSV
        // Leer desde el mismo disco donde se guardó, no desde una ruta fija.
        $file = fopen(Storage::disk('local')->path($path), 'r');
        if ($file === false) {
            return back()->withErrors(['csv_file' => 'No se pudo leer el archivo subido.']);
        }
        $data = [];
        while (($row = fgetcsv($file, 1000, ",")) !== FALSE) {
            $data[] = $row;
        }
        fclose($file);

        // Manejo de datos de csv según logica de rrecepción

        return back()->with('success', 'Archivo subido y procesado correctamente.');
    }
}
