<?php

namespace App\Support;

use App\Document;
use Illuminate\Support\Facades\DB;

/**
 * El listado de APIDIAN (documents.cufe / response_dian / state_document_id)
 * no se alimentaba en habilitación: SendTestSetAsync no trae IsValid=true.
 */
final class DianListado
{
    public static function texto($valor): string
    {
        if (is_array($valor) && array_key_exists('_value', $valor)) {
            $valor = $valor['_value'];
        }
        if ($valor === null || is_array($valor) || is_object($valor)) {
            return '';
        }

        return trim((string) $valor);
    }

    public static function nodo(array $resultado): ?array
    {
        $dian = $resultado['ResponseDian'] ?? [];
        if (is_string($dian)) {
            $dian = json_decode($dian, true) ?: [];
        }
        if (!is_array($dian)) {
            return null;
        }
        foreach (['GetStatusZip', 'SendBillSync', 'GetStatus', 'SendTestSetAsync'] as $operacion) {
            $nodo = $dian['Envelope']['Body'][$operacion.'Response'][$operacion.'Result'] ?? null;
            if (!is_array($nodo)) {
                continue;
            }
            if (isset($nodo['DianResponse']) && is_array($nodo['DianResponse'])) {
                $nodo = $nodo['DianResponse'];
            }
            if (array_is_list($nodo)) {
                if (count($nodo) !== 1 || !is_array($nodo[0] ?? null)) {
                    continue;
                }
                $nodo = $nodo[0];
            }

            return $nodo;
        }

        return null;
    }

    /** Código 66: GetStatus/GetStatusZip con CUFE o ZipKey que la DIAN no tiene. */
    public static function esTrackIdInexistente(array $resultado): bool
    {
        $nodo = self::nodo($resultado);
        if (!$nodo) {
            return false;
        }
        $codigo = self::texto($nodo['StatusCode'] ?? '');
        $descripcion = self::texto($nodo['StatusDescription'] ?? '');
        if ($descripcion === '') {
            $descripcion = self::texto($nodo['StatusMessage'] ?? '');
        }

        return $codigo === '66' || stripos($descripcion, 'TrackId no existe') !== false;
    }

    public static function estado(array $resultado): string
    {
        $nodo = self::nodo($resultado);
        if (!$nodo) {
            return 'pendiente';
        }
        $codigo = self::texto($nodo['StatusCode'] ?? '');
        $valido = $nodo['IsValid'] ?? null;
        if (is_array($valido) && array_key_exists('_value', $valido)) {
            $valido = $valido['_value'];
        }
        $descripcion = self::texto($nodo['StatusDescription'] ?? '');
        if ($descripcion === '') {
            $descripcion = self::texto($nodo['StatusMessage'] ?? '');
        }
        if (in_array($codigo, ['00', '0'], true) && in_array($valido, [true, 'true', 'True', 1, '1'], true)) {
            return 'validado';
        }
        if ($codigo === '2' && preg_match('/aceptado/iu', $descripcion)) {
            return 'validado';
        }
        if ($codigo === '99' && in_array($valido, [false, 'false', 'False', 0, '0'], true)) {
            return 'rechazado';
        }
        // 66 = identificador desconocido (suele ser CUFE local consultado antes de aceptación, o ZipKey/ambiente incorrecto).
        if (self::esTrackIdInexistente($resultado)) {
            return 'pendiente';
        }

        return 'pendiente';
    }

    public static function resultadoOperacion(object $op): array
    {
        $original = json_decode($op->respuesta ?? '{}', true) ?: [];
        if (!is_array($original)) {
            $original = [];
        }
        $consulta = DB::table('erp_consultas_fiscales')->where('operacion_id', $op->id)->orderByDesc('id')->first();
        if (!$consulta) {
            return $original;
        }
        $extra = json_decode($consulta->respuesta ?? '{}', true) ?: [];
        if (!is_array($extra)) {
            return $original;
        }
        // Una consulta GetStatus 66 no debe tapar el ZipKey / ResponseDian del envío original.
        if (self::esTrackIdInexistente($extra) && isset($original['ResponseDian'])) {
            unset($extra['ResponseDian']);
        }

        return array_replace($original, $extra);
    }

