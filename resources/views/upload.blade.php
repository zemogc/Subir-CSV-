<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            Subir CSV
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="p-4 bg-green-50 border border-green-200 text-green-800 sm:rounded-lg" role="status">
                    {{ session('success') }}
                </div>
            @endif

            <div class="p-6 bg-white shadow sm:rounded-lg">
                {{-- resources/js/upload-size.js comprueba el tamaño antes de enviar: un archivo enorme
                     no se sube entero solo para que el servidor lo rechace. --}}
                <form action="{{ route('upload.csv') }}" method="POST" enctype="multipart/form-data" class="space-y-4"
                      data-max-file-bytes="{{ $maxBytes }}"
                      data-file-too-large="{{ \App\Http\Controllers\FileUploadController::FILE_TOO_LARGE_MESSAGE }}">
                    @csrf
                    <div>
                        <x-input-label for="csv_file" value="Archivo CSV (máx. 2 MB; separador coma, punto y coma o tabulación)" />
                        <input id="csv_file" type="file" name="csv_file" accept=".csv,.txt" required
                               class="mt-2 block w-full text-sm text-gray-700 border border-gray-300 rounded-md cursor-pointer">
                        <x-input-error :messages="$errors->get('csv_file')" class="mt-2" />
                        <p id="csv_file_size_error" class="mt-2 text-sm text-red-600" role="alert" hidden></p>
                    </div>
                    <x-primary-button>Subir</x-primary-button>
                </form>
            </div>

            <div class="bg-white shadow sm:rounded-lg overflow-hidden">
                <h3 class="px-6 pt-6 text-lg font-medium text-gray-900">Mis archivos</h3>

                @if ($uploads->isEmpty())
                    <p class="p-6 text-gray-500">Todavía no has subido ningún archivo.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full mt-4 text-sm text-left">
                            <thead class="bg-gray-50 text-gray-600">
                                <tr>
                                    <th class="px-6 py-3 font-medium">Archivo</th>
                                    <th class="px-6 py-3 font-medium">Filas</th>
                                    <th class="px-6 py-3 font-medium">Columnas</th>
                                    <th class="px-6 py-3 font-medium">Subido</th>
                                    <th class="px-6 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($uploads as $upload)
                                    <tr>
                                        <td class="px-6 py-3 text-gray-900">
                                            <a href="{{ route('upload.show', $upload) }}" class="text-indigo-600 hover:underline">{{ $upload->original_name }}</a>
                                        </td>
                                        <td class="px-6 py-3">{{ number_format($upload->rows) }}</td>
                                        <td class="px-6 py-3">{{ $upload->columns }}</td>
                                        <td class="px-6 py-3 text-gray-500">{{ $upload->created_at->diffForHumans() }}</td>
                                        <td class="px-6 py-3 text-right whitespace-nowrap">
                                            <a href="{{ route('upload.download', $upload) }}" class="text-gray-600 hover:underline">Descargar</a>
                                            <form action="{{ route('upload.destroy', $upload) }}" method="POST" class="inline"
                                                  onsubmit="return confirm('¿Eliminar este archivo?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="page" value="{{ $uploads->currentPage() }}">
                                                <button type="submit" class="ms-3 text-red-600 hover:underline">Eliminar</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-6 py-4">{{ $uploads->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
