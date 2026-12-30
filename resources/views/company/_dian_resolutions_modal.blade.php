@once
<div class="modal fade" id="dianResolutionsModal" tabindex="-1" role="dialog" aria-labelledby="dianResolutionsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="dianResolutionsModalLabel">Resoluciones de la DIAN</h5>
                <button type="button" class="close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-3" id="dianResolutionsHelp">
                    Consulta las resoluciones asociadas en la DIAN y agrégalas sin escribir rangos, fechas ni clave técnica.
                    Las que ya están en la empresa aparecen como <strong>Ya agregada</strong> y no se pueden volver a guardar.
                </p>
                <div id="dianResolutionsStatus" class="mb-3"></div>
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0" id="dianResolutionsTable">
                        <thead class="thead-light">
                            <tr>
                                <th style="width: 42px;">
                                    <input type="checkbox" id="dianResolutionsSelectAll" title="Seleccionar pendientes">
                                </th>
                                <th>Prefijo</th>
                                <th>Número</th>
                                <th>Tipo</th>
                                <th>Fecha</th>
                                <th>Rango</th>
                                <th>Vigencia</th>
                                <th>Estado</th>
                                <th class="text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="dianResolutionsBody">
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">Pulsa Consultar DIAN para cargar las resoluciones.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Cerrar</button>
                <button type="button" class="btn btn-primary" id="dianResolutionsImportSelected" disabled>
                    Agregar seleccionadas
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    #dianResolutionsModal .modal-dialog {
        max-width: 1200px;
        width: calc(100% - 24px);
    }
    #dianResolutionsModal .btn,
    .js-consultar-dian {
        min-height: 40px;
    }
    #dianResolutionsTable td,
    #dianResolutionsTable th {
        vertical-align: middle;
        white-space: normal;
    }
    #dianResolutionsTable tbody tr.is-registered {
        background: var(--ui-brand-soft, #e7f6fd);
        color: var(--ui-muted, #4d6280);
    }
    #dianResolutionsTable tbody tr.is-registered td {
        opacity: 0.92;
    }
    .dian-res-status {
        display: inline-block;
        border-radius: 999px;
        padding: 2px 8px;
        font-size: 12px;
        font-weight: 700;
    }
    .dian-res-status.is-new {
        background: #e7f6ee;
        color: #157347;
    }
    .dian-res-status.is-saved {
        background: var(--ui-brand, #483acc);
        color: #ffffff;
    }
    .dian-res-locked {
        color: var(--ui-muted, #4d6280);
        font-weight: 600;
    }
</style>

@push('scripts')
<script>
(function () {
    if (window.__dianResolutionsBound) {
        return;
    }
    window.__dianResolutionsBound = true;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let currentCompany = '';
    let currentType = 'invoice';
    let currentItems = [];

    function modalEl() {
        const modals = Array.prototype.slice.call(document.querySelectorAll('#dianResolutionsModal'));
        const visible = modals.find(function (modal) { return modal.classList.contains('show'); });
        return visible || modals[modals.length - 1] || null;
    }

    function ui() {
        const modal = modalEl();
        return {
            modal: modal,
            body: modal ? modal.querySelector('#dianResolutionsBody') : null,
            status: modal ? modal.querySelector('#dianResolutionsStatus') : null,
            selectAll: modal ? modal.querySelector('#dianResolutionsSelectAll') : null,
            importBtn: modal ? modal.querySelector('#dianResolutionsImportSelected') : null
        };
    }

    function notify(text, type) {
        if (typeof PNotify !== 'undefined') {
            new PNotify({ text: text, type: type || 'info', delay: 3500 });
        } else {
            alert(text);
        }
    }

    function showModal() {
        const modal = modalEl();
        if (!modal) {
            return;
        }
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modal).show();
        } else if (window.jQuery && jQuery(modal).modal) {
            jQuery(modal).modal('show');
        }
        const extras = Array.prototype.slice.call(document.querySelectorAll('#dianResolutionsModal'));
        const keep = modalEl();
        extras.forEach(function (node) {
            if (node !== keep) {
                node.parentNode && node.parentNode.removeChild(node);
            }
        });
    }

    function setStatus(html) {
        const status = ui().status;
        if (status) {
            status.innerHTML = html || '';
        }
    }

    function isRegistered(item) {
        return !!(item && (item.registered === true || item.registered === 1 || item.registered === '1' || item.registered === 'true'));
    }

    function pendingItems() {
        return currentItems.filter(function (item) { return !isRegistered(item); });
    }

    function selectedItems() {
        const body = ui().body;
        if (!body) {
            return [];
        }
        return Array.prototype.map.call(body.querySelectorAll('.dian-res-check:checked'), function (input) {
            return currentItems[Number(input.value)];
        }).filter(function (item) {
            return item && !isRegistered(item);
        });
    }

    function refreshImportButton() {
        const controls = ui();
        if (!controls.importBtn || !controls.selectAll) {
            return;
        }
        controls.importBtn.disabled = selectedItems().length === 0;
        const pending = pendingItems();
        const checkedPending = selectedItems().length;
        controls.selectAll.checked = pending.length > 0 && checkedPending === pending.length;
        controls.selectAll.disabled = pending.length === 0;
    }

    function renderRows(items) {
        const body = ui().body;
        currentItems = items || [];
        if (!body) {
            return;
        }
        if (!currentItems.length) {
            body.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">La DIAN no devolvió resoluciones.</td></tr>';
            refreshImportButton();
            return;
        }

        body.innerHTML = currentItems.map(function (item, index) {
            const registered = isRegistered(item);
            const range = (item.from ?? '') + ' - ' + (item.to ?? '');
            const vigencia = (item.date_from || '—') + ' → ' + (item.date_to || '—');
            return '<tr class="' + (registered ? 'is-registered' : '') + '">' +
                '<td><input type="checkbox" class="dian-res-check" value="' + index + '"' + (registered ? ' disabled' : ' checked') + ' title="' + (registered ? 'Ya agregada' : 'Seleccionar') + '"></td>' +
                '<td><strong>' + (item.prefix || '—') + '</strong>' + (registered ? ' <span class="dian-res-status is-saved">Ya agregada</span>' : '') + '</td>' +
                '<td>' + (item.resolution || '—') + '</td>' +
                '<td>' + (item.type_document_name || '') + '</td>' +
                '<td>' + (item.resolution_date || '—') + '</td>' +
                '<td>' + range + '</td>' +
                '<td>' + vigencia + '</td>' +
                '<td><span class="dian-res-status ' + (registered ? 'is-saved' : 'is-new') + '">' + (registered ? 'Ya agregada' : 'Pendiente') + '</span></td>' +
                '<td class="text-right">' +
                    (registered
                        ? '<span class="dian-res-locked">No se agrega otra vez</span>'
                        : '<button type="button" class="btn btn-sm btn-primary dian-res-add-one" data-index="' + index + '">Agregar</button>') +
                '</td>' +
            '</tr>';
        }).join('');
        refreshImportButton();
    }

    async function postJson(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });
        let data = {};
        try {
            data = await response.json();
        } catch (e) {
            data = { success: false, message: 'No se pudo leer la respuesta del servidor.' };
        }
        data.httpStatus = response.status;
        return data;
    }

    async function consult(company, type) {
        currentCompany = company;
        currentType = type || 'invoice';
        currentItems = [];
        showModal();
        const loadingBody = ui().body;
        if (loadingBody) {
            loadingBody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">Consultando resoluciones en la DIAN...</td></tr>';
        }
        setStatus('');
        if (ui().importBtn) {
            ui().importBtn.disabled = true;
        }

        const data = await postJson('/companies/' + currentCompany + '/configuration/resolutions/dian', { type: currentType });
        if (!data.success) {
            const errorBody = ui().body;
            if (errorBody) {
                errorBody.innerHTML = '<tr><td colspan="9" class="text-center text-muted py-4">No hay resoluciones para mostrar.</td></tr>';
            }
            setStatus('<div class="alert alert-danger mb-0">' + (data.message || 'No se pudieron consultar las resoluciones.') + '</div>');
            return;
        }

        const items = data.items || [];
        const pending = items.filter(function (item) { return !isRegistered(item); }).length;
        const registered = items.length - pending;
        setStatus('<div class="alert alert-info mb-0">Se encontraron ' + items.length + ' resoluciones. Ya agregadas: ' + registered + '. Pendientes por agregar: ' + pending + '.</div>');
        renderRows(items);
    }

    async function importItems(items) {
        items = (items || []).filter(function (item) { return item && !isRegistered(item); });
        if (!items.length) {
            notify('Selecciona al menos una resolución pendiente. Las ya agregadas no se vuelven a guardar.', 'error');
            return;
        }
        const importBtn = ui().importBtn;
        if (importBtn) {
            importBtn.disabled = true;
            importBtn.innerHTML = 'Agregando...';
        }
        const data = await postJson('/companies/' + currentCompany + '/configuration/resolutions/dian/import', {
            type: currentType,
            items: items.map(function (item) {
                return { prefix: item.prefix, resolution: item.resolution };
            })
        });
        if (ui().importBtn) {
            ui().importBtn.innerHTML = 'Agregar seleccionadas';
        }
        if (!data.success) {
            notify(data.message || 'No se pudieron agregar las resoluciones.', 'error');
            refreshImportButton();
            return;
        }
        notify(data.message, 'success');
        setTimeout(function () { location.reload(); }, 700);
    }

    document.addEventListener('click', function (event) {
        const consultBtn = event.target.closest('.js-consultar-dian');
        if (consultBtn) {
            event.preventDefault();
            consult(consultBtn.getAttribute('data-company'), consultBtn.getAttribute('data-type') || 'invoice');
            return;
        }
        const addOne = event.target.closest('.dian-res-add-one');
        if (addOne) {
            const item = currentItems[Number(addOne.getAttribute('data-index'))];
            if (item && !isRegistered(item)) {
                importItems([item]);
            }
        }
    });

    document.addEventListener('change', function (event) {
        if (event.target.classList.contains('dian-res-check')) {
            refreshImportButton();
            return;
        }
        if (event.target.id === 'dianResolutionsSelectAll') {
            const body = ui().body;
            if (!body) {
                return;
            }
            body.querySelectorAll('.dian-res-check:not(:disabled)').forEach(function (input) {
                input.checked = event.target.checked;
            });
            refreshImportButton();
        }
    });

    document.addEventListener('click', function (event) {
        if (event.target.id === 'dianResolutionsImportSelected' || event.target.closest('#dianResolutionsImportSelected')) {
            importItems(selectedItems());
        }
    });
})();
</script>
@endpush
@endonce