    public static function aplicar(Document $doc, array $resultado): void
    {
        $cufe = $resultado['cufe'] ?? $resultado['cude'] ?? $resultado['cufecude'] ?? '';
        $nodo = self::nodo($resultado);
        if ($nodo) {
            $clave = self::texto($nodo['XmlDocumentKey'] ?? '');
            if ($clave !== '') {
                $cufe = $clave;
            }
        }
        if (is_string($cufe) && $cufe !== '') {
            $doc->cufe = $cufe;
        }
        if (array_key_exists('ResponseDian', $resultado) && !self::esTrackIdInexistente($resultado)) {
            $normalizado = self::normalizarResponseDian($resultado['ResponseDian']);
            // MySQL JSON rechaza '' (error 4025). Solo guardar JSON válido o dejar NULL.
            if ($normalizado !== null) {
                $doc->response_dian = $normalizado;
            }
        }
        if (self::estado($resultado) === 'validado') {
            $doc->state_document_id = 1;
        }
        $doc->save();
    }

    /**
     * Arma el arreglo que usan estado()/esTrackIdInexistente a partir del documento.
     */
    public static function resultadoDesdeDocumento(Document $doc): array
    {
        $rd = $doc->response_dian;
        if (is_string($rd)) {
            $decoded = json_decode($rd, true);
            $rd = is_array($decoded) ? $decoded : [];
        } elseif (is_object($rd)) {
            $rd = json_decode(json_encode($rd), true) ?: [];
        } elseif (!is_array($rd)) {
            $rd = [];
        }

        return [
            'ResponseDian' => $rd,
            'cufe' => $doc->cufe,
        ];
    }

    /**
     * Solo se puede quitar del listado si no hay aceptación DIAN ni otra vía
     * (p. ej. nota crédito): rechazo, TrackId 66, o sin respuesta de envío.
     */
    public static function puedeEliminarDelListado(Document $doc): bool
    {
        return self::motivoNoEliminable($doc) === null;
    }

    public static function motivoNoEliminable(Document $doc): ?string
    {
        if ((int) $doc->state_document_id === 1) {
            return 'El documento está marcado como válido. No se elimina: anule con nota crédito u otro procedimiento DIAN.';
        }

        $resultado = self::resultadoDesdeDocumento($doc);
        if (self::estado($resultado) === 'validado') {
            return 'La DIAN ya aceptó este documento. No se elimina: debe anularse con nota crédito.';
        }
        if (self::estado($resultado) === 'rechazado' || self::esTrackIdInexistente($resultado)) {
            return null;
        }

        $rd = $doc->response_dian;
        $vacio = $rd === null || $rd === '' || $rd === false
            || (is_string($rd) && trim($rd) === '');
        if ($vacio) {
            return null;
        }

        return 'El documento tiene una respuesta DIAN pendiente o inconclusa. Consulte el estado; si fue aceptado use nota crédito, no elimínelo.';
    }

    /**
     * Prepara un valor para la columna JSON documents.response_dian.
     * Nunca devuelve cadena vacía: provoca SQLSTATE[23000] / 4025.
     *
     * @param mixed $valor
     */
    public static function normalizarResponseDian($valor): ?string
    {
        if ($valor === null || $valor === '' || $valor === false) {
            return null;
        }
        if (is_string($valor)) {
            $trim = trim($valor);
            if ($trim === '' || strcasecmp($trim, 'null') === 0) {
                return null;
            }
            json_decode($trim);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $trim;
            }

            return json_encode(['message' => $trim], JSON_UNESCAPED_UNICODE) ?: null;
        }
        if (is_array($valor) || is_object($valor)) {
            $json = json_encode($valor, JSON_UNESCAPED_UNICODE);

            return ($json === false || $json === '') ? null : $json;
        }

        return null;
    }

    public static function sincronizarOperacion(object $op, ?array $resultado = null): void
    {
        try {
            $resultado = $resultado ?? self::resultadoOperacion($op);
            $prefijo = (string) ($op->prefijo ?? '');
            $numero = (int) ($op->numero ?? 0);
            if ($prefijo === '' || $numero < 1) {
                return;
            }
            $nit = DB::table('companies')->where('id', $op->empresa_id)->value('identification_number');
            if (!$nit) {
                return;
            }
            $doc = Document::query()
                ->where('identification_number', $nit)
                ->where('prefix', $prefijo)
                ->where('number', $numero)
                ->latest('id')
                ->first();
            if (!$doc) {
                return;
            }
            self::aplicar($doc, $resultado);
        } catch (\Throwable $e) {
            // El listado interno no debe tumbar la respuesta fiscal al ERP (p. ej. JSON vacío en response_dian).
            report($e);
        }
    }
}
