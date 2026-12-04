<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Document;
use App\Http\Resources\DocumentCollection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\Log;
use App\Services\StorageService;

class DocumentController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }


    public function index()
    {
       // $list =  new CompaniesCollection(User::all());
        //return json_encode($list);
        return view('documents.index') ;
    }



    public function records(Request $request)
    {
        $records = Document::all();
        return new DocumentCollection($records);
    }


    public function downloadxml($xml)
    {
        //$invoice =  Document::find($id);
        return StorageService::downloadAuto($xml);
    }

    public function downloadpdf($pdf)
    {

        return StorageService::downloadAuto($pdf);
       // return false;
        //$invoice =  Document::find($id);
       // return response()->download(storage_path("app\FES-SETP{$invoice->number}.xml"));
    }

    public function changeState(Request $request)
    {
        $document = Document::findOrFail($request->document_id);

        if($document) {
            $document->state_document_id = 1;
            $document->save();
        }

        return redirect()->back();
    }

    /**
     * Consulta cada documento en la DIAN y solo marca como válidos los que la DIAN
     * confirme (IsValid = true). Procesa un lote pequeño por petición.
     */
    public function changeStateBulk(Request $request)
    {
        // La DIAN tarda varios segundos por documento: evitar el corte por max_execution_time.
        set_time_limit(0);

        $validated = $request->validate([
            'document_ids' => 'required|array|min:1|max:5',
            'document_ids.*' => 'integer',
        ]);

        try {
            return $this->procesarCambioEstadoMasivo($validated['document_ids']);
        } catch (\Throwable $e) {
            \Log::error('Cambio de estado masivo falló', ['mensaje' => $e->getMessage(), 'archivo' => $e->getFile().':'.$e->getLine()]);
            return response()->json(['message' => 'Error interno: '.$e->getMessage(), 'resultados' => []], 500);
        }
    }

    private function procesarCambioEstadoMasivo(array $ids)
    {
        $company = auth()->user()->company;
        $documentos = Document::where('identification_number', $company->identification_number)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $resultados = [];
        foreach ($ids as $id) {
            $doc = $documentos->get((int) $id);

            if (!$doc) {
                $resultados[] = ['id' => (int) $id, 'estado' => 'no_encontrado', 'mensaje' => 'Documento no encontrado en esta empresa.'];
                continue;
            }
            if ((int) $doc->state_document_id === 1) {
                $resultados[] = ['id' => $doc->id, 'estado' => 'ya_valido', 'mensaje' => 'Ya estaba marcado como válido.'];
                continue;
            }
            if (empty($doc->cufe)) {
                $resultados[] = ['id' => $doc->id, 'estado' => 'sin_cufe', 'mensaje' => 'No tiene CUFE; no se puede consultar en la DIAN.'];
                continue;
            }

            try {
                $dian = $this->consultarEstadoDian($company, $doc->cufe);
            } catch (\Throwable $e) {
                $resultados[] = ['id' => $doc->id, 'estado' => 'error', 'mensaje' => 'No se pudo consultar la DIAN: '.$e->getMessage()];
                continue;
            }

            if ($dian['estado'] === 'validado') {
                $doc->state_document_id = 1;
                $doc->save();
            }
            $resultados[] = ['id' => $doc->id, 'estado' => $dian['estado'], 'mensaje' => $dian['mensaje']];
        }

        return response()->json(['resultados' => $resultados]);
    }

    /**
     * Consulta GetStatus en la DIAN para un CUFE.
     * Devuelve estado: validado | no_aceptado | error (en error no se cambia nada).
     */
    private function consultarEstadoDian($company, string $cufe): array
    {
        $certificado = $company->certificate;
        $software = $company->software;
        if (!$certificado || !$software) {
            return ['estado' => 'error', 'mensaje' => 'La empresa no tiene certificado o software configurado.'];
        }

        StorageService::ensureDirectory("public/{$company->identification_number}");
        $reqPath = StorageService::tempPath("public/{$company->identification_number}/ReqStatus-{$cufe}.xml");
        $rptaPath = StorageService::tempPath("public/{$company->identification_number}/RptaStatus-{$cufe}.xml");

        $getStatus = new \ubl21dian\Templates\SOAP\GetStatus($certificado->path, $certificado->password, $software->url);
        $getStatus->trackId = $cufe;
        $respuesta = $getStatus->signToSend($reqPath)->getResponseToObject($rptaPath);

        if (isset($respuesta->html)) {
            return ['estado' => 'error', 'mensaje' => 'La DIAN no está disponible en este momento; reintente.'];
        }

        $resultado = $respuesta->Envelope->Body->GetStatusResponse->GetStatusResult;
        if ((string) $resultado->IsValid === 'true') {
            return ['estado' => 'validado', 'mensaje' => 'Aceptado por la DIAN.'];
        }

        $motivo = (string) ($resultado->StatusDescription ?? $resultado->StatusMessage ?? 'Sin aceptación en la DIAN.');
        return ['estado' => 'no_aceptado', 'mensaje' => $motivo];
    }

}
