<?php

namespace App\Services;

use App\Company;
use App\Resolution;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;

class DianResolutionSyncService
{
    public const TYPES = [
        'invoice' => [
            'software' => 'identifier',
            'type_document_id' => 1,
            'label' => 'Factura de venta',
        ],
        'pos' => [
            'software' => 'identifier_eqdocs',
            'type_document_id' => 15,
            'label' => 'Documento equivalente POS',
        ],
        'support' => [
            'software' => 'identifier_support_document',
            'type_document_id' => 11,
            'label' => 'Documento soporte',
        ],
    ];

    public function consult(Company $company, string $type): array
    {
        $result = $this->fetch($company, $type);
        if (!$result['success']) {
            return $result;
        }

        foreach ($result['items'] as &$item) {
            $item['type_document_id'] = self::TYPES[$type]['type_document_id'];
            $item['type_document_name'] = self::TYPES[$type]['label'];
            unset($item['technical_key']);
        }
        unset($item);

        return $result;
    }

    public function import(Company $company, string $type, array $selected = []): array
    {
        $consult = $this->fetch($company, $type);
        if (!$consult['success']) {
            return $consult + ['created' => 0, 'skipped' => 0];
        }

        $wanted = [];
        foreach ($selected as $row) {
            if (!is_array($row)) {
                continue;
            }
            $wanted[$this->itemKey($row['prefix'] ?? '', $row['resolution'] ?? '')] = true;
        }

        $created = [];
        $skipped = [];
        $registered = $this->registeredKeyMap($company);

        DB::beginTransaction();
        try {
            foreach ($consult['items'] as $item) {
                $key = $this->itemKey($item['prefix'], $item['resolution']);
                if ($wanted && !isset($wanted[$key])) {
                    continue;
                }
                if (!empty($item['registered']) || isset($registered[$key])) {
                    $skipped[] = $item['prefix'].' '.$item['resolution'];
                    continue;
                }
                if ($item['prefix'] === '' || $item['resolution'] === '' || $item['from'] === null || $item['to'] === null) {
                    $skipped[] = ($item['prefix'] ?: 'sin prefijo').' incompleta';
                    continue;
                }

                $resolution = Resolution::create([
                    'company_id' => $company->id,
                    'type_document_id' => self::TYPES[$type]['type_document_id'],
                    'prefix' => $item['prefix'],
                    'resolution' => $item['resolution'],
                    'from' => $item['from'],
                    'to' => $item['to'],
                    'resolution_date' => $item['resolution_date'] ?: null,
                    'technical_key' => $item['technical_key'] ?: null,
                    'date_from' => $item['date_from'] ?: null,
                    'date_to' => $item['date_to'] ?: null,
                    'type_environment_id' => $company->type_environment_id,
                ]);

                $created[] = [
                    'id' => $resolution->id,
                    'prefix' => $resolution->prefix,
                    'resolution' => $resolution->resolution,
                ];
                $registered[$key] = true;
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return [
                'success' => false,
                'message' => 'No se pudieron guardar las resoluciones: '.$e->getMessage(),
                'created' => 0,
                'skipped' => 0,
                'items' => [],
            ];
        }

        $createdCount = count($created);
        $skippedCount = count($skipped);
        if ($createdCount === 0) {
            $message = $skippedCount
                ? 'No había resoluciones nuevas para agregar.'
                : 'La DIAN no devolvió resoluciones para agregar.';
        } else {
            $message = $createdCount === 1
                ? 'Se agregó 1 resolución desde la DIAN.'
                : 'Se agregaron '.$createdCount.' resoluciones desde la DIAN.';
        }

        return [
            'success' => true,
            'message' => $message,
            'created' => $createdCount,
            'skipped' => $skippedCount,
            'items' => $created,
        ];
    }

    private function fetch(Company $company, string $type): array
    {
        if (!isset(self::TYPES[$type])) {
            return [
                'success' => false,
                'message' => 'Este tipo de documento no se consulta en la DIAN.',
                'items' => [],
            ];
        }

        $company->loadMissing(['software', 'user']);

        if (!$company->software) {
            return [
                'success' => false,
                'message' => 'La empresa no tiene software DIAN configurado.',
                'items' => [],
            ];
        }

        $token = $company->user->api_token ?? null;
        $softwareField = self::TYPES[$type]['software'];
        $idSoftware = $company->software->{$softwareField} ?? null;

        if (!$token || !$idSoftware) {
            return [
                'success' => false,
                'message' => 'Falta el token de la empresa o el identificador de software para consultar la DIAN.',
                'items' => [],
            ];
        }

        try {
            $client = new Client([
                'base_uri' => $this->apiBaseUrl(),
                'timeout' => 90,
            ]);
            $response = $client->post('/api/ubl2.1/numbering-range', [
                'headers' => [
                    'Authorization' => 'Bearer '.$token,
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'IDSoftware' => $idSoftware,
                ],
            ]);
            $payload = json_decode((string) $response->getBody(), true);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'No se pudieron consultar las resoluciones en la DIAN: '.$e->getMessage(),
                'items' => [],
            ];
        }

        if (!is_array($payload)) {
            return [
                'success' => false,
                'message' => 'La DIAN devolvió una respuesta vacía.',
                'items' => [],
            ];
        }

        if (isset($payload['success']) && $payload['success'] === false) {
            return [
                'success' => false,
                'message' => $payload['message'] ?? 'La DIAN no está disponible en este momento.',
                'items' => [],
            ];
        }

        $parsed = $this->parseNumberingRange($payload);
        if (!$parsed['success']) {
            return $parsed;
        }

        $registered = $this->registeredKeyMap($company);

        foreach ($parsed['items'] as &$item) {
            $item['registered'] = isset($registered[$this->itemKey($item['prefix'], $item['resolution'])]);
        }
        unset($item);

        return $parsed;
    }

