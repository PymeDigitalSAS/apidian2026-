<table width="100%" cellpadding="0" cellspacing="0">
    <tr>
        <td style="background-color: #0C324A; color: #ffffff; padding: 12px 28px; text-align: center; vertical-align: middle;">
            <div style="font-size: 11px; font-weight: bold;">{{ $user->email ?? $company->phone }}</div>
            <div style="font-size: 9px; color: #e8eef3; margin-top: 3px; line-height: 1.45;">
                Resolución {{ $resolution->resolution }}
                @if(!empty($resolution->resolution_date)) de {{ $resolution->resolution_date }} @endif
                · Prefijo {{ $resolution->prefix }} · Rango {{ $resolution->from }} al {{ $resolution->to }}
                @if(!empty($cufecude))
                    <br>{{ ((int) ($request->type_document_id ?? 1) === 3) ? 'CUDE' : 'CUFE' }}: {{ $cufecude }}
                @endif
            </div>
        </td>
    </tr>
</table>
