<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Support\CsvReader;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileUploadController extends Controller
{
    /** Tamaño máximo de un CSV, en KB (regla `max` de la validación). */
    public const MAX_KILOBYTES = 2048;

    /**
     * Mensaje para un archivo demasiado grande cuando no llega a la validación: PHP lo
     * descartó (upload_max_filesize), la petición supera post_max_size (bootstrap/app.php)
     * o el navegador lo detecta antes de enviarlo (resources/js/upload-size.js).
     */
    public const FILE_TOO_LARGE_MESSAGE = 'El archivo no se pudo subir: el tamaño máximo es 2 MB.';

    public const EMPTY_FILE_MESSAGE = 'El archivo está vacío o no es un CSV válido.';

    /** Formulario de carga y lista de los CSV del usuario. */
    public function index(Request $request): View
    {
        return view('upload', [
            // created_at tiene resolución de segundos: sin desempate por id, dos cargas del
            // mismo segundo salen de la más vieja a la más nueva y las páginas no son estables.
            'uploads' => $request->user()->uploads()->latest()->latest('id')->paginate(10),
            'maxBytes' => self::MAX_KILOBYTES * 1024,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            // Un archivo de 0 bytes es application/x-empty, sin extensión: mimes lo rechazaba
            // como "no es un CSV o TXT". bail: se avisa que está vacío y no se sigue validando.
            'csv_file' => ['bail', 'required', 'file', function (string $attribute, UploadedFile $file, Closure $fail) {
                if ($file->getSize() === 0) {
                    $fail(self::EMPTY_FILE_MESSAGE);
                }
            }, 'mimes:csv,txt', 'max:'.self::MAX_KILOBYTES],
        ], [
            'csv_file.required' => 'Selecciona un archivo CSV.',
            'csv_file.file' => 'Selecciona un archivo CSV.',
            'csv_file.mimes' => 'El archivo debe ser un CSV o TXT.',
            'csv_file.max' => 'El archivo supera el tamaño máximo de 2 MB.',
            // PHP descarta el archivo si supera upload_max_filesize: el mensaje por defecto
            // ("failed to upload") no le dice al usuario que el problema es el tamaño.
            'csv_file.uploaded' => self::FILE_TOO_LARGE_MESSAGE,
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

            return back()->withErrors(['csv_file' => self::EMPTY_FILE_MESSAGE]);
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

        $name = $upload->original_name;

        return Storage::disk('local')->download($upload->path, $name, [
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT, $name, self::asciiFallbackName($name)
            ),
        ]);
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
     * Nombre ASCII para el parámetro `filename` (el nombre real va en `filename*`).
     * El de Laravel (Str::ascii) queda vacío con emojis, hebreo o chino; sin extensión,
     * Symfony usa entonces el nombre original como respaldo y lanza una excepción (500),
     * y con extensión el respaldo es solo ".csv". Aquí se usa "archivo" en esos casos.
     */
    private static function asciiFallbackName(string $name): string
    {
        $ascii = trim((string) preg_replace('/[^\x20-\x7e]|[%\/\\\\]/', '', Str::ascii($name)));

        if (pathinfo($ascii, PATHINFO_FILENAME) === '') {
            $extension = pathinfo($ascii, PATHINFO_EXTENSION);

            return 'archivo.'.($extension !== '' ? $extension : 'csv');
        }

        return $ascii;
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
