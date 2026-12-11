@php
    $t14m = function ($v) {
        return '$'.number_format((float) $v, 2, ',', '.');
    };
    $t14pf = isset($paymentForm) ? collect($paymentForm)->first() : null;
    $t14pfName = data_get($t14pf, 'name');
    $t14pfMethod = data_get($t14pf, 'nameMethod');
    $t14pfVence = data_get($t14pf, 'payment_due_date');
    $t14taxes = collect($request->tax_totals ?? []);
    $t14impuestos = (float) $t14taxes->sum('tax_amount');
    $t14ret = isset($withHoldingTaxTotal) ? (float) collect($withHoldingTaxTotal)->sum('tax_amount') : 0;
    $t14lmt = $request->legal_monetary_totals ?? [];
    $t14descuento = (float) ($t14lmt['allowance_total_amount'] ?? 0);
    $t14cargos = (float) ($t14lmt['charge_total_amount'] ?? 0);
    $t14subtotal = (float) ($t14lmt['line_extension_amount'] ?? 0);
    $t14total = (float) ($t14lmt['payable_amount'] ?? 0);
    $t14notas = trim((string) ($notes ?: ($request->notes ?? '')));

    $t14cliNit = optional(optional($customer)->company)->identification_number;
    $t14cliDv = $request->customer['dv'] ?? null;
    $t14cliDir = $request->customer['address'] ?? optional(optional($customer)->company)->address;
    $t14cliTel = $request->customer['phone'] ?? optional(optional($customer)->company)->phone;
    $t14cliMail = $request->customer['email'] ?? optional($customer)->email;
    $t14cliCiudad = optional(optional(optional($customer)->company)->municipality)->name;
    $t14vendedor = data_get($request, 'seller.name');

    $t14moneda = 'COP';
    try {
        if (!empty($request->idcurrency)) {
            $t14cur = \App\TypeCurrency::find($request->idcurrency);
            $t14moneda = $t14cur->code ?? ($t14cur->name ?? 'COP');
        }
    } catch (\Throwable $e) {
        $t14moneda = 'COP';
    }

    $t14soft = $request->software_manufacturer ?? [];
    $t14softNombre = data_get($t14soft, 'business_name') ?: (data_get($t14soft, 'name') ?: 'PYMEDIGITAL S.A.S');
    $t14softNit = data_get($t14soft, 'nit');
    $t14softApp = data_get($t14soft, 'software_name');
