@unless(!empty($omitPageHeader))
<header class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h2>{{ $company->user->name }} - {{ $company->identification_number }}</h2>
        <div class="page-header-meta">
            <span class="text-muted">Seleccione el tipo de documento</span>
            @if(isset($company))
                @if(isset($type))
                    @include('company.production._environment_badge', ['company' => $company, 'type' => $type])
                @else
                    {{-- Listado mixto (todos los tipos): un badge por tipo, porque cada uno
                         tiene su propia columna de ambiente y su propia URL de envio. --}}
                    @foreach(['invoice' => 'Facturas', 'pos' => 'POS', 'support' => 'Soporte'] as $envTabType => $envTabLabel)
                        @include('company.production._environment_badge', ['company' => $company, 'type' => $envTabType, 'label' => $envTabLabel])
                    @endforeach
                @endif
            @endif
        </div>
    </div>
    <div class="page-header-actions d-flex flex-wrap align-items-center gap-2">
        <a href="{{ route('home') }}" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left me-2"></i> Volver
        </a>
        @if(isset($type) && $type == 'invoice')
            <button class="btn btn-primary btn-sm text-white ml-2" data-toggle="modal" data-target="#excelModal">
                <i class="fas fa-upload mr-2"></i>Subida Masiva
            </button>
        @endif
    </div>
</header>
@endunless

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        {{ session('success') }}
        <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        {{ session('error') }}
        <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
    </div>
@endif

@php
    // dd($resolution_credit_notes);

    // Filtro de documentos (Factura / Soporte / POS comparten esta vista). La barra de
    // búsqueda reutilizable vive en partials/search/bar. Acá solo se arma la lista de
    // campos (los tipos de documento dependen de la vista) y se calculan un par de
    // variables para el mensaje del estado vacío.
    $sp = (isset($type) && $type) ? $type.'_' : '';
    $searchField = request($sp.'search_field', 'number');
    $searchTerm  = request($sp.'search');
    $searchTo    = request($sp.'search_to');
    $hasSearch   = filled($searchTerm) || ($searchField === 'date' && filled($searchTo));
    $totalDocs   = method_exists($documents, 'total') ? $documents->total() : $documents->count();

    $typeIdsByView = ['invoice' => [1,2,3,4,5], 'support' => [11,13], 'pos' => [15,16,19,20,22,25,26]];
    $tIds  = (isset($type) && isset($typeIdsByView[$type])) ? $typeIdsByView[$type] : null;
    $tDocs = $tIds ? \App\TypeDocument::whereIn('id', $tIds)->orderBy('id')->get() : \App\TypeDocument::orderBy('id')->get();

    $documentFields = [
        ['key' => 'number', 'label' => 'Número', 'control' => 'text'],
        ['key' => 'prefix', 'label' => 'Prefijo', 'control' => 'text'],
        ['key' => 'client', 'label' => 'Cliente', 'control' => 'text'],
        ['key' => 'date',   'label' => 'Fecha',  'control' => 'date'],
    ];
    if ($tDocs->isNotEmpty()) {
        $documentFields[] = ['key' => 'type', 'label' => 'Tipo de documento', 'control' => 'select', 'options' => $tDocs->pluck('name', 'id')->toArray()];
    }
    $documentFields[] = ['key' => 'state',   'label' => 'Válido',   'control' => 'select', 'options' => ['si' => 'Sí', 'no' => 'No']];
    $documentFields[] = ['key' => 'ambient', 'label' => 'Ambiente', 'control' => 'select', 'options' => ['hab' => 'Habilitación', 'prod' => 'Producción']];

    // Para el mensaje del estado vacío.
    $fieldLabels = collect($documentFields)->pluck('label', 'key')->toArray();
    if ($searchField === 'type') {
        $searchDisplay = $tDocs->pluck('name', 'id')->toArray()[$searchTerm] ?? $searchTerm;
    } elseif (in_array($searchField, ['state', 'ambient'], true)) {
        $searchDisplay = ['si' => 'Sí', 'no' => 'No', 'hab' => 'Habilitación', 'prod' => 'Producción'][$searchTerm] ?? $searchTerm;
    } elseif ($searchField === 'date') {
        $searchDisplay = (filled($searchTerm) && filled($searchTo)) ? ($searchTerm.' a '.$searchTo) : ($searchTerm ?: $searchTo);
    } else {
        $searchDisplay = $searchTerm;
    }
@endphp

@include('partials.search.bar', [
    'searchPrefix' => $sp,
    'fields'       => $documentFields,
    'default'      => 'number',
    'total'        => $totalDocs,
])

@if($documents->count() == 0)
<div class="d-flex justify-content-center align-items-center" style="min-height: 200px;">
    <div class="text-center">
        <div class="alert alert-info d-inline-block px-4 py-3 mb-0" style="font-size: 1.1rem;">
            @if($hasSearch)
                No se encontraron documentos que coincidan con "<strong>{{ $searchDisplay }}</strong>"{{ $searchField ? ' en el campo '.($fieldLabels[$searchField] ?? $searchField) : '' }}.
            @elseif(isset($type))
                @if($type == 'invoice')
                    No hay facturas electrónicas generadas para esta empresa.
                    Configura y empieza a crear facturas.
                @elseif($type == 'support')
                    No hay documentos soporte generados para esta empresa.
                    Configura y empieza a crear documentos soporte.
                @elseif($type == 'pos')
                    No hay documentos equivalentes generados para esta empresa.
                    Configura y empieza a crear documentos equivalentes.
                @else
                    Usted no tiene documentos generados para este tipo.
                @endif
            @else
                Usted no tiene documentos generados para este tipo.
            @endif
        </div>
    </div>
</div>
@else
@php
    $hasPendingState = $documents->contains(function ($doc) {
        return !$doc->state_document_id;
    });
@endphp
<div class="card">
    @if($hasPendingState)
        <div class="card-body py-2 d-flex flex-wrap align-items-center justify-content-between border-bottom">
            <span class="text-muted small">Seleccione los documentos pendientes para marcarlos como válidos en bloque.</span>
            <button type="button" class="btn btn-primary btn-sm btn-bulk-change-state" disabled>
                Cambiar estado seleccionados (<span class="bulk-selected-count">0</span>)
            </button>
        </div>
    @endif
    <div class="table-responsive">
        <table class="table table-sm table-striped table-hover">
            <thead class="thead-light">
                <tr>
                    @if($hasPendingState)
                        <th class="text-center" style="width: 36px;">
                            <input type="checkbox" class="doc-select-all-pending" title="Seleccionar todos los pendientes de esta página">
                        </th>
                    @endif
                    <th>#</th>
                    <th>DIAN</th>
                    <th>Descargas</th>
                    <th>Ambiente</th>
                    <th>Válido</th>
                    <th>Fecha</th>
                    <th>Número</th>
                    <th>Cliente</th>
                    <th>Tipo de Documento</th>
                    <th class="text-right">Impuesto</th>
                    <th class="text-right">Subtotal</th>
                    <th class="text-right">Total</th>
                    <th class="text-center">Correo</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($documents as $row)
                    <tr class="table-light">
                        @if($hasPendingState)
                            <td class="text-center">
                                @if(!$row->state_document_id)
                                    <input type="checkbox" class="doc-state-checkbox" value="{{ $row->id }}">
                                @endif
                            </td>
                        @endif
                        <td>{{ $loop->iteration }}</td>
                        <td>
                            @if($row->response_dian)
                                <button type="button" class="btn btn-primary btn-xs modalApiResponse"
                                    data-content="{{ $row->response_dian }}">
                                    Respuesta DIAN
                                </button>
                                <br>
                            @endif
                            @if($row->cufe)
                                <button type="button" class="btn btn-primary btn-xs btn-ver-cufe mt-1"
                                    data-cufe="{{ $row->cufe }}">
                                    Ver CUFE
                                </button>
                                <br>
                                <button type="button" class="btn btn-primary btn-xs makeApiRequest mt-1"
                                    data-id="{{ $row->cufe }}">
                                    Consultar Xml
                                </button>
                                <br>
                            @endif
                            @if(!$row->state_document_id)
                                <button type="button" class="btn btn-primary btn-xs modalChangeState mt-1"
                                    data-id="{{ $row->id }}">
                                    ESTADO
                                </button>
                            @endif
                            @if(\App\Support\DianListado::puedeEliminarDelListado($row))
                                <br>
                                <button type="button" class="btn btn-danger btn-xs modalDeleteDocument mt-1"
                                    data-id="{{ $row->id }}"
                                    data-label="{{ $row->prefix }}{{ $row->number }}">
                                    Eliminar
                                </button>
                            @endif
                        </td>
                        <td>
                            <a class="btn btn-success btn-xs text-white"
                                role="button"
                                href="{{ url('/api/view/'.$row->identification_number.'/'.$row->xml) }}" target="_BLANK">
                                XML
                            </a>
                            <a class="btn btn-success btn-xs text-white mt-1"
                                role="button"
                                href="{{ url('/api/view/'.$row->identification_number.'/'.$row->pdf) }}" target="_BLANK">
                                PDF
                            </a>
                        </td>
                        <td>{{ $row->ambient_id === 2 ? 'Habilitación' : 'Producción' }}</td>
                        <td class="text-center">{{ $row->state_document_id ? 'Si' : 'No' }}</td>
                        <td>{{ $row->date_issue }}</td>
                        <td>{{ $row->prefix }}{{ $row->number }}</td>
                        <td>
                            @inject('typeDocuments', 'App\TypeDocumentIdentification')
                            @php
                                $doc_id = $row->client->type_document_identification_id ?? null;
                                $document_type = $typeDocuments->where('id', $doc_id)->first() ?? null;
                                // dd($document_type);
                            @endphp
                            {{-- @if(!$document_type)
                                {{dd($row->client)}}
                            @endif --}}
                            {{ $row->client->name ?? 'Sin nombre' }}<br>
                            {{ $document_type != null ? $document_type->name : '' }} {{ $row->client->identification_number ?? 'sin identificación' }}-{{ $row->client->dv ?? ""}}</td>
                        <td>{{ $row->type_document->name }}</td>
                        <td class="text-right">{{ round($row->total_tax, 2) }}</td>
                        <td class="text-right">{{ round($row->subtotal, 2) }}</td>
                        <td class="text-right">{{ round($row->total, 2) }}</td>
                        <td class="text-center">
                            @if($row->send_email_success)
                                <span class="badge badge-success" title="Enviado {{ $row->send_email_date_time }}">
                                    <i class="fas fa-check"></i> Enviado
                                </span>
                            @elseif($row->send_email_error === 'customer_no_email')
                                <span class="badge badge-warning" title="El cliente no tiene correo registrado">
                                    <i class="fas fa-user-slash"></i> Sin correo
                                </span>
                            @elseif($row->send_email_error)
                                <button type="button" class="btn btn-danger btn-xs modalEmailError"
                                    data-error="{{ $row->send_email_error }}"
                                    data-doc="{{ $row->prefix }}{{ $row->number }}"
                                    data-prefix="{{ $row->prefix }}"
                                    data-number="{{ $row->number }}">
                                    <i class="fas fa-times"></i> Error
                                </button>
                            @else
                                <span class="badge badge-secondary" title="No se solicitó envío de correo">&mdash;</span>
                            @endif
                        </td>
                        <td>
                            @if($row->type_document_id == 1 && $row->response_dian && $resolution_credit_notes && count($resolution_credit_notes) > 0)
                                @php
                                    $isValidResponse = false;
                                    if ($row->response_dian) {
                                        $decodedResponse = json_decode($row->response_dian, true);
                                        $isValidResponse = isset($decodedResponse['Envelope']['Body']['SendBillSyncResponse']['SendBillSyncResult']['IsValid'])
                                            && $decodedResponse['Envelope']['Body']['SendBillSyncResponse']['SendBillSyncResult']['IsValid'] === 'true';
                                    }
                                @endphp
                                @if($isValidResponse)
                                    <button type="button" class="btn btn-info btn-xs btn-credit-note mt-0"
                                        data-id="{{ $row->id }}"
                                        data-cufe="{{ $row->cufe }}"
                                        data-prefix="{{ $row->prefix }}"
                                        data-number="{{ $row->number }}"
                                        data-date="{{ $row->date_issue }}"
                                        data-request-api="{{ $row->request_api }}">
                                        Nota de crédito
                                    </button>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {{-- {{ dd($documents) }} --}}
    </div>
    <div class="card-footer d-flex justify-content-center mt-2">
        {{ $documents->appends(request()->query())->links() }}
    </div>
