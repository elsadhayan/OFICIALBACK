<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 14px; margin: 30px; }
        .header { text-align: center; margin-bottom: 24px; }
        .logo { width: 100px; height: auto; }
        .brand { font-size: 18px; font-weight: bold; margin-top: 8px; }
        .title { font-size: 16px; margin-top: 2px; }
        .section { margin-bottom: 18px; }
        .label { font-weight: bold; }
        .box { border: 1px solid #ddd; padding: 10px 12px; border-radius: 6px; }
        .footer { margin-top: 28px; text-align: center; font-size: 12px; color: gray; }
    </style>
</head>
<body>
    <div class="header">
        {{-- Asegúrate de tener el archivo en public/img/Logocasa.png --}}
        <img src="{{ public_path('img/Logocasa.png') }}" class="logo" alt="Logotipo Casa de la Cultura">
        <div class="brand">Casa de la Cultura Huitztli</div>
        <div class="title">Orden de pago por {{ $concepto }}</div>
    </div>

    <div class="section box">
        <p><span class="label">Folio:</span> {{ $pago->folio }}</p>
        <p><span class="label">Fecha de emisión:</span> {{ \Carbon\Carbon::parse($pago->fecha_emision)->format('d/m/Y') }}</p>
        @if(!empty($periodo))
            <p><span class="label">Periodo:</span> {{ $periodo }}</p>
        @endif
    </div>

    <div class="section box">
        <p>
            <span class="label">Alumno:</span>
            {{ $alumno->nombres ?? '' }} {{ $alumno->apellido_paterno ?? '' }} {{ $alumno->apellido_materno ?? '' }}
        </p>
        <p><span class="label">Tutor:</span> {{ $tutor_nombre }}</p>
        <p><span class="label">Concepto:</span> {{ $concepto }}</p>
        <p><span class="label">Descripción:</span> {{ $descripcion ?? 'Sin taller asignado' }}</p>
        <p><span class="label">Monto a pagar:</span> ${{ number_format($pago->monto, 2) }} MXN</p>
    </div>

    <div class="footer">
        Gracias por su {{ strtolower($concepto) }}. Favor de realizar el pago en la Casa de la Cultura.
    </div>
</body>
</html>