    private function parseNumberingRange(array $payload): array
    {
        $result = $payload['ResponseDian']['Envelope']['Body']['GetNumberingRangeResponse']['GetNumberingRangeResult'] ?? null;
        if (!is_array($result)) {
            $message = $payload['message'] ?? $payload['error'] ?? 'No se encontraron resoluciones válidas en la DIAN.';

            return [
                'success' => false,
                'message' => is_string($message) ? $message : 'No se encontraron resoluciones válidas en la DIAN.',
                'items' => [],
            ];
        }

        $list = $result['ResponseList']['NumberRangeResponse'] ?? [];
        if ($list && is_array($list) && (isset($list['Prefix']) || isset($list['ResolutionNumber']))) {
            $list = [$list];
        }
        if (!is_array($list)) {
            $list = [];
        }

        $items = [];
        foreach ($list as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = [
                'prefix' => trim((string) ($row['Prefix'] ?? '')),
                'resolution' => trim((string) ($row['ResolutionNumber'] ?? '')),
                'resolution_date' => $this->dateValue($row['ResolutionDate'] ?? null),
                'from' => $this->intValue($row['FromNumber'] ?? null),
                'to' => $this->intValue($row['ToNumber'] ?? null),
                'date_from' => $this->dateValue($row['ValidDateFrom'] ?? null),
                'date_to' => $this->dateValue($row['ValidDateTo'] ?? null),
                'technical_key' => $this->technicalKey($row['TechnicalKey'] ?? null),
            ];
        }

        if (!$items) {
            $opDesc = $result['OperationDescription'] ?? 'No se encontraron resoluciones válidas.';

            return [
                'success' => false,
                'message' => is_string($opDesc) ? $opDesc : 'No se encontraron resoluciones válidas.',
                'items' => [],
            ];
        }

        return [
            'success' => true,
            'message' => 'Resoluciones consultadas en la DIAN.',
            'items' => $items,
        ];
    }

    private function technicalKey($value): string
    {
        if (is_array($value) || $value === null) {
            return '';
        }

        return trim((string) $value);
    }

    private function dateValue($value): ?string
    {
        if (is_array($value) || $value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 10);
    }

    private function intValue($value): ?int
    {
        if (is_array($value) || $value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function registeredKeyMap(Company $company): array
    {
        $keys = [];
        $rows = Resolution::where('company_id', $company->id)
            ->where(function ($query) use ($company) {
                $query->where('type_environment_id', $company->type_environment_id)
                    ->orWhereNull('type_environment_id');
            })
            ->get(['prefix', 'resolution']);

        foreach ($rows as $row) {
            $keys[$this->itemKey($row->prefix, $row->resolution)] = true;
        }

        return $keys;
    }

    private function itemKey($prefix, $resolution): string
    {
        $prefix = strtoupper(preg_replace('/\s+/', '', trim((string) $prefix)));
        $resolution = preg_replace('/\s+/', '', trim((string) $resolution));

        return $prefix.'|'.$resolution;
    }

    private function apiBaseUrl(): string
    {
        $baseUrl = rtrim(config('app.url'), '/');
        $parts = parse_url($baseUrl);

        if (!empty($parts['port']) && in_array((int) $parts['port'], [80, 443], true)) {
            $baseUrl = preg_replace('/:'.$parts['port'].'(?=\/|$)/', '', $baseUrl);
        }

        return $baseUrl;
    }
}
