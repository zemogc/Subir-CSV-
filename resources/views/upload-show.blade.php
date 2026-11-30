<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $upload->original_name }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <p class="text-sm text-gray-600">
                {{ number_format($upload->rows) }} filas · {{ $upload->columns }} columnas ·
                {{ number_format($upload->size / 1024, 1) }} KB.
                @if ($upload->rows > count($preview['rows']))
                    Vista previa de las primeras {{ count($preview['rows']) }} filas.
                @endif
                @if ($preview['columns'] > count($preview['header']))
                    Se muestran las primeras {{ count($preview['header']) }} de {{ number_format($preview['columns']) }} columnas.
                @endif
            </p>

            <div class="bg-white shadow sm:rounded-lg overflow-x-auto">
                <table class="min-w-full text-sm text-left">
                    <thead class="bg-gray-50 text-gray-600">
                        <tr>
                            @foreach ($preview['header'] as $cell)
                                <th class="px-4 py-2 font-medium whitespace-nowrap">{{ $cell }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($preview['rows'] as $row)
                            <tr>
                                @foreach ($row as $cell)
                                    <td class="px-4 py-2 whitespace-nowrap">{{ $cell }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td class="px-4 py-3 text-gray-500">El archivo solo tiene la cabecera.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <a href="{{ route('upload.form') }}" class="text-indigo-600 hover:underline text-sm">← Volver a mis archivos</a>
        </div>
    </div>
</x-app-layout>
