{{-- Fichas de propietarios: A4 vertical, media hoja por inmueble, con la línea de corte
     entre las dos mitades. Si uno no cabe en media hoja, crece y el siguiente pasa a la
     hoja de después, sin partirse entre dos mitades. --}}
@php
    $num = fn ($v, $dec) => rtrim(rtrim(number_format((float) $v, $dec, ',', '.'), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Fichas de propietarios') }}</title>
    <style>
        @page { margin: 0; }
        body  { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #000; }

        .ficha { min-height: 128mm; padding: 10mm 14mm; border-bottom: 0.4pt dashed #999;
                 page-break-inside: avoid; }

        table { border-collapse: collapse; width: 100%; }
        td    { padding: 0; vertical-align: top; text-align: left; }
        td.der { text-align: right; }

        .cabecera td { font-size: 7.5pt; color: #555; padding-bottom: 2mm; border-bottom: 0.4pt solid #ccc; }

        h1 { font-size: 15pt; margin: 4mm 0 0; }
        h1 .datos { font-size: 9pt; font-weight: normal; color: #444; }

        h2 { font-size: 8pt; text-transform: uppercase; color: #555; margin: 5mm 0 1.5mm;
             border-bottom: 0.4pt solid #ccc; padding-bottom: 0.8mm; }

        .propietario td { padding-top: 1.5mm; }
        .propietario .nombre { font-weight: bold; }
        .contactos td { font-size: 8.5pt; color: #333; padding-bottom: 0.5mm; }
        .etiqueta { color: #777; }

        .iban { font-family: DejaVu Sans Mono, monospace; font-size: 10.5pt; font-weight: bold; }
        .linea { margin-top: 1mm; }
        .aviso { color: #b45309; }
    </style>
</head>
<body>

@forelse ($fichas as $ficha)
    <div class="ficha">
        <table class="cabecera">
            <tr>
                <td>{{ $comunidad }}</td>
                <td class="der">{{ __('Fichas de propietarios') }} · {{ now()->format('d/m/Y') }}</td>
            </tr>
        </table>

        <h1>
            {{ $ficha['piso'] }}
            <span class="datos">
                &nbsp;{{ $ficha['tipo'] }} · {{ __('Coeficiente') }} {{ number_format($ficha['coeficiente'], 3, ',', '.') }} %
            </span>
        </h1>

        <h2>{{ __('Propietarios') }}</h2>
        <table>
            @forelse ($ficha['propietarios'] as $propietario)
                <tr class="propietario">
                    <td class="nombre">{{ $propietario['nombre'] }}</td>
                    <td width="32%">{{ $propietario['documento'] }}</td>
                    <td class="der" width="12%">{{ $num($propietario['cuota'], 2) }} %</td>
                </tr>
                <tr class="contactos">
                    <td colspan="3">
                        @forelse ($propietario['contactos'] as $contacto)
                            @if (! $loop->first) &nbsp;·&nbsp; @endif
                            <span class="etiqueta">{{ $contacto['tipo'] }}</span> {{ $contacto['valor'] }}
                        @empty
                            <span class="aviso">{{ __('Sin contactos') }}</span>
                        @endforelse
                    </td>
                </tr>
            @empty
                <tr><td class="aviso">{{ __('Sin propietarios') }}</td></tr>
            @endforelse
        </table>

        <h2>{{ __('Cuenta bancaria') }}</h2>
        @if ($ficha['cuenta'])
            <div class="iban">{{ $ficha['cuenta']['iban'] }}</div>
            <div class="linea">
                {{ $ficha['cuenta']['entidad'] }}
                @if ($ficha['cuenta']['titular'])
                    &nbsp;·&nbsp;<span class="etiqueta">{{ __('Titular') }}</span> {{ $ficha['cuenta']['titular'] }}
                @endif
            </div>
            <div class="linea">
                <span class="etiqueta">{{ __('Mandato SEPA') }}</span> {{ $ficha['cuenta']['mandato'] }}
                @if ($ficha['cuenta']['firma'])
                    &nbsp;·&nbsp;<span class="etiqueta">{{ __('Firmado') }}</span> {{ $ficha['cuenta']['firma'] }}
                @endif
            </div>
        @else
            <div class="aviso">{{ __('Sin cuenta con mandato SEPA') }}</div>
        @endif
        <div class="linea">
            <span class="etiqueta">{{ __('Forma de pago') }}</span>
            @if ($ficha['formaDePago'])
                {{ $ficha['formaDePago'] }}
            @else
                <span class="aviso">{{ __('Sin asignar') }}</span>
            @endif
        </div>
    </div>
@empty
    <div class="ficha">{{ __('No hay inmuebles.') }}</div>
@endforelse

</body>
</html>