@endphp
<body>
    <div style="padding: 5mm 12mm 2mm 12mm; font-size: 11px; color: #1d2430;">
        @if(!empty($request->head_note))
            <p style="text-align: center; font-size: 9px; margin: 0 0 8px 0;">{{ $request->head_note }}</p>
        @endif

        <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom: 7mm;">
            <tr>
                <td style="width: 50%; vertical-align: top; padding-right: 14px;">
                    <div style="font-size: 13px; font-weight: bold; margin-bottom: 4px; color: #0C324A;">Datos del cliente</div>
                    <div style="font-size: 11px; line-height: 1.5; color: #1a2430;">
                        <strong>{{ optional($customer)->name }}</strong><br>
                        @if(!empty($t14cliNit))
                            {{ $t14cliNit }}{{ !empty($t14cliDv) ? '-'.$t14cliDv : '' }}<br>
                        @endif
                        @if(!empty($t14cliDir))
                            {{ $t14cliDir }}<br>
                        @endif
                        @if(!empty($t14cliCiudad))
                            {{ $t14cliCiudad }}<br>
                        @endif
                        @if(!empty($t14cliTel))
                            {{ $t14cliTel }}<br>
                        @endif
                        @if(!empty($t14cliMail))
                            {{ $t14cliMail }}
                        @endif
                    </div>
                </td>
                <td style="width: 50%; vertical-align: top; padding-left: 14px;">
                    <div style="font-size: 13px; font-weight: bold; margin-bottom: 4px; color: #0C324A;">Datos del emisor</div>
                    <div style="font-size: 11px; line-height: 1.5; color: #1a2430;">
                        <strong>{{ $user->name }}</strong><br>
                        NIT {{ $company->identification_number }}-{{ $company->dv }}<br>
                        {{ $request->establishment_address ?? $company->address }}<br>
                        @if(optional($company->municipality)->name)
                            {{ $company->municipality->name }}<br>
                        @endif
                        @php
                            $t14emiTel = $request->establishment_phone ?? $company->phone;
                            $t14emiMail = $request->establishment_email ?? $user->email;
                        @endphp
                        @if(!empty($t14emiTel))
                            {{ $t14emiTel }}<br>
                        @endif
                        @if(!empty($t14emiMail))
                            {{ $t14emiMail }}<br>
                        @endif
                        @include('pdfs.invoice._datos')
                    </div>
                </td>
            </tr>
        </table>

        <table width="100%" cellpadding="7" cellspacing="0" style="border-collapse: collapse; font-size: 11px;">
            <thead>
                <tr>
                    <td style="background-color: #26323E; color: #ffffff; font-weight: bold; font-size: 10px;">PRODUCTO/SERVICIO</td>
                    <td style="background-color: #26323E; color: #ffffff; font-weight: bold; font-size: 10px; text-align: right; width: 18%;">PRECIO</td>
                    <td style="background-color: #26323E; color: #ffffff; font-weight: bold; font-size: 10px; text-align: center; width: 14%;">UNIDAD</td>
                    <td style="background-color: #26323E; color: #ffffff; font-weight: bold; font-size: 10px; text-align: right; width: 18%;">TOTAL</td>
                </tr>
            </thead>
            <tbody>
                @foreach($request->invoice_lines ?? [] as $linea)
                    @php
                        $t14fondo = $loop->iteration % 2 === 1 ? '#DBE5EB' : '#F7F7F7';
                        $t14cant = (float) ($linea['invoiced_quantity'] ?? 0);
                        $t14cantTxt = rtrim(rtrim(number_format($t14cant, 2, ',', '.'), '0'), ',');
                    @endphp
                    <tr>
                        <td bgcolor="{{ $t14fondo }}" style="background-color: {{ $t14fondo }}; vertical-align: top;">
                            {{ $linea['description'] ?? '' }}
                            @if(!empty($linea['notes']))
                                <br><span style="font-size: 9px; color: #5c6570;">{{ $linea['notes'] }}</span>
                            @endif
                        </td>
                        <td bgcolor="{{ $t14fondo }}" style="background-color: {{ $t14fondo }}; text-align: right; vertical-align: top;">{{ $t14m($linea['price_amount'] ?? 0) }}</td>
                        <td bgcolor="{{ $t14fondo }}" style="background-color: {{ $t14fondo }}; text-align: center; vertical-align: top;">{{ $t14cantTxt }}</td>
                        <td bgcolor="{{ $t14fondo }}" style="background-color: {{ $t14fondo }}; text-align: right; vertical-align: top;">{{ $t14m($linea['line_extension_amount'] ?? 0) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table width="100%" cellpadding="0" cellspacing="0" style="margin-top: 7mm;">
            <tr>
                <td style="width: 38%; vertical-align: top; padding-right: 12px;">
                    <div style="font-size: 13px; font-weight: bold; margin-bottom: 4px; color: #0C324A;">Método de pago</div>
                    @if($t14pf)
                        <div style="font-size: 11px; line-height: 1.5;">
                            <strong>{{ $t14pfName }}</strong>
                            @if(!empty($t14pfMethod))
                                <br>{{ $t14pfMethod }}
                            @endif
                            @if(!empty($t14pfVence))
                                <br>Vence: {{ $t14pfVence }}
                            @endif
                        </div>
                    @endif
                    <div style="font-size: 11px; line-height: 1.5; margin-top: 4px;">
                        Moneda: {{ $t14moneda }}
                        @if(!empty($t14vendedor))
                            <br>Atendido por: {{ $t14vendedor }}
                        @endif
                    </div>
                    @if($t14notas !== '')
                        <div style="font-size: 13px; font-weight: bold; margin: 10px 0 4px 0; color: #0C324A;">Observaciones</div>
                        <div style="font-size: 10px; line-height: 1.4; color: #1a2430;">{{ $t14notas }}</div>
                    @endif
                    @if(!empty($request->foot_note))
                        <div style="font-size: 9px; margin-top: 6px; color: #5c6570;">{{ $request->foot_note }}</div>
                    @endif
                </td>
                <td style="width: 24%; vertical-align: top; text-align: center; padding: 0 8px;">
                    @if(!empty($imageQr))
                        <img src="{{ $imageQr }}" alt="QR" style="width: 118px; height: 118px; border: 1px solid #c5d0da; padding: 5px; background: #ffffff;">
                    @endif
                </td>
                <td style="width: 38%; vertical-align: top;">
                    <table width="100%" cellpadding="4" cellspacing="0" style="font-size: 11px;">
                        <tr>
                            <td style="font-weight: bold;">SUBTOTAL</td>
                            <td style="text-align: right;">{{ $t14m($t14subtotal) }}</td>
                        </tr>
                        @if($t14descuento > 0)
                            <tr>
                                <td style="font-weight: bold;">DESCUENTOS</td>
                                <td style="text-align: right;">-{{ $t14m($t14descuento) }}</td>
                            </tr>
                        @endif
                        @if($t14cargos > 0)
                            <tr>
                                <td style="font-weight: bold;">CARGOS</td>
                                <td style="text-align: right;">{{ $t14m($t14cargos) }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td style="font-weight: bold; border-bottom: 1.5px solid #0C324A; padding-bottom: 6px;">IMPUESTOS</td>
                            <td style="text-align: right; border-bottom: 1.5px solid #0C324A; padding-bottom: 6px;">{{ $t14m($t14impuestos) }}</td>
                        </tr>
                        @if($t14ret > 0)
                            <tr>
                                <td style="font-weight: bold;">RETENCIONES</td>
                                <td style="text-align: right;">-{{ $t14m($t14ret) }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td style="font-size: 14px; font-weight: bold; color: #0C324A; padding-top: 6px;">TOTAL</td>
                            <td style="font-size: 14px; font-weight: bold; color: #0C324A; text-align: right; padding-top: 6px;">{{ $t14m($t14total) }}</td>
                        </tr>
                    </table>
                    @if(!empty($firma_facturacion))
                        <div style="text-align: right; margin-top: 10px;">
                            <img src="{{ $firma_facturacion }}" alt="firma" style="max-width: 150px; max-height: 55px;">
                            <div style="font-size: 9px;">{{ $user->name }}</div>
                        </div>
                    @endif
                </td>
            </tr>
        </table>

        @inject('VariosGrafica', 'App\Custom\NumberSpellOut')
        @php
            $t14montoLetras = (float) $t14total;
            if (isset($request->previous_balance)) {
                $t14montoLetras += (float) $request->previous_balance;
            }
            if (isset($TotalRetenciones)) {
                $t14montoLetras -= (float) $TotalRetenciones;
            } elseif ($t14ret > 0) {
                $t14montoLetras -= $t14ret;
            }
        @endphp
        <p style="font-size: 10px; margin: 8px 0 2px 0;">
            <strong>SON</strong>: {{ $VariosGrafica->convertir(round($t14montoLetras, 2), $request->idcurrency ?? null) }} M/CTE.
        </p>

        <div style="font-size: 8px; color: #5c6570; margin-top: 4px; line-height: 1.35;">
            Proveedor tecnológico / software: {{ $t14softNombre }}
            @if(!empty($t14softNit))
                · Nit {{ $t14softNit }}
            @endif
            @if(!empty($t14softApp))
                · {{ $t14softApp }}
            @endif
        </div>
    </div>
</body>