</div>
@endif
<!-- Modal -->
{{-- <div class="modal fade" id="resultModal" tabindex="-1" role="dialog" aria-labelledby="resultModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="resultModalLabel">Consulta de CUFE</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <pre id="modalBodyContent"></pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<!-- Modal -->
<div class="modal fade" id="responseModal" tabindex="-1" role="dialog" aria-labelledby="responseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="responseModalLabel">Respuesta dada por el API</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <pre id="modalBodyResponse"></pre>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>
<!-- Modal -->
<div class="modal fade" id="changeStateModal" tabindex="-1" role="dialog" aria-labelledby="responseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="responseModalLabel">Cambio de Estado</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">Esto cambiará el estado del documento en este listado del API, es importante que se verifique el <strong>CUFE</strong> en la DIAN donde se muestre como ACEPTADO para continuar con este procedimiento.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                <form action="{{ route('document.change-state') }}" method="POST">
                    @csrf
                    <input type="hidden" name="document_id" id="verificarInput" value=""/>
                    <button type="submit" class="btn btn-success">Confirmar</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal eliminar documento (soft-delete; no afecta DIAN) -->
<div class="modal fade" id="deleteDocumentModal" tabindex="-1" role="dialog" aria-labelledby="deleteDocumentModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteDocumentModalLabel">Confirmar eliminación</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger mb-3">
                    <strong id="deleteDocumentAlertText">¿Está seguro de eliminar la factura?</strong>
                </div>
                <p class="mb-2">Esta acción quita el documento del listado de APIDIAN para permitir un reenvío del mismo número.</p>
                <ul class="mb-0 pl-3 text-muted">
                    <li>Solo se permite si <strong>no</strong> está aceptado por la DIAN (rechazo, código 66 o sin respuesta de envío).</li>
                    <li>Si la DIAN ya lo aceptó, use <strong>nota crédito</strong>; no elimine.</li>
                    <li>No se borra nada en los registros de la DIAN.</li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <form id="deleteDocumentForm" action="#" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger" id="deleteDocumentConfirmBtn">Sí, eliminar</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Excel a JSON -->
<div class="modal fade" id="excelModal" tabindex="-1" role="dialog" aria-labelledby="excelModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header d-flex align-items-center">
                <h5 class="modal-title mr-3" id="excelModalLabel">
                    <i class="fas fa-upload mr-2"></i>Subida Masiva de Facturas
                </h5>
                <a href="{{ asset('xlsx/co-documents-batch.xlsx') }}" class="btn btn-sm btn-outline-primary">
                    <i class="fas fa-download mr-1"></i>Descargar Plantilla
                </a>
                <button type="button" class="close ml-auto" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="excelFile" class="font-weight-bold d-block">
                        <i class="fas fa-upload mr-2"></i>Archivo Excel
                    </label>
                    <input type="file" class="form-control-file" id="excelFile" accept=".xls,.xlsx">
                </div>
                <div class="progress mt-3 d-none" id="progressBar">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar"></div>
                </div>
                <div class="card border mt-4">
                    <div class="card-header">
                        <i class="fas fa-list-alt mr-2"></i>Resultado del Procesamiento
                    </div>
                    <div id="apiResults" class="card-body bg-light" style="max-height: 300px; overflow-y: auto; font-family: monospace;"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-2"></i>Cerrar
                </button>
                <button type="button" class="btn btn-success d-none" id="finishProcess" onclick="location.reload()">
                    <i class="fas fa-check mr-2"></i>Finalizar
                </button>
                <button type="button" class="btn btn-primary" id="processInvoices">
                    <i class="fas fa-cogs mr-2"></i>Procesar Facturas
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Selección de Resolución para Nota de Crédito -->
<div class="modal fade" id="resolutionModal" tabindex="-1" role="dialog" aria-labelledby="resolutionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="resolutionModalLabel">
                    <i class="fas fa-file-invoice mr-2"></i>Seleccionar Resolución para Nota de Crédito
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle mr-2"></i>
                    Seleccione la resolución que desea utilizar para generar la nota de crédito.
                </div>
                <div class="list-group" id="resolutionList">
                    @if($resolution_credit_notes)
                        @foreach($resolution_credit_notes as $resolution)
                            <button type="button" class="list-group-item list-group-item-action resolution-item"
                                data-resolution-id="{{ $resolution->id }}"
                                data-resolution-prefix="{{ $resolution->prefix }}"
                                data-resolution-number="{{ $resolution->resolution_number ?? $resolution->resolution ?? '' }}"
                                data-resolution-has-number="{{ ($resolution->resolution_number ?? $resolution->resolution) ? 'true' : 'false' }}">
                                <div class="d-flex w-100 justify-content-between">
                                    <h6 class="mb-1">{{ $resolution->prefix }}</h6>
                                    <small>{{ $resolution->type_document->name ?? 'Nota de Crédito' }}</small>
                                </div>
                                <p class="mb-1">
                                    <strong>Resolución:</strong>
                                    @if($resolution->resolution_number ?? $resolution->resolution)
                                        {{ $resolution->resolution_number ?? $resolution->resolution }}
                                    @else
                                        <span class="text-danger">Sin número de resolución</span>
                                    @endif
                                </p>
                                <small>
                                    <strong>Rango:</strong> {{ $resolution->from }} - {{ $resolution->to }}
                                    @if($resolution->date_from && $resolution->date_to)
                                        | <strong>Vigencia:</strong> {{ $resolution->date_from }} - {{ $resolution->date_to }}
                                    @endif
                                </small>
                            </button>
                        @endforeach
                    @endif
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-2"></i>Cancelar
                </button>
            </div>
        </div>
    </div>
</div> --}}

