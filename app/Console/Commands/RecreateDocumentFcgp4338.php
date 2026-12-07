<?php

namespace App\Console\Commands;

use App\Document;
use Illuminate\Console\Command;

class RecreateDocumentFcgp4338 extends Command
{
    protected $signature = 'document:recreate-fcgp4338 {--force-number= : Forzar número exacto (ej. 4338 o 004338)}';

    protected $description = 'Restaura o recrea en BD la factura FCGP004338 (NIT 901657101) con su CUFE oficial de la DIAN';

    public function handle(): int
    {
        $nit = '901657101';
        $prefix = 'FCGP';
        $cufe = '78624efcb659d1c5f80ee00565e4654a042613da536b8bff436313439f81ece94c82f06d4042f57f3579491c7752fdf2';

        // 1. Verificar si ya existe (activa o en soft-delete)
        $existing = Document::withTrashed()
            ->where(function ($q) use ($nit, $prefix, $cufe) {
                $q->where('cufe', $cufe)
                    ->orWhere(function ($q2) use ($nit, $prefix) {
                        $q2->where('identification_number', $nit)
                            ->where('prefix', $prefix)
                            ->whereIn('number', ['4338', '004338']);
                    });
            })
            ->first();

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
                $existing->state_document_id = 1;
                $existing->cufe = $cufe;
                $existing->save();
                $this->info("Factura restaurada desde soft-delete. ID: {$existing->id} ({$existing->prefix}{$existing->number})");
                return 0;
            }

            $this->warn("La factura ya existe activa en BD. ID: {$existing->id} ({$existing->prefix}{$existing->number}), CUFE: {$existing->cufe}");
            return 0;
        }

        // 2. Detectar formato de numeración usado por facturas vecinas del mismo prefijo (con o sin ceros)
        $number = $this->option('force-number');
        if (empty($number)) {
            $neighbor = Document::where('identification_number', $nit)
                ->where('prefix', $prefix)
                ->orderBy('id', 'desc')
                ->first();

            if ($neighbor && preg_match('/^0+\d+$/', (string) $neighbor->number)) {
                $number = str_pad('4338', strlen((string) $neighbor->number), '0', STR_PAD_LEFT);
            } elseif ($neighbor) {
                $number = '4338';
            } else {
                $number = '004338';
            }
        }

        $customerData = [
            'identification_number' => '41592856',
            'name' => 'Maria Antonia Bernal',
            'phone' => '',
            'address' => 'Cra, 123 No. 14 B 70',
            'email' => 'REVISORIAFISCAL@EXCELENCIAEXEQUIAL.CO',
            'merchant_registration' => '0000000-00',
            'type_document_identification_id' => 3, // Cédula de ciudadanía
            'type_organization_id' => 2,            // Persona Natural
            'type_liability_id' => 117,             // No responsable / O-13 según catálogo
            'municipality_id' => 149,               // Bogotá, D.C.
            'type_regime_id' => 1,                  // IVA (01)
        ];

        $requestPayload = [
            'number' => $number,
            'type_document_id' => 1,
            'date' => '2026-11-18',
            'time' => '00:00:00',
            'prefix' => $prefix,
            'customer' => $customerData,
            'payment_form' => [
                'payment_form_id' => 1,     // Contado
                'payment_method_id' => 10,  // Efectivo
                'payment_due_date' => '2026-11-18',
                'duration_measure' => '0',
            ],
            'legal_monetary_totals' => [
                'line_extension_amount' => '28100.00',
                'tax_exclusive_amount' => '28100.00',
                'tax_inclusive_amount' => '28100.00',
                'payable_amount' => '28100.00',
            ],
            'invoice_lines' => [
                [
                    'unit_measure_id' => 70, // 94 - Unidad
                    'invoiced_quantity' => '1',
                    'line_extension_amount' => '28100.00',
                    'free_of_charge_indicator' => false,
                    'description' => 'Plan de Prevision Exequial',
                    'code' => '1905063',
                    'type_item_identification_id' => 4,
                    'price_amount' => '28100.00',
                    'base_quantity' => '1',
                ],
            ],
        ];

        $doc = new Document();
        $doc->identification_number = $nit;
        $doc->state_document_id = 1; // Válido en DIAN
        $doc->type_document_id = 1;  // Factura Electrónica de Venta
        $doc->type_invoice_id = 1;
        $doc->prefix = $prefix;
        $doc->number = $number;
        $doc->xml = "FES-{$prefix}{$number}.xml";
        $doc->pdf = "FES-{$prefix}{$number}.pdf";
        $doc->cufe = $cufe;
        $doc->customer = '41592856';
        $doc->client_id = '41592856';
        $doc->client = (object) $customerData;
        $doc->currency_id = 35; // COP
        $doc->date_issue = '2026-11-18 00:00:00';
        $doc->sale = 28100.00;
        $doc->total_discount = 0.00;
        $doc->taxes = [];
        $doc->total_tax = 0.00;
        $doc->subtotal = 28100.00;
        $doc->total = 28100.00;
        $doc->version_ubl_id = 2;
        $doc->ambient_id = 1; // Producción
        $doc->request_api = json_encode($requestPayload, JSON_UNESCAPED_UNICODE);
        $doc->response_api = null;
        $doc->save();

        $this->info("Factura {$prefix}{$number} creada correctamente en BD. ID: {$doc->id}");
        $this->line("CUFE: {$doc->cufe}");

        return 0;
    }
}
