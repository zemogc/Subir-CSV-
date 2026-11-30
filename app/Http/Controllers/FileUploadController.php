<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Support\CsvReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileUploadController extends Controller
{
    /** Formulario de carga y lista de los CSV del usuario. */
    public function index(Request $request): View
    {
        return view('upload', [
            'uploads' => $request->user()->uploads()->latest()->paginate(10),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        // mimes mira el contenido, no la extensión: un CSV que empieza por "ID;P" (ID;Producto,
        // ID;Pedido, ID;Paciente...) es para libmagic un SYLK (application/x-sylk, extensión
        // sylk), el formato de texto que Excel también confunde con él. Se acepta como CSV.
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt,sylk|max:2048',
        ], [
            'csv_file.required' => 'Selecciona un archivo CSV.',
            'csv_file.file' => 'Selecciona un archivo CSV.',
            'csv_file.mimes' => 'El archivo debe ser un CSV o TXT.',
            'csv_file.max' => 'El archivo supera el tamaño máximo de 2 MB.',
            // PHP descarta el archivo si supera upload_max_filesize: el mensaje por defecto
            // ("failed to upload") no le dice al usuario que el problema es el tamaño.
            'csv_file.uploaded' => 'El archivo no se pudo subir: el tamaño máximo es 2 MB.',
        ]);

        // Disco local (privado) y nombre generado por el servidor, nunca el del cliente:
        // el CSV no queda accesible por URL aunque exista storage:link.
        $file = $request->file('csv_file');
        $path = $file->store('uploads', 'local');
        $absolute = Storage::disk('local')->path($path);

        $delimiter = CsvReader::detectDelimiter($absolute);
        $summary = CsvReader::summarize($absolute, $delimiter);

        if ($summary['columns'] === 0) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['csv_file' => 'El archivo está vacío o no es un CSV válido.']);
        }

        $request->user()->uploads()->create([
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'size' => $file->getSize(),
            'delimiter' => $delimiter,
            'rows' => $summary['rows'],
            'columns' => $summary['columns'],
        ]);

        return redirect()->route('upload.form')
            ->with('success', "Archivo subido: {$summary['rows']} filas y {$summary['columns']} columnas.");
    }

    public function show(Request $request, Upload $upload): View
    {
        $this->authorizeOwner($request, $upload);

        return view('upload-show', [
            'upload' => $upload,
            'preview' => CsvReader::preview(Storage::disk('local')->path($upload->path), $upload->delimiter),
        ]);
    }

    public function download(Request $request, Upload $upload): StreamedResponse
    {
        $this->authorizeOwner($request, $upload);

        return Storage::disk('local')->download($upload->path, $upload->original_name);
    }

    public function destroy(Request $request, Upload $upload): RedirectResponse
    {
        // Borrar el registro debe funcionar aunque el archivo ya no exista.
        $this->authorizeOwner($request, $upload, needsFile: false);

        Storage::disk('local')->delete($upload->path);
        $upload->delete();

        return redirect()->route('upload.form')->with('success', 'Archivo eliminado.');
    }

    /**
     * Un usuario solo ve y descarga sus propios archivos (404 para no revelar que existen).
     * Si el CSV ya no está en disco (restauración parcial, borrado a mano) también es 404,
     * no un error 500 al leerlo o descargarlo.
     */
    private function authorizeOwner(Request $request, Upload $upload, bool $needsFile = true): void
    {
        abort_unless($upload->user_id === $request->user()->id, 404);
        abort_if($needsFile && ! Storage::disk('local')->exists($upload->path), 404);
    }
}
