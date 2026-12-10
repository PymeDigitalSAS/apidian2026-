<?php

namespace Tests\Unit;

use App\Support\DianListado;
use PHPUnit\Framework\TestCase;

class DianListadoResponseDianTest extends TestCase
{
    public function test_cadena_vacia_no_se_guarda_como_json(): void
    {
        $this->assertNull(DianListado::normalizarResponseDian(''));
        $this->assertNull(DianListado::normalizarResponseDian('   '));
        $this->assertNull(DianListado::normalizarResponseDian(null));
        $this->assertNull(DianListado::normalizarResponseDian(false));
    }

    public function test_json_valido_se_conserva(): void
    {
        $soap = '{"Envelope":{"Body":{}}}';
        $this->assertSame($soap, DianListado::normalizarResponseDian($soap));
        $this->assertSame('{"a":1}', DianListado::normalizarResponseDian(['a' => 1]));
    }

    public function test_texto_plano_se_envuelve_en_json(): void
    {
        $out = DianListado::normalizarResponseDian('Procesado Correctamente.');
        $this->assertNotNull($out);
        $decoded = json_decode($out, true);
        $this->assertSame('Procesado Correctamente.', $decoded['message'] ?? null);
    }

    public function test_detecta_trackid_inexistente_codigo_66(): void
    {
        $resultado = [
            'ResponseDian' => [
                'Envelope' => [
                    'Body' => [
                        'GetStatusResponse' => [
                            'GetStatusResult' => [
                                'IsValid' => 'false',
                                'StatusCode' => '66',
                                'StatusDescription' => 'TrackId no existe en los registros de la DIAN.',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->assertTrue(DianListado::esTrackIdInexistente($resultado));
        $this->assertSame('pendiente', DianListado::estado($resultado));
    }

    public function test_puede_eliminar_solo_si_no_hay_aceptacion_dian(): void
    {
        $base = new \App\Document();
        $base->state_document_id = null;
        $base->cufe = 'abc';
        $base->response_dian = null;
        $this->assertTrue(DianListado::puedeEliminarDelListado($base));

        $con66 = new \App\Document();
        $con66->state_document_id = 0;
        $con66->response_dian = json_encode([
            'Envelope' => ['Body' => ['GetStatusResponse' => ['GetStatusResult' => [
                'IsValid' => 'false',
                'StatusCode' => '66',
                'StatusDescription' => 'TrackId no existe en los registros de la DIAN.',
            ]]]],
        ]);
        $this->assertTrue(DianListado::puedeEliminarDelListado($con66));

        $valido = new \App\Document();
        $valido->state_document_id = 1;
        $valido->response_dian = null;
        $this->assertFalse(DianListado::puedeEliminarDelListado($valido));

        $aceptado = new \App\Document();
        $aceptado->state_document_id = null;
        $aceptado->response_dian = json_encode([
            'Envelope' => ['Body' => ['SendBillSyncResponse' => ['SendBillSyncResult' => [
                'IsValid' => 'true',
                'StatusCode' => '00',
                'StatusDescription' => 'Procesado Correctamente.',
            ]]]],
        ]);
        $this->assertFalse(DianListado::puedeEliminarDelListado($aceptado));
        $this->assertNotNull(DianListado::motivoNoEliminable($aceptado));
    }
}
