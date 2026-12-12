{{-- Recibos de una remesa: A4 vertical. --}}
@php
    $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Remesa') }} {{ $remesa->referencia }}</title>
    <style>
        @page { margin: 28mm 12mm 18mm; }
        body  { font-family: DejaVu Sans, sans-serif; font-size: 8.8pt; color: #000; }
        h1    { font-size: 12pt; margin: 0; }

        .cabecera { position: fixed; top: -23mm; left: 0; width: 100%; height: 20mm;
                    border-bottom: 0.5pt solid #ccc; }
        .pie      { position: fixed; bottom: -11mm; left: 0; width: 100%; height: 8mm;
                    border-top: 0.5pt solid #ccc; font-size: 7.5pt; color: #444; }

        .maq td { border: 0; padding: 0; vertical-align: middle; text-align: left; }
        .maq td.centro  { text-align: center; }
        .maq td.derecha { text-align: right; }

        .meta { margin-bottom: 8pt; font-size: 8pt; color: #444; }
        .meta strong { color: #000; }

        table { border-collapse: collapse; width: 100%; }
        thead { display: table-header-group; }
        th, td { padding: 3pt 4pt; }
        thead th { border-bottom: 0.6pt solid #000; }
        th.izq, td.izq { text-align: left; }
        th.der, td.der { text-align: right; }
        tbody td { border-bottom: 0.3pt solid #ccc; }
        tfoot td { border-top: 0.6pt solid #000; font-weight: bold; }
        tr.cargo td { background: #eee; font-weight: bold; }
        td.dentro { padding-left: 14pt; }
    </style>
</head>
<body>

<div class="cabecera">
    <table class="maq">
        <tr>
            <td width="25%"><img src="{{ resource_path('images/dosLago-128.png') }}" height="55"></td>
            <td class="centro" width="50%">
                <h1>{{ __('Remesa') }} {{ $remesa->referencia }}</h1>
            </td>
            <td width="25%"></td>
        </tr>
    </table>
</div>

<div class="pie">
    <table class="maq">
        <tr>
            <td>{{ config('app.name') }}</td>
            <td class="derecha">{{ now()->format('d/m/Y') }}</td>
        </tr>
    </table>
</div>

<div class="meta">
    <strong>{{ __('Fecha de cargo') }}</strong>: {{ $remesa->fecha_cargo?->format('d/m/Y') }}
    &nbsp;·&nbsp;{{ __('Cuenta') }}: {{ $remesa->cuentaBancaria?->iban }}
</div>

<table>
    <thead>
        <tr>
            <th class="izq">{{ __('Inmueble') }}</th>
            <th class="izq">{{ __('Propietario') }}</th>
            <th class="der">{{ __('Importe') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($cargos as $cargo)
            @php
                $junto = $cargo->count() > 1;
            @endphp
            @if ($junto)
                <tr class="cargo">
                    <td class="izq">{{ __('Un cargo de :count recibos', ['count' => $cargo->count()]) }}</td>
                    <td class="izq">{{ $cargo->first()->recibo?->propietario?->persona?->nombreCompleto }}</td>
                    <td class="der">{{ $fmt($cargo->sum('importe')) }}</td>
                </tr>
            @endif
            @foreach ($cargo as $linea)
                <tr>
                    <td @class(['izq', 'dentro' => $junto])>
                        {{ $linea->recibo?->inmueble?->tipoInmueble?->descripcion }}
                        {{ $linea->recibo?->inmueble?->planta }} {{ $linea->recibo?->inmueble?->puerta }}
                    </td>
                    <td class="izq">{{ $junto ? '' : $linea->recibo?->propietario?->persona?->nombreCompleto }}</td>
                    <td class="der">{{ $fmt($linea->importe) }}</td>
                </tr>
            @endforeach
        @empty
            <tr>
                <td class="izq" colspan="3">{{ __('Esta remesa no tiene recibos.') }}</td>
            </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <td class="izq" colspan="2">{{ __('Total') }}</td>
            <td class="der">{{ $fmt($total) }}</td>
        </tr>
    </tfoot>
</table>

</body>
</html>
