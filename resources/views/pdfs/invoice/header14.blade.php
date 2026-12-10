@php
    $t14fecha = $date;
    try {
        $t14fecha = \Carbon\Carbon::parse($date)->format('d/m/Y');
    } catch (\Throwable $e) {
        $t14fecha = $date;
    }
@endphp
<table width="100%" cellpadding="0" cellspacing="0">
    <tr>
        <td style="background-color: #E7EDF2; color: #243140; padding: 16px 28px 16px 28px; border-bottom: 4px solid #243140;">
            <table width="100%" cellpadding="0" cellspacing="0">
                <tr>
                    <td style="width: 58%; vertical-align: middle; padding: 0;">
                        @if(!empty($imgLogo))
                            <img src="{{ $imgLogo }}" alt="logo" style="max-width: 200px; max-height: 64px; width: auto; height: auto;">
                            <br>
                        @endif
                        <div style="font-size: 20px; font-weight: bold; color: #1a2430; margin-top: 6px; line-height: 1.2;">{{ mb_strtoupper($user->name ?? '') }}</div>
                        <div style="font-size: 12px; color: #1a2430; margin-top: 4px; line-height: 1.45;">
                            NIT {{ $company->identification_number }}-{{ $company->dv }}
                            @if(!empty(optional($company->type_regime)->name))
                                · {{ mb_strtoupper($company->type_regime->name) }}
                            @endif
                        </div>
                        <div style="font-size: 11px; color: #3a4654; margin-top: 2px; line-height: 1.4;">
                            {{ $company->address }}
                            @if(optional($company->municipality)->name)
                                · {{ $company->municipality->name }}
                            @endif
                            @if(!empty($company->phone))
                                · Tel. {{ $company->phone }}
                            @endif
                        </div>
                    </td>
                    <td style="width: 42%; vertical-align: top; text-align: right; padding: 0;">
                        <div style="font-size: 30px; font-weight: bold; color: #1a2430; letter-spacing: 1px; line-height: 1;">FACTURA</div>
                        @if((int) ($request->type_document_id ?? 1) === 3)
                            <div style="font-size: 11px; color: #3a4654; margin-top: 2px;">DE CONTINGENCIA</div>
                        @endif
                        <div style="font-size: 12px; color: #1a2430; text-align: right; margin-top: 8px; line-height: 1.55;">
                            <strong>FACTURA No.</strong>&nbsp;&nbsp;{{ $resolution->prefix }}{{ $request->number }}<br>
                            <strong>FECHA</strong>&nbsp;&nbsp;{{ $t14fecha }}
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
