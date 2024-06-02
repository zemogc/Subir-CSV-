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
        $path = $request->file('csv_file')->storeAs('uploads', $fileName, 'public');

        // Procesar el archivo CSV
        $file = fopen(storage_path('app/public/' . $path), 'r');
        $data = [];
        while (($row = fgetcsv($file, 1000, ",")) !== FALSE) {
            $data[] = $row;
        }
        fclose($file);

        // Manejo de datos de csv según logica de rrecepción

        return back()->with('success', 'Archivo subido y procesado correctamente.');
    }
}
