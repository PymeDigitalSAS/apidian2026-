@php
    $t14fecha = $date;
    $t14fechaEmision = $date;
    try {
        $t14fecha = \Carbon\Carbon::parse($date)->format('d/m/Y');
        $t14fechaEmision = !empty($time)
            ? \Carbon\Carbon::parse($date.' '.$time)->format('d/m/Y H:i:s')
            : $t14fecha;
    } catch (\Throwable $e) {
        $t14fecha = $date;
        $t14fechaEmision = trim(($date ?? '').' '.($time ?? ''));
    }

    $t14vence = null;
    if (!empty($paymentForm)) {
        $t14vence = collect($paymentForm)->first()['payment_due_date'] ?? null;
    }

    $t14dir = $request->establishment_address ?? $company->address;
    $t14tel = $request->establishment_phone ?? $company->phone;
    $t14mail = $request->establishment_email ?? $user->email;
@endphp
<table width="100%" cellpadding="0" cellspacing="0">
    <tr>
        <td style="background-color: #E7EDF2; color: #243140; padding: 14px 28px 12px 28px; border-bottom: 3px solid #243140;">
            <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                    <td style="width: 58%; vertical-align: middle; padding: 0;">
                        @if(!empty($imgLogo))
                            <img src="{{ $imgLogo }}" alt="logo" style="max-width: 180px; max-height: 56px; width: auto; height: auto;">
                            <br>
                        @endif
                        <div style="font-size: 18px; font-weight: bold; color: #1a2430; margin-top: 5px; line-height: 1.2;">{{ mb_strtoupper($user->name ?? '') }}</div>
                        <div style="font-size: 11px; color: #1a2430; margin-top: 3px; line-height: 1.4;">
                            NIT {{ $company->identification_number }}@if(!empty($company->dv))-{{ $company->dv }}@endif
                            @if(!empty(optional($company->type_regime)->name))
                                · {{ mb_strtoupper($company->type_regime->name) }}
                            @endif
                            @if(!empty($request->ivaresponsable) && $request->ivaresponsable != optional($company->type_regime)->name)
                                · {{ $request->ivaresponsable }}
                            @endif
                        </div>
                        <div style="font-size: 10px; color: #3a4654; margin-top: 2px; line-height: 1.4;">
                            {{ $t14dir }}
                            @if(optional($company->municipality)->name)
                                · {{ $company->municipality->name }}
                            @endif
                            @if($t14tel)
                                · Tel. {{ $t14tel }}
                            @endif
                            @if($t14mail)
                                · {{ $t14mail }}
                            @endif
                        </div>
                        <div style="font-size: 9px; color: #3a4654; margin-top: 2px; line-height: 1.4;">
                            Aut. DIAN {{ $resolution->resolution }}
                            @if(!empty($resolution->resolution_date)) de {{ $resolution->resolution_date }}@endif
                            · Prefijo {{ $resolution->prefix }}
                            · Rango {{ $resolution->from }} al {{ $resolution->to }}
                            @if(!empty($resolution->date_from) || !empty($resolution->date_to))
                                · Vig. {{ $resolution->date_from }} a {{ $resolution->date_to }}
                            @endif
                            @if(!empty($request->actividadeconomica))
                                · Act. econ. {{ $request->actividadeconomica }}
                            @endif
                            @if(!empty($request->tarifaica) && $request->tarifaica != '100')
                                · ICA {{ $request->tarifaica }}@if(is_numeric($request->tarifaica))*1000@endif
                            @endif
                        </div>
                    </td>
                    <td style="width: 42%; vertical-align: top; text-align: right; padding: 0;">
                        <div style="font-size: 28px; font-weight: bold; color: #1a2430; letter-spacing: 1px; line-height: 1;">FACTURA</div>
                        @if((int) ($request->type_document_id ?? 1) === 3)
                            <div style="font-size: 10px; color: #5C6B78; margin-top: 2px;">ELECTRÓNICA DE CONTINGENCIA</div>
                        @else
                            <div style="font-size: 10px; color: #5C6B78; margin-top: 2px;">ELECTRÓNICA DE VENTA</div>
                        @endif
                        <div style="font-size: 11px; color: #1a2430; text-align: right; margin-top: 8px; line-height: 1.5;">
                            <strong>FACTURA No.</strong>&nbsp;&nbsp;{{ $resolution->prefix }}{{ $request->number }}<br>
                            <strong>Emisión</strong>&nbsp;&nbsp;{{ $t14fechaEmision }}
                            @if(!empty($t14vence))
                                <br><strong>Vence</strong>&nbsp;&nbsp;{{ $t14vence }}
                            @endif
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