<!-- Modal: Error de envío de correo -->
<div class="modal fade" id="emailErrorModal" tabindex="-1" role="dialog" aria-labelledby="emailErrorModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="emailErrorModalLabel">
                    <i class="fas fa-times-circle text-danger mr-2"></i>Error en el envío del correo
                </h5>
                <button type="button" class="close btnCloseEmailError" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="mb-2">Documento: <strong id="emailErrorDoc"></strong></p>
                <p class="mb-1"><strong>Motivo del fallo:</strong></p>
                <div class="alert alert-danger mb-0">
                    <small id="emailErrorMsg" style="white-space: pre-wrap; word-break: break-word;"></small>
                </div>
                <div id="emailResendResult" class="mt-2"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" id="btnResendEmail">
                    <i class="fas fa-paper-plane mr-1"></i> Reenviar correo
                </button>
                <button type="button" class="btn btn-secondary btnCloseEmailError" data-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
{{-- xlsx-js-style: fork de SheetJS 0.18.5 (mismo motor de lectura) que ademas escribe estilos de celda (colores). Se usa para generar la plantilla de salud con encabezados coloreados por grupo. --}}
<script src="https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js"></script>
<script>
$(document).ready(function() {
    // Añadir función para copiar token
    window.copyToken = function() {
        const tokenText = document.getElementById('apiToken').textContent;

        function fallbackCopy() {
            // Contexto no seguro (http:// que no sea localhost): navigator.clipboard no existe.
            var $temp = $('<input>');
            $('body').append($temp);
            $temp.val(tokenText).select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            $temp.remove();
            alert(ok ? 'Token copiado al portapapeles' : 'No se pudo copiar automáticamente. Cópielo manualmente.');
        }

        if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
            navigator.clipboard.writeText(tokenText)
                .then(() => alert('Token copiado al portapapeles'))
                .catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    };

    // Variable global para almacenar los datos
    window.transformedData = []; // Cambiamos a window.transformedData para acceso global
    window.transformedHealthData = [];

    function tryParseJSON(value) {
        if (!value) return null;
        if (typeof value === 'object') return value;
        try {
            return JSON.parse(value);
        } catch (e) {
            return null;
        }
    }

    function formatDateHealth(dateValue) {
        if (!dateValue) return null;
        if (typeof dateValue === 'string' && dateValue.includes('/')) {
            const parts = dateValue.split('/');
            if (parts.length === 3) return parts[2]+'-'+parts[1].padStart(2,'0')+'-'+parts[0].padStart(2,'0');
        }
        if (!isNaN(dateValue) && typeof dateValue === 'number') {
            const date = new Date((dateValue - 25569) * 86400 * 1000);
            return date.toISOString().split('T')[0];
        }
        if (typeof dateValue === 'string' && dateValue.match(/^\d{4}-\d{2}-\d{2}$/)) return dateValue;
        if (dateValue instanceof Date) return dateValue.toISOString().split('T')[0];
        return dateValue;
    }

    function formatTime(timeValue) {
        if (!timeValue) return null;
        // Strings like '12:32' -> '12:32:00' or '12:32:21' -> same
        if (typeof timeValue === 'string') {
            const t = timeValue.trim();
            if (t.includes(' ')) {
                const parts = t.split(' ');
                const last = parts[parts.length - 1];
                if (/^\d{1,2}:\d{2}(:\d{2})?$/.test(last)) return last.length === 5 ? (last + ':00') : last;
            }
            if (/^\d{1,2}:\d{2}(:\d{2})?$/.test(t)) return t.length === 5 ? (t + ':00') : t;
            if (/^\d{2}:\d{2}:\d{2}\.\d+$/.test(t)) return t.split('.')[0];
            return t;
        }
        // Excel time stored as fraction (number)
        if (!isNaN(timeValue) && typeof timeValue === 'number') {
            const seconds = Math.round((timeValue % 1) * 86400);
            const hh = String(Math.floor(seconds / 3600)).padStart(2, '0');
            const mm = String(Math.floor((seconds % 3600) / 60)).padStart(2, '0');
            const ss = String(seconds % 60).padStart(2, '0');
            return `${hh}:${mm}:${ss}`;
        }
        if (timeValue instanceof Date) return timeValue.toTimeString().split(' ')[0];
        return String(timeValue);
    }

    function computeLegalMonetaryTotals(invoice) {
        // Suma de line_extension_amount
        let lineExtension = 0;
        let allowanceTotal = 0;
        let chargeTotal = 0;
        let taxTotal = 0;

        if (Array.isArray(invoice.invoice_lines)) {
            invoice.invoice_lines.forEach(line => {
                const lam = Number(line.line_extension_amount || line.lineExtensionAmount || 0);
                lineExtension += lam;

                // line-level allowance_charges
                if (Array.isArray(line.allowance_charges)) {
                    line.allowance_charges.forEach(ac => {
                        const amt = Number(ac.amount || ac.Amount || 0);
                        if (ac.charge_indicator || ac.chargeIndicator) chargeTotal += amt; else allowanceTotal += amt;
                    });
                }

                // line-level taxes
                if (Array.isArray(line.tax_totals)) {
                    line.tax_totals.forEach(t => {
                        taxTotal += Number(t.tax_amount || t.taxAmount || 0);
                    });
                }
            });
        }

        // invoice-level allowance_charges
        if (Array.isArray(invoice.allowance_charges)) {
            invoice.allowance_charges.forEach(ac => {
                const amt = Number(ac.amount || ac.Amount || 0);
                if (ac.charge_indicator || ac.chargeIndicator) chargeTotal += amt; else allowanceTotal += amt;
            });
        }

        // invoice-level tax_totals
        if (Array.isArray(invoice.tax_totals)) {
            invoice.tax_totals.forEach(t => {
                taxTotal += Number(t.tax_amount || t.taxAmount || 0);
            });
        }

        // Preferir la suma de bases imponibles reportadas en las líneas si existen
        let sumTaxableFromLines = 0;
        if (Array.isArray(invoice.invoice_lines)) {
            invoice.invoice_lines.forEach(line => {
                if (Array.isArray(line.tax_totals)) {
                    line.tax_totals.forEach(t => {
                        const ta = Number(t.taxable_amount || t.taxableAmount || 0);
                        sumTaxableFromLines += ta;
                    });
                }
            });
        }

        // taxExclusive: prefer bases reportadas por línea, si no usar lineExtension adjusted por allowances/charges
        const taxExclusive = sumTaxableFromLines > 0 ? sumTaxableFromLines : (lineExtension - allowanceTotal + chargeTotal);
        const taxInclusive = taxExclusive + taxTotal;
        const prePaid = Number((invoice.legal_monetary_totals && invoice.legal_monetary_totals.pre_paid_amount) || invoice.legal_monetary_totals_pre_paid_amount || 0);
        // Payable: DIAN expects total a pagar restando prepagos y descuentos (allowances), y sumando cargos
        const payable = taxInclusive - prePaid - allowanceTotal + chargeTotal;

        return {
            line_extension_amount: Number(lineExtension.toFixed(2)),
            tax_exclusive_amount: Number(Number(taxExclusive).toFixed(2)),
            tax_inclusive_amount: Number(Number(taxInclusive).toFixed(2)),
            allowance_total_amount: Number(allowanceTotal.toFixed(2)),
            charge_total_amount: Number(chargeTotal.toFixed(2)),
            pre_paid_amount: Number(prePaid.toFixed(2)),
            payable_amount: Number(Number(payable).toFixed(2))
        };
    }

    function computeInvoiceTaxTotals(invoice) {
        const map = {};
        if (Array.isArray(invoice.invoice_lines)) {
            invoice.invoice_lines.forEach(line => {
                if (Array.isArray(line.tax_totals)) {
                    line.tax_totals.forEach(t => {
                        const taxId = t.tax_id || t.taxId || t.tax_id || 0;
                        const taxAmount = Number(t.tax_amount || t.taxAmount || 0);
                        const taxableAmount = Number(t.taxable_amount || t.taxableAmount || 0);
                        if (!map[taxId]) map[taxId] = { tax_id: taxId, tax_amount: 0, taxable_amount: 0, percent: t.percent || t.Percent || 0 };
                        map[taxId].tax_amount += taxAmount;
                        map[taxId].taxable_amount += taxableAmount;
                    });
                }
            });
        }
        return Object.values(map).map(t => ({ tax_id: t.tax_id, tax_amount: Number(t.tax_amount.toFixed(2)), taxable_amount: Number(t.taxable_amount.toFixed(2)), percent: String(t.percent || '0') }));
    }

    // Nota: la verificación y corrección se realiza ahora en `normalizeAndFixInvoice`.

    function normalizeAndFixInvoice(invoice) {
        // Asegura consistencia en líneas, tax_totals y totales de la factura
        const round = v => Number(Number(v || 0).toFixed(2));

        // 1) Normalizar cada línea: asegurar line_extension_amount numérico y tax_totals taxable_amount
        let sumLineExtension = 0;
        invoice.invoice_lines = (invoice.invoice_lines || []).map(line => {
            const ln = Object.assign({}, line);
            ln.line_extension_amount = round(Number(ln.line_extension_amount || 0));
            sumLineExtension += ln.line_extension_amount;
            if (Array.isArray(ln.tax_totals) && ln.tax_totals.length > 0) {
                ln.tax_totals = ln.tax_totals.map(t => ({
                    tax_id: t.tax_id || t.taxId || t.tax_id,
                    percent: Number(t.percent || t.Percent || 0),
                    taxable_amount: round(Number(t.taxable_amount || t.taxableAmount || ln.line_extension_amount || 0)),
                    tax_amount: round(Number(t.tax_amount || t.taxAmount || ( (Number(t.percent || 0) / 100) * (Number(t.taxable_amount || ln.line_extension_amount || 0)) ) ))
                }));
            }
            return ln;
        });

        // 2) Agregar/normalizar tax_totals a nivel factura sumando por tax_id
        const taxMap = {};
        (invoice.invoice_lines || []).forEach(line => {
            if (Array.isArray(line.tax_totals)) {
                line.tax_totals.forEach(t => {
                    const id = t.tax_id || 0;
                    if (!taxMap[id]) taxMap[id] = { tax_id: id, tax_amount: 0, taxable_amount: 0, percent: t.percent || 0 };
                    taxMap[id].tax_amount += Number(t.tax_amount || 0);
                    taxMap[id].taxable_amount += Number(t.taxable_amount || 0);
                });
            }
        });
        const aggregatedTaxes = Object.values(taxMap).map(t => ({ tax_id: t.tax_id, tax_amount: round(t.tax_amount), taxable_amount: round(t.taxable_amount), percent: String(t.percent || '0') }));
        invoice.tax_totals = aggregatedTaxes;

        // 3) Calcular allowances y charges a nivel factura
        let allowanceTotal = 0, chargeTotal = 0;
        if (Array.isArray(invoice.allowance_charges)) {
            invoice.allowance_charges.forEach(ac => {
                const amt = Number(ac.amount || 0);
                if (ac.charge_indicator) chargeTotal += amt; else allowanceTotal += amt;
            });
        }
        // También sumar allowances/charges a nivel línea si existen (ya influye en line_extension_amount)
        (invoice.invoice_lines || []).forEach(line => {
            if (Array.isArray(line.allowance_charges)) {
                line.allowance_charges.forEach(ac => {
                    const amt = Number(ac.amount || 0);
                    if (ac.charge_indicator) chargeTotal += amt; else allowanceTotal += amt;
                });
            }
        });

        // 4) TaxExclusive y TaxTotal
        const taxSumFromTaxTotals = round((invoice.tax_totals || []).reduce((s,t)=> s + Number(t.taxable_amount || 0), 0));
        // Si no hay tax_totals reportados, DIAN espera tax_exclusive_amount = 0
        let taxExclusive;
        if (!Array.isArray(invoice.tax_totals) || invoice.tax_totals.length === 0) {
            taxExclusive = 0;
        } else {
            taxExclusive = taxSumFromTaxTotals;
        }
        const taxTotal = round((invoice.tax_totals || []).reduce((s,t)=> s + Number(t.tax_amount || 0), 0));

        // 5) Prepaid
        const prePaid = round(Number((invoice.legal_monetary_totals && invoice.legal_monetary_totals.pre_paid_amount) || invoice.legal_monetary_totals_pre_paid_amount || 0));

        // 6) Construir legal_monetary_totals consistente
        // Si no hay tax_totals, DIAN espera que tax_inclusive refleje la suma de líneas
        let taxInclusive;
        if (!Array.isArray(invoice.tax_totals) || invoice.tax_totals.length === 0) {
            taxInclusive = round(sumLineExtension);
        } else {
            taxInclusive = round(taxExclusive + taxTotal);
        }

        invoice.legal_monetary_totals = {
            line_extension_amount: round(sumLineExtension),
            tax_exclusive_amount: taxExclusive,
            tax_inclusive_amount: taxInclusive,
            allowance_total_amount: round(allowanceTotal),
            charge_total_amount: round(chargeTotal),
            pre_paid_amount: prePaid,
            payable_amount: round(taxInclusive - prePaid - allowanceTotal + chargeTotal)
        };

        // Retornar notas de corrección para visualización
        return {
            corrected: true,
            notes: [`line_extension_sum=${invoice.legal_monetary_totals.line_extension_amount}`, `tax_exclusive=${invoice.legal_monetary_totals.tax_exclusive_amount}`, `tax_total=${taxTotal}`, `payable=${invoice.legal_monetary_totals.payable_amount}`]
        };
    }

    $(document).off('click', '.btn-ver-cufe');
    $(document).on('click', '.btn-ver-cufe', function() {
        var cufe = $(this).data('cufe');
        $('#cufeValue').val(cufe);
        $('#cufeCopiedMsg').addClass('d-none');
        $('#cufeModal').modal('show');
    });

    $('#copyCufeBtn').on('click', function() {
        var cufe = $('#cufeValue').val();
        if (!cufe) return;

        function showCopied() {
            $('#cufeCopiedMsg').removeClass('d-none');
        }

        // Fallback para contexto NO seguro (http:// que no sea localhost),
        // donde navigator.clipboard no existe: se selecciona el input y se
        // copia con el método clásico execCommand('copy').
        function fallbackCopy() {
            var input = document.getElementById('cufeValue');
            input.focus();
            input.select();
            input.setSelectionRange(0, 99999); // compatibilidad móvil
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            if (ok) {
                showCopied();
            } else {
                window.prompt('Copie el CUFE manualmente (Ctrl+C):', cufe);
            }
        }

        // navigator.clipboard solo está disponible en contexto seguro
        // (HTTPS o http://localhost). En otros casos, usar el fallback.
        if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
            navigator.clipboard.writeText(cufe).then(showCopied).catch(fallbackCopy);
        } else {
            fallbackCopy();
        }
    });

    $(document).off('click', '.makeApiRequest');
    $(document).on('click', '.makeApiRequest', function() {
        var cufe = $(this).data('id');
        var $button = $(this);
        $button.prop('disabled', true);

        $.ajax({
            url: '{{ url('/company/'.$company->identification_number.'/document/') }}/' + cufe,
            method: 'GET',
            success: function(response) {
                // Mostrar la respuesta en el modal
                $('#modalBodyContent').html(JSON.stringify(response, null, 2));
                $('#resultModal').modal('show');
            },
            error: function(xhr) {
                // Manejar errores
                $('#modalBodyContent').html('Ocurrió un error: ' + xhr.status + ' ' + xhr.statusText);
                $('#resultModal').modal('show');
            },
            complete: function() {
                $button.prop('disabled', false);
            }
        });
    });

    $(document).off('click', '.modalApiResponse');
    $(document).on('click', '.modalApiResponse', function() {
        var content = $(this).data('content');
        $('#modalBodyResponse').html(JSON.stringify(content, null, 2));
        $('#responseModal').modal('show');
    });
    $(document).off('click', '.modalChangeState');
    $(document).on('click', '.modalChangeState', function() {
        var id = $(this).data('id');
        $('#verificarInput').val(id);
        $('#changeStateModal').modal('show');
    });

    function csrfTokenEliminarDocumento() {
        return $('meta[name="csrf-token"]').attr('content')
            || $('#deleteDocumentForm input[name="_token"]').val()
            || $('input[name="_token"]').first().val()
            || '';
    }

    function asegurarModalEliminarDocumento() {
        if ($('#deleteDocumentModal').length && $('#deleteDocumentForm').length) {
            return true;
        }
        if ($('#deleteDocumentModal').length) {
            $('#deleteDocumentModal').remove();
        }
        var token = csrfTokenEliminarDocumento();
        var html = ''
            + '<div class="modal fade" id="deleteDocumentModal" tabindex="-1" role="dialog" aria-hidden="true">'
            + '  <div class="modal-dialog" role="document"><div class="modal-content">'
            + '    <div class="modal-header"><h5 class="modal-title">Confirmar eliminación</h5>'
            + '      <button type="button" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>'
            + '    </div>'
            + '    <div class="modal-body">'
            + '      <div class="alert alert-danger mb-3"><strong id="deleteDocumentAlertText">¿Está seguro de eliminar la factura?</strong></div>'
            + '      <p class="mb-0 text-muted">Se quitará del listado de APIDIAN. No borra nada en la DIAN.</p>'
            + '    </div>'
            + '    <div class="modal-footer">'
            + '      <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Cancelar</button>'
            + '      <form id="deleteDocumentForm" action="#" method="POST">'
            + '        <input type="hidden" name="_token" value="' + $('<div>').text(token).html() + '">'
            + '        <input type="hidden" name="_method" value="DELETE">'
            + '        <button type="submit" class="btn btn-danger">Sí, eliminar</button>'
            + '      </form>'
            + '    </div>'
            + '  </div></div>'
            + '</div>';
        $('body').append(html);
        return $('#deleteDocumentModal').length > 0 && $('#deleteDocumentForm').length > 0;
    }

    function enviarEliminacionDocumento(id, label) {
        var mensaje = '¿Está seguro de eliminar la factura ' + label + '?\n\nEsta acción no se puede deshacer en el listado.';
        if (!window.confirm(mensaje)) {
            return;
        }
        var token = csrfTokenEliminarDocumento();
        var $form = $('<form>', { method: 'POST', action: '{{ url('document') }}/' + id });
        $form.append($('<input>', { type: 'hidden', name: '_token', value: token }));
        $form.append($('<input>', { type: 'hidden', name: '_method', value: 'DELETE' }));
        $('body').append($form);
        $form.trigger('submit');
    }

    $(document).off('click', '.modalDeleteDocument');
    $(document).on('click', '.modalDeleteDocument', function() {
        var id = $(this).data('id');
        var label = $(this).data('label') || ('#' + id);
        if (!asegurarModalEliminarDocumento()) {
            enviarEliminacionDocumento(id, label);
            return;
        }
        var $modal = $('#deleteDocumentModal');
        var $form = $('#deleteDocumentForm');
        $('#deleteDocumentAlertText').text('¿Está seguro de eliminar la factura ' + label + '?');
        $form.attr('action', '{{ url('document') }}/' + id);
        $form.data('label', label);
        if (typeof $modal.modal === 'function') {
            $modal.modal('show');
        } else if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance($modal[0]).show();
        } else {
            enviarEliminacionDocumento(id, label);
        }
    });

    $(document).off('submit', '#deleteDocumentForm');
    $(document).on('submit', '#deleteDocumentForm', function(e) {
        var label = $(this).data('label') || '';
        var ok = window.confirm(
            label
                ? ('¿Está seguro de eliminar la factura ' + label + '?\n\nEsta acción no se puede deshacer en el listado.')
                : '¿Está seguro de eliminar esta factura?\n\nEsta acción no se puede deshacer en el listado.'
        );
        if (!ok) {
            e.preventDefault();
        }
    });

    function updateBulkStateToolbar($card) {
        var $checks = $card.find('.doc-state-checkbox');
        var $checked = $checks.filter(':checked');
        var count = $checked.length;
        $card.find('.bulk-selected-count').text(count);
        $card.find('.btn-bulk-change-state').prop('disabled', count === 0);
        var allChecked = $checks.length > 0 && count === $checks.length;
        $card.find('.doc-select-all-pending').prop('checked', allChecked);
    }

    $(document).off('change', '.doc-select-all-pending');
    $(document).on('change', '.doc-select-all-pending', function() {
        var $card = $(this).closest('.card');
        var checked = $(this).is(':checked');
        $card.find('.doc-state-checkbox').prop('checked', checked);
        updateBulkStateToolbar($card);
    });

    $(document).off('change', '.doc-state-checkbox');
    $(document).on('change', '.doc-state-checkbox', function() {
        updateBulkStateToolbar($(this).closest('.card'));
    });

    $(document).off('submit', '#bulkChangeStateForm');
    $(document).on('submit', '#bulkChangeStateForm', function(e) {
        e.preventDefault();
        var $form = $(this);
        var $submit = $('#bulkStateSubmit');
        var $progreso = $('#bulkStateProgress');
        var $resultado = $('#bulkStateResult');
        var url = $form.attr('action');
        var token = $form.find('input[name="_token"]').val();
        var ids = $form.find('input[name="document_ids[]"]').map(function() { return $(this).val(); }).get();
        var lotes = [];
        for (var i = 0; i < ids.length; i += 5) { lotes.push(ids.slice(i, i + 5)); }

        var resultados = [];
        $submit.prop('disabled', true);
        $resultado.empty();

        function mostrarResumen() {
            var conteo = { validado: 0, ya_valido: 0, no_aceptado: 0, error: 0, otros: 0 };
            resultados.forEach(function(r) {
                if (conteo.hasOwnProperty(r.estado)) { conteo[r.estado]++; } else { conteo.otros++; }
            });
            var pendientes = resultados.filter(function(r) { return r.estado !== 'validado' && r.estado !== 'ya_valido'; });
            var html = '<div class="alert alert-info mb-2">Validados por la DIAN: <strong>' + conteo.validado + '</strong> · Ya válidos: <strong>' + conteo.ya_valido + '</strong> · No aceptados: <strong>' + conteo.no_aceptado + '</strong> · Errores: <strong>' + (conteo.error + conteo.otros) + '</strong></div>';
            if (pendientes.length) {
                html += '<div class="table-responsive" style="max-height:260px;overflow:auto"><table class="table table-sm mb-0"><thead><tr><th>ID</th><th>Estado</th><th>Motivo</th></tr></thead><tbody>';
                pendientes.forEach(function(r) {
                    html += '<tr><td>' + r.id + '</td><td>' + $('<span>').text(r.estado).html() + '</td><td>' + $('<span>').text(r.mensaje || '').html() + '</td></tr>';
                });
                html += '</tbody></table></div>';
            }
            html += '<button type="button" class="btn btn-primary btn-sm mt-2" onclick="location.reload()">Recargar listado</button>';
            $progreso.text('Proceso terminado.');
            $resultado.html(html);
            $submit.hide();
        }

        function procesarLote(i) {
            if (i >= lotes.length) { mostrarResumen(); return; }
            $progreso.text('Consultando la DIAN: ' + Math.min((i + 1) * 5, ids.length) + ' de ' + ids.length + '...');
            $.ajax({
                url: url,
                method: 'POST',
                dataType: 'json',
                data: { _token: token, document_ids: lotes[i] }
            }).done(function(r) {
                resultados = resultados.concat(r.resultados || []);
                procesarLote(i + 1);
            }).fail(function(xhr) {
                var detalle = (xhr.responseJSON && xhr.responseJSON.message)
                    ? xhr.responseJSON.message
                    : 'Error de comunicación con el servidor (' + xhr.status + ').';
                lotes[i].forEach(function(id) {
                    resultados.push({ id: id, estado: 'error', mensaje: detalle });
                });
                procesarLote(i + 1);
            });
        }

        if (!lotes.length) { return; }
        procesarLote(0);
    });

    $(document).off('click', '.btn-bulk-change-state');
    $(document).on('click', '.btn-bulk-change-state', function() {
        var $card = $(this).closest('.card');
        var ids = $card.find('.doc-state-checkbox:checked').map(function() {
            return $(this).val();
        }).get();
        if (!ids.length) { return; }
        var $container = $('#bulkDocumentIdsContainer').empty();
        ids.forEach(function(id) {
            $container.append($('<input>', { type: 'hidden', name: 'document_ids[]', value: id }));
        });
        $('#bulkStateCount').text(ids.length);
        $('#bulkStateResult').empty();
        $('#bulkStateProgress').text('');
        $('#bulkStateSubmit').show().prop('disabled', false);
        $('#changeStateBulkModal').modal('show');
    });

    function closeEmailErrorModal() {
        var $m = $('#emailErrorModal');
        if ($.fn.modal) { $m.modal('hide'); }
        // Respaldo manual por si el plugin no cierra (bootstrap.js está deshabilitado en el layout).
        $m.removeClass('show').css('display', 'none').attr('aria-hidden', 'true');
        $('body').removeClass('modal-open').css('padding-right', '');
        $('.modal-backdrop').remove();
    }

    $(document).off('click', '.modalEmailError');
    $(document).on('click', '.modalEmailError', function() {
        $('#emailErrorDoc').text($(this).data('doc'));
        $('#emailErrorMsg').text($(this).data('error'));
        $('#emailErrorModal').data('prefix', $(this).data('prefix')).data('number', $(this).data('number'));
        $('#emailResendResult').html('');
        $('#btnResendEmail').prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Reenviar correo');
        $('#emailErrorModal').modal('show');
    });

    $(document).off('click', '.btnCloseEmailError');
    $(document).on('click', '.btnCloseEmailError', function() {
        closeEmailErrorModal();
    });

    $(document).off('click', '#btnResendEmail');
    $(document).on('click', '#btnResendEmail', function() {
        var $btn = $(this);
        var prefix = $('#emailErrorModal').data('prefix');
        var number = $('#emailErrorModal').data('number');
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i> Enviando...');
        $('#emailResendResult').html('');
        $.ajax({
            url: '/api/ubl2.1/send-email',
            method: 'POST',
            headers: {
                'Authorization': 'Bearer {{ $company->user->api_token }}',
                'Accept': 'application/json'
            },
            data: { prefix: prefix, number: String(number) },
            success: function(res) {
                if (res && res.success) {
                    $('#emailResendResult').html('<div class="alert alert-success mb-0"><i class="fas fa-check mr-1"></i> ' + (res.message || 'Correo reenviado correctamente') + '</div>');
                    setTimeout(function(){ location.reload(); }, 1500);
                } else {
                    var msg = (res && res.message) ? res.message : (typeof res === 'string' ? res : 'No se pudo reenviar el correo');
                    $('#emailResendResult').html('<div class="alert alert-danger mb-0"><i class="fas fa-times mr-1"></i> ' + msg + '</div>');
                    $btn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Reenviar correo');
                }
            },
            error: function(xhr) {
                var msg = 'Error ' + xhr.status;
                if (xhr.responseJSON && (xhr.responseJSON.message || xhr.responseJSON.error)) {
                    msg = xhr.responseJSON.message || xhr.responseJSON.error;
                }
                $('#emailResendResult').html('<div class="alert alert-danger mb-0"><i class="fas fa-times mr-1"></i> ' + msg + '</div>');
                $btn.prop('disabled', false).html('<i class="fas fa-paper-plane mr-1"></i> Reenviar correo');
            }
        });
    });

    // Variable global para almacenar los datos del documento actual
    window.currentDocumentData = null;
    window.currentButton = null;

    // Manejar clic en botón "Nota de crédito"
    $(document).off('click', '.btn-credit-note');
    $(document).on('click', '.btn-credit-note', function() {
        var documentId = $(this).data('id');
        var $button = $(this);

        // Los datos de la factura salen de los data-attributes del botón: raspar las
        // celdas con nth-child se desfasaba cada vez que la tabla cambiaba de columnas
        // (la referencia de la NC terminaba con el NIT del cliente como número).
        var documentData = {
            id: documentId,
            prefix: String($button.attr('data-prefix') || ''),
            number: String($button.attr('data-number') || ''),
            cufe: $button.data('cufe'),
            date_issue: String($button.attr('data-date') || '').split(' ')[0], // billing_reference.issue_date exige Y-m-d, sin hora
            request_api: $button.data('request-api')
        };

        // Guardar los datos globalmente
        window.currentDocumentData = documentData;
        window.currentButton = $button;

        // Mostrar el modal de selección de resolución
        $('#resolutionModal').modal('show');
    });

    // Manejar selección de resolución
    $(document).off('click', '.resolution-item');
    $(document).on('click', '.resolution-item', function() {
        var resolutionId = $(this).data('resolution-id');
        var resolutionPrefix = $(this).data('resolution-prefix');
        var resolutionNumber = $(this).data('resolution-number');
        var hasResolutionNumber = $(this).data('resolution-has-number') === 'true';

        // Datos de resolución seleccionada

        // Verificar si la resolución tiene número (más flexible)
        // if (!resolutionNumber || resolutionNumber === 'undefined') {
        //     new PNotify({
        //         text: 'Esta resolución no tiene configurado el número de resolución. Por favor, agregue este campo en el menú de resoluciones.',
        //         type: 'warning',
        //         addclass: 'notification-warning',
        //         delay: 5000
        //     });
        //     return;
        // }

        // Procesar la nota de crédito con la resolución seleccionada
        if (window.currentDocumentData && window.currentButton) {
            // Deshabilitar botón mientras se procesa
            window.currentButton.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Procesando...');

            // Deshabilitar todos los botones del modal y mostrar estado de procesando
            $('.resolution-item').prop('disabled', true);
            $('#resolutionModal .btn-secondary').prop('disabled', true);
            $('#resolutionModalLabel').html('<i class="fas fa-spinner fa-spin mr-2"></i>Procesando Nota de Crédito...');

            // Cambiar el contenido del modal para mostrar progreso
            $('#resolutionModal .modal-body').html(`
                <div class="alert alert-info">
                    <i class="fas fa-spinner fa-spin mr-2"></i>
                    Procesando la nota de crédito con la resolución <strong>${resolutionPrefix}</strong>...
                </div>
                <div class="progress mt-3">
                    <div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 100%">
                        Enviando a la DIAN...
                    </div>
                </div>
            `);

            processCreditNote(window.currentDocumentData, window.currentButton, {
                id: resolutionId,
                prefix: resolutionPrefix,
                resolution_number: resolutionNumber
            });
        }
    });

    // Limpiar variables globales cuando se cierre el modal
    $('#resolutionModal').on('hidden.bs.modal', function () {
        window.currentDocumentData = null;
        window.currentButton = null;
    });

    // Función para procesar la nota de crédito
    async function processCreditNote(documentData, $button, selectedResolution) {
        try {
            const token = '{{ $company->user->api_token }}';

            if (!selectedResolution) {
                throw new Error('No se encontró resolución seleccionada para notas de crédito');
            }

            const payloadConsecutive = {
                type_document_id: 4,
                prefix: selectedResolution.prefix
            };

            // 1. Consultar next-consecutive
            const consecutiveResponse = await fetch('/api/ubl2.1/next-consecutive', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'Authorization': 'Bearer ' + token
                },
                body: JSON.stringify(payloadConsecutive)
            });

            if (!consecutiveResponse.ok) {
                throw new Error('Error al obtener el consecutivo');
            }

            const consecutiveData = await consecutiveResponse.json();
            const nextNumber = consecutiveData.number; // Convertir a string para prueba

            // 2. Armar el JSON para la nota de crédito
            // datos request_api

            // jQuery entrega data-request-api como objeto si el atributo es JSON válido;
            // si llegó como string se intenta parsear.
            const originalData = typeof documentData.request_api === 'string'
                ? tryParseJSON(documentData.request_api)
                : documentData.request_api;

            if (!originalData || !Array.isArray(originalData.invoice_lines) || originalData.invoice_lines.length === 0) {
                throw new Error('La factura no tiene guardado el JSON original (request_api), por lo que no es posible armar la nota de crédito de anulación automáticamente.');
            }

            const now = new Date();
            // Ajustar a zona horaria de Colombia (GMT-5)
            const colombiaTime = new Date(now.getTime() - (5 * 60 * 60 * 1000));
            const currentDate = colombiaTime.toISOString().split('T')[0];
            const currentTime = colombiaTime.toTimeString().split(' ')[0];

            const creditNoteData = {
                billing_reference: {
                    number: documentData.prefix + documentData.number,
                    uuid: documentData.cufe,
                    issue_date: documentData.date_issue
                },
                resolution_number: selectedResolution.resolution_number,
                discrepancyresponsecode: 2, // 2 = Anulación de factura electrónica
                discrepancyresponsedescription: "ANULACION DE LA FACTURA " + documentData.prefix + documentData.number,
                notes: "ANULACION DE LA FACTURA " + documentData.prefix + documentData.number,
                prefix: selectedResolution.prefix,
                number: nextNumber,
                type_document_id: 4,
                date: currentDate,
                time: currentTime,
                sendmail: originalData.sendmail || false,
                sendmailtome: originalData.sendmailtome || false,
                seze: originalData.seze, // régimen ZESE: solo va si la factura original lo traía (undefined se omite del JSON)
                head_note: originalData.head_note || '',
                foot_note: originalData.foot_note || '',
                customer: originalData.customer,
                allowance_charges: originalData.allowance_charges,
                tax_totals: originalData.tax_totals,
                legal_monetary_totals: originalData.legal_monetary_totals,
                credit_note_lines: originalData.invoice_lines.map(line => ({
                    unit_measure_id: line.unit_measure_id,
                    invoiced_quantity: line.invoiced_quantity,
                    line_extension_amount: line.line_extension_amount,
                    free_of_charge_indicator: line.free_of_charge_indicator,
                    tax_totals: line.tax_totals,
                    description: line.description,
                    notes: line.notes || '',
                    code: line.code,
                    type_item_identification_id: line.type_item_identification_id,
                    price_amount: line.price_amount,
                    base_quantity: line.base_quantity
                }))
            };
            // creditNoteData preparado
            // 3. Enviar la nota de crédito
            const creditNoteResponse = await fetch('/api/ubl2.1/credit-note', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'Authorization': 'Bearer ' + token
                },
                body: JSON.stringify(creditNoteData)
            });

            const creditNoteResult = await creditNoteResponse.json();

            // 4. Verificar el resultado y mostrar notificación
            const statusCode = creditNoteResult.ResponseDian?.Envelope?.Body?.SendBillSyncResponse?.SendBillSyncResult?.StatusCode;

            if (statusCode === "00") {
                // Mostrar resultado exitoso en el modal
                $('#resolutionModal .modal-body').html(`
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle mr-2"></i>
                        <strong>¡Nota de crédito creada exitosamente!</strong>
                    </div>
                    <p>La nota de crédito ha sido enviada correctamente a la DIAN.</p>
                `);
                $('#resolutionModalLabel').html('<i class="fas fa-check-circle mr-2"></i>Nota de Crédito Creada');

                // Cambiar botón de cancelar por cerrar
                $('#resolutionModal .btn-secondary').removeClass('disabled').prop('disabled', false)
                    .html('<i class="fas fa-times mr-2"></i>Cerrar').off('click').on('click', function() {
                        location.reload();
                    });

                new PNotify({
                    text: 'Nota de crédito creada exitosamente',
                    type: 'success',
                    addclass: 'notification-success',
                    delay: 3000
                });
            } else {
                const errorMessage = creditNoteResult.ResponseDian?.Envelope?.Body?.SendBillSyncResponse?.SendBillSyncResult?.ErrorMessage?.string || 'Error desconocido';

                // Mostrar error en el modal
                $('#resolutionModal .modal-body').html(`
                    <div class="alert alert-danger">
                        <i class="fas fa-times-circle mr-2"></i>
                        <strong>Error al crear la nota de crédito</strong>
                    </div>
                    <p><strong>Mensaje de error:</strong></p>
                    <div class="bg-light p-3 rounded">
                        <small>${errorMessage}</small>
                    </div>
                `);
                $('#resolutionModalLabel').html('<i class="fas fa-times-circle mr-2"></i>Error en Nota de Crédito');

                // Habilitar botón de cerrar
                $('#resolutionModal .btn-secondary').removeClass('disabled').prop('disabled', false)
                    .html('<i class="fas fa-times mr-2"></i>Cerrar');

                new PNotify({
                    text: 'Error al crear la nota de crédito: ' + errorMessage,
                    type: 'error',
                    addclass: 'notification-danger',
                    delay: 5000
                });
            }

        } catch (error) {
            // error procesando nota de crédito

            // Mostrar error en el modal
            $('#resolutionModal .modal-body').html(`
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    <strong>Error al procesar la nota de crédito</strong>
                </div>
                <p><strong>Mensaje de error:</strong></p>
                <div class="bg-light p-3 rounded">
                    <small>${error.message}</small>
                </div>
            `);
            $('#resolutionModalLabel').html('<i class="fas fa-exclamation-triangle mr-2"></i>Error de Conexión');

            // Habilitar botón de cerrar
            $('#resolutionModal .btn-secondary').removeClass('disabled').prop('disabled', false)
                .html('<i class="fas fa-times mr-2"></i>Cerrar');

            new PNotify({
                text: 'Error al procesar la nota de crédito: ' + error.message,
                type: 'error',
                addclass: 'notification-danger',
                delay: 5000
            });
        } finally {
            // Restaurar el botón
            $button.prop('disabled', false).html('Nota de crédito');
        }
    }

    // Manejo de Excel a JSON
    $('#excelFile').on('change', function(e) {
        const file = e.target.files[0];
        if (!file) {
            return;
        }

        const reader = new FileReader();
        reader.onload = function(e) {
            try {
                const data = new Uint8Array(e.target.result);
                const workbook = XLSX.read(data, {
                    type: 'array',
                    cellDates: true,
                    dateNF: 'yyyy-mm-dd'
                });
                const firstSheet = workbook.Sheets[workbook.SheetNames[0]];
                const jsonData = XLSX.utils.sheet_to_json(firstSheet, {
                    raw: false,
                    dateNF: 'yyyy-mm-dd'
                });

                if (jsonData.length === 0) {
                    alert('El archivo Excel está vacío');
                    return;
                }

                const transformedData = [];
                const invoiceGroups = {};

                // Normalizar claves de encabezado: trim + lowercase
                const normalizedRows = jsonData.map(r => {
                    const nr = {};
                    Object.keys(r).forEach(k => {
                        const key = k ? k.toString().trim().toLowerCase() : k;
                        nr[key] = r[k];
                    });
                    return nr;
                });

                // Primero agrupamos por número de factura (asegurando que sea string)
                normalizedRows.forEach(row => {
                    const invoiceKey = row.number !== undefined && row.number !== null ? String(row.number).trim() : '';
                    if (!invoiceKey) {
                        console.warn('Fila sin número detectada al procesar Excel:', row);
                        return;
                    }

                    if (!invoiceGroups[invoiceKey]) {
                            invoiceGroups[invoiceKey] = {
                                header: row,
                                lines: [],
                                totalDiscount: 0
                            };
                        }
                        invoiceGroups[invoiceKey].lines.push({
                        unit_measure_id: parseInt(row.line_unit_measure_id),
                        invoiced_quantity: row.line_invoiced_quantity.toString(),
                        line_extension_amount: formatDecimal(row.line_extension_amount),
                        free_of_charge_indicator: false,
                        allowance_charges: [{
                            charge_indicator: false,
                            allowance_charge_reason: "DESCUENTO GENERAL",
                            amount: formatDecimal(row.discount_amount),
                            base_amount: formatDecimal(row.line_extension_amount)
                        }],
                        tax_totals: [{
                            tax_id: parseInt(row.line_tax_tax_id),
                            tax_amount: formatDecimal(row.line_tax_tax_amount),
                            taxable_amount: formatDecimal(row.line_tax_taxable_amount),
                            percent: row.line_tax_percent.toString()
                        }],
                        description: row.line_description,
                        notes: row.line_notes || "",
                        code: row.line_code !== undefined && row.line_code !== null ? String(row.line_code) : null,
                        type_item_identification_id: parseInt(row.line_type_item_identification_id),
                        price_amount: formatDecimal(row.line_price_amount),
                        base_quantity: row.line_base_quantity.toString()
                    });
                });

                // Luego creamos las facturas con todas sus líneas
                Object.entries(invoiceGroups).forEach(([number, data]) => {
                    const row = data.header;
                    const now = new Date();
                    const currentTime = now.toTimeString().split(' ')[0];

                    // Calcular totales sumando todas las líneas
                    const totals = data.lines.reduce((acc, line) => {
                        const lineAmount = parseFloat(line.line_extension_amount);
                        const taxAmount = parseFloat(line.tax_totals[0].tax_amount);

                        return {
                            line_extension_amount: acc.line_extension_amount + lineAmount,
                            tax_amount: acc.tax_amount + taxAmount,
                            payable_amount: acc.payable_amount + lineAmount + taxAmount
                        };
                    }, { line_extension_amount: 0, tax_amount: 0, payable_amount: 0 });

                    // Aplicar el descuento general
                    const totalDiscount = data.totalDiscount || 0;
                    const finalPayableAmount = totals.payable_amount - totalDiscount;

                    transformedData.push({
                        number: parseInt(row.number),
                        type_document_id: parseInt(row.type_document_id),
                        date: formatDate(row.date),
                        time: currentTime,
                        resolution_number: row.resolution_number,
                        prefix: row.prefix,
                        notes: row.notes || "",
                        disable_confirmation_text: true,
                        establishment_name: row.establishment_name,
                        establishment_address: row.establishment_address,
                        establishment_phone: row.establishment_phone ? row.establishment_phone.toString() : "",
                        establishment_municipality: parseInt(row.establishment_municipality),
                        establishment_email: row.establishment_email,
                        sendmail: true,
                        sendmailtome: true,
                        seze: "2021-2017",
                        head_note: row.head_note || "",
                        foot_note: row.foot_note || "",
                        customer: {
                            identification_number: parseInt(row.customer_identification_number),
                            dv: parseInt(row.customer_dv),
                            name: row.customer_name,
                            phone: row.customer_phone ? row.customer_phone.toString() : "",
                            address: row.customer_address,
                            email: row.customer_email,
                            merchant_registration: row.customer_merchant_registration || "0000000-00",
                            type_document_identification_id: parseInt(row.customer_type_document_identification_id),
                            type_organization_id: parseInt(row.customer_type_organization_id),
                            type_liability_id: parseInt(row.customer_type_liability_id),
                            municipality_id: parseInt(row.customer_municipality_id),
                            type_regime_id: parseInt(row.customer_type_regime_id)
                        },
                        payment_form: {
                            payment_form_id: parseInt(row.payment_form_id),
                            payment_method_id: 10,
                            payment_due_date: formatDate(row.payment_due_date),
                            duration_measure: row.duration_measure ? row.duration_measure.toString() : "0"
                        },
                        legal_monetary_totals: {
                            line_extension_amount: formatDecimal(totals.line_extension_amount),
                            tax_exclusive_amount: formatDecimal(totals.line_extension_amount),
                            tax_inclusive_amount: formatDecimal(totals.payable_amount),
                            allowance_total_amount: formatDecimal(totalDiscount),
                            payable_amount: formatDecimal(finalPayableAmount)
                        },
                        tax_totals: [{
                            tax_id: 1,
                            tax_amount: formatDecimal(totals.tax_amount),
                            percent: "19",
                            taxable_amount: formatDecimal(totals.line_extension_amount)
                        }],
                        invoice_lines: data.lines
                    });
                });

                // Asignar los datos transformados a la variable
                window.transformedData = transformedData;

                $('#apiResults').text('Datos preparados. ' + window.transformedData.length + ' facturas listas para procesar.');
                // facturas preparadas: window.transformedData.length
            } catch (error) {
                // error procesando el Excel
                $('#apiResults').text('Error: ' + error.message);
                alert('Error procesando el archivo Excel: ' + error.message);
            }
        };

        reader.onerror = function(ex) {
            // error leyendo el archivo
            $('#apiResults').text('Error leyendo el archivo');
            alert('Error leyendo el archivo Excel');
        };

        reader.readAsArrayBuffer(file);
    });

    // Generar y descargar la plantilla de Facturas de Salud en el navegador (sin archivo estatico).
    // Las columnas se definen aqui: para ajustarlas, edita este arreglo de encabezados.
    $(document).on('click', '#downloadHealthTemplate', function(e) {
        e.preventDefault();
        try {
            const headers = [
                'number','type_document_id','resolution_number','prefix','date','sendmail','seze',
                'establishment_name','establishment_address','establishment_phone','establishment_municipality','establishment_email',
                'customer_identification_number','customer_dv','customer_name','customer_phone','customer_address','customer_email','customer_merchant_registration',
                'customer_type_document_identification_id','customer_type_organization_id','customer_type_liability_id','customer_type_regime_id','customer_municipality_id',
                'payment_form_payment_form_id','payment_form_payment_method_id','payment_form_payment_due_date','payment_form_duration_measure',
                'health_fields_invoice_period_start_date','health_fields_invoice_period_end_date','health_fields_health_type_operation_id',
                'health_fields_users_info_provider_code','health_fields_users_info_health_type_document_identification_id','health_fields_users_info_identification_number',
                'health_fields_users_info_surname','health_fields_users_info_second_surname','health_fields_users_info_first_name','health_fields_users_info_middle_name',
                'health_fields_users_info_health_type_user_id','health_fields_users_info_health_contracting_payment_method_id','health_fields_users_info_health_coverage_id',
                'health_fields_users_info_autorization_numbers','health_fields_users_info_mipres','health_fields_users_info_mipres_delivery',
                'health_fields_users_info_contract_number','health_fields_users_info_policy_number','health_fields_users_info_health_invoice_without_contract_id',
                'health_fields_users_info_co_payment','health_fields_users_info_moderating_fee','health_fields_users_info_recovery_fee','health_fields_users_info_shared_payment',
                'invoice_lines_code','invoice_lines_description','invoice_lines_notes','invoice_lines_unit_measure_id','invoice_lines_invoiced_quantity',
                'invoice_lines_price_amount','invoice_lines_base_quantity','invoice_lines_line_extension_amount','invoice_lines_free_of_charge_indicator',
                'invoice_lines_type_item_identification_id','invoice_lines_allowance_charges_charge_indicator','invoice_lines_allowance_charges_allowance_charge_reason',
                'invoice_lines_allowance_charges_amount','invoice_lines_allowance_charges_base_amount',
                'invoice_lines_tax_totals_tax_id','invoice_lines_tax_totals_tax_amount','invoice_lines_tax_totals_taxable_amount','invoice_lines_tax_totals_percent'
            ];

            // Factura de ejemplo (#990000001) con 2 lineas: para agregar lineas repite el mismo 'number'
            // en filas siguientes y llena solo las columnas invoice_lines_*.
            const ejemplo1 = {
                number: '990000001', type_document_id: '1', date: '2026-06-30', sendmail: 'false',
                establishment_name: 'SEDE PRINCIPAL', establishment_address: 'CALLE 10 20-30', establishment_phone: '6011234567',
                establishment_municipality: '149', establishment_email: 'facturacion@empresa.com',
                customer_identification_number: '901000000', customer_dv: '1', customer_name: 'EPS EJEMPLO SAS',
                customer_phone: '6019999999', customer_address: 'AVENIDA 100', customer_email: 'cliente@eps.com',
                customer_type_document_identification_id: '6', customer_type_organization_id: '1', customer_type_liability_id: '112',
                customer_type_regime_id: '1', customer_municipality_id: '149',
                payment_form_payment_form_id: '1', payment_form_payment_method_id: '1',
                health_fields_invoice_period_start_date: '2026-06-01', health_fields_invoice_period_end_date: '2026-06-30',
                health_fields_health_type_operation_id: '1',
                health_fields_users_info_provider_code: '050010001234', health_fields_users_info_health_type_document_identification_id: '1',
                health_fields_users_info_identification_number: '1234567890', health_fields_users_info_surname: 'PEREZ',
                health_fields_users_info_second_surname: 'GOMEZ', health_fields_users_info_first_name: 'JUAN', health_fields_users_info_middle_name: 'CARLOS',
                health_fields_users_info_health_type_user_id: '1', health_fields_users_info_health_contracting_payment_method_id: '4',
                health_fields_users_info_health_coverage_id: '1', health_fields_users_info_contract_number: 'CTO-2026-001',
                invoice_lines_code: 'SS001', invoice_lines_description: 'CONSULTA MEDICINA GENERAL', invoice_lines_unit_measure_id: '70',
                invoice_lines_invoiced_quantity: '1', invoice_lines_price_amount: '50000', invoice_lines_base_quantity: '1',
                invoice_lines_line_extension_amount: '50000', invoice_lines_free_of_charge_indicator: 'false', invoice_lines_type_item_identification_id: '4',
                invoice_lines_tax_totals_tax_id: '1', invoice_lines_tax_totals_tax_amount: '9500', invoice_lines_tax_totals_taxable_amount: '50000', invoice_lines_tax_totals_percent: '19'
            };
            const ejemplo2 = {
                number: '990000001',
                invoice_lines_code: 'SS002', invoice_lines_description: 'EXAMEN DE LABORATORIO', invoice_lines_unit_measure_id: '70',
                invoice_lines_invoiced_quantity: '2', invoice_lines_price_amount: '25000', invoice_lines_base_quantity: '1',
                invoice_lines_line_extension_amount: '50000', invoice_lines_free_of_charge_indicator: 'false', invoice_lines_type_item_identification_id: '4',
                invoice_lines_tax_totals_tax_id: '1', invoice_lines_tax_totals_tax_amount: '9500', invoice_lines_tax_totals_taxable_amount: '50000', invoice_lines_tax_totals_percent: '19'
            };

            // Clasificacion de obligatoriedad (segun reglas del API) para marcar la cabecera:
            //   sin marca = obligatorio | (*) = opcional | (**) = opcional, obligatorio segun condicion
            const REQUIRED = [
                'number','type_document_id','customer_identification_number','customer_name',
                'health_fields_invoice_period_start_date','health_fields_invoice_period_end_date','health_fields_health_type_operation_id',
                'health_fields_users_info_health_contracting_payment_method_id','health_fields_users_info_health_coverage_id',
                'invoice_lines_code','invoice_lines_description','invoice_lines_unit_measure_id','invoice_lines_invoiced_quantity',
                'invoice_lines_price_amount','invoice_lines_base_quantity','invoice_lines_line_extension_amount',
                'invoice_lines_free_of_charge_indicator','invoice_lines_type_item_identification_id'
            ];
            const CONDITIONAL = [
                'resolution_number','prefix','customer_dv','payment_form_payment_due_date','payment_form_duration_measure',
                'health_fields_users_info_health_invoice_without_contract_id',
                'invoice_lines_allowance_charges_charge_indicator','invoice_lines_allowance_charges_allowance_charge_reason',
                'invoice_lines_allowance_charges_amount','invoice_lines_allowance_charges_base_amount',
                'invoice_lines_tax_totals_tax_id','invoice_lines_tax_totals_tax_amount','invoice_lines_tax_totals_taxable_amount','invoice_lines_tax_totals_percent'
            ];
            const labelOf = h => REQUIRED.indexOf(h) >= 0 ? h : (CONDITIONAL.indexOf(h) >= 0 ? h + ' (**)' : h + ' (*)');

            const toRow = (obj) => headers.map(h => (obj[h] !== undefined && obj[h] !== null) ? obj[h] : null);
            const aoa = [headers.map(labelOf), toRow(ejemplo1), toRow(ejemplo2)];

            const ws = XLSX.utils.aoa_to_sheet(aoa);
            ws['!cols'] = headers.map(() => ({ wch: 24 }));
            ws['!rows'] = [{ hpt: 56 }]; // alto para encabezados con texto ajustado

            // Colorea cada columna segun su "nivel"/grupo del JSON para identificarlo de un vistazo.
            // head = color del encabezado, tint = color suave para las filas de datos.
            const GROUPS = [
                { test: h => h.indexOf('invoice_lines_') === 0,            head: '9C4221', tint: 'F2E0D6' }, // Productos / Lineas
                { test: h => h.indexOf('health_fields_users_info_') === 0, head: 'B83280', tint: 'F7DEEC' }, // Usuario de salud
                { test: h => h.indexOf('health_fields_') === 0,            head: '5B3A9B', tint: 'E6DEF3' }, // Datos de salud
                { test: h => h.indexOf('customer_') === 0,                 head: '2E7D32', tint: 'DDEFDE' }, // Cliente
                { test: h => h.indexOf('establishment_') === 0,            head: '0E7C7B', tint: 'D5ECEB' }, // Establecimiento
                { test: h => h.indexOf('payment_form_') === 0,             head: 'C05621', tint: 'F7E2D5' }, // Forma de pago
                { test: () => true,                                        head: '1F4E78', tint: 'DCE6F1' }  // Datos de la factura
            ];
            const groupOf = h => GROUPS.find(g => g.test(h));
            const bd = { style: 'thin', color: { rgb: 'BFBFBF' } };
            const range = XLSX.utils.decode_range(ws['!ref']);
            for (let R = range.s.r; R <= range.e.r; R++) {
                for (let C = range.s.c; C <= range.e.c; C++) {
                    const addr = XLSX.utils.encode_cell({ r: R, c: C });
                    const g = groupOf(headers[C]);
                    if (!ws[addr]) ws[addr] = { t: 's', v: '' };
                    if (R === 0) {
                        ws[addr].s = {
                            fill: { patternType: 'solid', fgColor: { rgb: g.head } },
                            font: { bold: true, color: { rgb: 'FFFFFF' }, sz: 10 },
                            alignment: { horizontal: 'center', vertical: 'center', wrapText: true },
                            border: { top: bd, bottom: bd, left: bd, right: bd }
                        };
                    } else {
                        ws[addr].s = {
                            fill: { patternType: 'solid', fgColor: { rgb: g.tint } },
                            font: { sz: 10 },
                            alignment: { vertical: 'center' },
                            border: { top: bd, bottom: bd, left: bd, right: bd }
                        };
                    }
                }
            }

            // Hoja "Leyenda" con la explicacion de marcas y condiciones (el importador NO la lee: usa la 1a hoja).
            const leyenda = [
                ['LEYENDA DE LA PLANTILLA DE FACTURAS DE SALUD'],
                [''],
                ['Marca en la cabecera:'],
                ['   (sin marca) = Campo OBLIGATORIO'],
                ['   (*)  = Campo OPCIONAL'],
                ['   (**) = OPCIONAL, pero OBLIGATORIO si se cumple la condicion indicada abajo'],
                [''],
                ['Condiciones de los campos (**):'],
                ['resolution_number / prefix: obligatorios si la empresa tiene 2 o mas resoluciones para el tipo de documento.'],
                ['customer_dv: obligatorio si el cliente es NIT (customer_type_document_identification_id = 6).'],
                ['payment_form_payment_due_date / payment_form_duration_measure: obligatorios si la forma de pago es Credito (payment_form_payment_form_id = 2).'],
                ['health_fields_users_info_health_invoice_without_contract_id: obligatorio si el usuario NO tiene numero de contrato ni de poliza.'],
                ['     Valores: 1=Urgencias, 2=ADRES/SOAT/Planes voluntarios, 3=Tutela/orden judicial, 4=Portabilidad/asignacion masiva, 5=Cotizaciones o autorizaciones sin contrato, 6=Recuperacion de organos.'],
                ['invoice_lines_tax_totals_*: si la linea lleva impuesto, completa tax_id, tax_amount y taxable_amount (percent salvo exento/excluido).'],
                ['invoice_lines_allowance_charges_*: si la linea lleva descuento/cargo, completa charge_indicator, motivo, amount y base_amount.'],
                ['co_payment / moderating_fee / recovery_fee / shared_payment: si se indican, deben ser mayores a 0.'],
                [''],
                ['Notas:'],
                ['- Una fila = una linea de factura. Para mas lineas, repite el mismo "number" y llena solo las columnas invoice_lines_*.'],
                ['- En formato plano se admite un (1) usuario de salud por factura.'],
                ['- print_users_info_to_pdf se fija automaticamente en TRUE (por eso no aparece como columna).'],
                ['- Ajusta number, resolution_number, prefix y date a la resolucion real de la empresa.'],
                ['- Algunos campos opcionales (*) pueden ser exigidos por la DIAN segun el caso (p. ej. identificacion del usuario).']
            ];
            const wsL = XLSX.utils.aoa_to_sheet(leyenda);
            wsL['!cols'] = [{ wch: 110 }];

            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Plantilla Salud'); // 1a hoja: la que lee el importador
            XLSX.utils.book_append_sheet(wb, wsL, 'Leyenda');
            XLSX.writeFile(wb, 'co-documents-batch-health.xlsx');
        } catch (err) {
            alert('No se pudo generar la plantilla de salud: ' + (err && err.message ? err.message : err));
        }
    });

    // Manejo de Excel para Facturas de Salud
    $('#excelFileHealth').on('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function(ev) {
            try {
                const data = new Uint8Array(ev.target.result);
                const workbook = XLSX.read(data, {type: 'array', cellDates: true, dateNF: 'yyyy-mm-dd'});
                const firstSheet = workbook.Sheets[workbook.SheetNames[0]];
                const jsonData = XLSX.utils.sheet_to_json(firstSheet, {defval: null});

                if (jsonData.length === 0) {
                    alert('El archivo Excel está vacío');
                    return;
                }

                // Normalizar claves (y quitar marcas (*) / (**) que la plantilla pone en la cabecera)
                const normalizedRows = jsonData.map(r => {
                    const nr = {};
                    Object.keys(r).forEach(k => {
                        const key = k ? k.toString().trim().toLowerCase().replace(/\s*\(\*+\)$/, '') : k;
                        nr[key] = r[k];
                    });
                    return nr;
                });

                // Agrupar filas por número de factura y concatenar sus invoice_lines
                (function(){
                    const invoiceGroups = {};

                    normalizedRows.forEach((row, idx) => {
                        const invoiceKey = row.number !== undefined && row.number !== null ? String(row.number).trim() : '';
                        if (!invoiceKey) return;

                        const invoice_lines_json = tryParseJSON(row.invoice_lines) || null;
                        const linesToAdd = [];

                        if (Array.isArray(invoice_lines_json) && invoice_lines_json.length > 0) {
                            invoice_lines_json.forEach(l => {
                                const ln = Object.assign({}, l);
                                if (ln.code !== undefined && ln.code !== null) ln.code = String(ln.code);
                                linesToAdd.push(ln);
                            });
                        } else if (row.invoice_lines_description || row.invoice_lines_code) {
                            const line = {
                                unit_measure_id: row.invoice_lines_unit_measure_id ? parseInt(row.invoice_lines_unit_measure_id) : null,
                                invoiced_quantity: row.invoice_lines_invoiced_quantity ? Number(row.invoice_lines_invoiced_quantity) : null,
                                line_extension_amount: row.invoice_lines_line_extension_amount ? Number(row.invoice_lines_line_extension_amount) : 0,
                                free_of_charge_indicator: (String(row.invoice_lines_free_of_charge_indicator || '').toLowerCase() === 'true') || false,
                                description: row.invoice_lines_description || null,
                                notes: row.invoice_lines_notes || null,
                                code: row.invoice_lines_code !== undefined && row.invoice_lines_code !== null ? String(row.invoice_lines_code) : null,
                                type_item_identification_id: row.invoice_lines_type_item_identification_id ? parseInt(row.invoice_lines_type_item_identification_id) : 4,
                                price_amount: row.invoice_lines_price_amount ? Number(row.invoice_lines_price_amount) : null,
                                base_quantity: row.invoice_lines_base_quantity ? Number(row.invoice_lines_base_quantity) : null
                            };
                            if (row.invoice_lines_allowance_charges_amount || row.invoice_lines_allowance_charges_base_amount) {
                                line.allowance_charges = [{
                                    charge_indicator: (String(row.invoice_lines_allowance_charges_charge_indicator || '').toLowerCase() === 'true') || false,
                                    allowance_charge_reason: row.invoice_lines_allowance_charges_allowance_charge_reason || null,
                                    amount: row.invoice_lines_allowance_charges_amount ? Number(row.invoice_lines_allowance_charges_amount) : 0,
                                    base_amount: row.invoice_lines_allowance_charges_base_amount ? Number(row.invoice_lines_allowance_charges_base_amount) : 0
                                }];
                            }
                            if (row.invoice_lines_tax_totals_tax_id || row.invoice_lines_tax_totals_tax_amount) {
                                line.tax_totals = [{
                                    tax_id: row.invoice_lines_tax_totals_tax_id || null,
                                    tax_amount: row.invoice_lines_tax_totals_tax_amount ? Number(row.invoice_lines_tax_totals_tax_amount) : 0,
                                    taxable_amount: row.invoice_lines_tax_totals_taxable_amount ? Number(row.invoice_lines_tax_totals_taxable_amount) : Number(row.invoice_lines_line_extension_amount || 0),
                                    percent: row.invoice_lines_tax_totals_percent ? Number(row.invoice_lines_tax_totals_percent) : null
                                }];
                            }
                            linesToAdd.push(line);
                        }

                        if (!invoiceGroups[invoiceKey]) invoiceGroups[invoiceKey] = { header: row, lines: [], rowIndexes: [] };
                        invoiceGroups[invoiceKey].lines = invoiceGroups[invoiceKey].lines.concat(linesToAdd);
                        invoiceGroups[invoiceKey].rowIndexes.push(idx+1);
                    });

                    const transformed = Object.entries(invoiceGroups).map(([number, data]) => {
                        const row = data.header;
                        const totals = data.lines.reduce((acc, line) => {
                            const lineAmt = Number(line.line_extension_amount || 0);
                            const taxAmt = Array.isArray(line.tax_totals) && line.tax_totals.length ? Number(line.tax_totals[0].tax_amount || 0) : 0;
                            acc.line_extension_amount += lineAmt;
                            acc.tax_amount += taxAmt;
                            acc.payable_amount += lineAmt + taxAmt;
                            return acc;
                        }, { line_extension_amount: 0, tax_amount: 0, payable_amount: 0 });

                        const lmt_json = tryParseJSON(row.legal_monetary_totals) || {};
                        const lmt = Object.assign({}, lmt_json);
                        if (!Object.keys(lmt).length) {
                            lmt.line_extension_amount = Number(totals.line_extension_amount.toFixed(2));
                            lmt.tax_exclusive_amount = Number(totals.line_extension_amount.toFixed(2));
                            lmt.tax_inclusive_amount = Number(totals.payable_amount.toFixed(2));
                            lmt.allowance_total_amount = lmt.allowance_total_amount ? Number(lmt.allowance_total_amount) : 0;
                            lmt.payable_amount = Number(totals.payable_amount.toFixed(2));
                        }

                        const health_fields_json = tryParseJSON(row.health_fields) || {};
                        const hf = Object.assign({}, health_fields_json);
                        if (row.health_fields_invoice_period_start_date) hf.invoice_period_start_date = row.health_fields_invoice_period_start_date;
                        if (row.health_fields_invoice_period_end_date) hf.invoice_period_end_date = row.health_fields_invoice_period_end_date;
                        if (row.health_fields_health_type_operation_id) hf.health_type_operation_id = row.health_fields_health_type_operation_id;

                        let users_info = hf.users_info || [];
                        const hasPrefixedUser = (
                            row.health_fields_users_info_identification_number ||
                            row.health_fields_users_info_surname ||
                            row.health_fields_users_info_first_name
                        );
                        if (hasPrefixedUser) {
                            const userObj = {
                                provider_code: row.health_fields_users_info_provider_code || null,
                                health_type_document_identification_id: row.health_fields_users_info_health_type_document_identification_id ? parseInt(row.health_fields_users_info_health_type_document_identification_id) : null,
                                identification_number: row.health_fields_users_info_identification_number || null,
                                surname: row.health_fields_users_info_surname || null,
                                second_surname: row.health_fields_users_info_second_surname || null,
                                first_name: row.health_fields_users_info_first_name || null,
                                middle_name: row.health_fields_users_info_middle_name || null,
                                health_type_user_id: row.health_fields_users_info_health_type_user_id ? parseInt(row.health_fields_users_info_health_type_user_id) : null,
                                health_contracting_payment_method_id: row.health_fields_users_info_health_contracting_payment_method_id ? parseInt(row.health_fields_users_info_health_contracting_payment_method_id) : null,
                                health_coverage_id: row.health_fields_users_info_health_coverage_id ? parseInt(row.health_fields_users_info_health_coverage_id) : null,
                                autorization_numbers: row.health_fields_users_info_autorization_numbers || null,
                                mipres: row.health_fields_users_info_mipres || null,
                                mipres_delivery: row.health_fields_users_info_mipres_delivery || null,
                                contract_number: row.health_fields_users_info_contract_number || null,
                                policy_number: row.health_fields_users_info_policy_number || null,
                                health_invoice_without_contract_id: row.health_fields_users_info_health_invoice_without_contract_id ? parseInt(row.health_fields_users_info_health_invoice_without_contract_id) : null,
                                co_payment: row.health_fields_users_info_co_payment || null,
                                moderating_fee: row.health_fields_users_info_moderating_fee || null,
                                recovery_fee: row.health_fields_users_info_recovery_fee || null,
                                shared_payment: row.health_fields_users_info_shared_payment || null
                            };
                            if (Array.isArray(users_info) && users_info.length > 0) users_info = users_info.concat([userObj]); else users_info = [userObj];
                        }

                        const payment_form_json = tryParseJSON(row.payment_form) || {};
                        const payment_form = Object.assign({}, payment_form_json);
                        if (row.payment_form_payment_form_id) payment_form.payment_form_id = row.payment_form_payment_form_id ? parseInt(row.payment_form_payment_form_id) : null;
                        if (row.payment_form_payment_method_id) payment_form.payment_method_id = row.payment_form_payment_method_id ? parseInt(row.payment_form_payment_method_id) : null;
                        if (row.payment_form_payment_due_date) payment_form.payment_due_date = formatDateHealth(row.payment_form_payment_due_date);
                        if (row.payment_form_duration_measure) payment_form.duration_measure = row.payment_form_duration_measure;

                        const customer = tryParseJSON(row.customer) || {
                            identification_number: row.customer_identification_number ? String(row.customer_identification_number).replace(/\D/g, '') : null,
                            dv: row.customer_dv ? String(row.customer_dv).replace(/\D/g, '') : null,
                            name: row.customer_name ? String(row.customer_name).trim().toUpperCase() : null,
                            phone: row.customer_phone ? String(row.customer_phone).replace(/\D/g, '') : null,
                            address: row.customer_address || null,
                            email: row.customer_email || null,
                            merchant_registration: row.merchant_registration || row.customer_merchant_registration || null,
                            type_document_identification_id: row.customer_type_document_identification_id ? parseInt(row.customer_type_document_identification_id) : null,
                            type_organization_id: row.customer_type_organization_id ? parseInt(row.customer_type_organization_id) : null,
                            type_liability_id: row.customer_type_liability_id ? parseInt(row.customer_type_liability_id) : null,
                            municipality_id: row.customer_municipality_id ? parseInt(row.customer_municipality_id) : null,
                            type_regime_id: row.customer_type_regime_id ? parseInt(row.customer_type_regime_id) : null
                        };

                        return {
                            number: Number(number),
                            type_document_id: row.type_document_id ? parseInt(row.type_document_id) : null,
                            date: formatDateHealth(row.date),
                            time: formatTime(row.time) || (new Date(new Date().getTime() - (5 * 60 * 60 * 1000))).toTimeString().split(' ')[0],
                            resolution_number: row.resolution_number || row.resolution,
                            prefix: row.prefix,
                            establishment_name: row.establishment_name,
                            establishment_address: row.establishment_address,
                            establishment_phone: row.establishment_phone ? String(row.establishment_phone) : '',
                            establishment_municipality: row.establishment_municipality ? parseInt(row.establishment_municipality) : null,
                            establishment_email: row.establishment_email,
                            sendmail: (String(row.sendmail || '').toLowerCase() === 'true') || false,
                            seze: row.seze || null,
                            health_fields: {
                                invoice_period_start_date: formatDateHealth(hf.invoice_period_start_date || hf.invoice_period_start_date),
                                invoice_period_end_date: formatDateHealth(hf.invoice_period_end_date || hf.invoice_period_end_date),
                                health_type_operation_id: hf.health_type_operation_id ? parseInt(hf.health_type_operation_id) : (row.health_type_operation_id ? parseInt(row.health_type_operation_id) : null),
                                print_users_info_to_pdf: true, // siempre TRUE (obligatorio); no se expone como columna en la plantilla
                                users_info: users_info
                            },
                            customer: customer,
                            payment_form: payment_form,
                            prepaid_payment: tryParseJSON(row.prepaid_payment) || null,
                            allowance_charges: tryParseJSON(row.allowance_charges) || [],
                            legal_monetary_totals: lmt,
                            tax_totals: tryParseJSON(row.tax_totals) || [{ tax_id: 1, tax_amount: Number(totals.tax_amount.toFixed(2)), percent: '19', taxable_amount: Number(totals.line_extension_amount.toFixed(2)) }],
                            invoice_lines: data.lines,
                            raw: row,
                            rowIndexes: data.rowIndexes
                        };
                    });

                    window.transformedHealthData = transformed;
                })();

                $('#apiResultsHealth').html('<div class="alert alert-info">'+window.transformedHealthData.length+' facturas de salud preparadas para procesar (agrupadas por número).</div>');
                // facturas salud preparadas
            } catch (err) {
                // error procesando Excel salud
                $('#apiResultsHealth').html('<div class="alert alert-danger">Error leyendo el archivo</div>');
            }
        };

        reader.onerror = function(ex) {
            // error leyendo el archivo
            $('#apiResultsHealth').html('<div class="alert alert-danger">Error leyendo el archivo</div>');
        };

        reader.readAsArrayBuffer(file);
    });

    // Procesamiento de facturas
    // Evitar bindings duplicados si el script se inicializa varias veces
    $(document).off('click', '#processInvoices');
    $(document).on('click', '#processInvoices', async function() {
        if (window.processingInvoices) {
            console.warn('Procesamiento ya en curso, clic ignorado.');
            return;
        }
        window.processingInvoices = true;

        // Determinar pestaña activa: si está la pestaña de salud activa, procesar salud
        const isHealthActive = $('#health').hasClass('show') || $('#health').hasClass('active');
        if (isHealthActive) {
            if (!window.transformedHealthData || window.transformedHealthData.length === 0) {
                alert('No hay facturas de salud para procesar');
                window.processingInvoices = false;
                return;
            }
        } else {
            if (!window.transformedData || window.transformedData.length === 0) {
                alert('No hay facturas para procesar');
                window.processingInvoices = false;
                return;
            }
        }

        const $processButton = $(this);
        if (isHealthActive) {
            const $finishButton = $('#finishProcessHealth');
            const progressBar = $('#progressBarHealth');
            const progressBarInner = progressBar.find('.progress-bar');
            const resultsContainer = $('#apiResultsHealth');

            // Deshabilitar botón procesar
            $processButton.prop('disabled', true);
            progressBar.removeClass('d-none');
            let results = [];

            const total = window.transformedHealthData.length;
            let completed = 0;

            const token = '{{ $company->user->api_token }}';
            if (!token) {
                alert('No se encontró el token de autenticación');
                window.processingInvoices = false;
                return;
            }

            const sendHealthInvoice = async (invoice) => {
                try {

                    // Normalizar y corregir invoice antes de enviar
                    const fixResult = normalizeAndFixInvoice(invoice);
                    const localCorrectionNotes = fixResult.notes || [];
                    // Payload final preparado

                    const response = await fetch('/api/ubl2.1/invoice', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'Authorization': 'Bearer ' + token
                        },
                        body: JSON.stringify(invoice)
                    });

                    const responseData = await response.json();
                    const sendResult = responseData.ResponseDian?.Envelope?.Body?.SendBillSyncResponse?.SendBillSyncResult;
                    const statusCode = sendResult?.StatusCode;
                    const isValid = sendResult?.IsValid;
                    let dianErrors = [];
                    if (sendResult?.ErrorMessage) {
                        const s = sendResult.ErrorMessage.string;
                        if (Array.isArray(s)) dianErrors = dianErrors.concat(s);
                        else if (s) dianErrors.push(s);
                    }
                    const isSuccess = (statusCode === "00" && isValid === 'true');

                    // Construir detalles de error para mostrar en la vista
                    let details = [];
                    if (responseData.error) details.push(responseData.error);
                    if (responseData.message) details.push(responseData.message);
                    if (responseData.errors) {
                        if (Array.isArray(responseData.errors)) details = details.concat(responseData.errors);
                        else if (typeof responseData.errors === 'object') details = details.concat(Object.values(responseData.errors).flat());
                        else details.push(responseData.errors);
                    }
                    if (dianErrors.length) details = details.concat(dianErrors);
                    if (localCorrectionNotes.length) details = localCorrectionNotes.concat(details);

                    const elId = 'result-health-' + (invoice.customer?.identification_number || '') + '-' + (invoice.number || invoice.rowIndex || '');
                    const alertClass = isSuccess ? 'alert-success' : 'alert-danger';
                    const icon = isSuccess ? 'check-circle' : 'times-circle';
                    const acceptedText = isSuccess ? ' (ACEPTADO)' : ' (RECHAZADO)';
                    let messageHtml = '';
                    if (isSuccess) {
                        messageHtml = `<div class="text-success"><strong>¡Enviado correctamente!${acceptedText}</strong><br>${responseData.message || ''}</div>`;
                    } else {
                        // mostrar errores y el payload enviado para depuración
                        const payloadHtml = `<details><summary>Mostrar payload enviado</summary><pre style="white-space:pre-wrap; max-height:300px; overflow:auto;">${escapeHtml(JSON.stringify(invoice, null, 2))}</pre></details>`;
                        messageHtml = `<div class="text-danger"><strong>Error en el envío${acceptedText}:</strong><br>${details.join('<br>')}<br>${payloadHtml}</div>`;
                    }
                    const html = `
                        <div id="${elId}" class="alert ${alertClass} mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-${icon} mr-2"></i>
                                <h6 class="font-weight-bold mb-0">Factura Salud ${invoice.number || invoice.rowIndex}</h6>
                            </div>
                            <div class="mt-2">${messageHtml}</div>
                        </div>
                    `;

                    if ($('#' + elId).length) {
                        $('#' + elId).replaceWith(html);
                    } else {
                        resultsContainer.append(html);
                    }

                    completed++;
                    const progress = ((completed) / total * 100).toFixed(2);
                    progressBarInner.css('width', progress + '%').text(progress + '%');

                    return { invoice: invoice.number, status: statusCode || (responseData.success ? 'ok' : 'error'), success: isSuccess };
                } catch (error) {
                    resultsContainer.append(`
                        <div class="alert alert-danger mb-2">
                            <strong>Error en Fila ${invoice.rowIndex}:</strong><br>
                            ${error.message}
                        </div>
                    `);
                    completed++;
                    const progress = ((completed) / total * 100).toFixed(2);
                    progressBarInner.css('width', progress + '%').text(progress + '%');
                    return { invoice: invoice.number, status: 'error', error: error.message, success: false };
                }
            };

            const promises = window.transformedHealthData.map(inv => sendHealthInvoice(inv));
            const settled = await Promise.all(promises);

            settled.forEach(r => results.push(r));

            progressBar.addClass('d-none');
            $finishButton.removeClass('d-none');
            // Ocultar el botón procesar y mostrar el botón finalizar
            $processButton.addClass('d-none');
            $('#finishProcess').removeClass('d-none');
            window.processingInvoices = false;

            resultsContainer.prepend(`
                <div class="alert alert-info">
                    <i class="fas fa-check-circle mr-2"></i>
                    <strong>Proceso Completado:</strong> Se procesaron ${results.length} facturas de salud.
                    <br>
                    <small>Haga clic en "Finalizar" para actualizar la lista de documentos.</small>
                </div>
            `);

            return;
        } else {
            // comportamiento original para facturas de ventas
            const $finishButton = $('#finishProcess');
            const progressBar = $('#progressBar');
            const progressBarInner = progressBar.find('.progress-bar');
            const resultsContainer = $('#apiResults');

            // Deshabilitar botón procesar
            $processButton.prop('disabled', true);
            progressBar.removeClass('d-none');
            let results = [];

            // Envío concurrente: crear promesas por cada factura y ejecutarlas en paralelo.
            const total = window.transformedData.length;
            let completed = 0;

            const token = '{{ $company->user->api_token }}';
            if (!token) {
                alert('No se encontró el token de autenticación');
                window.processingInvoices = false;
                return;
            }

            const sendInvoice = async (invoice) => {
                try {
                    // Normalizar y corregir invoice antes de enviar
                    const fixResult = normalizeAndFixInvoice(invoice);
                    const localCorrectionNotes = fixResult.notes || [];
                    // Payload final preparado
                    const response = await fetch('/api/ubl2.1/invoice', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'Authorization': 'Bearer ' + token
                        },
                        body: JSON.stringify(invoice)
                    });

                    const responseData = await response.json();
                    const sendResult = responseData.ResponseDian?.Envelope?.Body?.SendBillSyncResponse?.SendBillSyncResult;
                    const statusCode = sendResult?.StatusCode;
                    const isValid = sendResult?.IsValid;
                    let dianErrors = [];
                    if (sendResult?.ErrorMessage) {
                        const s = sendResult.ErrorMessage.string;
                        if (Array.isArray(s)) dianErrors = dianErrors.concat(s);
                        else if (s) dianErrors.push(s);
                    }
                    const isSuccess = (statusCode === "00" && isValid === 'true');

                    // Construir detalles de error para mostrar en la vista
                    let details = [];
                    if (responseData.error) details.push(responseData.error);
                    if (responseData.message) details.push(responseData.message);
                    if (responseData.errors) {
                        if (Array.isArray(responseData.errors)) details = details.concat(responseData.errors);
                        else if (typeof responseData.errors === 'object') details = details.concat(Object.values(responseData.errors).flat());
                        else details.push(responseData.errors);
                    }
                    if (dianErrors.length) details = details.concat(dianErrors);
                    if (localCorrectionNotes.length) details = localCorrectionNotes.concat(details);

                    const resultObj = {
                        invoice: invoice.number,
                        status: statusCode,
                        message: responseData.message,
                        error: details.join(' | '),
                        success: isSuccess
                    };

                    // Mostrar resultado individual para evitar mezcla
                    const elId = 'result-invoice-' + (invoice.prefix || '') + '-' + invoice.number;
                    const alertClass = isSuccess ? 'alert-success' : 'alert-danger';
                    const icon = isSuccess ? 'check-circle' : 'times-circle';
                    const acceptedText = isSuccess ? ' (ACEPTADO)' : ' (RECHAZADO)';
                    let messageHtml = '';
                    if (isSuccess) {
                        messageHtml = `<div class="text-success"><strong>¡Enviado correctamente!${acceptedText}</strong><br>${responseData.message || ''}</div>`;
                    } else {
                        const payloadHtml = `<details><summary>Mostrar payload enviado</summary><pre style="white-space:pre-wrap; max-height:300px; overflow:auto;">${escapeHtml(JSON.stringify(invoice, null, 2))}</pre></details>`;
                        messageHtml = `<div class="text-danger"><strong>Error en el envío${acceptedText}:</strong><br>${details.join('<br/>')}<br/>${payloadHtml}</div>`;
                    }
                    const html = `
                        <div id="${elId}" class="alert ${alertClass} mb-3">
                            <div class="d-flex align-items-center">
                                <i class="fas fa-${icon} mr-2"></i>
                                <h6 class="font-weight-bold mb-0">Factura ${invoice.number}</h6>
                            </div>
                            <div class="mt-2">${messageHtml}</div>
                        </div>
                    `;

                    // Reemplazar o agregar
                    if ($('#' + elId).length) {
                        $('#' + elId).replaceWith(html);
                    } else {
                        resultsContainer.append(html);
                    }

                    completed++;
                    const progress = ((completed) / total * 100).toFixed(2);
                    progressBarInner.css('width', progress + '%').text(progress + '%');

                    return resultObj;
                } catch (error) {
                    const resultObj = { invoice: invoice.number, status: 'error', message: '', error: error.message, success: false };
                    resultsContainer.append(`
                        <div class="alert alert-danger mb-2">
                            <strong>Error en Factura ${invoice.number}:</strong><br>
                            ${error.message}
                        </div>
                    `);
                    completed++;
                    const progress = ((completed) / total * 100).toFixed(2);
                    progressBarInner.css('width', progress + '%').text(progress + '%');
                    return resultObj;
                }
            };

            // Ejecutar todas las promesas en paralelo
            const promises = window.transformedData.map(inv => sendInvoice(inv));
            const settled = await Promise.all(promises);

            // Consolidar resultados
            settled.forEach(r => results.push(r));

            // Ocultar barra de progreso
            progressBar.addClass('d-none');
            $finishButton.removeClass('d-none'); // Mostrar botón finalizar
            // Ocultar el botón procesar
            $processButton.addClass('d-none');

            // liberar bandera de procesamiento
            window.processingInvoices = false;

            // Agregar mensaje de completado
            resultsContainer.prepend(`
                <div class="alert alert-info">
                    <i class="fas fa-check-circle mr-2"></i>
                    <strong>Proceso Completado:</strong> Se procesaron ${results.length} facturas.
                    <br>
                    <small>Haga clic en "Finalizar" para actualizar la lista de documentos.</small>
                </div>
            `);

            return;
        }
    });

    function formatDate(dateValue) {
        if (!dateValue) return null;

        // Fecha original (sin log)

        // Si la fecha viene como string en formato DD/MM/YYYY
        if (typeof dateValue === 'string' && dateValue.includes('/')) {
            const parts = dateValue.split('/');
            if (parts.length === 3) {
                return `${parts[2]}-${parts[1].padStart(2, '0')}-${parts[0].padStart(2, '0')}`;
            }
        }

        // Si es una fecha de Excel (número)
        if (!isNaN(dateValue) && typeof dateValue === 'number') {
            const date = new Date((dateValue - 25569) * 86400 * 1000);
            // Fecha convertida de Excel
            return date.toISOString().split('T')[0];
        }

        // Si es una fecha ya formateada YYYY-MM-DD
        if (typeof dateValue === 'string' && dateValue.match(/^\d{4}-\d{2}-\d{2}$/)) {
            return dateValue;
        }

        // Si es un objeto Date
        if (dateValue instanceof Date) {
            return dateValue.toISOString().split('T')[0];
        }

        // No se pudo procesar la fecha (sin log)
        return dateValue;
    }

    function formatDecimal(number) {
        return number ? Number(number).toFixed(2) : "0.00";
    }

    function escapeHtml(unsafe) {
        if (unsafe === null || unsafe === undefined) return '';
        return String(unsafe)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
});
</script>
@endpush