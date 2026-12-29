<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR labels | {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="bg-white! p-6 print:p-0">
    <div class="mb-6 flex flex-wrap items-center gap-3 print:hidden">
        <button class="btn btn-primary" type="button" onclick="window.print()">Print</button>
        <a class="btn py-2" href="{{ route('inventory.qr-codes.index', ['type' => $type]) }}">Back to QR codes</a>
        <span>{{ $records->count() }} {{ Str::plural('label', $records->count()) }}</span>
    </div>
    <div class="flex flex-wrap gap-[4mm]">
        @foreach ($records as $record)
            <div class="flex w-[85mm] break-inside-avoid items-center gap-[3mm] border border-black p-[2mm] text-black">
                <div class="w-[28mm] shrink-0 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="QR code for {{ $record->code }}">{!! $codes[$record->id] !!}</div>
                <div class="min-w-0">
                    <div class="text-sm">AAIB {{ $type === 'assets' ? 'asset' : 'item' }}</div>
                    <div class="text-lg font-semibold break-words">{{ $record->code }}</div>
                    <div class="text-sm break-words">{{ $record->name }}</div>
                </div>
            </div>
        @endforeach
    </div>
</body>
</html>
